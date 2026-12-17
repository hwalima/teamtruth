<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Modules\Accounting\Models\Creditor;
use App\Modules\Accounting\Models\CreditorEntry;
use App\Modules\Accounting\Services\CreditorImportService;
use App\Modules\Accounting\Services\CreditorLedgerService;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ListExporter;
use App\Modules\Purchase\Models\PurchaseVendor;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Creditors: one list of everyone the company owes (service providers, tax, project
 * consultants, loans, plus unpaid supplier bills from Purchases), with payments,
 * instalment plans, arrears and statements.
 */
class CreditorController extends Controller
{
    private const SESSION_KEY = 'accounting_creditor_import';

    private const STATUSES = ['owing', 'overdue', 'settled', 'all'];

    public function __construct(private CreditorLedgerService $ledger) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $filters = $this->filters($request);
        $rows = $this->rows($company, $filters);
        $everything = $this->rows($company, ['status' => 'all', 'search' => '', 'category' => '', 'bills' => $filters['bills']]);

        return Inertia::render('Erp/Accounting/Creditors/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'filters' => $filters,
            'groups' => $this->ledger->grouped($rows),
            'totals' => $this->ledger->totals($rows),
            'overall' => $this->ledger->totals($everything->where('balance', '>', 0)),
            'overdue' => $everything->where('status', 'overdue')->count(),
            'dueSoon' => $everything->filter(fn ($row) => $row['balance'] > 0 && $row['next_due'] && $row['next_due'] >= now()->toDateString()
                && $row['next_due'] <= now()->addDays(30)->toDateString())->sortBy('next_due')->values()->take(8),
            'categories' => array_values(array_unique([...Creditor::CATEGORIES, ...Creditor::query()->where('company_id', $company->id)->distinct()->orderBy('category')->pluck('category')->all()])),
            'currencies' => $this->currencies($company),
            'canManage' => $this->canManage(),
            'hasBills' => $this->ledger->supplierBills($company) !== [],
        ]);
    }

    public function export(Request $request, string $format, ListExporter $exporter)
    {
        $company = $this->company();
        $filters = $this->filters($request);
        $rows = $this->rows($company, $filters);
        $money = fn ($amount) => number_format((float) $amount, 2, '.', '');
        $data = [];
        foreach ($this->ledger->grouped($rows) as $group) {
            $data[] = [$group['name'], '', '', '', '', '', '', '', ''];
            foreach ($group['rows'] as $row) {
                $data[] = [
                    $row['name'], $row['service'] ?? '', $row['service_dates'] ?? '',
                    ($row['currency'] !== $company->default_currency ? $row['currency'].' ' : '').$money($row['owed']),
                    $money($row['paid']), $money($row['balance']), ListExporter::date($row['next_due']),
                    $this->statusText($row), (string) ($row['notes'] ?? ''),
                ];
            }
            $total = $group['totals'][$company->default_currency] ?? null;
            if ($total) {
                $data[] = ['Total', '', '', $money($total['owed']), $money($total['paid']), $money($total['balance']), '', '', ''];
            }
        }
        $all = $this->ledger->totals($rows)[$company->default_currency] ?? ['owed' => 0, 'paid' => 0, 'balance' => 0, 'arrears' => 0];
        $data[] = ['Grand total', '', '', $money($all['owed']), $money($all['paid']), $money($all['balance']), '', '', ''];

        return $exporter->download(
            $company,
            $format,
            'Creditors list',
            ['Creditor', 'Nature of service', 'Date(s) service provided', 'Total owed', 'Total paid', 'Balance owing', 'Next due date', 'Status', 'Notes'],
            $data,
            subtitle: 'As at '.ListExporter::date(now()).($filters['search'] ? ' · Search "'.$filters['search'].'"' : '').($filters['category'] ? ' · '.$filters['category'] : ''),
            numericColumns: [3, 4, 5],
            stats: [
                'Total owed' => $company->default_currency.' '.number_format($all['owed'], 2),
                'Total paid' => $company->default_currency.' '.number_format($all['paid'], 2),
                'Balance owing' => $company->default_currency.' '.number_format($all['balance'], 2),
                'In arrears' => $company->default_currency.' '.number_format($all['arrears'], 2),
            ],
            landscape: true,
            emptyMessage: 'No creditors match these filters.',
        );
    }

    public function store(Request $request, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        $company = $this->company();
        $data = $request->validate($this->creditorRules($company) + [
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:999999999'],
            'entry_date' => ['nullable', 'date'],
        ]);
        $creditor = Creditor::query()->create($this->creditorFields($data) + [
            'company_id' => $company->id,
            'name' => trim($data['name']),
            'created_by' => $request->user()->id,
        ]);
        if (! empty($data['amount'])) {
            $this->ledger->record($creditor, $request->user(), [
                'kind' => CreditorEntry::OWED, 'entry_date' => $data['entry_date'] ?? now()->toDateString(), 'amount' => $data['amount'], 'notes' => 'Amount owed',
            ]);
        }
        $audit->record($company, 'accounting.creditor.created', $creditor, changes: ['after' => $creditor->only(['name', 'category'])], actor: $request->user());

        return redirect()->route('erp.accounting.creditors.show', $creditor)->with('success', $creditor->name.' added.');
    }

    public function show(Creditor $creditor): Response
    {
        $company = $this->company();
        $this->own($creditor);
        $creditor = $this->ledger->query($company)->whereKey($creditor->id)->firstOrFail();
        $row = $this->ledger->row($creditor);

        return Inertia::render('Erp/Accounting/Creditors/Show', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'creditor' => $row + [
                'due_date' => $creditor->due_date?->toDateString(),
                'terms' => $creditor->terms,
                'vendor_id' => $creditor->vendor_id,
            ],
            'schedule' => $this->ledger->schedule($creditor->instalments, $row['paid'], CarbonImmutable::today()),
            'statement' => $this->ledger->statement($creditor),
            'categories' => array_values(array_unique([...Creditor::CATEGORIES, ...Creditor::query()->where('company_id', $company->id)->distinct()->pluck('category')->all()])),
            'currencies' => $this->currencies($company),
            'vendors' => PurchaseVendor::query()->where('company_id', $company->id)->orderBy('name')->get(['id', 'code', 'name']),
            'canManage' => $this->canManage(),
        ]);
    }

    public function update(Request $request, Creditor $creditor, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        $company = $this->company();
        $this->own($creditor);
        $data = $request->validate($this->creditorRules($company, $creditor));
        $before = $creditor->only(['name', 'category', 'service', 'project', 'service_dates', 'vendor_id', 'currency_code', 'due_date', 'notes', 'terms']);
        $creditor->update($this->creditorFields($data) + ['name' => trim($data['name'])]);
        $audit->record($company, 'accounting.creditor.updated', $creditor, changes: ['before' => $before, 'after' => $creditor->only(array_keys($before))], actor: $request->user());

        return back()->with('success', 'Details saved.');
    }

    public function destroy(Request $request, Creditor $creditor, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        $this->own($creditor);
        $row = $this->ledger->row($creditor);
        $audit->record($this->company(), 'accounting.creditor.deleted', $creditor, changes: ['before' => ['name' => $creditor->name, 'owed' => $row['owed'], 'paid' => $row['paid']]], actor: $request->user());
        $creditor->delete();

        return redirect()->route('erp.accounting.creditors.index')->with('success', $creditor->name.' removed.');
    }

    public function statementExport(Creditor $creditor, string $format, ListExporter $exporter)
    {
        $company = $this->company();
        $this->own($creditor);
        $creditor = $this->ledger->query($company)->whereKey($creditor->id)->firstOrFail();
        $row = $this->ledger->row($creditor);
        $money = fn ($amount) => number_format((float) $amount, 2, '.', '');
        $cur = $creditor->currency_code;

        $lines = collect($this->ledger->statement($creditor))->map(fn ($line) => [
            ListExporter::date($line['date']), $line['description'], (string) ($line['reference'] ?? ''),
            $line['owed'] ? $money($line['owed']) : '', $line['paid'] ? $money($line['paid']) : '', $money($line['balance']),
        ]);
        $schedule = collect($this->ledger->schedule($creditor->instalments, $row['paid'], CarbonImmutable::today()));
        if ($schedule->isNotEmpty()) {
            $lines->push(['', '', '', '', '', '']);
            $lines->push(['Instalment plan', '', '', 'Instalment', 'Paid towards it', 'Balance after']);
            $schedule->each(fn ($i) => $lines->push([
                ListExporter::date($i['due_date']), 'Instalment '.$i['number'], self::INSTALMENT_STATUS[$i['status']] ?? $i['status'],
                $money($i['amount']), $money($i['paid']), $money($i['balance_after']),
            ]));
        }

        return $exporter->download(
            $company,
            $format,
            'Statement of account · '.$creditor->name,
            ['Date', 'Description', 'Reference', 'Owed', 'Paid', 'Balance'],
            $lines->all(),
            subtitle: collect([$creditor->service, $creditor->project, 'Statement date '.ListExporter::date(now()), $creditor->terms])->filter()->implode(' · '),
            numericColumns: [3, 4, 5],
            stats: array_filter([
                ($schedule->isNotEmpty() ? 'Agreed amount' : 'Total owed') => $cur.' '.number_format($row['owed'], 2),
                'Total paid' => $cur.' '.number_format($row['paid'], 2),
                'Balance outstanding' => $cur.' '.number_format($row['balance'], 2),
                'Arrears' => $schedule->isNotEmpty() ? $cur.' '.number_format($row['arrears'], 2) : null,
            ]),
            emptyMessage: 'Nothing recorded for this creditor yet.',
        );
    }

    public function storeEntry(Request $request, Creditor $creditor, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        $this->own($creditor);
        $entry = $this->ledger->record($creditor, $request->user(), $request->validate($this->entryRules()));
        $audit->record($this->company(), 'accounting.creditor.entry_recorded', $entry, changes: ['after' => $entry->only(['kind', 'entry_date', 'amount', 'reference'])], actor: $request->user());

        return back()->with('success', ($entry->kind === CreditorEntry::PAID ? 'Payment' : 'Amount owed').' of '.number_format((float) $entry->amount, 2).' recorded.');
    }

    public function updateEntry(Request $request, CreditorEntry $entry, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        abort_unless((int) $entry->company_id === (int) $this->company()->id, 404);
        $data = $request->validate($this->entryRules());
        $before = $entry->only(['kind', 'entry_date', 'amount', 'reference', 'notes']);
        $entry->update(['amount' => round((float) $data['amount'], 2)] + $data);
        $audit->record($this->company(), 'accounting.creditor.entry_updated', $entry, changes: ['before' => $before, 'after' => $entry->only(array_keys($before))], actor: $request->user());

        return back()->with('success', 'Line updated.'.$this->importNote($entry));
    }

    public function destroyEntry(Request $request, CreditorEntry $entry, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        abort_unless((int) $entry->company_id === (int) $this->company()->id, 404);
        $audit->record($this->company(), 'accounting.creditor.entry_deleted', $entry, changes: ['before' => $entry->only(['kind', 'entry_date', 'amount', 'reference', 'source'])], actor: $request->user());
        $entry->delete();

        return back()->with('success', 'Line removed.'.$this->importNote($entry));
    }

    /** Sets up (or clears) equal monthly instalments for what was agreed. */
    public function savePlan(Request $request, Creditor $creditor, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        $this->own($creditor);
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:0', 'max:120'],
            'first_due' => ['required_unless:count,0', 'nullable', 'date'],
            'total' => ['required_unless:count,0', 'nullable', 'numeric', 'min:0.01', 'max:999999999'],
        ]);
        $plan = (int) $data['count'] === 0 ? [] : $this->ledger->plan((float) $data['total'], (int) $data['count'], $data['first_due']);
        $this->ledger->savePlan($creditor, $plan);
        $audit->record($this->company(), 'accounting.creditor.plan_saved', $creditor, metadata: ['instalments' => count($plan), 'total' => $data['total'] ?? null, 'first_due' => $data['first_due'] ?? null], actor: $request->user());

        return back()->with('success', $plan === [] ? 'Instalment plan removed.' : count($plan).' monthly instalments set up.');
    }

    /* ------------------------------------------------------------------ import */

    public function import(Request $request, CreditorImportService $importer): Response
    {
        $this->authorizeManage();
        $company = $this->company();
        $pending = $request->session()->get(self::SESSION_KEY);
        $preview = null;
        if ($pending && Storage::disk('local')->exists($pending['path'])) {
            $read = $importer->read(Storage::disk('local')->path($pending['path']));
            $existing = Creditor::query()->where('company_id', $company->id)->pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
            $preview = [
                'file' => $pending['name'],
                'warnings' => $read['warnings'],
                'creditors' => collect($read['creditors'])->map(fn ($c) => [
                    'name' => $c['name'], 'category' => $c['category'], 'service' => $c['service'], 'project' => $c['project'],
                    'currency' => $c['currency'] ?? $company->default_currency, 'owed' => $c['owed'], 'paid' => $c['paid'] ?? 0.0,
                    'balance' => round($c['owed'] - ($c['paid'] ?? 0), 2), 'due' => $c['due'], 'notes' => $c['notes'],
                    'payments' => count($c['payments']), 'instalments' => count($c['plan'] ?? []),
                    'exists' => $existing->has(mb_strtolower($c['name'])),
                ])->all(),
            ];
        } elseif ($pending) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return Inertia::render('Erp/Accounting/Creditors/Import', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'preview' => $preview,
            'today' => now()->toDateString(),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate(['file' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls,csv']]);
        $this->forgetPending($request);
        $file = $data['file'];
        $path = $file->storeAs('creditor-imports', Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'xlsx'), 'local');
        $request->session()->put(self::SESSION_KEY, ['path' => $path, 'name' => $file->getClientOriginalName()]);

        return redirect()->route('erp.accounting.creditors.import');
    }

    public function confirm(Request $request, CreditorImportService $importer): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate(['as_at' => ['required', 'date']]);
        $pending = $request->session()->get(self::SESSION_KEY);
        abort_unless($pending && Storage::disk('local')->exists($pending['path']), 404);
        $read = $importer->read(Storage::disk('local')->path($pending['path']));
        $result = $importer->apply($this->company(), $request->user(), $read, $data['as_at'], $pending['name']);
        $this->forgetPending($request);

        return redirect()->route('erp.accounting.creditors.index')->with('success',
            'Imported '.count($read['creditors']).' creditors: '.$result['created'].' new, '.$result['updated'].' updated.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->authorizeManage();
        $this->forgetPending($request);

        return redirect()->route('erp.accounting.creditors.import');
    }

    /* ------------------------------------------------------------------ helpers */

    public const INSTALMENT_STATUS = [
        'paid' => 'Paid',
        'part_paid' => 'Part-paid',
        'part_paid_overdue' => 'Part-paid, overdue',
        'overdue' => 'Overdue',
        'due_soon' => 'Due soon',
        'upcoming' => 'Upcoming',
    ];

    /** @return Collection<int, array<string, mixed>> */
    private function rows(Company $company, array $filters): Collection
    {
        $rows = $this->ledger->query($company, $filters)->get()->map(fn (Creditor $creditor) => $this->ledger->row($creditor));
        if ($filters['bills'] && ($filters['category'] === '' || $filters['category'] === CreditorLedgerService::SUPPLIER_BILLS)) {
            $term = mb_strtolower(trim($filters['search']));
            $rows = $rows->concat(collect($this->ledger->supplierBills($company))
                ->filter(fn ($row) => $term === '' || str_contains(mb_strtolower($row['name']), $term)));
        }

        return $rows->filter(fn ($row) => match ($filters['status']) {
            'owing' => $row['balance'] > 0,
            'overdue' => $row['status'] === 'overdue',
            'settled' => $row['balance'] <= 0,
            default => true,
        })->values();
    }

    private function filters(Request $request): array
    {
        $status = (string) $request->query('status', 'owing');

        return [
            'search' => trim((string) $request->query('search', '')),
            'category' => trim((string) $request->query('category', '')),
            'status' => in_array($status, self::STATUSES, true) ? $status : 'owing',
            'bills' => $request->query('bills', '1') !== '0',
        ];
    }

    private function statusText(array $row): string
    {
        return match ($row['status']) {
            'settled' => 'Paid in full',
            'overdue' => $row['arrears'] > 0 ? 'Overdue ('.number_format($row['arrears'], 2).' in arrears)' : 'Overdue',
            'on_track' => $row['instalments_left'].' of '.$row['instalments'].' instalments left',
            'due' => 'Due',
            default => 'Owing',
        };
    }

    private function creditorRules(Company $company, ?Creditor $creditor = null): array
    {
        return [
            'name' => ['required', 'string', 'max:160', Rule::unique('accounting_creditors', 'name')->where('company_id', $company->id)->ignore($creditor?->id)],
            'category' => ['required', 'string', 'max:80'],
            'service' => ['nullable', 'string', 'max:200'],
            'project' => ['nullable', 'string', 'max:120'],
            'service_dates' => ['nullable', 'string', 'max:120'],
            'currency_code' => ['required', 'string', 'size:3'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'vendor_id' => ['nullable', 'integer', Rule::exists('purchase_vendors', 'id')->where('company_id', $company->id)],
        ];
    }

    private function creditorFields(array $data): array
    {
        return [
            'category' => trim($data['category']),
            'service' => $data['service'] ?? null,
            'project' => $data['project'] ?? null,
            'service_dates' => $data['service_dates'] ?? null,
            'currency_code' => strtoupper($data['currency_code']),
            'due_date' => $data['due_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'terms' => $data['terms'] ?? null,
            'vendor_id' => $data['vendor_id'] ?? null,
        ];
    }

    private function entryRules(): array
    {
        return [
            'kind' => ['required', Rule::in([CreditorEntry::OWED, CreditorEntry::PAID])],
            'entry_date' => ['required', 'date', 'before_or_equal:'.now()->addDays(31)->toDateString()],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function importNote(CreditorEntry $entry): string
    {
        return $entry->source === CreditorEntry::SOURCE_IMPORT
            ? ' It came from a spreadsheet: importing that spreadsheet again brings back what it says, so correct the spreadsheet too.' : '';
    }

    /** @return list<string> */
    private function currencies(Company $company): array
    {
        return array_values(array_unique([
            $company->default_currency,
            ...Creditor::query()->where('company_id', $company->id)->distinct()->pluck('currency_code')->all(),
            ...Currency::query()->orderBy('code')->pluck('code')->all(),
        ]));
    }

    private function own(Creditor $creditor): void
    {
        abort_unless((int) $creditor->company_id === (int) $this->company()->id, 404);
    }

    private function forgetPending(Request $request): void
    {
        $pending = $request->session()->pull(self::SESSION_KEY);
        if ($pending) {
            Storage::disk('local')->delete($pending['path']);
        }
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->requireActiveCompany();
    }

    private function canManage(): bool
    {
        return $this->allowsErpPermission('erp.accounting.manage');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }
}
