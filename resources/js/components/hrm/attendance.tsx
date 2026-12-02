/** Shared bits for the clock-in / clock-out attendance pages. */

export type AttendanceDay = {
    date: string;
    weekday: string;
    status: string;
    in: string | null;
    out: string | null;
    punches: number;
    worked_minutes: number;
    late_minutes: number;
    early_minutes: number;
    overtime_minutes: number;
    scheduled: boolean;
    note: string | null;
};

export type AttendanceTotals = {
    scheduled_days: number;
    present_days: number;
    absent_days: number;
    late_days: number;
    late_minutes: number;
    early_minutes: number;
    missing_out_days: number;
    leave_days: number;
    worked_minutes: number;
    overtime_minutes: number;
};

export type AttendancePerson = {
    id: number;
    employee_number: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    department: string | null;
};

export const STATUS_LABELS: Record<string, string> = {
    present: 'Present',
    late: 'Late',
    at_work: 'At work',
    missing_out: 'No clock-out',
    absent: 'Absent',
    not_yet: 'Not in yet',
    leave: 'On leave',
    holiday: 'Public holiday',
    off: 'Day off',
    upcoming: 'Upcoming',
};

const STATUS_COLORS: Record<string, string> = {
    present: 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300',
    late: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300',
    at_work: 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300',
    missing_out: 'bg-orange-100 text-orange-900 dark:bg-orange-500/15 dark:text-orange-300',
    absent: 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
    leave: 'bg-violet-100 text-violet-800 dark:bg-violet-500/15 dark:text-violet-300',
    holiday: 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300',
};

export function AttendanceBadge({ status }: { status: string }) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-black/5 ring-inset ${STATUS_COLORS[status] ?? 'bg-muted text-muted-foreground'}`}
        >
            <span aria-hidden className="size-1.5 rounded-full bg-current opacity-70" />
            {STATUS_LABELS[status] ?? status}
        </span>
    );
}

/** 485 -> "8h 05m"; 0 -> "—". */
export function hours(minutes: number): string {
    if (!minutes) return '—';
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h > 0 ? `${h}h ${String(m).padStart(2, '0')}m` : `${m}m`;
}

export function shiftDate(date: string, days: number): string {
    const d = new Date(`${date}T12:00:00`);
    d.setDate(d.getDate() + days);
    return d.toISOString().slice(0, 10);
}

export function shiftMonth(month: string, months: number): string {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(y, m - 1 + months, 1, 12);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

export function longDate(date: string): string {
    return new Date(`${date}T12:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

export function monthLabel(month: string): string {
    return new Date(`${month}-01T12:00:00`).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
}
