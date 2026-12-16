<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the two wages spreadsheets HR keeps:
 *
 *  - "amounts owed": one row per person (ID, name, employer) and one column per month;
 *  - "payments": one sheet per department, one row per person and one column per
 *    payment date (or a date range such as "13 - 24 Aug").
 *
 * Both are read as they are laid out today but found by their headings, not fixed cells.
 */
class WageImportService
{
    private const MONTH_HEADING = '/^([a-z]{3,9})\.?\s+(\d{4})$/i';

    private const RANGE_HEADING = '/^(\d{1,2})\s*(?:-|–|to)\s*(\d{1,2})\s*([a-z]{3,9})\.?$/i';

    private const DAY_HEADING = '/^(\d{1,2})\s*([a-z]{3,9})\.?(?:\s+(\d{4}))?$/i';

    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ amounts owed */

    /**
     * @return array{sheet: string, months: list<string>, employers: list<array{name: string, people: int, total: float}>, people: list<array{code: ?string, name: string, employer: ?string, months: array<string, float>, total: float}>}
     */
    public function readOwed(string $path): array
    {
        $book = $this->load($path);
        foreach ($this->sheetsSummaryFirst($book) as $sheet) {
            $found = $this->owedLayout($sheet);
            if ($found === null) {
                continue;
            }
            [$headerRow, $columns, $months] = $found;

            $people = [];
            for ($row = $headerRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
                $name = $this->text($sheet, $columns['name'], $row);
                if ($name === '' || preg_match('/^(grand\s+)?total\b/i', $name)) {
                    continue;
                }
                $amounts = [];
                foreach ($months as $column => $label) {
                    $amount = round($this->number($sheet->getCell($column.$row)), 2);
                    if ($amount > 0) {
                        $amounts[$label] = $amount;
                    }
                }
                $people[] = [
                    'code' => isset($columns['code']) ? ($this->text($sheet, $columns['code'], $row) ?: null) : null,
                    'name' => $name,
                    'employer' => isset($columns['employer']) ? ($this->text($sheet, $columns['employer'], $row) ?: null) : null,
                    'months' => $amounts,
                    'total' => round(array_sum($amounts), 2),
                ];
            }

            $employers = collect($people)->groupBy(fn ($person) => $person['employer'] ?? 'No employer given')
                ->map(fn (Collection $group, string $name) => ['name' => $name, 'people' => $group->count(), 'total' => round($group->sum('total'), 2)])
                ->sortByDesc('total')->values()->all();

            return ['sheet' => $sheet->getTitle(), 'months' => array_values($months), 'employers' => $employers, 'people' => $people];
        }

        throw ValidationException::withMessages(['file' => 'No sheet in this file has a row of month headings such as "Jun 2026" with a name column.']);
    }

    /**
     * Brings in what each person was owed, for the employers ticked. Re-importing
     * replaces the amounts owed from the last import for the same people.
     *
     * @param  list<string>  $employers
     * @return array{people: int, entries: int, total: float}
     */
    public function importOwed(Company $company, array $read, array $employers, User $user): array
    {
        $chosen = collect($read['people'])->filter(fn ($person) => in_array($person['employer'] ?? 'No employer given', $employers, true));

        return DB::transaction(function () use ($company, $chosen, $read, $user) {
            $entries = 0;
            foreach ($chosen as $person) {
                $account = $this->findOrCreateAccount($company, $person['code'], $person['name'], $person['employer']);
                $account->entries()->where('source', WageEntry::SOURCE_OWED_IMPORT)->delete();
                foreach ($person['months'] as $label => $amount) {
                    $account->entries()->create([
                        'company_id' => $company->id,
                        'kind' => WageEntry::OWED,
                        'entry_date' => $this->monthEnd($label),
                        'period_label' => $label,
                        'amount' => $amount,
                        'source' => WageEntry::SOURCE_OWED_IMPORT,
                        'created_by' => $user->id,
                    ]);
                    $entries++;
                }
            }

            $summary = ['people' => $chosen->count(), 'entries' => $entries, 'total' => round($chosen->sum('total'), 2)];
            $this->audit->record($company, 'hrm.wages.owed_imported', 'wages', metadata: $summary + ['sheet' => $read['sheet']], actor: $user);

            return $summary;
        });
    }

