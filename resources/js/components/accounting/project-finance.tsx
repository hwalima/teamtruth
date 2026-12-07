export const inputClass =
    'border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 rounded-xl border px-3 py-2 text-sm shadow-sm transition outline-none focus:ring-4';
export const card = 'bg-card/70 overflow-hidden rounded-xl border shadow-[0_8px_32px_rgba(0,26,77,0.06)]';

/** 1234.5 → "1,234.50"; negatives in brackets, as accountants write them. */
export function money(value: string | number, blankZero = false) {
    const amount = Number(value);
    if (blankZero && amount === 0) return '';
    const text = Math.abs(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return amount < 0 ? `(${text})` : text;
}

export function Stat({ label, value, tone = 'default' }: { label: string; value: string; tone?: 'default' | 'warn' }) {
    return (
        <div
            className={`rounded-xl border p-4 ${tone === 'warn' ? 'border-amber-300/60 bg-amber-50 dark:border-amber-500/30 dark:bg-amber-500/10' : 'bg-card/70'}`}
        >
            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums">{value}</p>
        </div>
    );
}

/** How much of a budget is used, with the figure in words so it never relies on colour alone. */
export function BudgetMeter({ spent, budget }: { spent: string; budget: string }) {
    const limit = Number(budget);
    if (!limit) {
        return <span className="text-muted-foreground text-xs">No budget set</span>;
    }
    const used = Math.max(0, Number(spent)) / limit;
    const over = used > 1;
    return (
        <div className="min-w-[140px]">
            <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                <div className={`h-full rounded-full ${over ? 'bg-rose-500' : 'bg-primary'}`} style={{ width: `${Math.min(used, 1) * 100}%` }} />
            </div>
            <p className={`mt-1 text-xs tabular-nums ${over ? 'font-medium text-rose-600 dark:text-rose-400' : 'text-muted-foreground'}`}>
                {Math.round(used * 100)}% of {money(limit)}
                {over ? ' · over budget' : ''}
            </p>
        </div>
    );
}
