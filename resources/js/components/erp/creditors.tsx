export type CreditorRow = {
    id: number;
    name: string;
    category: string;
    service: string | null;
    project: string | null;
    service_dates: string | null;
    currency: string;
    vendor: { id: number; name: string } | null;
    owed: number;
    paid: number;
    balance: number;
    arrears: number;
    next_due: string | null;
    next_amount: number | null;
    instalments: number;
    instalments_left: number;
    status: 'settled' | 'overdue' | 'on_track' | 'due' | 'open';
    notes: string | null;
    last_paid_on: string | null;
    bills: boolean;
};

export type Totals = Record<string, { owed: number; paid: number; balance: number; arrears: number; count: number }>;

export const money = (amount: number) => amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export const inputClass = 'border-input bg-background min-h-10 w-full rounded-xl border px-3 text-sm';

export const instalmentStatus: Record<string, { label: string; className: string }> = {
    paid: { label: 'Paid', className: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' },
    part_paid: { label: 'Part-paid', className: 'bg-amber-500/10 text-amber-700 dark:text-amber-400' },
    part_paid_overdue: { label: 'Part-paid, overdue', className: 'bg-rose-500/10 text-rose-700 dark:text-rose-400' },
    overdue: { label: 'Overdue', className: 'bg-rose-500/10 text-rose-700 dark:text-rose-400' },
    due_soon: { label: 'Due soon', className: 'bg-amber-500/10 text-amber-700 dark:text-amber-400' },
    upcoming: { label: 'Upcoming', className: 'bg-muted text-muted-foreground' },
};

export function StatusBadge({ row }: { row: CreditorRow }) {
    const [label, className] = (() => {
        switch (row.status) {
            case 'settled':
                return ['Paid in full', 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'];
            case 'overdue':
                return ['Overdue', 'bg-rose-500/10 text-rose-700 dark:text-rose-400'];
            case 'on_track':
                return [`${row.instalments_left} of ${row.instalments} left`, 'bg-sky-500/10 text-sky-700 dark:text-sky-400'];
            case 'due':
                return ['Due', 'bg-amber-500/10 text-amber-700 dark:text-amber-400'];
            default:
                return ['Owing', 'bg-muted text-muted-foreground'];
        }
    })();
    return <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ${className}`}>{label}</span>;
}