    /* ------------------------------------------------------------------ payments */

    /**
     * Every payment in the workbook, one line per person per sheet, each matched
     * to a wages account where the name allows.
     *
     * @return array{lines: list<array>, undated: list<string>, skippedSheets: list<string>}
     */
    public function readPayments(Company $company, string $path, int $fallbackYear): array
    {
        $book = $this->load($path);
        $accounts = WageAccount::query()->where('company_id', $company->id)->where('is_active', true)->get(['id', 'name', 'aliases', 'employer', 'department']);
        $index = $this->nameIndex($accounts);

        $lines = [];
        $undated = [];
        $skipped = [];
        foreach ($book->getWorksheetIterator() as $sheetNumber => $sheet) {
            $layout = $this->paymentLayout($sheet, $fallbackYear);
            if ($layout === null) {
                $skipped[] = trim($sheet->getTitle());

                continue;
            }
            [$headerRow, $nameColumn, $columns, $totalColumn] = $layout;
            $department = trim($sheet->getTitle());
            foreach ($columns as $column => $info) {
                if ($info['undated']) {
                    $undated[] = $department.' column '.$column;
                }
            }

            for ($row = $headerRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
                $name = $this->text($sheet, $nameColumn, $row);
                if ($name === '' || preg_match('/^(full\s+)?name$|^(grand\s+)?total\b/i', $name)) {
                    continue;
                }
                $payments = [];
                foreach ($columns as $column => $info) {
                    $amount = round($this->number($sheet->getCell($column.$row)), 2);
                    if ($amount > 0) {
                        $payments[] = ['column' => $column, 'label' => $info['label'], 'date' => $info['date'], 'amount' => $amount, 'undated' => $info['undated']];
                    }
                }
                if ($payments === []) {
                    continue;
                }
                $lines[] = [
                    'key' => 's'.$sheetNumber.'r'.$row,
                    'department' => $department,
                    'row' => $row,
                    'name' => $name,
                    'payments' => $payments,
                    'total' => round(array_sum(array_column($payments, 'amount')), 2),
                    // The sheet's own total for the row, to show where it disagrees with the cells.
                    'sheetTotal' => $totalColumn !== null ? round($this->number($sheet->getCell($totalColumn.$row)), 2) : null,
                ] + $this->match($name, $index, $accounts);
            }
        }

        return ['lines' => $lines, 'undated' => $undated, 'skippedSheets' => $skipped];
    }

    /**
     * Records the payments read from the workbook. The workbook is the running
     * record, so payments from the previous workbook import are replaced; payments
     * recorded in the app stay.
     *
     * @param  array<string, int|string|null>  $choices  line key => wages account id, or empty to skip
     * @return array{people: int, payments: int, total: float, skipped: int}
     */
    public function importPayments(Company $company, array $read, array $choices, User $user): array
    {
        $accounts = WageAccount::query()->where('company_id', $company->id)->get()->keyBy('id');

        return DB::transaction(function () use ($company, $read, $choices, $user, $accounts) {
            WageEntry::query()->where('company_id', $company->id)->where('source', WageEntry::SOURCE_PAID_IMPORT)->delete();

            $people = [];
            $payments = 0;
            $total = 0.0;
            $skipped = 0;
            foreach ($read['lines'] as $line) {
                $accountId = (int) ($choices[$line['key']] ?? 0);
                $account = $accounts->get($accountId);
                if ($account === null) {
                    $skipped++;

                    continue;
                }

                // Remember the spelling used on the payments sheet, so it matches next time.
                if ($this->normalise($line['name']) !== $this->normalise($account->name)) {
                    $aliases = collect($account->aliases ?? [])->push($line['name'])->unique(fn ($alias) => $this->normalise($alias))->values()->all();
                    $account->aliases = $aliases;
                }
                $account->department = $line['department'];
                $account->save();

                foreach ($line['payments'] as $payment) {
                    $account->entries()->create([
                        'company_id' => $company->id,
                        'kind' => WageEntry::PAID,
                        'entry_date' => $payment['date'],
                        'period_label' => $payment['label'],
                        'amount' => $payment['amount'],
                        'department' => $line['department'],
                        'source' => WageEntry::SOURCE_PAID_IMPORT,
                        'created_by' => $user->id,
                    ]);
                    $payments++;
                    $total += $payment['amount'];
                }
                $people[$account->id] = true;
            }

            $summary = ['people' => count($people), 'payments' => $payments, 'total' => round($total, 2), 'skipped' => $skipped];
            $this->audit->record($company, 'hrm.wages.payments_imported', 'wages', metadata: $summary, actor: $user);

            return $summary;
        });
    }

