<?php

namespace App\Modules\Core\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingReportService;
use App\Modules\Banking\Models\BankAccount;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Company;
use App\Modules\Hrm\Enums\ContractStatus;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Enums\LeaveRequestStatus;
use App\Modules\Hrm\Models\AttendancePunch;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveBalance;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Services\AttendanceService;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\StockMove;
use App\Modules\Inventory\Services\LowStockService;
use App\Modules\Inventory\Services\StockValuationService;
use App\Modules\Invoicing\Enums\InvoiceStatus;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Models\PurchaseRFQ;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Sales\Enums\OpportunityStatus;
use App\Modules\Sales\Enums\QuotationStatus;
use App\Modules\Sales\Enums\SalesOrderStatus;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use Closure;

/**
 * The ERP home page: what needs this person today (approvals, their own
 * requisitions and leave), then a few figures for the work their role covers.
 * Every figure is only worked out when the role can open the page behind it.
 */
class ErpHomeService
{
    private const LIST_SIZE = 5;

    /**
     * @param  Closure(string): bool  $allows
     * @return array<string, mixed>
     */
    public function myWork(Company $company, User $user, Closure $allows): array
    {
        return [
            'approvals' => $allows('erp.approvals.act') ? $this->approvals($company, $user) : null,
            'requisitions' => $allows('erp.requisitions.view') ? $this->requisitions($company, $user) : null,
            'leave' => $this->leave($company, $user, $allows),
        ];
    }

