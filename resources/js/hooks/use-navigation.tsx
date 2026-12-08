import { type NavItem } from '@/types';
import { hasPermission } from '@/utils/authorization';
import { usePage } from '@inertiajs/react';
import {
    Activity,
    Banknote,
    BarChart,
    Bell,
    Boxes,
    Briefcase,
    Building2,
    Calendar,
    CalendarDays,
    CalendarRange,
    CheckSquare,
    ClipboardCheck,
    ClipboardList,
    Clock,
    CreditCard,
    DollarSign,
    FileCheck,
    FileIcon,
    FileSignature,
    FileText,
    FileUp,
    FolderOpen,
    Gavel,
    Gift,
    HeartHandshake,
    HelpCircle,
    Home,
    Image,
    Landmark,
    LayoutGrid,
    ListTodo,
    Mail,
    Receipt,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Ticket,
    TrendingUp,
    Users,
    Video,
    Wallet,
} from 'lucide-react';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { route } from 'ziggy-js';

export function useNavigation() {
    const { t, i18n } = useTranslation();
    const { auth, isSaasMode, globalSettings, erpContext } = usePage().props as any;
    const permissions = auth?.permissions || [];
    const erpPermissions: string[] = erpContext?.permissions || [];
    const canUseErp = (permission: string) => erpPermissions.includes('*') || erpPermissions.includes(permission);
    const isSuperAdmin = auth?.user?.type === 'superadmin';

    // Check if current language is RTL
    const currentLang = i18n.language;
    const isRTL = ['ar', 'he'].includes(currentLang);

    const navItems = useMemo((): NavItem[] => {
        // ─── SaaS Super Admin ────────────────────────────────────────────────────
        const getSuperAdminNavItems = (): NavItem[] => {
            const items: NavItem[] = [];

            // Overview
            if (hasPermission(permissions, 'dashboard_view')) {
                items.push({ title: t('Dashboard'), href: route('dashboard'), icon: LayoutGrid, group: t('Overview') });
            }

            // Management
            if (hasPermission(permissions, 'company_view_any') || hasPermission(permissions, 'company_view')) {
                items.push({ title: t('Companies'), href: route('companies.index'), icon: Building2, group: t('Management') });
            }
            if (hasPermission(permissions, 'media_view_any') || hasPermission(permissions, 'media_view')) {
                items.push({ title: t('Media Library'), href: route('media-library'), icon: Image, group: t('Management') });
            }
            if (
                hasPermission(permissions, 'plan_view_any') ||
                hasPermission(permissions, 'plan_view') ||
                hasPermission(permissions, 'plan_manage_requests') ||
                hasPermission(permissions, 'plan_manage_orders')
            ) {
                const planChildren = [];
                if (hasPermission(permissions, 'plan_view_any')) planChildren.push({ title: t('Plan'), href: route('plans.index') });
                if (hasPermission(permissions, 'plan_manage_requests'))
                    planChildren.push({ title: t('Plan Requests'), href: route('plan-requests.index') });
                if (hasPermission(permissions, 'plan_manage_orders'))
                    planChildren.push({ title: t('Plan Orders'), href: route('plan-orders.index') });
                items.push({ title: t('Plans'), icon: CreditCard, group: t('Management'), children: planChildren });
            }
            if (hasPermission(permissions, 'coupon_view_any') || hasPermission(permissions, 'coupon_view')) {
                items.push({ title: t('Coupons'), href: route('coupons.index'), icon: Ticket, group: t('Management') });
            }
            if (hasPermission(permissions, 'currency_view_any') || hasPermission(permissions, 'currency_view')) {
                items.push({ title: t('Currency'), href: route('currencies.index'), icon: DollarSign, group: t('Management') });
            }
            if (hasPermission(permissions, 'referral_view_any') || hasPermission(permissions, 'referral_view')) {
                items.push({ title: t('Referral Program'), href: route('referral.index'), icon: Gift, group: t('Management') });
            }

            // System Control
            if (hasPermission(permissions, 'settings_view')) {
                items.push({ title: t('System Settings'), href: route('settings'), icon: Settings, group: t('System Administration') });
            }

            return items;
        };

        // ─── Common items (SaaS + Non-SaaS) ──────────────────────────────────────
        const buildCommonNavItems = (): NavItem[] => {
            const items: NavItem[] = [];

            if (erpContext?.companies?.length > 0 || hasPermission(permissions, 'erp.company.access')) {
                const active = Boolean(erpContext?.activeCompany);
                items.push({
                    title: t('ERP'),
                    href: active ? route('erp.dashboard') : route('erp.companies.index'),
                    icon: Building2,
                    group: t('Overview'),
                });
            }

            // Overview
            if (hasPermission(permissions, 'dashboard_view')) {
                items.push({ title: t('Dashboard'), href: route('projects.dashboard'), icon: LayoutGrid, group: t('Overview') });
            }
            if (hasPermission(permissions, 'task_calendar_view')) {
                items.push({ title: t('Calendar'), href: route('task-calendar.index'), icon: Calendar, group: t('Overview') });
            }

            // Project Management - show if user has any project/workspace permission
            const hasProjectAccess =
                hasPermission(permissions, 'workspace_view_any') ||
                hasPermission(permissions, 'workspace_view') ||
                hasPermission(permissions, 'project_view_any') ||
                hasPermission(permissions, 'project_view');
            if (hasProjectAccess) {
                if (hasPermission(permissions, 'workspace_view_any') || hasPermission(permissions, 'workspace_view')) {
                    items.push({ title: t('Workspaces'), href: route('workspaces.index'), icon: Building2, group: t('Project Management') });
                }
                if (hasPermission(permissions, 'project_view_any') || hasPermission(permissions, 'project_view')) {
                    items.push({ title: t('Projects'), href: route('projects.index'), icon: FolderOpen, group: t('Project Management') });
                }
            }
            if (hasPermission(permissions, 'task_view_any') || hasPermission(permissions, 'task_view')) {
                const taskChildren = [{ title: t('All Tasks'), href: route('tasks.index') }];
                if (hasPermission(permissions, 'task_manage_stages'))
                    taskChildren.push({ title: t('Task Stages'), href: route('task-stages.index') });
                items.push({ title: t('Tasks'), icon: CheckSquare, group: t('Project Management'), children: taskChildren });
            }

            if (hasPermission(permissions, 'todo_view_any') || hasPermission(permissions, 'todo_view')) {
                items.push({ title: t('ToDos'), href: route('todos.index'), icon: ListTodo, group: t('Project Management') });
            }

            if (hasPermission(permissions, 'project_report_view_any') || hasPermission(permissions, 'project_report_view')) {
                items.push({ title: t('Project Reports'), href: route('project-reports.index'), icon: TrendingUp, group: t('Project Management') });
                items.push({
                    title: t('Milestone Report'),
                    href: route('project-reports.milestone'),
                    icon: BarChart,
                    group: t('Project Management'),
                });
            }

            if (hasPermission(permissions, 'task_view_any') || hasPermission(permissions, 'task_view')) {
                items.push({ title: t('Team Workload'), href: route('workload.index'), icon: Activity, group: t('Project Management') });
            }

            // Time Tracking
            if (hasPermission(permissions, 'timesheet_view_any') || hasPermission(permissions, 'timesheet_view')) {
                const timesheetChildren = [
                    { title: t('My Timesheets'), href: route('timesheets.index') },
                    { title: t('Calendar View'), href: route('timesheets.calendar-view') },
                    { title: t('Daily View'), href: route('timesheets.daily-view') },
                    { title: t('Weekly View'), href: route('timesheets.weekly-view') },
                    { title: t('Monthly View'), href: route('timesheets.monthly-view') },
                ];
                if (hasPermission(permissions, 'timesheet_approve'))
                    timesheetChildren.push({ title: t('Approvals'), href: route('timesheet-approvals.index') });
                if (hasPermission(permissions, 'timesheet_generate_reports'))
                    timesheetChildren.push({ title: t('Reports'), href: route('timesheet-reports.index') });
                items.push({ title: t('Timesheets'), icon: Clock, group: t('Time Tracking'), children: timesheetChildren });
            }

            // Finance
            if (hasPermission(permissions, 'invoice_view_any') || hasPermission(permissions, 'invoice_view')) {
                items.push({ title: t('Invoices'), href: route('invoices.index'), icon: FileText, group: t('Finance') });
            }
            if (
                hasPermission(permissions, 'budget_view_any') ||
                hasPermission(permissions, 'budget_view') ||
                hasPermission(permissions, 'expense_view_any') ||
                hasPermission(permissions, 'expense_view')
            ) {
                const budgetChildren = [];
                if (hasPermission(permissions, 'budget_dashboard_view'))
                    budgetChildren.push({ title: t('Budget Dashboard'), href: route('budgets.dashboard') });
                if (hasPermission(permissions, 'budget_view_any') || hasPermission(permissions, 'budget_view'))
                    budgetChildren.push({ title: t('Budgets'), href: route('budgets.index') });
                if (hasPermission(permissions, 'expense_view_any') || hasPermission(permissions, 'expense_view'))
                    budgetChildren.push({ title: t('Expenses'), href: route('expenses.index') });
                if (hasPermission(permissions, 'expense_approval_approve'))
                    budgetChildren.push({ title: t('Expense Approvals'), href: route('expense-approvals.index') });
                items.push({
                    title: t('Budget & Expenses'),
                    icon: Receipt,
                    group: t('Finance'),
                    children: budgetChildren.length > 0 ? budgetChildren : undefined,
                });
            }

            items.push(...buildSharedToolItems());

            return items;
        };

        // ─── Shared tools: also shown inside the ERP, so they are always one click away ──
        const buildSharedToolItems = (): NavItem[] => {
            const items: NavItem[] = [];

            // Communications & Content
            if (hasPermission(permissions, 'note_view_any') || hasPermission(permissions, 'note_view')) {
                items.push({ title: t('Notes'), href: route('notes.index'), icon: FileIcon, group: t('Workspace Tools') });
            }
            if (hasPermission(permissions, 'zoom_meeting_view_any') && globalSettings?.is_zoom_meeting_test === '1') {
                items.push({ title: t('Zoom Meetings'), href: route('zoom-meetings.index'), icon: Video, group: t('Workspace Tools') });
            }
            if (hasPermission(permissions, 'google_meeting_view_any') && globalSettings?.is_google_meeting_test === '1') {
                items.push({ title: t('Google Meetings'), href: route('google-meetings.index'), icon: Video, group: t('Workspace Tools') });
            }
            if (hasPermission(permissions, 'media_view_any') || hasPermission(permissions, 'media_view')) {
                items.push({ title: t('Media Library'), href: route('media-library'), icon: Image, group: t('Workspace Tools') });
            }

            // ICT Ticketing System
            items.push({ title: t('Report an ICT Issue'), href: route('ict-tickets.index'), icon: HelpCircle, group: t('Workspace Tools') });

            return items;
        };

        // ─── System Control (also shown inside the ERP) ──
        const buildSystemItems = (): NavItem[] => {
            const items: NavItem[] = [];

            if (isSaasMode) {
                if (hasPermission(permissions, 'notification_template_view_any')) {
                    items.push({
                        title: t('Notification Templates'),
                        href: route('notification-templates.index'),
                        icon: Bell,
                        group: t('System Administration'),
                    });
                }
                if (hasPermission(permissions, 'settings_view')) {
                    items.push({ title: t('System Settings'), href: route('settings'), icon: Settings, group: t('System Administration') });
                }
                return items;
            }

            // System Control
            if (hasPermission(permissions, 'currency_view_any') || hasPermission(permissions, 'currency_view')) {
                items.push({ title: t('Currency'), href: route('currencies.index'), icon: DollarSign, group: t('System Administration') });
            }
            if (hasPermission(permissions, 'email_template_view_any') || hasPermission(permissions, 'email_template_view')) {
                items.push({ title: t('Email Templates'), href: route('email-templates.index'), icon: Mail, group: t('System Administration') });
            }
            if (hasPermission(permissions, 'notification_template_view_any') || hasPermission(permissions, 'notification_template_view')) {
                items.push({
                    title: t('Notification Templates'),
                    href: route('notification-templates.index'),
                    icon: Bell,
                    group: t('System Administration'),
                });
            }
            if (
                hasPermission(permissions, 'settings_view') ||
                hasPermission(permissions, 'settings_update') ||
                hasPermission(permissions, 'settings_brand')
            ) {
                items.push({ title: t('System Settings'), href: route('settings'), icon: Settings, group: t('System Administration') });
            }

            return items;
        };

        // ─── SaaS Company User ───────────────────────────────────────────────────
        const getSaasNavItems = (): NavItem[] => {
            const items = buildCommonNavItems();

            // Subscription & Billing
            const planChildren = [];
            if (hasPermission(permissions, 'plan_view_any') || hasPermission(permissions, 'plan_view'))
                planChildren.push({ title: t('Plans'), href: route('plans.index') });
            if (hasPermission(permissions, 'plan_view_my_requests'))
                planChildren.push({ title: t('My Plan Requests'), href: route('my-plan-requests.index') });
            if (hasPermission(permissions, 'plan_view_my_orders'))
                planChildren.push({ title: t('My Plan Orders'), href: route('my-plan-orders.index') });
            if (planChildren.length > 0) {
                items.push({
                    title: t('Plans'),
                    icon: CreditCard,
                    group: t('Subscription & Billing'),
                    children: planChildren.length > 1 ? planChildren : undefined,
                    href: planChildren.length === 1 ? planChildren[0].href : undefined,
                });
            }

            // Growth
            if (hasPermission(permissions, 'referral_view_any')) {
                items.push({ title: t('Referral Program'), href: route('referral.index'), icon: Gift, group: t('Growth') });
            }

            items.push(...buildSystemItems());

            return items;
        };

        // ─── Non-SaaS ────────────────────────────────────────────────────────────
        const getNonSaasNavItems = (): NavItem[] => [...buildCommonNavItems(), ...buildSystemItems()];

        // ─── ERP ─────────────────────────────────────────────────────────────────
        // Grouped by the job people come to do, so each role finds its pages together:
        // everyone (Overview), sales, buying and stores, finance, HR, projects, and the
        // company administrator. Each link only shows with the permission for its page.
        const getErpNavItems = (): NavItem[] => {
            const items: NavItem[] = [];
            const purchase = route('erp.purchase.index');
            const accounting = route('erp.accounting.index');
            const reports = route('erp.accounting.financial-reports.index');

            // Overview: what every staff member uses.
            if (canUseErp('erp.dashboard.view')) {
                items.push({ title: t('ERP Home'), href: route('erp.dashboard'), icon: Home, group: t('Overview') });
            }
            // Directors, owners and anyone who signs money out get the one-page decision desk.
            if (canUseErp('erp.approvals.act') && canUseErp('erp.banking.approve')) {
                items.push({ title: t('Decision desk'), href: route('erp.decisions.index'), icon: Gavel, group: t('Overview') });
            }
            if (canUseErp('erp.approvals.view')) {
                items.push({ title: t('My Approvals'), href: route('erp.approvals.index'), icon: ShieldCheck, group: t('Overview') });
            }
            if (canUseErp('erp.requisitions.view')) {
                items.push({ title: t('Requisitions'), href: route('erp.requisitions.index'), icon: ClipboardList, group: t('Overview') });
            }
            // Every member can see their own leave; the HR team gets the full Leave menu under People & HR.
            const managesLeave = canUseErp('erp.hrm.leave.manage') || canUseErp('erp.hrm.employee.view');
            if (canUseErp('erp.hrm.leave.view') && !managesLeave) {
                items.push({ title: t('My Leave'), href: route('erp.hrm.leave.requests.index'), icon: CalendarDays, group: t('Overview') });
                items.push({ title: t('Team Leave Calendar'), href: route('erp.hrm.leave.calendar'), icon: CalendarRange, group: t('Overview') });
            }
            // Everyone sees their own clock-ins; approvers and HR get Time & Attendance under People & HR.
            const reviewsTimesheets = canUseErp('erp.hrm.timesheet.approve') || canUseErp('erp.hrm.timesheet.manage');
            if (canUseErp('erp.hrm.timesheet.view') && !reviewsTimesheets) {
                items.push({ title: t('My Attendance'), href: route('erp.hrm.attendance.mine'), icon: Clock, group: t('Overview') });
            }
            // Everyone's own payslips; payroll staff get Payroll under People & HR.
            const runsPayroll = canUseErp('erp.hrm.payroll.view') || canUseErp('erp.hrm.payroll.manage') || canUseErp('erp.hrm.payroll.finance');
            if (!runsPayroll) {
                items.push({ title: t('My Payslips'), href: route('erp.hrm.payroll.mine'), icon: Wallet, group: t('Overview') });
            }
            if (canUseErp('erp.hrm.self_service.view') && !canUseErp('erp.hrm.self_service.manage')) {
                items.push({
                    title: t('My Requests'),
                    href: route('erp.hrm.self-service.index'),
                    icon: HeartHandshake,
                    group: t('Overview'),
                });
            }

            // Sales & Customers
            if (canUseErp('erp.sales.view')) {
                items.push({
                    title: t('Sales'),
                    icon: TrendingUp,
                    group: t('Sales & Customers'),
                    children: [
                        { title: t('Overview'), href: route('erp.sales.index') },
                        { title: t('Leads'), href: route('erp.sales.leads.index') },
                        { title: t('Opportunities'), href: route('erp.sales.opportunities.index') },
                        { title: t('Quotations'), href: route('erp.sales.quotations.index') },
                        { title: t('Sales Orders'), href: route('erp.sales.orders.index') },
                    ],
                });
                if (canUseErp('erp.invoicing.view')) {
                    items.push({ title: t('Customers'), href: route('erp.invoicing.customers.index'), icon: Users, group: t('Sales & Customers') });
                }
            }

            // Procurement & Stores: buying, then the stock it brings in.
            if (canUseErp('erp.purchase.view')) {
                items.push({
                    title: t('Procurement'),
                    icon: ShoppingCart,
                    group: t('Procurement & Stores'),
                    children: [
                        { title: t('Overview'), href: purchase },
                        { title: t('Approved Requisitions'), href: `${purchase}#requisitions` },
                        { title: t('RFQs & Quotations'), href: `${purchase}#rfqs` },
                        { title: t('Purchase Orders & Receipts'), href: `${purchase}#orders` },
                        { title: t('Vendors'), href: route('erp.purchase.vendors.index') },
                    ],
                });
            }
            if (canUseErp('erp.inventory.view')) {
                items.push({
                    title: t('Inventory'),
                    icon: Boxes,
                    group: t('Procurement & Stores'),
                    children: [
                        { title: t('Products'), href: route('erp.inventory.products.index') },
                        { title: t('Stock on Hand & Movements'), href: route('erp.inventory.stock.index') },
                        { title: t('Stock Valuation'), href: route('erp.inventory.valuation') },
                        { title: t('Categories, Units & Warehouses'), href: route('erp.inventory.setup') },
                    ],
                });
            }

            // Finance: money coming in, going out, in the bank, and the books.
            if (canUseErp('erp.invoicing.view')) {
                items.push({
                    title: t('Receivables'),
                    icon: FileCheck,
                    group: t('Finance'),
                    children: [
                        { title: t('Overview'), href: route('erp.invoicing.overview') },
                        { title: t('Invoices'), href: route('erp.invoicing.index') },
                        { title: t('Receipts'), href: route('erp.invoicing.receipts.index') },
                        { title: t('Credit Notes'), href: route('erp.invoicing.credit-notes.index') },
                        { title: t('Recurring Invoices'), href: route('erp.invoicing.recurring.index') },
                        { title: t('Customer Statements'), href: route('erp.invoicing.statements.index') },
                        ...(!canUseErp('erp.sales.view') ? [{ title: t('Customers'), href: route('erp.invoicing.customers.index') }] : []),
                        { title: t('Payment Terms'), href: route('erp.invoicing.payment-terms.index') },
                    ],
                });
            }
            if (canUseErp('erp.purchase.view') && (canUseErp('erp.purchase.bills') || canUseErp('erp.accounting.view'))) {
                items.push({
                    title: t('Payables'),
                    icon: Receipt,
                    group: t('Finance'),
                    children: [
                        { title: t('Vendor Bills'), href: `${purchase}#bills` },
                        { title: t('Vendor Payments'), href: `${purchase}#payments` },
                    ],
                });
            }
            if (canUseErp('erp.banking.view')) {
                items.push({
                    title: t('Banking'),
                    icon: Banknote,
                    group: t('Finance'),
                    children: [
                        { title: t('Dashboard'), href: route('erp.banking.dashboard') },
                        { title: t('Accounts & Statements'), href: route('erp.banking.index') },
                        { title: t('Fund Requests'), href: route('erp.banking.fund-requests.index') },
                        ...(canUseErp('erp.banking.manage') ? [{ title: t('Import Statements'), href: route('erp.banking.imports.index') }] : []),
                        ...(canUseErp('erp.banking.alerts') ? [{ title: t('SMS Alerts'), href: route('erp.banking.sms.index') }] : []),
                    ],
                });
            }
            if (canUseErp('erp.accounting.view')) {
                items.push({
                    title: t('Accounting'),
                    icon: Landmark,
                    group: t('Finance'),
                    children: [
                        { title: t('Journal Entries'), href: `${accounting}#journal-entries` },
                        { title: t('Chart of Accounts'), href: `${accounting}#chart-of-accounts` },
                        { title: t('General Ledger'), href: `${accounting}#general-ledger` },
                        { title: t('Fiscal Periods'), href: `${accounting}#fiscal-periods` },
                        { title: t('Fixed Assets'), href: route('erp.accounting.assets.index') },
                        { title: t('Depreciation'), href: route('erp.accounting.depreciation.index') },
                        { title: t('Asset Categories'), href: route('erp.accounting.asset-categories.index') },
                        ...(canUseErp('erp.settings.view') ? [{ title: t('Exchange Rates'), href: route('erp.settings.exchange-rates.index') }] : []),
                    ],
                });
                items.push({
                    title: t('Financial Reports'),
                    icon: BarChart,
                    group: t('Finance'),
                    children: [
                        { title: t('Profit & Loss'), href: `${accounting}#profit-loss` },
                        { title: t('Trial Balance'), href: `${accounting}#trial-balance` },
                        { title: t('Balance Sheet'), href: `${reports}?report=balance-sheet` },
                        { title: t('Cash Flow'), href: `${reports}?report=cash-flow` },
                        { title: t('Project Profitability'), href: route('erp.accounting.projects.index') },
                        { title: t('Aged Receivables'), href: `${reports}?report=aged-receivables` },
                        { title: t('Aged Payables'), href: `${reports}?report=aged-payables` },
                        { title: t('Stock Valuation'), href: route('erp.inventory.valuation') },
                    ],
                });
            }

            // People & HR: the HR team's work. Every member's own leave sits under Overview.
            const people = t('People & HR');
            if (canUseErp('erp.hrm.employee.view')) {
                items.push({ title: t('Employees'), href: route('erp.hrm.employees.index'), icon: Users, group: people });
            }
            if (canUseErp('erp.hrm.leave.view') && managesLeave) {
                items.push({
                    title: t('Leave'),
                    icon: CalendarDays,
                    group: people,
                    children: [
                        { title: t('Leave Requests'), href: route('erp.hrm.leave.requests.index') },
                        { title: t('Leave Calendar'), href: route('erp.hrm.leave.calendar') },
                        { title: t('Leave Balances'), href: route('erp.hrm.leave.balances.index') },
                        ...(canUseErp('erp.hrm.leave.manage')
                            ? [
                                  { title: t('Leave Types'), href: route('erp.hrm.leave.types.index') },
                                  { title: t('Public Holidays'), href: route('erp.hrm.leave.holidays.index') },
                              ]
                            : []),
                    ],
                });
            }
            if (reviewsTimesheets) {
                items.push({
                    title: t('Time & Attendance'),
                    icon: Clock,
                    group: people,
                    children: [
                        { title: t('Attendance'), href: route('erp.hrm.attendance.board') },
                        { title: t('Attendance Report'), href: route('erp.hrm.attendance.report') },
                        { title: t('My Attendance'), href: route('erp.hrm.attendance.mine') },
                        ...(canUseErp('erp.hrm.timesheet.manage') ? [{ title: t('Clock Setup'), href: route('erp.hrm.attendance.setup') }] : []),
                    ],
                });
            }
            if (runsPayroll) {
                items.push({
                    title: t('Payroll'),
                    icon: Wallet,
                    group: people,
                    children: [
                        { title: t('Pay Runs'), href: route('erp.hrm.payroll.runs.index') },
                        ...(canUseErp('erp.hrm.payroll.manage') ? [{ title: t('Staff Pay'), href: route('erp.hrm.payroll.staff') }] : []),
                        ...(canUseErp('erp.hrm.payroll.manage') || canUseErp('erp.hrm.payroll.finance')
                            ? [{ title: t('Payroll Setup'), href: route('erp.hrm.payroll.setup') }]
                            : []),
                        { title: t('My Payslips'), href: route('erp.hrm.payroll.mine') },
                    ],
                });
            }
            if (canUseErp('erp.hrm.contract.view')) {
                items.push({ title: t('Contracts'), href: route('erp.hrm.contracts.index'), icon: FileSignature, group: people });
            }
            if (canUseErp('erp.hrm.disciplinary.view')) {
                items.push({ title: t('Disciplinary'), href: route('erp.hrm.disciplinary.index'), icon: ClipboardCheck, group: people });
            }
            if (canUseErp('erp.hrm.self_service.manage')) {
                items.push({ title: t('Staff Requests'), href: route('erp.hrm.self-service.index'), icon: HeartHandshake, group: people });
            }
            if (canUseErp('erp.hrm.organization.view')) {
                items.push({
                    title: t('Organization'),
                    icon: Briefcase,
                    group: people,
                    children: [
                        { title: t('Departments'), href: route('erp.hrm.organization.departments.index') },
                        { title: t('Positions'), href: route('erp.hrm.organization.positions.index') },
                        ...(canUseErp('erp.hrm.position.view')
                            ? [{ title: t('Job Descriptions'), href: route('erp.hrm.organization.job-descriptions.index') }]
                            : []),
                        { title: t('Grades'), href: route('erp.hrm.organization.grades.index') },
                        { title: t('Cost Centers'), href: route('erp.hrm.organization.cost-centers.index') },
                    ],
                });
            }

            // Projects
            if (canUseErp('erp.project_management.view')) {
                const projectItems: NavItem[] = [];
                if (hasPermission(permissions, 'dashboard_view')) {
                    projectItems.push({ title: t('Project Dashboard'), href: route('projects.dashboard') });
                }
                if (hasPermission(permissions, 'workspace_view_any')) {
                    projectItems.push({ title: t('Workspaces'), href: route('workspaces.index') });
                }
                if (hasPermission(permissions, 'project_view_any')) {
                    projectItems.push({ title: t('Projects'), href: route('projects.index') });
                }
                if (hasPermission(permissions, 'task_view_any')) {
                    projectItems.push({ title: t('Tasks'), href: route('tasks.index') });
                }
                if (hasPermission(permissions, 'task_calendar_view')) {
                    projectItems.push({ title: t('Calendar'), href: route('task-calendar.index') });
                }
                if (hasPermission(permissions, 'todo_view_any')) {
                    projectItems.push({ title: t('ToDos'), href: route('todos.index') });
                }
                if (hasPermission(permissions, 'task_view_any')) {
                    projectItems.push({ title: t('Team Workload'), href: route('workload.index') });
                }
                if (hasPermission(permissions, 'project_report_view_any')) {
                    projectItems.push({ title: t('Project Reports'), href: route('project-reports.index') });
                    projectItems.push({ title: t('Milestone Report'), href: route('project-reports.milestone') });
                }
                if (projectItems.length > 0) {
                    items.push({ title: t('Project Management'), icon: FolderOpen, group: t('Projects'), children: projectItems });
                }
            }

            // Company administration: who is in the company, what they may do, and how documents look.
            const admin = t('Company Administration');
            if (canUseErp('erp.companies.manage')) {
                items.push({ title: t('Company'), href: route('erp.companies.index'), icon: Building2, group: admin });
            }
            if (canUseErp('erp.members.manage')) {
                items.push({ title: t('Members'), href: route('erp.companies.members.index'), icon: Users, group: admin });
            }
            if (canUseErp('erp.roles.manage')) {
                items.push({ title: t('Roles & Permissions'), href: route('erp.settings.roles.index'), icon: ShieldCheck, group: admin });
            }
            if (canUseErp('erp.settings.view') && canUseErp('erp.approvals.manage')) {
                items.push({ title: t('Approval Workflows'), href: route('erp.approvals.workflows.index'), icon: CheckSquare, group: admin });
            }
            if (canUseErp('erp.requisitions.manage')) {
                items.push({ title: t('Requisition Types'), href: route('erp.settings.requisition-types.index'), icon: CheckSquare, group: admin });
            }
            if (canUseErp('erp.settings.view')) {
                items.push({
                    title: t('Documents & Branding'),
                    icon: Settings,
                    group: admin,
                    children: [
                        { title: t('Company Branding'), href: route('erp.settings.branding.edit') },
                        { title: t('Signatories'), href: route('erp.settings.signatories.index') },
                    ],
                });
            }
            if (
                ['erp.inventory.manage', 'erp.purchase.manage', 'erp.invoicing.manage', 'erp.hrm.employee.manage'].some((permission) =>
                    canUseErp(permission),
                )
            ) {
                items.push({ title: t('Data Import (Odoo)'), href: route('erp.data-import.index'), icon: FileUp, group: admin });
            }

            // Workspace-wide tools stay reachable from inside the ERP.
            items.push(...buildSharedToolItems(), ...buildSystemItems());
            return items;
        };

        // Determine which nav items to return based on context
        if (erpContext?.activeCompany) return getErpNavItems();
        if (isSaasMode && isSuperAdmin) return getSuperAdminNavItems();
        if (isSaasMode) return getSaasNavItems();
        return getNonSaasNavItems();
    }, [auth, isSaasMode, globalSettings, erpContext, permissions, t, i18n.language]);

    return { navItems, isRTL };
}