    /* ------------------------------------------------------------------ name matching */

    public function normalise(string $name): string
    {
        $name = strtolower(preg_replace('/[^a-z ]+/i', ' ', $name) ?? '');
        // Single letters are initials ("A Sample", "Sample Person B"); leave them out.
        $parts = array_values(array_filter(explode(' ', $name), fn ($part) => strlen($part) > 1));

        return implode(' ', $parts);
    }

    /** @return array<string, list<int>> normalised name (both word orders) => account ids */
    private function nameIndex(Collection $accounts): array
    {
        $index = [];
        foreach ($accounts as $account) {
            foreach ([$account->name, ...($account->aliases ?? [])] as $name) {
                $plain = $this->normalise($name);
                foreach (array_unique([$plain, $this->swapped($plain)]) as $key) {
                    if ($key !== '') {
                        $index[$key][] = $account->id;
                    }
                }
            }
        }

        return array_map(fn ($ids) => array_values(array_unique($ids)), $index);
    }

    /** @return array{match: 'exact'|'likely'|'none', account_id: ?int, suggestion: ?string} */
    private function match(string $name, array $index, Collection $accounts): array
    {
        $plain = $this->normalise($name);
        $ids = $index[$plain] ?? [];
        if (count($ids) === 1) {
            return ['match' => 'exact', 'account_id' => $ids[0], 'suggestion' => null];
        }

        // Close spellings: allow a few letters' difference, never more than a fifth of the name.
        $best = [];
        $bestDistance = PHP_INT_MAX;
        foreach ($index as $key => $keyIds) {
            $distance = levenshtein($plain, $key);
            if ($distance > 3 || $distance > strlen($plain) * 0.2) {
                continue;
            }
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $keyIds;
            } elseif ($distance === $bestDistance) {
                $best = array_values(array_unique([...$best, ...$keyIds]));
            }
        }
        if (count($best) === 1) {
            $account = $accounts->firstWhere('id', $best[0]);

            return ['match' => 'likely', 'account_id' => $best[0], 'suggestion' => $account?->name];
        }