    /**
     * Figures for the work the person's role covers, each linking to the page
     * where it is dealt with.
     *
     * @param  Closure(string): bool  $allows
     * @return list<array{key: string, group: string, label: string, value: string, hint: string|null, href: string, attention: bool}>
     */
    public function tiles(Company $company, Closure $allows, ?User $user = null): array
    {
        $today = now()->toDateString();
        $currency = (string) $company->default_currency;
        $tiles = [];

        // Sales & Customers
        if ($allows('erp.sales.view')) {
            $open = Opportunity::query()->where('company_id', $company->id)->where('status', OpportunityStatus::Open->value);
            $pipeline = (string) (clone $open)->sum('expected_value');
            $count = $open->count();
            $tiles[] = $this->tile('pipeline', 'Sales & Customers', 'Open sales pipeline', $this->money([$currency => $pipeline]), $count.' open '.($count === 1 ? 'opportunity' : 'opportunities'), route('erp.sales.opportunities.index'));

            $quotes = Quotation::query()->where('company_id', $company->id)
                ->whereIn('status', [QuotationStatus::Draft->value, QuotationStatus::Submitted->value, 'pending_approval', QuotationStatus::Approved->value]);
            $expired = (clone $quotes)->whereNotNull('valid_until')->where('valid_until', '<', $today)->count();
            $tiles[] = $this->tile('quotes-open', 'Sales & Customers', 'Quotations waiting for a decision', (string) $quotes->count(), $expired > 0 ? "{$expired} past their valid date" : null, route('erp.sales.quotations.index'), $expired > 0);

            $orders = SalesOrder::query()->where('company_id', $company->id)
                ->whereIn('status', [SalesOrderStatus::Approved->value, SalesOrderStatus::PartiallyDelivered->value]);
            $late = (clone $orders)->whereNotNull('expected_delivery_date')->where('expected_delivery_date', '<', $today)->count();
            $tiles[] = $this->tile('sales-to-deliver', 'Sales & Customers', 'Sales orders to deliver', (string) $orders->count(), $late > 0 ? "{$late} overdue" : null, route('erp.sales.orders.index'), $late > 0);
        }

        // Procurement & Stores
        if ($allows('erp.requisitions.manage')) {
            $count = Requisition::query()->where('company_id', $company->id)
                ->where('status', RequisitionStatus::Approved->value)->count();
            $tiles[] = $this->tile('requisitions-to-fulfil', 'Procurement & Stores', 'Approved requisitions to fulfil', (string) $count, 'Waiting to be bought or issued', route('erp.requisitions.index'), $count > 0);
        }
        if ($allows('erp.purchase.view')) {
            $open = PurchaseRFQ::query()->where('company_id', $company->id)->where('status', 'open')->count();
            $tiles[] = $this->tile('rfqs-open', 'Procurement & Stores', 'Open requests for quotation', (string) $open, null, route('erp.purchase.index').'#rfqs');

            $orders = PurchaseOrder::query()->where('company_id', $company->id)
                ->whereIn('status', ['approved', 'partially_received']);
            $late = (clone $orders)->whereNotNull('expected_delivery_date')->where('expected_delivery_date', '<', $today)->count();
            $tiles[] = $this->tile('orders-to-receive', 'Procurement & Stores', 'Orders waiting for delivery', (string) $orders->count(), $late > 0 ? "{$late} overdue" : null, route('erp.purchase.index').'#orders', $late > 0);
        }
        if ($allows('erp.inventory.view') || $allows('erp.accounting.view')) {
            $group = $allows('erp.inventory.view') ? 'Procurement & Stores' : 'Finance';
            $waiting = StockMove::query()->where('company_id', $company->id)->where('valuation_status', 'pending')->count();
            $hint = $waiting > 0 ? "{$waiting} ".($waiting === 1 ? 'move' : 'moves').' waiting to post to the books' : 'At average cost';
            $tiles[] = $this->tile('stock-value', $group, 'Stock value', $this->money([$currency => app(StockValuationService::class)->totalValue($company)]), $hint, route('erp.inventory.valuation'), $waiting > 0);
        }
        if ($allows('erp.inventory.view')) {
            $low = app(LowStockService::class)->count($company);
            $watched = InventoryProduct::query()->where('company_id', $company->id)->where('is_active', true)->where('type', '!=', 'service')->whereNotNull('reorder_level')->count();
            $hint = $watched === 0 ? 'Set a reorder level on a product to watch it' : "Out of {$watched} ".($watched === 1 ? 'product' : 'products').' with a reorder level';
            $tiles[] = $this->tile('low-stock', 'Procurement & Stores', 'Low stock', (string) $low, $hint, route('erp.inventory.products.index', ['stock' => 'low']), $low > 0);
        }

        // Finance
        if ($allows('erp.accounting.view')) {
            $month = app(AccountingReportService::class)->profitAndLoss($company, now()->startOfMonth()->toDateString(), $today);
            $hint = 'Income '.$this->money([$currency => $month['incomeTotal']]).' · Expenses '.$this->money([$currency => $month['expenseTotal']]);
            $tiles[] = $this->tile('profit-month', 'Finance', 'Profit this month', $this->money([$currency => $month['netProfit']]), $hint, route('erp.accounting.index').'#profit-loss', bccomp((string) $month['netProfit'], '0', 4) < 0);
        }
        if ($allows('erp.invoicing.view')) {
            $open = Invoice::query()->where('company_id', $company->id)
                ->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::Overdue->value, InvoiceStatus::PartialPaid->value])
                ->where('balance_due', '>', 0);
            $overdue = (clone $open)->whereNotNull('due_date')->where('due_date', '<', $today)->count();
            $owed = (clone $open)->groupBy('currency_code')->selectRaw('currency_code, SUM(balance_due) as total')->pluck('total', 'currency_code')->all();
            $hint = $overdue > 0 ? "{$overdue} ".($overdue === 1 ? 'invoice' : 'invoices').' overdue' : 'Nothing overdue';
            $href = $allows('erp.accounting.view') ? route('erp.accounting.financial-reports.index').'?report=aged-receivables' : route('erp.invoicing.index');
            $tiles[] = $this->tile('receivables', 'Finance', 'Customers owe you', $this->money($owed), $hint, $href, $overdue > 0);
        }
        if ($allows('erp.purchase.bills')) {
            $unpaid = PurchaseBill::query()->where('company_id', $company->id)
                ->where('status', 'posted')->where('amount_residual', '>', 0);
            $dueSoon = (clone $unpaid)->whereNotNull('due_date')->where('due_date', '<=', now()->addDays(7)->toDateString())->count();
            $owed = (clone $unpaid)->groupBy('currency_code')->selectRaw('currency_code, SUM(amount_residual) as total')->pluck('total', 'currency_code')->all();
            $hint = $dueSoon > 0 ? "{$dueSoon} ".($dueSoon === 1 ? 'bill' : 'bills').' due within 7 days' : 'Nothing due this week';
            $tiles[] = $this->tile('payables', 'Finance', 'You owe vendors', $this->money($owed), $hint, route('erp.purchase.index').'#bills', $dueSoon > 0);
        }
        if ($allows('erp.banking.view')) {
            $accounts = BankAccount::query()->where('company_id', $company->id)->where('status', 'active')->get();
            $balances = $accounts->groupBy('currency')
                ->map(fn ($group, $currency): string => $currency.' '.number_format($group->sum(fn (BankAccount $account): int => $account->balanceCents()) / 100, 2))
                ->values()->all();
            $tiles[] = $this->tile('cash', 'Finance', 'Cash in the bank', $balances === [] ? '—' : implode(' · ', $balances), $accounts->count().' active account'.($accounts->count() === 1 ? '' : 's'), route('erp.banking.dashboard'));
        }

        // People & HR
        if ($allows('erp.hrm.employee.view')) {
            $count = Employee::query()->where('company_id', $company->id)
                ->whereNotIn('status', [EmployeeStatus::Terminated->value, EmployeeStatus::Inactive->value])->count();
            $tiles[] = $this->tile('employees', 'People & HR', 'Employees', (string) $count, null, route('erp.hrm.employees.index'));
        }
        if ($allows('erp.hrm.leave.approve')) {
            $count = LeaveRequest::query()->where('company_id', $company->id)
                ->whereIn('status', [LeaveRequestStatus::Submitted->value, LeaveRequestStatus::InApproval->value])->count();
            $tiles[] = $this->tile('leave-to-approve', 'People & HR', 'Leave requests waiting', (string) $count, null, route('erp.hrm.leave.requests.index'), $count > 0);
        }
        if ($allows('erp.hrm.timesheet.approve') || $allows('erp.hrm.timesheet.manage')) {
            $staff = Employee::query()->where('company_id', $company->id)->where('status', EmployeeStatus::Active->value)->count();
            $in = AttendancePunch::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('voided_at')->whereNotNull('employee_id')
                ->whereDate('work_date', app(AttendanceService::class)->today()->toDateString())->distinct()->count('employee_id');
            $tiles[] = $this->tile('attendance-today', 'People & HR', 'Clocked in today', (string) $in, "of {$staff} staff", route('erp.hrm.attendance.board'));
        }
        if ($allows('erp.hrm.contract.view')) {
            $count = Contract::query()->where('company_id', $company->id)
                ->where('status', ContractStatus::Active->value)
                ->whereNotNull('end_date')
                ->whereBetween('end_date', [$today, now()->addDays(30)->toDateString()])
                ->count();
            $tiles[] = $this->tile('contracts-ending', 'People & HR', 'Contracts ending in 30 days', (string) $count, null, route('erp.hrm.contracts.index'), $count > 0);
        }

        // Projects: the person's own tasks.
        if ($user !== null && $allows('erp.project_management.view') && $user->can('task_view_any')) {
            $mine = Task::query()->where('assigned_to', $user->id)->where(fn ($query) => $query->whereNull('progress')->orWhere('progress', '<', 100));
            $late = (clone $mine)->whereNotNull('end_date')->whereDate('end_date', '<', $today)->count();
            $tiles[] = $this->tile('my-tasks', 'Projects', 'My open tasks', (string) $mine->count(), $late > 0 ? "{$late} overdue" : null, route('tasks.index'), $late > 0);
        }

        return $tiles;
    }

    /**
     * Amounts per currency, e.g. "USD 1,250.00 · ZWG 300.00"; a dash when there is nothing.
     *
     * @param  array<string, mixed>  $amounts
     */
    private function money(array $amounts): string
    {
        $parts = [];
        foreach ($amounts as $currency => $amount) {
            if ($amount !== null && $amount !== '') {
                $parts[] = trim($currency.' '.number_format((float) $amount, 2));
            }
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }

    /** @return array{count: int, items: list<array<string, mixed>>, href: string} */
    private function approvals(Company $company, User $user): array
    {
        $pending = app(ApprovalWorkflowService::class)->pendingFor($company, $user);
        $pending->loadMissing('approvable');

        return [
            'count' => $pending->count(),
            'items' => $pending->take(self::LIST_SIZE)->map(fn (ApprovalRequest $approval): array => [
                'id' => $approval->id,
                'type' => $this->documentType((string) $approval->approvable_type),
                'reference' => $approval->approvable?->getAttribute('document_number') ?? '#'.$approval->approvable_id,
                'requester' => $approval->requester?->name,
                'amount' => $approval->amount !== null ? (string) $approval->amount : null,
                'currency' => $approval->currency_code,
                'submitted_at' => $approval->submitted_at?->toDateString(),
                'href' => route('erp.approvals.show', $approval),
            ])->values()->all(),
            'href' => route('erp.approvals.index'),
        ];
    }

    /** @return array{open: int, items: list<array<string, mixed>>, href: string, create: string} */
    private function requisitions(Company $company, User $user): array
    {
        $open = Requisition::query()->where('company_id', $company->id)->where('requested_by', $user->id)
            ->whereNotIn('status', [RequisitionStatus::Closed->value, RequisitionStatus::Cancelled->value, RequisitionStatus::Rejected->value]);

        return [
            'open' => (clone $open)->count(),
            'items' => $open->latest('id')->limit(self::LIST_SIZE)->get()->map(fn (Requisition $requisition): array => [
                'id' => $requisition->id,
                'reference' => $requisition->document_number,
                'status' => $requisition->status instanceof RequisitionStatus ? $requisition->status->value : (string) $requisition->status,
                'amount' => $requisition->estimated_total !== null ? (string) $requisition->estimated_total : null,
                'currency' => $requisition->currency_code,
                'href' => route('erp.requisitions.show', $requisition),
            ])->values()->all(),
            'href' => route('erp.requisitions.index'),
            'create' => route('erp.requisitions.create'),
        ];
    }

    /**
     * The person's own leave, when they have an employee record here.
     *
     * @param  Closure(string): bool  $allows
     * @return array<string, mixed>|null
     */
    private function leave(Company $company, User $user, Closure $allows): ?array
    {
        if (! $allows('erp.hrm.self_service.view')) {
            return null;
        }
        $employee = Employee::query()->where('company_id', $company->id)->where('user_id', $user->id)->first();
        if (! $employee) {
            return null;
        }

        $today = now()->toDateString();
        $balances = LeaveBalance::query()->with('leaveType:id,name')
            ->where('company_id', $company->id)->where('employee_id', $employee->id)
            ->where('period_start', '<=', $today)->where('period_end', '>=', $today)
            ->get()
            ->map(fn (LeaveBalance $balance): array => ['type' => $balance->leaveType?->name ?? 'Leave', 'available' => $balance->available])
            ->values()->all();

        return [
            'balances' => $balances,
            'pending' => LeaveRequest::query()->where('company_id', $company->id)->where('employee_id', $employee->id)
                ->whereIn('status', [LeaveRequestStatus::Submitted->value, LeaveRequestStatus::InApproval->value])->count(),
            'href' => route('erp.hrm.self-service.index'),
        ];
    }

    /** @return array{key: string, group: string, label: string, value: string, hint: string|null, href: string, attention: bool} */
    private function tile(string $key, string $group, string $label, string $value, ?string $hint, string $href, bool $attention = false): array
    {
        return compact('key', 'group', 'label', 'value', 'hint', 'href', 'attention');
    }

    private function documentType(string $class): string
    {
        // PurchaseOrder -> Purchase Order, PurchaseRFQ -> Purchase RFQ
        return (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', class_basename($class));
    }
}
