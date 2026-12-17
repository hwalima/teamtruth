<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Creditor;
use App\Modules\Accounting\Models\CreditorEntry;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads a creditors list from a spreadsheet. It understands a list laid out like the usual
 * creditors list (group headings on their own rows, "Total" rows ignored) as well as a plain
 * table with a Group column. Optional sheets: Payments (one row per payment) and Instalments
 * (one row per instalment); alternatively Instalments + First instalment due columns on the list.
 */
class CreditorImportService
{
    private const COLUMNS = [
        'name' => ['creditor name', 'creditor', 'name', 'consultant', 'supplier'],
        'category' => ['group', 'category', 'type'],
        'service' => ['nature of service', 'service', 'nature', 'description'],
        'project' => ['project'],
        'service_dates' => ['date(s) service provided', 'dates service provided', 'service dates', 'date of service', 'dates'],
        'currency' => ['currency', 'ccy'],
        'owed' => ['total owed', 'agreed amount', 'amount owed', 'owed'],
        'paid' => ['total paid', 'paid', 'amount paid'],
        'balance' => ['balance owing', 'balance outstanding', 'balance'],
        'due' => ['next due date', 'next due', 'due date'],
        'instalments' => ['instalments', 'installments', 'number of instalments'],
        'first_due' => ['first instalment due', 'first installment due', 'first due date', 'first due'],
        'notes' => ['notes', 'status', 'comment', 'comments'],
        'terms' => ['terms', 'agreement terms'],
        // Payments and instalments sheets.
        'date' => ['date', 'payment date', 'date paid'],
        'amount' => ['amount', 'instalment', 'installment', 'amount paid'],
        'reference' => ['reference', 'ref'],
        'number' => ['no.', 'no', 'number', '#'],
        'note' => ['note'],
    ];

    public function __construct(private CreditorLedgerService $ledger, private AuditLogService $audit) {}

    /**
     * @return array{creditors: list<array<string, mixed>>, warnings: list<string>}
     */
    public function read(string $path): array
    {
        $book = $this->load($path);
        $list = null;
        $payments = [];
        $instalments = [];
        $warnings = [];

        foreach ($book->getWorksheetIterator() as $sheet) {
            [$headerRow, $columns] = $this->header($sheet);
            if ($headerRow === null) {
                continue;
            }
            if (isset($columns['owed']) && $list === null) {
                $list = $this->readList($sheet, $headerRow, $columns, $warnings);
            } elseif (isset($columns['name'], $columns['amount'], $columns['date']) && ! isset($columns['owed'])) {
                $isPlan = isset($columns['number']) || stripos($sheet->getTitle(), 'instal') !== false;
                foreach ($this->rows($sheet, $headerRow, $columns) as $line => $row) {
                    $name = $this->text($row['name'] ?? null);
                    $amount = $this->money($row['amount'] ?? null);
                    $date = $this->date($row['date'] ?? null);
                    if ($name === null || $amount === null) {
                        continue;
                    }
                    if ($date === null) {
                        $warnings[] = $sheet->getTitle().' row '.$line.': no date for '.$name.', left out.';

                        continue;
                    }
                    $key = mb_strtolower($name);
                    if ($isPlan) {
                        $instalments[$key][] = ['number' => (int) ($this->money($row['number'] ?? null) ?? count($instalments[$key] ?? []) + 1), 'due_date' => $date, 'amount' => $amount];
                    } else {
                        $payments[$key][] = ['entry_date' => $date, 'amount' => $amount, 'reference' => $this->text($row['reference'] ?? null), 'notes' => $this->text($row['note'] ?? null)];
                    }
                }
            }
        }

        if ($list === null || $list === []) {
            throw ValidationException::withMessages(['file' => 'No creditors found. The list needs a header row with a creditor name column and a Total owed column.']);
        }

        foreach ($list as &$creditor) {
            $key = mb_strtolower($creditor['name']);
            $creditor['payments'] = $payments[$key] ?? [];
            unset($payments[$key]);
            if (isset($instalments[$key])) {
                $creditor['plan'] = collect($instalments[$key])->sortBy('number')->values()->all();
                unset($instalments[$key]);
            } elseif ($creditor['instalment_count'] && $creditor['first_due'] && $creditor['owed'] > 0) {
                $creditor['plan'] = $this->ledger->plan($creditor['owed'], $creditor['instalment_count'], $creditor['first_due']);
            }
            if ($creditor['payments'] !== []) {
                $listed = round(array_sum(array_column($creditor['payments'], 'amount')), 2);
                if ($creditor['paid'] !== null && abs($listed - $creditor['paid']) >= 0.01) {
                    $warnings[] = $creditor['name'].': the payments listed add up to '.number_format($listed, 2).', not the '.number_format($creditor['paid'], 2).' in Total paid. The payments listed are used.';
                }
                $creditor['paid'] = $listed;
            }
        }
        unset($creditor);
        foreach (array_keys($payments + $instalments) as $missing) {
            $warnings[] = 'Payments or instalments for "'.$missing.'" do not match anyone on the creditors list, left out.';
        }

        return ['creditors' => $list, 'warnings' => $warnings];
    }

