import { money, qty } from '@/components/erp/sales';
import { Package } from 'lucide-react';

export type RequisitionLineView = {
    id: number;
    item: string;
    description?: string | null;
    quantity: string;
    unit: string;
    estimated_unit_price: string;
    estimated_total: string;
    gl_account?: string | null;
    budget_line?: string | null;
};

const PRIORITY_TONES: Record<string, string> = {
    low: 'bg-slate-500/10 text-slate-600 ring-slate-500/20 dark:text-slate-300',
    normal: 'bg-sky-500/10 text-sky-700 ring-sky-500/25 dark:text-sky-300',
    high: 'bg-amber-500/15 text-amber-800 ring-amber-500/30 dark:text-amber-300',
    urgent: 'bg-rose-500/15 text-rose-700 ring-rose-500/30 dark:text-rose-300',
};

export function PriorityPill({ priority }: { priority: string }) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ${PRIORITY_TONES[priority] ?? PRIORITY_TONES.normal}`}
        >
            <span className={`h-1.5 w-1.5 rounded-full bg-current ${priority === 'urgent' ? 'animate-pulse' : ''}`} />
            {priority}
        </span>
    );
}

/** A requisition date ("2026-12-09") as "9 Dec 2026". */
export function readableDate(value: string | null | undefined): string {
    if (!value) return 'Not specified';
    const date = new Date(value.length === 10 ? `${value}T00:00:00` : value);
    return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}

/**
 * The requested items as the requester entered them. The requester, every approver
 * and the printed copy all read the same table.
 */
export function RequisitionLines({ lines, currency, total }: { lines: RequisitionLineView[]; currency: string; total: string }) {
    const showGl = lines.some((line) => line.gl_account || line.budget_line);
    const largest = Math.max(...lines.map((line) => Number(line.estimated_total)), 0);

    return (
        <div className="req-lines overflow-hidden rounded-2xl border">
            <ul className="divide-y sm:hidden">
                {lines.map((line, index) => (
                    <li key={line.id} className="flex items-start justify-between gap-3 px-4 py-3">
                        <div className="min-w-0">
                            <p className="font-medium">
                                <span className="text-muted-foreground mr-1.5 tabular-nums">{index + 1}.</span>
                                {line.item}
                            </p>
                            {line.description && <p className="text-muted-foreground text-xs">{line.description}</p>}
                            <p className="text-muted-foreground mt-0.5 text-xs tabular-nums">
                                {qty(line.quantity)} {line.unit} × {money(currency, line.estimated_unit_price)}
                            </p>
                        </div>
                        <span className="shrink-0 text-sm font-semibold tabular-nums">{money(currency, line.estimated_total)}</span>
                    </li>
                ))}
            </ul>
            <div className="hidden overflow-x-auto sm:block">
                <table className="w-full min-w-[600px] text-left text-sm">
                    <thead>
                        <tr className="text-muted-foreground text-xs tracking-wide uppercase">
                            <th className="w-10 px-4 py-3">#</th>
                            <th className="px-4 py-3">Item</th>
                            <th className="px-4 py-3 text-right">Quantity</th>
                            <th className="px-4 py-3 text-right">Unit price</th>
                            {showGl && <th className="px-4 py-3">GL / budget</th>}
                            <th className="px-4 py-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {lines.map((line, index) => {
                            const share = largest > 0 ? (Number(line.estimated_total) / largest) * 100 : 0;
                            return (
                                <tr key={line.id} className="req-line-row border-t" style={{ animationDelay: `${index * 45}ms` }}>
                                    <td className="text-muted-foreground px-4 py-3 tabular-nums">{index + 1}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <span className="bg-primary/10 text-primary hidden h-8 w-8 shrink-0 items-center justify-center rounded-lg sm:flex">
                                                <Package className="h-4 w-4" />
                                            </span>
                                            <div className="min-w-0">
                                                <p className="font-medium">{line.item}</p>
                                                {line.description && <p className="text-muted-foreground text-xs">{line.description}</p>}
                                                <div className="bg-muted mt-1.5 h-1 w-28 overflow-hidden rounded-full" aria-hidden>
                                                    <div className="req-share h-full rounded-full" style={{ width: `${share}%` }} />
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                        {qty(line.quantity)} <span className="text-muted-foreground">{line.unit}</span>
                                    </td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                        {money(currency, line.estimated_unit_price)}
                                    </td>
                                    {showGl && (
                                        <td className="px-4 py-3">
                                            {line.gl_account || '—'} / {line.budget_line || '—'}
                                        </td>
                                    )}
                                    <td className="px-4 py-3 text-right font-semibold whitespace-nowrap tabular-nums">
                                        {money(currency, line.estimated_total)}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            <div className="req-total-bar flex flex-wrap items-center justify-between gap-3 px-4 py-3.5">
                <span className="text-sm font-medium">
                    {lines.length} {lines.length === 1 ? 'item' : 'items'}
                </span>
                <span className="text-right">
                    <span className="text-muted-foreground mr-3 text-xs tracking-wide uppercase">Total</span>
                    <span className="text-xl font-bold tabular-nums">{money(currency, total)}</span>
                </span>
            </div>
        </div>
    );
}
