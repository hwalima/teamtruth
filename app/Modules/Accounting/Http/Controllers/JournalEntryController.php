<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\ProjectFinanceService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ListExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Journal entries as list, view and new-entry pages. Posting itself stays in AccountingController. */
class JournalEntryController extends Controller
{
    private const STATUSES = ['all', 'posted', 'reversed', 'reversals'];

    public function index(Request $request): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $filters = $this->filters($request);

        $entries = $this->filtered($filters)
            ->with(['journal:id,code,name', 'reversal:id,reversal_of_id,document_number'])
            ->withCount('lines')
            ->latest('entry_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (JournalEntry $entry) => $this->listItem($entry));

        $base = fn () => $this->filtered([...$filters, 'status' => 'all']);

        return Inertia::render('Erp/Accounting/Entries/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'entries' => $entries,
            'filters' => $filters,
            'counts' => [
                'all' => $base()->count(),
                'posted' => $this->status($base(), 'posted')->count(),
                'reversed' => $this->status($base(), 'reversed')->count(),
                'reversals' => $this->status($base(), 'reversals')->count(),
            ],
            'journals' => AccountingJournal::query()->orderBy('code')->get(['id', 'code', 'name']),
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    public function export(Request $request, string $format, ListExporter $exporter)
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $filters = $this->filters($request);

        $entries = $this->filtered($filters)
            ->with(['journal:id,code', 'reversal:id,reversal_of_id,document_number'])
            ->latest('entry_date')
            ->latest('id')
            ->limit(5000)
            ->get();

        $rows = $entries->map(fn (JournalEntry $entry) => [
            $entry->document_number,
            ListExporter::date($entry->entry_date),
            $entry->journal?->code,
            $entry->description,
            $entry->reference,
            $this->sourceLabel($entry),
            $this->statusLabel($entry),
            number_format((float) $entry->debit_total, 2, '.', ''),
        ])->all();

        $journal = $filters['journal_id'] ? AccountingJournal::query()->whereKey($filters['journal_id'])->value('code') : null;

        return $exporter->download(
            $company,
            $format,
            'Journal entries',
            ['Number', 'Date', 'Journal', 'Description', 'Reference', 'Source', 'Status', 'Amount ('.$company->default_currency.')'],
            $rows,
            subtitle: implode(' · ', array_filter([
                ['all' => 'All entries', 'posted' => 'Posted', 'reversed' => 'Reversed', 'reversals' => 'Reversals'][$filters['status']],
                $journal ? 'Journal '.$journal : null,
                $filters['from'] ? 'From '.ListExporter::date($filters['from']) : null,
                $filters['to'] ? 'To '.ListExporter::date($filters['to']) : null,
                $filters['search'] !== '' ? 'Matching "'.$filters['search'].'"' : null,
            ])),
            numericColumns: [7],
            stats: [
                'Entries' => number_format($entries->count()),
                'Total' => $company->default_currency.' '.number_format((float) $entries->sum('debit_total'), 2),
            ],
            landscape: true,
            emptyMessage: 'No journal entries match these filters.',
        );
    }

    public function create(): Response
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = app(CompanyContext::class)->requireActiveCompany();

        return Inertia::render('Erp/Accounting/Entries/Create', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'currencies' => Currency::query()->orderBy('code')->get(['code', 'name']),
            'accounts' => AccountingAccount::query()
                ->where('is_active', true)
                ->where('is_group', false)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'account_type']),
            'journals' => AccountingJournal::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'hasOpenPeriod' => FiscalPeriod::query()->where('status', 'open')->exists(),
            'projects' => app(ProjectFinanceService::class)->options($company),
        ]);
    }

    public function show(JournalEntry $entry): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $entry->load([
            'journal:id,code,name',
            'fiscalPeriod:id,name,status',
            'creator:id,name',
            'lines.account:id,code,name',
            'lines.project:id,title',
            'reversal:id,reversal_of_id,document_number',
            'reversalOf:id,document_number',
        ]);

        return Inertia::render('Erp/Accounting/Entries/Show', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'entry' => [
                ...$entry->only([
                    'id', 'document_number', 'entry_date', 'currency_code', 'exchange_rate', 'description', 'reference',
                    'debit_total', 'credit_total', 'posted_at', 'reversal_of_id',
                ]),
                'source' => $this->sourceLabel($entry),
                'status' => $this->statusKey($entry),
                'journal' => $entry->journal,
                'period' => $entry->fiscalPeriod,
                'creator' => $entry->creator,
                'reversal' => $entry->reversal,
                'reversal_of' => $entry->reversalOf,
                'lines' => $entry->lines,
            ],
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    /** @return array{search: string, status: string, journal_id: ?int, from: ?string, to: ?string} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'journal_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            'search' => trim((string) ($validated['search'] ?? '')),
            'status' => $validated['status'] ?? 'all',
            'journal_id' => isset($validated['journal_id']) ? (int) $validated['journal_id'] : null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];
    }

    private function filtered(array $filters): Builder
    {
        $query = JournalEntry::query()
            ->when($filters['journal_id'], fn (Builder $q, int $id) => $q->where('journal_id', $id))
            ->when($filters['from'], fn (Builder $q, string $from) => $q->whereDate('entry_date', '>=', $from))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->whereDate('entry_date', '<=', $to))
            ->when($filters['search'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
                $q->where(fn (Builder $w) => $w
                    ->where('document_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('reference', 'like', $term));
            });

        return $this->status($query, $filters['status']);
    }

    private function status(Builder $query, string $status): Builder
    {
        return match ($status) {
            'posted' => $query->whereNull('reversal_of_id')->whereDoesntHave('reversal'),
            'reversed' => $query->whereHas('reversal'),
            'reversals' => $query->whereNotNull('reversal_of_id'),
            default => $query,
        };
    }

    private function listItem(JournalEntry $entry): array
    {
        return [
            ...$entry->only(['id', 'document_number', 'entry_date', 'description', 'reference', 'currency_code', 'debit_total', 'lines_count']),
            'journal' => $entry->journal,
            'reversal' => $entry->reversal,
            'source' => $this->sourceLabel($entry),
            'status' => $this->statusKey($entry),
        ];
    }

    private function statusKey(JournalEntry $entry): string
    {
        return match (true) {
            $entry->reversal_of_id !== null => 'reversal',
            $entry->reversal !== null => 'reversed',
            default => 'posted',
        };
    }

    private function statusLabel(JournalEntry $entry): string
    {
        return ['reversal' => 'Reversal', 'reversed' => 'Reversed', 'posted' => 'Posted'][$this->statusKey($entry)];
    }

    /** Where the entry came from: "Manual", or the document that posted it ("Invoice", "Vendor bill"...). */
    private function sourceLabel(JournalEntry $entry): string
    {
        if (! $entry->source_type) {
            return $entry->reversal_of_id ? 'Reversal' : 'Manual';
        }
        $class = Relation::getMorphedModel($entry->source_type) ?? $entry->source_type;

        return Str::headline(class_basename($class));
    }
}