    /**
     * Saves what was read. Creditors are matched by name; anything that came from an earlier
     * import is replaced, while amounts typed in by hand stay.
     *
     * @return array{created: int, updated: int}
     */
    public function apply(Company $company, User $user, array $read, string $asAt, string $fileName): array
    {
        return DB::transaction(function () use ($company, $user, $read, $asAt, $fileName) {
            $created = 0;
            $updated = 0;
            foreach ($read['creditors'] as $row) {
                $creditor = Creditor::query()->where('company_id', $company->id)->whereRaw('lower(name) = ?', [mb_strtolower($row['name'])])->first();
                $fields = array_filter([
                    'category' => $row['category'],
                    'service' => $row['service'],
                    'project' => $row['project'],
                    'service_dates' => $row['service_dates'],
                    'currency_code' => $row['currency'] ?? null,
                    'due_date' => $row['due'],
                    'notes' => $row['notes'],
                    'terms' => $row['terms'],
                ], fn ($value) => $value !== null);
                if ($creditor) {
                    $creditor->update($fields);
                    $updated++;
                } else {
                    $creditor = Creditor::query()->create($fields + [
                        'company_id' => $company->id,
                        'name' => $row['name'],
                        'currency_code' => $company->default_currency,
                        'created_by' => $user->id,
                    ]);
                    $created++;
                }

                $creditor->entries()->where('source', CreditorEntry::SOURCE_IMPORT)->delete();
                if ($row['owed'] > 0) {
                    $this->ledger->record($creditor, $user, [
                        'kind' => CreditorEntry::OWED, 'entry_date' => $asAt, 'amount' => $row['owed'],
                        'reference' => 'Import', 'notes' => isset($row['plan']) ? 'Agreed amount' : 'Amount owed',
                    ], CreditorEntry::SOURCE_IMPORT);
                }
                if ($row['payments'] !== []) {
                    foreach ($row['payments'] as $payment) {
                        $this->ledger->record($creditor, $user, ['kind' => CreditorEntry::PAID] + $payment, CreditorEntry::SOURCE_IMPORT);
                    }
                } elseif (($row['paid'] ?? 0) > 0) {
                    $this->ledger->record($creditor, $user, [
                        'kind' => CreditorEntry::PAID, 'entry_date' => $asAt, 'amount' => $row['paid'],
                        'reference' => 'Import', 'notes' => 'Paid before the import',
                    ], CreditorEntry::SOURCE_IMPORT);
                }
                if (isset($row['plan'])) {
                    $this->ledger->savePlan($creditor, $row['plan']);
                }
            }
            $this->audit->record($company, 'accounting.creditors.imported', $company, metadata: [
                'file' => $fileName, 'as_at' => $asAt, 'created' => $created, 'updated' => $updated, 'creditors' => count($read['creditors']),
            ], actor: $user);

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /** @param  list<string>  $warnings */
    private function readList(Worksheet $sheet, int $headerRow, array $columns, array &$warnings): array
    {
        $list = [];
        $heading = null;
        $seen = [];
        foreach ($this->rows($sheet, $headerRow, $columns) as $line => $row) {
            $name = $this->text($row['name'] ?? null);
            if ($name === null || preg_match('/^(grand\s+)?totals?\b/i', $name)) {
                continue;
            }
            $owed = $this->money($row['owed'] ?? null);
            $paid = $this->money($row['paid'] ?? null);
            $hasDetail = collect($row)->except('name')->filter(fn ($v) => $this->text($v) !== null)->isNotEmpty();
            if (! $hasDetail) {
                $heading = $this->category($name);

                continue;
            }
            if ($owed === null) {
                $warnings[] = 'Row '.$line.': no Total owed for '.$name.', left out.';

                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                $warnings[] = 'Row '.$line.': '.$name.' is listed twice; only the first is used.';

                continue;
            }
            $seen[$key] = true;
            $balance = $this->money($row['balance'] ?? null);
            if ($balance !== null && abs(round($owed - ($paid ?? 0), 2) - $balance) >= 0.01) {
                $warnings[] = $name.': owed less paid is '.number_format($owed - ($paid ?? 0), 2).' but the sheet says '.number_format($balance, 2).' is owing.';
            }
            $currency = strtoupper((string) $this->text($row['currency'] ?? null));
            $list[] = [
                'name' => mb_substr($name, 0, 160),
                'category' => $this->category($this->text($row['category'] ?? null) ?? $heading ?? 'Other'),
                'service' => $this->clip($row['service'] ?? null, 200),
                'project' => $this->clip($row['project'] ?? null, 120),
                'service_dates' => $this->clip($row['service_dates'] ?? null, 120),
                'currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null,
                'owed' => $owed,
                'paid' => $paid,
                'due' => $this->date($row['due'] ?? null),
                'instalment_count' => ($count = (int) ($this->money($row['instalments'] ?? null) ?? 0)) > 0 && $count <= 120 ? $count : null,
                'first_due' => $this->date($row['first_due'] ?? null),
                'notes' => $this->clip($row['notes'] ?? null, 500),
                'terms' => $this->clip($row['terms'] ?? null, 2000),
            ];
        }

        return $list;
    }

    /** Uses the suggested spelling of a group name when it matches one. */
    private function category(string $name): string
    {
        $plain = fn (string $s) => preg_replace('/[^a-z]/', '', mb_strtolower($s));
        foreach (Creditor::CATEGORIES as $category) {
            if ($plain($category) === $plain($name) || $plain($category) === $plain($name).'s') {
                return $category;
            }
        }

        return mb_substr(trim($name), 0, 80);
    }

    /** @return array{0: ?int, 1: array<string, string>} */
    private function header(Worksheet $sheet): array
    {
        $maxRow = min(20, $sheet->getHighestDataRow());
        $maxCol = min(40, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));
        for ($r = 1; $r <= $maxRow; $r++) {
            $columns = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $label = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $sheet->getCell([$c, $r])->getCalculatedValue())));
                if ($label === '') {
                    continue;
                }
                foreach (self::COLUMNS as $field => $names) {
                    if (! isset($columns[$field]) && in_array($label, $names, true)) {
                        $columns[$field] = $c;
                        break;
                    }
                }
            }
            if (isset($columns['name']) && (isset($columns['owed']) || isset($columns['amount']))) {
                return [$r, $columns];
            }
        }

        return [null, []];
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function rows(Worksheet $sheet, int $headerRow, array $columns): \Generator
    {
        $last = $sheet->getHighestDataRow();
        for ($r = $headerRow + 1; $r <= $last; $r++) {
            $row = [];
            foreach ($columns as $field => $c) {
                $cell = $sheet->getCell([$c, $r]);
                $value = $cell->getCalculatedValue();
                if (is_numeric($value) && in_array($field, ['due', 'first_due', 'date'], true) && ExcelDate::isDateTime($cell)) {
                    $value = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
                }
                $row[$field] = $value;
            }
            yield $r => $row;
        }
    }

    private function text(mixed $value): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? null : $text;
    }

    private function clip(mixed $value, int $length): ?string
    {
        $text = $this->text($value);

        return $text === null ? null : mb_substr($text, 0, $length);
    }

    private function money(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }
        $text = preg_replace('/[^0-9.\-]/', '', (string) $value);

        return $text === '' || ! is_numeric($text) ? null : round((float) $text, 2);
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        try {
            return CarbonImmutable::parse(str_replace(['Sept ', 'sept '], 'Sep ', (string) $value))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function load(string $path)
    {
        try {
            $reader = IOFactory::createReaderForFile($path);

            return $reader->load($path);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'This file could not be read as a spreadsheet.']);
        }
    }
}
