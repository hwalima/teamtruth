import { inputClass } from '@/components/accounting/project-finance';
import type { ReactNode } from 'react';

export type Account = { id: number; code: string; name: string; account_type?: string };

export const buttonClass = 'bg-primary text-primary-foreground rounded-xl px-4 py-2 text-sm font-medium disabled:opacity-50';
export const ghostButtonClass = 'border-border/70 hover:bg-muted rounded-lg border px-3 py-1.5 text-sm font-medium';

export function Field({ label, error, hint, children }: { label: string; error?: string; hint?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm">
            <span className="text-muted-foreground">{label}</span>
            {children}
            {hint && !error && <span className="text-muted-foreground text-xs">{hint}</span>}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}

export function AccountSelect({
    value,
    onChange,
    accounts,
    placeholder,
    required,
}: {
    value: string;
    onChange: (value: string) => void;
    accounts: Account[];
    placeholder: string;
    required?: boolean;
}) {
    return (
        <select value={value} onChange={(e) => onChange(e.target.value)} className={inputClass} required={required}>
            <option value="">{placeholder}</option>
            {accounts.map((account) => (
                <option key={account.id} value={account.id}>
                    {account.code} — {account.name}
                </option>
            ))}
        </select>
    );
}

const STATUS: Record<string, { label: string; className: string }> = {
    active: { label: 'In use', className: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' },
    sold: { label: 'Sold', className: 'bg-sky-50 text-sky-700 dark:bg-sky-500/10 dark:text-sky-300' },
    written_off: { label: 'Written off', className: 'bg-muted text-muted-foreground' },
};

export function StatusBadge({ status }: { status: string }) {
    const meta = STATUS[status] ?? { label: status, className: 'bg-muted text-muted-foreground' };
    return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${meta.className}`}>{meta.label}</span>;
}

/** "2026-05" → "May 2026". */
export function monthLabel(month: string | null | undefined) {
    if (!month) return '';
    const [year, m] = month.split('-').map(Number);
    return new Date(year, m - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' });
}

export function monthRange(from: string, to: string) {
    return from === to ? monthLabel(from) : `${monthLabel(from)} – ${monthLabel(to)}`;
}
