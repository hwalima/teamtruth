import { buttonClass, ghostButtonClass, monthLabel, monthRange } from '@/components/accounting/fixed-assets';
import { card, inputClass, money } from '@/components/accounting/project-finance';
import { Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type PreviewRow = { id: number; code: string; name: string; category: string | null; from: string; to: string; months: number; amount: string };
type Run = { id: number; month: string; total: string; assets: number; entry: string | null; by: string | null; at: string | null };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    month: string;
    alreadyRun: boolean;
    preview: PreviewRow[];
    previewTotal: string;
    runs: Run[];
    canManage: boolean;
};

export default function Depreciation({ company, month, alreadyRun, preview, previewTotal, runs, canManage }: Props) {
    const form = useForm({ month });
    const run = (event: FormEvent) => {
        event.preventDefault();
        if (!confirm(`Post depreciation of ${money(previewTotal)} up to ${monthLabel(month)}?`)) return;
        form.setData('month', month);
        form.post(route('erp.accounting.depreciation.run'), { preserveScroll: true });
    };
    const undo = (target: Run) => {
        if (!confirm(`Reverse the depreciation posted for ${monthLabel(target.month)}?`)) return;
        router.delete(route('erp.accounting.depreciation.undo', target.id), { preserveScroll: true });
    };

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">
                        <Link href={route('erp.accounting.assets.index')} className="hover:underline">
                            Fixed assets
                        </Link>{' '}
                        · {company.name}
                    </p>
                    <h1 className="text-2xl font-semibold">Depreciation</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Charge each month&apos;s depreciation in one journal entry. A run catches up any months not yet charged, so a missed month is
                        never lost.
                    </p>
                </div>
                <label className="grid gap-1 text-sm">
                    <span className="text-muted-foreground">Up to the end of</span>
                    <input
                        type="month"
                        value={month}
                        onChange={(e) =>
                            e.target.value &&
                            router.get(route('erp.accounting.depreciation.index'), { month: e.target.value }, { preserveScroll: true })
                        }
                        className={inputClass}
                    />
                </label>
            </header>

            <section className={card}>
                <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                    <h2 className="font-semibold">Due up to {monthLabel(month)}</h2>
                    {canManage && preview.length > 0 && (
                        <form onSubmit={run}>
                            <button type="submit" disabled={form.processing} className={buttonClass}>
                                Post {money(previewTotal)}
                            </button>
                        </form>
                    )}
                </div>
                {form.errors.month && <p className="text-destructive px-4 pt-3 text-sm">{form.errors.month}</p>}
                {alreadyRun ? (
                    <p className="text-muted-foreground p-4 text-sm">Depreciation has already been posted for this month. Pick a later month.</p>
                ) : preview.length === 0 ? (
                    <p className="text-muted-foreground p-4 text-sm">No asset has depreciation due up to this month.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground bg-muted/40 text-left text-xs tracking-wide uppercase">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Asset</th>
                                    <th className="px-4 py-2 font-medium">Category</th>
                                    <th className="px-4 py-2 font-medium">Months</th>
                                    <th className="px-4 py-2 text-right font-medium">Charge</th>
                                </tr>
                            </thead>
                            <tbody>
                                {preview.map((row) => (
                                    <tr key={row.id} className="border-border/60 border-t">
                                        <td className="px-4 py-2">
                                            <Link href={route('erp.accounting.assets.show', row.id)} className="text-primary hover:underline">
                                                {row.name}
                                            </Link>
                                            <span className="text-muted-foreground block text-xs">{row.code}</span>
                                        </td>
                                        <td className="px-4 py-2">{row.category}</td>
                                        <td className="px-4 py-2">
                                            {monthRange(row.from, row.to)}
                                            {row.months > 1 && <span className="text-muted-foreground"> ({row.months} months)</span>}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">{money(row.amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t font-semibold">
                                    <td className="px-4 py-2" colSpan={3}>
                                        Total
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(previewTotal)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                )}
            </section>

            <section className={card}>
                <h2 className="border-b p-4 font-semibold">Posted runs</h2>
                {runs.length === 0 ? (
                    <p className="text-muted-foreground p-4 text-sm">No depreciation posted yet.</p>
                ) : (
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground bg-muted/40 text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-2 font-medium">Up to</th>
                                <th className="px-4 py-2 font-medium">Entry</th>
                                <th className="px-4 py-2 font-medium">Assets</th>
                                <th className="px-4 py-2 font-medium">Posted by</th>
                                <th className="px-4 py-2 text-right font-medium">Total</th>
                                {canManage && <th className="px-4 py-2" />}
                            </tr>
                        </thead>
                        <tbody>
                            {runs.map((item, index) => (
                                <tr key={item.id} className="border-border/60 border-t">
                                    <td className="px-4 py-2">{monthLabel(item.month)}</td>
                                    <td className="px-4 py-2 tabular-nums">{item.entry}</td>
                                    <td className="px-4 py-2 tabular-nums">{item.assets}</td>
                                    <td className="text-muted-foreground px-4 py-2">
                                        {item.by}
                                        {item.at && <span className="block text-xs">{item.at}</span>}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(item.total)}</td>
                                    {canManage && (
                                        <td className="px-4 py-2 text-right">
                                            {index === 0 && (
                                                <button type="button" onClick={() => undo(item)} className={ghostButtonClass}>
                                                    Undo
                                                </button>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </main>
    );
}
