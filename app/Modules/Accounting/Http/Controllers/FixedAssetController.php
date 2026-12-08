<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\DepreciationRun;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Services\FixedAssetService;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fixed asset register, asset categories, monthly depreciation and disposals. */
class FixedAssetController extends Controller
{
    public function __construct(private FixedAssetService $assets) {}

    public function index(Request $request): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = $this->company();
        $filters = $this->filters($request);
        $rows = $this->registerQuery($filters)->get();

        return Inertia::render('Erp/Accounting/Assets/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'filters' => $filters,
            'assets' => $rows->map(fn (FixedAsset $asset): array => $this->row($asset))->values(),
            'totals' => [
                'cost' => $this->sum($rows, 'cost'),
                'depreciation' => $this->sum($rows, 'accumulated_depreciation'),
                'bookValue' => bcsub($this->sum($rows, 'cost'), $this->sum($rows, 'accumulated_depreciation'), 4),
            ],
            'categories' => AssetCategory::query()->orderBy('name')->get(['id', 'name', 'method', 'useful_life_months', 'annual_rate', 'is_active']),
            'creditAccounts' => $this->accounts(['asset', 'liability', 'equity']),
            'lastRun' => DepreciationRun::query()->orderByDesc('period_end')->value('period_end')?->format('Y-m'),
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = $this->company();
        $rows = $this->registerQuery($this->filters($request))->get();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Code', 'Name', 'Category', 'Serial number', 'Location', 'Acquired', 'Method', 'Cost', 'Residual value', 'Depreciation to date', 'Book value', 'Depreciated to', 'Status']);
            foreach ($rows as $asset) {
                fputcsv($out, [
                    $asset->code, $asset->name, $asset->category?->name, $asset->serial_number, $asset->location,
                    $asset->acquired_on->toDateString(), $this->methodLabel($asset), $asset->cost, $asset->residual_value,
                    $asset->accumulated_depreciation, $asset->bookValue(), $asset->depreciated_to?->format('Y-m'), $asset->status,
                ]);
            }
            fclose($out);
        }, strtolower($company->code).'-fixed-assets.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('accounting_asset_categories', 'id')->where('company_id', $company->id)->where('is_active', 1)],
            'name' => ['required', 'string', 'max:160'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:160'],
            'acquired_on' => ['required', 'date_format:Y-m-d'],
            'cost' => ['required', 'numeric', 'gt:0', 'max:99999999999999', 'decimal:0,4'],
            'residual_value' => ['nullable', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            ...$this->methodRules(),
            'depreciation_starts_on' => ['nullable', 'date_format:Y-m-d'],
            'opening_depreciation' => ['nullable', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'credit_account_id' => ['nullable', 'integer', $this->accountRule($company, ['asset', 'liability', 'equity'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $asset = $this->assets->register($company, $request->user(), $data);

        return redirect()->route('erp.accounting.assets.show', $asset)
            ->with('success', __('Asset :code added to the register.', ['code' => $asset->code]));
    }

    public function show(FixedAsset $asset): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = $this->company();
        $this->own($company, $asset);
        $asset->load(['category.assetAccount:id,code,name', 'category.depreciationAccount:id,code,name', 'category.expenseAccount:id,code,name', 'acquisitionEntry:id,document_number', 'disposalEntry:id,document_number', 'depreciations.run.journalEntry:id,document_number']);
        $canManage = $this->allowsErpPermission('erp.accounting.manage');

        return Inertia::render('Erp/Accounting/Assets/Show', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'asset' => [
                ...$this->row($asset),
                'serialNumber' => $asset->serial_number,
                'location' => $asset->location,
                'notes' => $asset->notes,
                'residualValue' => (string) $asset->residual_value,
                'openingDepreciation' => (string) $asset->opening_depreciation,
                'startsOn' => $asset->depreciation_starts_on->toDateString(),
                'accounts' => collect(['asset' => $asset->category->assetAccount, 'depreciation' => $asset->category->depreciationAccount, 'expense' => $asset->category->expenseAccount])
                    ->map(fn ($account): ?string => $account ? $account->code.' '.$account->name : null),
                'acquisitionEntry' => $asset->acquisitionEntry?->document_number,
                'disposedOn' => $asset->disposed_on?->toDateString(),
                'proceeds' => $asset->disposal_proceeds !== null ? (string) $asset->disposal_proceeds : null,
                'gain' => $asset->disposal_gain !== null ? (string) $asset->disposal_gain : null,
                'disposalEntry' => $asset->disposalEntry?->document_number,
            ],
            'history' => $asset->depreciations->sortByDesc('to_month')->map(fn ($line): array => [
                'id' => $line->id,
                'from' => $line->from_month->format('Y-m'),
                'to' => $line->to_month->format('Y-m'),
                'months' => $line->months,
                'amount' => (string) $line->amount,
                'entry' => $line->run?->journalEntry?->document_number,
            ])->values(),
            'forecast' => $this->assets->forecast($asset),
            'canManage' => $canManage,
            'proceedsAccounts' => $canManage ? $this->accounts(['asset']) : [],
            'gainLossAccounts' => $canManage ? $this->accounts(['income', 'expense']) : [],
        ]);
    }

    public function update(Request $request, FixedAsset $asset): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        $this->own($company, $asset);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->assets->updateDetails($company, $request->user(), $asset, $data);

        return back()->with('success', __('Asset details saved.'));
    }

    public function dispose(Request $request, FixedAsset $asset): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        $this->own($company, $asset);
        $data = $request->validate([
            'disposed_on' => ['required', 'date_format:Y-m-d'],
            'proceeds' => ['nullable', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'proceeds_account_id' => ['nullable', 'integer', $this->accountRule($company, ['asset'])],
            'gain_loss_account_id' => ['nullable', 'integer', $this->accountRule($company, ['income', 'expense'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $asset = $this->assets->dispose($company, $request->user(), $asset, $data);

        return back()->with('success', $asset->status === 'sold' ? __('Asset sold and taken off the books.') : __('Asset written off.'));
    }

    public function categories(): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = $this->company();

        return Inertia::render('Erp/Accounting/Assets/Categories', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'categories' => AssetCategory::query()->withCount('assets')->with(['assetAccount:id,code,name', 'depreciationAccount:id,code,name', 'expenseAccount:id,code,name'])
                ->orderBy('name')->get()->map(fn (AssetCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'method' => $category->method,
                    'useful_life_months' => $category->useful_life_months,
                    'annual_rate' => $category->annual_rate !== null ? (string) $category->annual_rate : null,
                    'is_active' => $category->is_active,
                    'asset_account_id' => $category->asset_account_id,
                    'depreciation_account_id' => $category->depreciation_account_id,
                    'expense_account_id' => $category->expense_account_id,
                    'assetAccount' => $category->assetAccount?->code.' '.$category->assetAccount?->name,
                    'depreciationAccount' => $category->depreciationAccount?->code.' '.$category->depreciationAccount?->name,
                    'expenseAccount' => $category->expenseAccount?->code.' '.$category->expenseAccount?->name,
                    'assets' => $category->assets_count,
                ]),
            'assetAccounts' => $this->accounts(['asset']),
            'expenseAccounts' => $this->accounts(['expense']),
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        $this->assets->saveCategory($company, $request->user(), $this->validateCategory($request, $company));

        return back()->with('success', __('Asset category added.'));
    }

    public function updateCategory(Request $request, AssetCategory $category): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        abort_unless((int) $category->company_id === (int) $company->id, 404);
        $this->assets->saveCategory($company, $request->user(), $this->validateCategory($request, $company, $category), $category);

        return back()->with('success', __('Asset category saved.'));
    }

    public function depreciation(Request $request): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = $this->company();
        $lastRun = DepreciationRun::query()->orderByDesc('period_end')->first();
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month']
            ?? ($lastRun ? $lastRun->period_end->addMonthNoOverflow()->format('Y-m') : now()->subMonthNoOverflow()->format('Y-m'));
        $periodEnd = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth()->startOfDay();
        $preview = $lastRun && $lastRun->period_end->gte($periodEnd) ? collect() : $this->assets->preview($company, $periodEnd);

        return Inertia::render('Erp/Accounting/Assets/Depreciation', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'month' => $month,
            'alreadyRun' => $lastRun !== null && $lastRun->period_end->gte($periodEnd),
            'preview' => $preview->map(fn (array $c): array => [
                'id' => $c['asset']->id,
                'code' => $c['asset']->code,
                'name' => $c['asset']->name,
                'category' => $c['asset']->category?->name,
                'from' => $c['from']->format('Y-m'),
                'to' => $c['to']->format('Y-m'),
                'months' => $c['months'],
                'amount' => $c['amount'],
            ])->values(),
            'previewTotal' => $preview->reduce(fn (string $sum, array $c): string => bcadd($sum, $c['amount'], 4), '0'),
            'runs' => DepreciationRun::query()->withCount('lines')->with(['journalEntry:id,document_number', 'creator:id,name'])
                ->orderByDesc('period_end')->limit(24)->get()->map(fn (DepreciationRun $run): array => [
                    'id' => $run->id,
                    'month' => $run->period_end->format('Y-m'),
                    'total' => (string) $run->total,
                    'assets' => $run->lines_count,
                    'entry' => $run->journalEntry?->document_number,
                    'by' => $run->creator?->name,
                    'at' => $run->created_at?->toDateTimeString(),
                ]),
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    public function runDepreciation(Request $request): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $run = $this->assets->run($company, $request->user(), $data['month']);

        return redirect()->route('erp.accounting.depreciation.index', ['month' => $run->period_end->format('Y-m')])
            ->with('success', __('Depreciation to :month posted.', ['month' => $run->period_end->format('F Y')]));
    }

    public function undoDepreciation(Request $request, DepreciationRun $run): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->company();
        abort_unless((int) $run->company_id === (int) $company->id, 404);
        $month = $run->period_end->format('Y-m');
        $this->assets->undoRun($company, $request->user(), $run);

        return redirect()->route('erp.accounting.depreciation.index', ['month' => $month])
            ->with('success', __('Depreciation for :month reversed.', ['month' => CarbonImmutable::createFromFormat('!Y-m', $month)->format('F Y')]));
    }

    private function validateCategory(Request $request, Company $company, ?AssetCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('accounting_asset_categories', 'name')->where('company_id', $company->id)->ignore($category?->id)],
            'asset_account_id' => ['required', 'integer', $this->accountRule($company, ['asset'])],
            'depreciation_account_id' => ['required', 'integer', 'different:asset_account_id', $this->accountRule($company, ['asset'])],
            'expense_account_id' => ['required', 'integer', $this->accountRule($company, ['expense'])],
            ...$this->methodRules(),
            'is_active' => ['nullable', 'boolean'],
        ], [], ['depreciation_account_id' => 'accumulated depreciation account']);
    }

    private function methodRules(): array
    {
        return [
            'method' => ['required', Rule::in(FixedAssetService::METHODS)],
            'useful_life_months' => ['nullable', 'required_if:method,straight_line', 'integer', 'min:1', 'max:1200'],
            'annual_rate' => ['nullable', 'required_if:method,reducing_balance', 'numeric', 'gt:0', 'max:100', 'decimal:0,4'],
        ];
    }

    private function accountRule(Company $company, array $types)
    {
        return Rule::exists('accounting_accounts', 'id')->where('company_id', $company->id)
            ->where('is_group', 0)->where('is_active', 1)->whereIn('account_type', $types);
    }

    private function accounts(array $types)
    {
        return AccountingAccount::query()->whereIn('account_type', $types)->where('is_group', false)->where('is_active', true)
            ->orderBy('code')->get(['id', 'code', 'name', 'account_type']);
    }

    /** @return array{status: string, category: ?int, search: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'disposed', 'all'])],
            'category' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return ['status' => $data['status'] ?? 'active', 'category' => isset($data['category']) ? (int) $data['category'] : null, 'search' => $data['search'] ?? null];
    }

    private function registerQuery(array $filters): Builder
    {
        return FixedAsset::query()->with('category:id,name')
            ->when($filters['status'] === 'active', fn (Builder $q) => $q->where('status', 'active'))
            ->when($filters['status'] === 'disposed', fn (Builder $q) => $q->where('status', '!=', 'active'))
            ->when($filters['category'], fn (Builder $q, int $id) => $q->where('category_id', $id))
            ->when($filters['search'], fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")
                ->orWhere('serial_number', 'like', "%{$term}%")->orWhere('location', 'like', "%{$term}%")))
            ->orderBy('code');
    }

    private function row(FixedAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'code' => $asset->code,
            'name' => $asset->name,
            'category' => $asset->category?->name,
            'acquiredOn' => $asset->acquired_on->toDateString(),
            'method' => $this->methodLabel($asset),
            'cost' => (string) $asset->cost,
            'depreciation' => (string) $asset->accumulated_depreciation,
            'bookValue' => $asset->bookValue(),
            'depreciatedTo' => $asset->depreciated_to?->format('Y-m'),
            'status' => $asset->status,
        ];
    }

    private function methodLabel(FixedAsset $asset): string
    {
        return $asset->method === 'reducing_balance'
            ? rtrim(rtrim((string) $asset->annual_rate, '0'), '.').'% reducing balance'
            : 'Straight line over '.$asset->useful_life_months.' months';
    }

    private function sum($rows, string $column): string
    {
        return $rows->reduce(fn (string $sum, FixedAsset $asset): string => bcadd($sum, (string) $asset->{$column}, 4), '0');
    }

    private function own(Company $company, FixedAsset $asset): void
    {
        abort_unless((int) $asset->company_id === (int) $company->id, 404);
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->requireActiveCompany();
    }
}
