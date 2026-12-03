import { StatusBadge } from '@/components/hrm/ui';

/** Shared bits for the payroll pages. */

export function money(value: string | number | null | undefined): string {
    const n = Number(value ?? 0);
    return n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function PayRunBadge({ status, statuses }: { status: string; statuses: Record<string, string> }) {
    return <StatusBadge value={status === 'posted' ? 'completed' : status} label={statuses[status] ?? status} />;
}

export function PayBasisBadge({ basis }: { basis: string }) {
    return basis === 'attendance' ? (
        <span className="inline-flex rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-800 dark:bg-blue-500/15 dark:text-blue-300">
            By attendance
        </span>
    ) : (
        <span className="bg-muted text-muted-foreground inline-flex rounded-full px-2 py-0.5 text-xs font-medium">Fixed salary</span>
    );
}
