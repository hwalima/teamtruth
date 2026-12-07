import { BudgetMeter, card, inputClass, money, Stat } from '@/components/accounting/project-finance';
import { Link, router, useForm } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type AccountLine = { code: string; name: string; type: string; amount: string };
type Unbilled = { key: string; name: string; hours: number; from: string; to: string };
type Detail = {
    project: { id: number; title: string; status: string | null };
    income: AccountLine[];
    costs: AccountLine[];
    totalIncome: string;
    totalCosts: string;
    profit: string;
    budget: { costBudget: string; incomeBudget: string; notes: string | null };
    entries: { entryId: number; date: string; number: string; description: string | null; account: string; debit: string; credit: string }[];
    unbilled: Unbilled[];
    invoices: { id: number; number: string; customer: string | null; date: string | null; status: string; currency: string; total: string }[];
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    filters: { from: string | null; to: string | null };
    detail: Detail;
    canManage: boolean;
    canBill: boolean;
    customers: { id: number; code: string; name: string; currency_code: string | null }[];
    incomeAccounts: { id: number; code: string; name: string }[];
};

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default function ProjectFinanceShow({ company, filters, detail, canManage, canBill, customers, incomeAccounts }: Props) {
    const { project, budget } = detail;
    const currency = company.default_currency;
    const period = filters.from || filters.to ? `${filters.from ?? 'the start'} to ${filters.to ?? 'today'}` : 'all time';

    const budgetForm = useForm({
        cost_budget: Number(budget.costBudget) ? Number(budget.costBudget).toFixed(2) : '',
        income_budget: Number(budget.incomeBudget) ? Number(budget.incomeBudget).toFixed(2) : '',
        notes: budget.notes ?? '',
    });
    const saveBudget = (event: FormEvent) => {
        event.preventDefault();
        budgetForm.transform((data) => ({ ...data, cost_budget: data.cost_budget || '0', income_budget: data.income_budget || '0' }));
        budgetForm.put(route('erp.accounting.projects.budget', project.id), { preserveScroll: true });
    };

    const billForm = useForm({
        customer_id: '',
        invoice_date: today(),
        account_id: '',
        notes: '',
        rates: Object.fromEntries(detail.unbilled.map((row) => [row.key, ''])) as Record<string, string>,
    });
    const billErrors = billForm.errors as Record<string, string | undefined>;
    const billTotal = detail.unbilled.reduce((sum, row) => sum + row.hours * (Number(billForm.data.rates[row.key]) || 0), 0);
    const bill = (event: FormEvent) => {
        event.preventDefault();
        billForm.transform((data) => ({
            ...data,
            account_id: data.account_id || null,
            // Only people given a rate go on the invoice; the rest stay unbilled.
            rates: Object.fromEntries(Object.entries(data.rates).filter(([, rate]) => rate !== '')),
        }));
        billForm.post(route('erp.accounting.projects.bill', project.id));
    };

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">
                        <Link
                            href={route('erp.accounting.projects.index', filters.from || filters.to ? { ...filters } : {})}
                            className="hover:underline"
                        >
                            Project profitability
                        </Link>{' '}
                        · {company.name}
                    </p>
                    <h1 className="text-2xl font-semibold">{project.title}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Posted income and costs for {period}, in {currency}.
                    </p>
                </div>
                {(filters.from || filters.to) && (
                    <button
                        type="button"
                        onClick={() => router.get(route('erp.accounting.projects.show', project.id))}
                        className="border-border/70 hover:bg-muted rounded-lg border px-3 py-1.5 text-sm font-medium"
                    >
                        Show all time
                    </button>
                )}
            </header>

            <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Stat label="Income" value={money(detail.totalIncome)} />
                <Stat label="Costs" value={money(detail.totalCosts)} />
                <Stat label="Profit" value={money(detail.profit)} tone={Number(detail.profit) < 0 ? 'warn' : 'default'} />
                <div className="bg-card/70 rounded-xl border p-4">
                    <p className="text-muted-foreground mb-2 text-xs font-medium tracking-wide uppercase">Costs against budget</p>
                    <BudgetMeter spent={detail.totalCosts} budget={budget.costBudget} />
                    {Number(budget.incomeBudget) > 0 && (
                        <p className="text-muted-foreground mt-2 text-xs tabular-nums">
                            Income {Math.round((Math.max(0, Number(detail.totalIncome)) / Number(budget.incomeBudget)) * 100)}% of the{' '}
                            {money(budget.incomeBudget)} expected
                        </p>
                    )}
                </div>
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
                <AccountTable title="Income" lines={detail.income} total={detail.totalIncome} empty="No income posted to this project yet." />
                <AccountTable title="Costs" lines={detail.costs} total={detail.totalCosts} empty="No costs posted to this project yet." />
            </div>

            <div className="grid gap-6 lg:grid-cols-[1fr_1.4fr]">
                <section className={`${card} p-5`}>
                    <h2 className="font-semibold">Budget</h2>
                    <p className="text-muted-foreground mt-1 text-sm">What finance expects this project to cost and to earn, in {currency}.</p>
                    {canManage ? (
                        <form onSubmit={saveBudget} className="mt-4 grid gap-3">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1 text-sm">
                                    <span className="text-muted-foreground">Cost budget</span>
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={budgetForm.data.cost_budget}
                                        onChange={(e) => budgetForm.setData('cost_budget', e.target.value)}
                                        className={inputClass}
                                    />
                                    {budgetForm.errors.cost_budget && (
                                        <span className="text-destructive text-xs">{budgetForm.errors.cost_budget}</span>
                                    )}
                                </label>
                                <label className="grid gap-1 text-sm">
                                    <span className="text-muted-foreground">Expected income</span>
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={budgetForm.data.income_budget}
                                        onChange={(e) => budgetForm.setData('income_budget', e.target.value)}
                                        className={inputClass}
                                    />
                                    {budgetForm.errors.income_budget && (
                                        <span className="text-destructive text-xs">{budgetForm.errors.income_budget}</span>
                                    )}
                                </label>
                            </div>
                            <label className="grid gap-1 text-sm">
                                <span className="text-muted-foreground">Notes (optional)</span>
                                <textarea
                                    rows={2}
                                    value={budgetForm.data.notes}
                                    onChange={(e) => budgetForm.setData('notes', e.target.value)}
                                    className={inputClass}
                                />
                            </label>
                            <div>
                                <button
                                    type="submit"
                                    disabled={budgetForm.processing}
                                    className="bg-primary text-primary-foreground rounded-xl px-4 py-2 text-sm font-medium disabled:opacity-50"
                                >
                                    Save budget
                                </button>
                            </div>
                        </form>
                    ) : (
                        <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <dt className="text-muted-foreground">Cost budget</dt>
                                <dd className="font-medium tabular-nums">{Number(budget.costBudget) ? money(budget.costBudget) : 'Not set'}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Expected income</dt>
                                <dd className="font-medium tabular-nums">{Number(budget.incomeBudget) ? money(budget.incomeBudget) : 'Not set'}</dd>
                            </div>
                            {budget.notes && <dd className="text-muted-foreground col-span-2 whitespace-pre-line">{budget.notes}</dd>}
                        </dl>
                    )}
                </section>

                <section className={`${card} p-5`}>
                    <h2 className="flex items-center gap-2 font-semibold">
                        <Receipt className="size-4" /> Bill this project
                    </h2>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Approved billable hours from HR timesheets and workspace time tracking that are not yet on an invoice. Give a rate per hour
                        for each person to bill; the invoice is raised as a draft for you to check and send.
                    </p>
                    {detail.unbilled.length === 0 ? (
                        <p className="text-muted-foreground mt-4 text-sm">No approved billable hours are waiting to be billed.</p>
                    ) : (
                        <form onSubmit={bill} className="mt-4 grid gap-4">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs tracking-wide uppercase">
                                    <tr>
                                        <th className="py-2 font-medium">Person</th>
                                        <th className="py-2 text-right font-medium">Hours</th>
                                        {canBill && <th className="py-2 text-right font-medium">Rate per hour</th>}
                                        {canBill && <th className="py-2 text-right font-medium">Amount</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {detail.unbilled.map((row) => (
                                        <tr key={row.key} className="border-border/60 border-t">
                                            <td className="py-2">
                                                {row.name}
                                                <span className="text-muted-foreground block text-xs">
                                                    Weeks from {row.from} to {row.to}
                                                </span>
                                            </td>
                                            <td className="py-2 text-right tabular-nums">{row.hours}</td>
                                            {canBill && (
                                                <td className="py-2 text-right">
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        aria-label={`Rate per hour for ${row.name}`}
                                                        value={billForm.data.rates[row.key]}
                                                        onChange={(e) =>
                                                            billForm.setData('rates', { ...billForm.data.rates, [row.key]: e.target.value })
                                                        }
                                                        className={`${inputClass} w-28 text-right`}
                                                    />
                                                    {billErrors[`rates.${row.key}`] && (
                                                        <span className="text-destructive block text-xs">{billErrors[`rates.${row.key}`]}</span>
                                                    )}
                                                </td>
                                            )}
                                            {canBill && (
                                                <td className="py-2 text-right tabular-nums">
                                                    {money(row.hours * (Number(billForm.data.rates[row.key]) || 0), true)}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                                {canBill && (
                                    <tfoot>
                                        <tr className="border-t font-semibold">
                                            <td className="py-2" colSpan={3}>
                                                Invoice total before tax
                                            </td>
                                            <td className="py-2 text-right tabular-nums">{money(billTotal)}</td>
                                        </tr>
                                    </tfoot>
                                )}
                            </table>
                            {canBill ? (
                                <>
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        <label className="grid gap-1 text-sm">
                                            <span className="text-muted-foreground">Customer</span>
                                            <select
                                                value={billForm.data.customer_id}
                                                onChange={(e) => billForm.setData('customer_id', e.target.value)}
                                                className={inputClass}
                                                required
                                            >
                                                <option value="">Choose a customer</option>
                                                {customers.map((customer) => (
                                                    <option key={customer.id} value={customer.id}>
                                                        {customer.name}
                                                        {customer.currency_code ? ` (${customer.currency_code})` : ''}
                                                    </option>
                                                ))}
                                            </select>
                                            {billErrors.customer_id && <span className="text-destructive text-xs">{billErrors.customer_id}</span>}
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            <span className="text-muted-foreground">Invoice date</span>
                                            <input
                                                type="date"
                                                value={billForm.data.invoice_date}
                                                onChange={(e) => billForm.setData('invoice_date', e.target.value)}
                                                className={inputClass}
                                                required
                                            />
                                            {billErrors.invoice_date && <span className="text-destructive text-xs">{billErrors.invoice_date}</span>}
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            <span className="text-muted-foreground">Income account</span>
                                            <select
                                                value={billForm.data.account_id}
                                                onChange={(e) => billForm.setData('account_id', e.target.value)}
                                                className={inputClass}
                                            >
                                                <option value="">Default sales account</option>
                                                {incomeAccounts.map((account) => (
                                                    <option key={account.id} value={account.id}>
                                                        {account.code} — {account.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    </div>
                                    {billErrors.rates && <p className="text-destructive text-sm">{billErrors.rates}</p>}
                                    <div>
                                        <button
                                            type="submit"
                                            disabled={billForm.processing || billTotal <= 0 || !billForm.data.customer_id}
                                            className="bg-primary text-primary-foreground rounded-xl px-4 py-2 text-sm font-medium disabled:opacity-50"
                                        >
                                            Raise draft invoice
                                        </button>
                                    </div>
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">Someone who manages invoicing can bill these hours.</p>
                            )}
                        </form>
                    )}

                    {detail.invoices.length > 0 && (
                        <div className="mt-6">
                            <h3 className="text-sm font-semibold">Invoices for this project</h3>
                            <ul className="mt-2 divide-y text-sm">
                                {detail.invoices.map((invoice) => (
                                    <li key={invoice.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                        <a href={route('erp.invoicing.show', invoice.id)} className="text-primary font-medium hover:underline">
                                            {invoice.number}
                                        </a>
                                        <span className="text-muted-foreground">
                                            {invoice.customer} · {invoice.date} · <span className="capitalize">{invoice.status}</span>
                                        </span>
                                        <span className="tabular-nums">
                                            {invoice.currency} {money(invoice.total)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </section>
            </div>

            <section className={card}>
                <h2 className="px-5 pt-5 font-semibold">Recent postings</h2>
                <div className="overflow-x-auto">
                    <table className="mt-3 w-full min-w-[720px] text-sm">
                        <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-medium">Date</th>
                                <th className="px-4 py-2.5 font-medium">Entry</th>
                                <th className="px-4 py-2.5 font-medium">Account</th>
                                <th className="px-4 py-2.5 font-medium">Description</th>
                                <th className="px-4 py-2.5 text-right font-medium">Debit</th>
                                <th className="px-4 py-2.5 text-right font-medium">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {detail.entries.map((entry, index) => (
                                <tr key={`${entry.entryId}-${index}`} className="border-border/60 border-t">
                                    <td className="px-4 py-2.5 whitespace-nowrap">{entry.date}</td>
                                    <td className="px-4 py-2.5">{entry.number}</td>
                                    <td className="px-4 py-2.5">{entry.account}</td>
                                    <td className="text-muted-foreground px-4 py-2.5">{entry.description}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums">{money(entry.debit, true)}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums">{money(entry.credit, true)}</td>
                                </tr>
                            ))}
                            {detail.entries.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                        Nothing posted to this project yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    );
}

function AccountTable({ title, lines, total, empty }: { title: string; lines: AccountLine[]; total: string; empty: string }) {
    return (
        <section className={card}>
            <h2 className="px-5 pt-5 font-semibold">{title}</h2>
            <table className="mt-3 w-full text-sm">
                <tbody>
                    {lines.map((line) => (
                        <tr key={line.code} className="border-border/60 border-t">
                            <td className="text-muted-foreground w-20 px-5 py-2.5">{line.code}</td>
                            <td className="py-2.5">{line.name}</td>
                            <td className="px-5 py-2.5 text-right tabular-nums">{money(line.amount)}</td>
                        </tr>
                    ))}
                    {lines.length === 0 && (
                        <tr>
                            <td colSpan={3} className="text-muted-foreground px-5 py-6 text-center">
                                {empty}
                            </td>
                        </tr>
                    )}
                </tbody>
                <tfoot>
                    <tr className="border-t font-semibold">
                        <td className="px-5 py-2.5" colSpan={2}>
                            Total {title.toLowerCase()}
                        </td>
                        <td className="px-5 py-2.5 text-right tabular-nums">{money(total)}</td>
                    </tr>
                </tfoot>
            </table>
        </section>
    );
}