        return ['match' => 'none', 'account_id' => null, 'suggestion' => null];
    }

    private function swapped(string $plain): string
    {
        $parts = explode(' ', $plain);
        if (count($parts) < 2) {
            return $plain;
        }
        // "Surname First" <-> "First Surname"
        $last = array_pop($parts);

        return trim($last.' '.implode(' ', $parts));
    }

    /* ------------------------------------------------------------------ sheet layout */

    private function load(string $path)
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(false);

            return $reader->load($path);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'This file could not be read as a spreadsheet.']);
        }
    }

    /** @return list<Worksheet> */
    private function sheetsSummaryFirst($book): array
    {
        $sheets = iterator_to_array($book->getWorksheetIterator(), false);
        usort($sheets, fn (Worksheet $a, Worksheet $b) => (int) (stripos($b->getTitle(), 'summary') !== false) <=> (int) (stripos($a->getTitle(), 'summary') !== false));

        return $sheets;
    }

    /** @return array{0: int, 1: array<string, string>, 2: array<string, string>}|null */
    private function owedLayout(Worksheet $sheet): ?array
    {
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        for ($row = 1; $row <= min(15, $sheet->getHighestDataRow()); $row++) {
            $months = [];
            $columns = [];
            for ($index = 1; $index <= $lastColumn; $index++) {
                $column = Coordinate::stringFromColumnIndex($index);
                $heading = $this->text($sheet, $column, $row);
                if (preg_match(self::MONTH_HEADING, $heading, $m) && $this->monthNumber($m[1])) {
                    $months[$column] = ucfirst(strtolower(substr($m[1], 0, 3))).' '.$m[2];
                } elseif (preg_match('/\b(id|code|number|no)\b/i', $heading) && ! isset($columns['code'])) {
                    $columns['code'] = $column;
                } elseif (preg_match('/\b(company|employer|site)\b/i', $heading) && ! isset($columns['employer'])) {
                    $columns['employer'] = $column;
                } elseif (preg_match('/\b(employee|name)\b/i', $heading) && ! isset($columns['name'])) {
                    $columns['name'] = $column;
                }
            }
            if (count($months) >= 1 && isset($columns['name'])) {
                return [$row, $columns, $months];
            }
        }

        return null;
    }

    /** @return array{0: int, 1: string, 2: array<string, array{label: string, date: string, undated: bool}>, 3: ?string}|null */
    private function paymentLayout(Worksheet $sheet, int $fallbackYear): ?array
    {
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $bestRow = null;
        $bestHeadings = [];
        for ($row = 1; $row <= min(12, $sheet->getHighestDataRow()); $row++) {
            $headings = [];
            for ($index = 2; $index <= $lastColumn; $index++) {
                $column = Coordinate::stringFromColumnIndex($index);
                $heading = $this->dateHeading($sheet->getCell($column.$row));
                if ($heading !== null) {
                    $headings[$column] = $heading;
                }
            }
            if (count($headings) > count($bestHeadings)) {
                $bestRow = $row;
                $bestHeadings = $headings;
            }
        }
        if ($bestRow === null) {
            return null;
        }

        $firstIndex = Coordinate::columnIndexFromString(array_key_first($bestHeadings));

        // The name column: left of the first payment column, holding the most text.
        $nameColumn = null;
        $mostNames = 0;
        for ($index = 1; $index < $firstIndex; $index++) {
            $column = Coordinate::stringFromColumnIndex($index);
            $names = 0;
            for ($row = $bestRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
                $value = $sheet->getCell($column.$row)->getValue();
                $names += is_string($value) && preg_match('/[a-z]{2}/i', $value) ? 1 : 0;
            }
            if ($names > $mostNames) {
                $mostNames = $names;
                $nameColumn = $column;
            }
        }
        if ($nameColumn === null) {
            return null;
        }

        // A year for headings like "13 - 24 Aug": the year of the sheet's real dates.
        $year = collect($bestHeadings)->pluck('year')->filter()->first() ?? $fallbackYear;

        // Payment columns run from just after the names up to the "Total" column.
        $columns = [];
        $previous = null;
        $totalColumn = null;
        $first = $bestHeadings[array_key_first($bestHeadings)];
        for ($index = Coordinate::columnIndexFromString($nameColumn) + 1; $index <= $lastColumn; $index++) {
            $column = Coordinate::stringFromColumnIndex($index);
            if ($this->isTotalColumn($sheet, $column, $bestRow)) {
                $totalColumn = $column;
                break;
            }
            $heading = $bestHeadings[$column] ?? null;
            if ($heading !== null) {
                $columns[$column] = ['label' => $heading['label'], 'date' => $this->headingDate($heading, $year), 'undated' => false];
                $previous = $columns[$column];
            } elseif ($previous !== null) {
                // Amounts under a blank heading are kept, dated with the column before, and reported.
                $columns[$column] = ['label' => 'After '.$previous['label'].' (no heading)', 'date' => $previous['date'], 'undated' => true];
            } else {
                $columns[$column] = ['label' => 'Before '.$first['label'].' (no heading)', 'date' => $this->headingDate($first, $year), 'undated' => true];
            }
        }
        // Columns that never hold an amount are not worth reporting.
        $columns = array_filter($columns, function (string $column) use ($sheet, $bestRow) {
            for ($row = $bestRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
                if ($this->number($sheet->getCell($column.$row)) > 0) {
                    return true;
                }
            }

            return false;
        }, ARRAY_FILTER_USE_KEY);

        return [$bestRow, $nameColumn, $columns, $totalColumn];
    }

    /** A "Total" heading, or a column that is mostly =SUM(...) of the row. */
    private function isTotalColumn(Worksheet $sheet, string $column, int $headerRow): bool
    {
        if (preg_match('/total/i', $this->text($sheet, $column, $headerRow))) {
            return true;
        }
        $filled = 0;
        $sums = 0;
        for ($row = $headerRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $value = $sheet->getCell($column.$row)->getValue();
            if ($value === null || $value === '') {
                continue;
            }
            $filled++;
            $sums += is_string($value) && preg_match('/^=\s*SUM\(/i', $value) ? 1 : 0;
        }

        return $filled > 0 && $sums / $filled > 0.5;
    }

    /** @return array{label: string, date: ?string, year: ?int, month?: int, day?: int}|null */
    private function dateHeading(Cell $cell): ?array
    {
        $value = $this->value($cell);
        if (is_numeric($value) && $value > 36526 && $value < 73051) {
            $date = CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value));

            return ['label' => $date->format('j M Y'), 'date' => $date->toDateString(), 'year' => (int) $date->year];
        }
        if ($value instanceof \DateTimeInterface) {
            $date = CarbonImmutable::instance($value);

            return ['label' => $date->format('j M Y'), 'date' => $date->toDateString(), 'year' => (int) $date->year];
        }
        $text = trim(preg_replace('/\s+/', ' ', (string) $value));
        if (preg_match(self::RANGE_HEADING, $text, $m) && ($month = $this->monthNumber($m[3]))) {
            return ['label' => $text, 'date' => null, 'year' => null, 'month' => $month, 'day' => (int) $m[2]];
        }
        if (preg_match(self::DAY_HEADING, $text, $m) && ($month = $this->monthNumber($m[2]))) {
            return isset($m[3])
                ? ['label' => $text, 'date' => CarbonImmutable::create((int) $m[3], $month, (int) $m[1])->toDateString(), 'year' => (int) $m[3]]
                : ['label' => $text, 'date' => null, 'year' => null, 'month' => $month, 'day' => (int) $m[1]];
        }

        return null;
    }

    private function headingDate(array $heading, int $year): string
    {
        if ($heading['date'] !== null) {
            return $heading['date'];
        }
        $month = CarbonImmutable::create($year, $heading['month'], 1);

        return $month->setDay(max(1, min($heading['day'], $month->daysInMonth)))->toDateString();
    }

    private function monthNumber(string $name): ?int
    {
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

        return $months[strtolower(substr($name, 0, 3))] ?? null;
    }

    private function monthEnd(string $label): string
    {
        preg_match(self::MONTH_HEADING, $label, $m);

        return CarbonImmutable::create((int) $m[2], $this->monthNumber($m[1]), 1)->endOfMonth()->toDateString();
    }

    private function findOrCreateAccount(Company $company, ?string $code, string $name, ?string $employer): WageAccount
    {
        $account = $code !== null
            ? WageAccount::query()->where('company_id', $company->id)->where('code', $code)->first()
            : WageAccount::query()->where('company_id', $company->id)->whereNull('code')->get()
                ->first(fn (WageAccount $existing) => $this->normalise($existing->name) === $this->normalise($name));

        $account ??= new WageAccount(['company_id' => $company->id, 'code' => $code]);
        $account->fill(['name' => $name, 'employer' => $employer, 'is_active' => true])->save();

        return $account;
    }

    /** A cell's value; formulas give the result Excel saved, worked out again only when none was saved. */
    private function value(Cell $cell): mixed
    {
        $value = $cell->getValue();
        if (is_string($value) && str_starts_with($value, '=')) {
            $saved = $cell->getOldCalculatedValue();
            if ($saved !== null) {
                return $saved;
            }
            try {
                return $cell->getCalculatedValue();
            } catch (\Throwable) {
                return null;
            }
        }

        return $value;
    }

    private function number(Cell $cell): float
    {
        $value = $this->value($cell);
        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function text(Worksheet $sheet, string $column, int $row): string
    {
        $value = $this->value($sheet->getCell($column.$row));

        return is_scalar($value) ? trim(preg_replace('/\s+/', ' ', (string) $value)) : '';
    }
}
