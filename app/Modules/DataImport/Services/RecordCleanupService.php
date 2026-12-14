<?php

namespace App\Modules\DataImport\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\DataImport\Models\ExternalId;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Purchase\Models\PurchaseVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Finds vendors and customers that look like the same business twice (often
 * from imports), merges them, and lists records worth a second look.
 *
 * Merging moves everything that points at the duplicates (orders, bills,
 * invoices, payments, quotations, price lists ...) to the record kept, fills
 * the kept record's empty contact details from the others, then deletes the
 * duplicates. The links are found from the database's own foreign keys, so a
 * table added later is covered without changing this class.
 */
class RecordCleanupService
{
    public const TYPES = [
        'vendor' => [
            'label' => 'Vendors',
            'model' => PurchaseVendor::class,
            'table' => 'purchase_vendors',
            'permission' => 'erp.purchase.manage',
            'fill' => ['tax_no', 'email', 'phone', 'address', 'currency_code'],
            // Worked out from orders and receipts, and rebuilt by Refresh: dropped for the merged vendors.
            'derived' => ['purchase_vendor_evaluations'],
        ],
        'customer' => [
            'label' => 'Customers',
            'model' => Customer::class,
            'table' => 'inv_customers',
            'permission' => 'erp.invoicing.manage',
            'fill' => ['tax_no', 'email', 'phone', 'billing_address', 'shipping_address', 'payment_term_id'],
            'derived' => [],
        ],
    ];

    /** Words that do not tell two businesses apart: "Sample Hardware (Pvt) Ltd" = "Sample Hardware". */
    private const NOISE = ['private', 'pvt', 'pty', 'limited', 'ltd', 'inc', 'incorporated', 'co', 'company', 'corp', 'corporation', 'llc', 'plc', 't/a', 'ta', 'the', 'and', '&'];

    private const PLACEHOLDERS = ['test', 'testing', 'unknown', 'n/a', 'na', 'none', 'null', 'tbc', 'tba', 'xxx', 'cash', 'cash customer', 'cash sale', 'walk in', 'walk-in', 'customer', 'vendor', 'supplier', 'misc', 'miscellaneous', 'sundry', 'default'];

