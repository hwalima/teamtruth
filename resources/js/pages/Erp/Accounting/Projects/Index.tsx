import { BudgetMeter, card, inputClass, money, Stat } from '@/components/accounting/project-finance';
import { Link, router } from '@inertiajs/react';
import { FolderOpen } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type Row = {
    id: number;
    title: string;
    status: string | null;
    costBudget: string;
    incomeBudget: string;
    income: string;
    costs: string;
    profit: string;
    unbilledHours: number;
    billedHours: number;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    workspaceLinked: boolean;
    filters: { from: string | null; to: string | null };
    rows: Row[];
    totals: { costBudget: string; incomeBudget: string; income: string; costs: string; profit: string };
};

export default function ProjectFinanceIndex({ company, workspaceLinked, filters, rows, totals }: Props) {
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');
    const apply = (next: { from: string; to: string }) =>
        router.get(
            route('erp.accounting.projects.index'),
            { ...(next.from ? { from: next.from } : {}), ...(next.to ? { to: next.to } : {}) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const unbilled = rows.reduce((sum, row) => sum + row.unbilledHours, 0);
    const currency = company.default_currency;

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">
                        <Link href={route('erp.accounting.index')} className="hover:underline">
                            Finance & Accounting
                        </Link>{' '}
                        · {company.name}
                    </p>
                    <h1 className="text-2xl font-semibold">Project profitability</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Income and costs posted to each project, against the budget finance set for it. Tag a project on journal lines, vendor bills
                        and invoices to have them counted here.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <label className="text-muted-foreground text-sm" htmlFor="from">
                        From
                    </label>
                    <input
                        id="from"
                        type="date"
                        value={from}
                        onChange={(e) => {
                            setFrom(e.target.value);
                            apply({ from: e.target.value, to });
                        }}
                        className={inputClass}
                    />
                    <label className="text-muted-foreground text-sm" htmlFor="to">
                        To
                    </label>
                    <input
                        id="to"
                        type="date"
                        value={to}
                        onChange={(e) => {
                            setTo(e.target.value);
                            apply({ from, to: e.target.value });
                        }}
                        className={inputClass}
                    />
                    {(from || to) && (
                        <button
                            type="button"
                            onClick={() => {
                                setFrom('');
                                setTo('');
                                apply({ from: '', to: '' });
                            }}
                            className="border-border/70 hover:bg-muted rounded-lg border px-2.5 py-1.5 text-xs font-medium"
                        >
                            All time
                        </button>
                    )}
                </div>
            </header>

            {!workspaceLinked ? (
                <div className={`${card} text-muted-foreground p-8 text-center text-sm`}>
                    This company is not linked to a project workspace yet. Link one under company settings to track project finance.
                </div>
            ) : (
                <>
                    <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <Stat label={`Income (${currency})`} value={money(totals.income)} />
                        <Stat label={`Costs (${currency})`} value={money(totals.costs)} />
                        <Stat label={`Profit (${currency})`} value={money(totals.profit)} tone={Number(totals.profit) < 0 ? 'warn' : 'default'} />
                        <Stat label="Billable hours not yet invoiced" value={unbilled.toLocaleString(undefined, { maximumFractionDigits: 2 })} />
                    </section>

                    <section className={card}>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] text-sm">
                                <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Project</th>
                                        <th className="px-4 py-3 text-right font-medium">Income</th>
                                        <th className="px-4 py-3 text-right font-medium">Costs</th>
                                        <th className="px-4 py-3 text-right font-medium">Profit</th>
                                        <th className="px-4 py-3 font-medium">Costs against budget</th>
                                        <th className="px-4 py-3 text-right font-medium">Unbilled hours</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr key={row.id} className="border-border/60 hover:bg-muted/30 border-t">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={route('erp.accounting.projects.show', row.id)}
                                                    className="text-primary font-medium hover:underline"
                                                >
                                                    {row.title}
                                                </Link>
                                                {row.status && (
                                                    <span className="text-muted-foreground block text-xs capitalize">
                                                        {row.status.replaceAll('_', ' ')}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(row.income, true)}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(row.costs, true)}</td>
                                            <td
                                                className={`px-4 py-3 text-right font-medium tabular-nums ${Number(row.profit) < 0 ? 'text-rose-600 dark:text-rose-400' : ''}`}
                                            >
                                                {money(row.profit, true)}
                                            </td>
                                            <td className="px-4 py-3">
                                                <BudgetMeter spent={row.costs} budget={row.costBudget} />
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">{row.unbilledHours ? row.unbilledHours : ''}</td>
                                        </tr>
                                    ))}
                                    {rows.length === 0 && (
                                        <tr>
                                            <td colSpan={6} className="text-muted-foreground px-4 py-10 text-center">
                                                <FolderOpen className="mx-auto mb-2 size-6 opacity-60" />
                                                No projects in the linked workspace yet.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                                {rows.length > 0 && (
                                    <tfoot>
                                        <tr className="border-t font-semibold">
                                            <td className="px-4 py-3">Total</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(totals.income)}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(totals.costs)}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{money(totals.profit)}</td>
                                            <td className="px-4 py-3">
                                                <BudgetMeter spent={totals.costs} budget={totals.costBudget} />
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">
                                                {unbilled ? unbilled.toLocaleString(undefined, { maximumFractionDigits: 2 }) : ''}
                                            </td>
                                        </tr>
                                    </tfoot>
                                )}
                            </table>
                        </div>
                    </section>
                </>
            )}
        </main>
    );
}