    /**
     * Groups of two or more records that are probably the same business: the
     * same name once legal endings and punctuation are ignored, the same tax
     * number, or the same email address.
     *
     * @return list<array{reasons: list<string>, records: list<array<string, mixed>>}>
     */
    public function duplicateGroups(Company $company, string $type): array
    {
        $records = $this->records($company, $type);
        $parent = [];
        $find = function (int $id) use (&$parent, &$find): int {
            return $parent[$id] === $id ? $id : ($parent[$id] = $find($parent[$id]));
        };
        $reasons = [];
        foreach ($records as $record) {
            $parent[$record->id] = $record->id;
        }

        $keys = [
            'Same name' => fn ($r) => $this->nameKey((string) $r->name),
            'Same tax number' => fn ($r) => ($tax = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $r->tax_no))) !== '' ? $tax : null,
            'Same email' => fn ($r) => ($email = strtolower(trim((string) $r->email))) !== '' && str_contains($email, '@') ? $email : null,
        ];
        foreach ($keys as $reason => $key) {
            $records->groupBy(fn ($r) => $key($r) ?? '__none__'.$r->id)
                ->filter(fn (Collection $group) => $group->count() > 1)
                ->each(function (Collection $group) use (&$parent, $find, &$reasons, $reason): void {
                    $root = $find($group->first()->id);
                    foreach ($group as $record) {
                        $other = $find($record->id);
                        if ($other !== $root) {
                            $parent[$other] = $root;
                        }
                        $reasons[$record->id][$reason] = true;
                    }
                });
        }

        $grouped = $records->groupBy(fn ($r) => $find($r->id))->filter(fn (Collection $group) => $group->count() > 1);
        if ($grouped->isEmpty()) {
            return [];
        }
        $usage = $this->usage($type, $grouped->flatten(1)->pluck('id')->all());

        return $grouped->map(function (Collection $group) use ($reasons, $usage): array {
            $rows = $group->map(fn ($r) => [...$this->present($r), 'used' => $usage[$r->id] ?? 0])
                // The most used, then the oldest, first: the likely one to keep.
                ->sortBy([['used', 'desc'], ['id', 'asc']])->values()->all();

            return [
                'reasons' => array_values(array_unique(array_merge(...array_map(fn ($r) => array_keys($reasons[$r->id] ?? []), $group->all())))),
                'records' => $rows,
            ];
        })->sortBy(fn (array $group) => mb_strtolower($group['records'][0]['name']))->values()->all();
    }

    /**
     * Records worth a second look: placeholder or odd names, a name that is a
     * phone number or email, broken email addresses, and an email shared with
     * a differently named record.
     *
     * @return list<array<string, mixed>>
     */
    public function oddRecords(Company $company, string $type): array
    {
        $records = $this->records($company, $type);
        $emails = $records->filter(fn ($r) => trim((string) $r->email) !== '')
            ->groupBy(fn ($r) => strtolower(trim((string) $r->email)));
        $odd = [];

        foreach ($records as $record) {
            $name = (string) $record->name;
            $plain = trim(preg_replace('/\s+/', ' ', $name));
            $issues = [];

            if ($plain === '' || mb_strlen($plain) < 3) {
                $issues[] = 'Name is very short';
            } elseif (in_array(mb_strtolower($plain), self::PLACEHOLDERS, true)) {
                $issues[] = 'Name looks like a placeholder';
            }
            if (filter_var($plain, FILTER_VALIDATE_EMAIL)) {
                $issues[] = 'Name is an email address';
            } elseif ($plain !== '' && preg_match('/^[\d\s+()\-\/.]+$/', $plain)) {
                $issues[] = 'Name is only numbers';
            }
            if ($plain !== $name) {
                $issues[] = 'Extra spaces in the name';
            }
            if ($plain !== '' && strcasecmp($plain, (string) $record->code) === 0) {
                $issues[] = 'Name is the same as the code';
            }
            $email = trim((string) $record->email);
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $issues[] = 'Email address is not valid';
            }
            if ($email !== '') {
                $sharing = $emails->get(strtolower($email), collect())
                    ->filter(fn ($other) => $other->id !== $record->id && $this->nameKey((string) $other->name) !== $this->nameKey($name));
                if ($sharing->isNotEmpty()) {
                    $issues[] = 'Email also used by '.$sharing->pluck('name')->take(3)->implode(', ');
                }
            }

            if ($issues !== []) {
                $odd[] = [...$this->present($record), 'issues' => $issues];
            }
        }

        usort($odd, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $odd;
    }

    /**
     * Merge $mergeIds into $keepId.
     *
     * @param  list<int>  $mergeIds
     * @return array{moved: int, merged: int}
     */
    public function merge(Company $company, string $type, int $keepId, array $mergeIds, User $user): array
    {
        $config = self::TYPES[$type];
        /** @var class-string<Model> $class */
        $class = $config['model'];
        $mergeIds = array_values(array_unique(array_filter(array_map('intval', $mergeIds), fn (int $id) => $id !== $keepId)));
        if ($mergeIds === []) {
            throw ValidationException::withMessages(['merge' => 'Choose at least one other record to merge into the one you keep.']);
        }

        $keep = $class::query()->where('company_id', $company->id)->find($keepId);
        $others = $class::query()->where('company_id', $company->id)->whereIn('id', $mergeIds)->get();
        if (! $keep || $others->count() !== count($mergeIds)) {
            throw ValidationException::withMessages(['merge' => 'These records are not all in this company. Reload the page and try again.']);
        }

        try {
            return DB::transaction(function () use ($company, $type, $config, $keep, $others, $mergeIds, $user): array {
                $moved = 0;
                foreach ($config['derived'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->whereIn($this->column($type), $mergeIds)->delete();
                    }
                }
                foreach ($this->references($type) as [$table, $column]) {
                    $moved += DB::table($table)->whereIn($column, $mergeIds)->update([$column => $keep->getKey()]);
                }
                // Imports remember which outside record each one came from, so a later import updates the kept one.
                ExternalId::query()->where('company_id', $company->id)->where('record_type', $keep->getMorphClass())
                    ->whereIn('record_id', $mergeIds)->update(['record_id' => $keep->getKey()]);

                $filled = [];
                foreach ($config['fill'] as $field) {
                    if (blank($keep->{$field})) {
                        $value = $others->first(fn (Model $other) => filled($other->{$field}))?->{$field};
                        if (filled($value)) {
                            $keep->{$field} = $value;
                            $filled[] = $field;
                        }
                    }
                }
                if (! $keep->is_active && $others->contains(fn (Model $other) => $other->is_active)) {
                    $keep->is_active = true;
                }
                $keep->save();

                $gone = $others->map(fn (Model $other) => $other->only(['id', 'code', 'name']))->all();
                foreach ($others as $other) {
                    method_exists($other, 'forceDelete') ? $other->forceDelete() : $other->delete();
                }

                app(AuditLogService::class)->record($company, "cleanup.{$type}.merged", $keep, changes: ['merged' => $gone, 'filled' => $filled, 'moved_links' => $moved], actor: $user);

                return ['moved' => $moved, 'merged' => count($gone)];
            });
        } catch (QueryException $e) {
            report($e);
            throw ValidationException::withMessages([
                'merge' => 'These records could not be merged because both are on the same document where only one is allowed (for example both quoted on the same request for quotation). Remove one of those first, then merge.',
            ]);
        }
    }

    /**
     * Every [table, column] whose foreign key points at this type's table.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function references(string $type): array
    {
        $target = self::TYPES[$type]['table'];

        return Cache::remember("cleanup:references:{$target}:".DB::connection()->getDatabaseName(), now()->addHour(), function () use ($target): array {
            $driver = DB::connection()->getDriverName();
            // One query where the database allows it; otherwise ask table by table.
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                return collect(DB::select('select TABLE_NAME as t, COLUMN_NAME as c from information_schema.KEY_COLUMN_USAGE where TABLE_SCHEMA = database() and REFERENCED_TABLE_NAME = ?', [$target]))
                    ->map(fn ($row) => [$row->t, $row->c])->unique()->values()->all();
            }
            if ($driver === 'sqlite') {
                return collect(DB::select("select m.name as t, p.\"from\" as c from sqlite_master m join pragma_foreign_key_list(m.name) p where m.type = 'table' and p.\"table\" = ?", [$target]))
                    ->map(fn ($row) => [$row->t, $row->c])->unique()->values()->all();
            }

            $references = [];
            foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
                $name = $table['name'];
                foreach (Schema::getForeignKeys($name) as $key) {
                    $foreign = Str::afterLast((string) $key['foreign_table'], '.');
                    if ($foreign === $target && count($key['columns']) === 1) {
                        $references[] = [$name, $key['columns'][0]];
                    }
                }
            }

            return $references;
        });
    }

    /**
     * How many documents point at each record.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function usage(string $type, array $ids): array
    {
        $counts = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->references($type) as [$table, $column]) {
                DB::table($table)->whereIn($column, $chunk)->groupBy($column)->selectRaw("{$column} as ref, count(*) as total")
                    ->get()->each(function ($row) use (&$counts): void {
                        $counts[(int) $row->ref] = ($counts[(int) $row->ref] ?? 0) + (int) $row->total;
                    });
            }
        }

        return $counts;
    }

    private function column(string $type): string
    {
        return $type.'_id';
    }

    public function nameKey(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = array_values(array_diff($words, self::NOISE));

        return implode(' ', $kept === [] ? $words : $kept);
    }

    private function records(Company $company, string $type): Collection
    {
        $config = self::TYPES[$type];

        return DB::table($config['table'])->where('company_id', $company->id)
            ->when(Schema::hasColumn($config['table'], 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'email', 'phone', 'tax_no', 'is_active', 'created_at']);
    }

    private function present(object $record): array
    {
        return [
            'id' => (int) $record->id,
            'code' => $record->code,
            'name' => $record->name,
            'email' => $record->email,
            'phone' => $record->phone,
            'tax_no' => $record->tax_no,
            'is_active' => (bool) $record->is_active,
            'created_at' => $record->created_at ? substr((string) $record->created_at, 0, 10) : null,
        ];
    }
}
