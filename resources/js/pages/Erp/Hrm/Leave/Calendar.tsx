import { Card, Empty, Page, Select, StatusBadge, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ChevronLeft, ChevronRight, FileDown, Plus, UsersRound } from 'lucide-react';
import { useMemo, useState } from 'react';
import { route } from 'ziggy-js';

type Entry = {
    id: number;
    employee: string;
    department: string | null;
    type: string;
    color: string;
    start: string;
    end: string;
    days: number;
    status: string;
    mine: boolean;
    href: string | null;
};

type Warning = {
    date: string;
    kind: 'short' | 'clash';
    department_id: number;
    department: string;
    away: { employee_id: number; name: string; pending: boolean }[];
    staff: number;
    left: number;
    minimum: number | null;
};

type Props = {
    company: { name: string };
    view: 'month' | 'week';
    anchor: string;
    range: { start: string; end: string };
    entries: Entry[];
    holidays: { date: string; name: string }[];
    departments: { value: number; label: string }[];
    departmentId: number | null;
    scope: 'all' | 'department' | 'self' | 'none';
    scopeLabel: string | null;
    awayToday: string[];
    canRequest: boolean;
    warnings: Warning[];
};

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const MONTH_CELL_LIMIT = 3;
const WARNING_LIST_LIMIT = 8;

const warningText = (w: Warning) =>
    w.kind === 'short'
        ? `${w.department}: ${w.left} of ${w.staff} left at work, minimum ${w.minimum}`
        : `${w.department}: ${w.away.length} people away at once`;

/** A warning keeps its icon and words, so it never relies on colour alone. */
function WarningMark({ warnings }: { warnings: Warning[] }) {
    if (warnings.length === 0) return null;
    const short = warnings.some((w) => w.kind === 'short');
    const Icon = short ? AlertTriangle : UsersRound;
    return (
        <span
            className={`inline-flex items-center gap-0.5 rounded px-1 text-[11px] font-semibold ${short ? 'bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'}`}
            title={warnings.map(warningText).join('\n')}
        >
            <Icon className="size-3" aria-hidden />
            {short ? 'Short' : 'Clash'}
        </span>
    );
}

/** Dates are handled as plain YYYY-MM-DD strings in UTC so no time zone can shift a day. */
const toDate = (value: string) => new Date(`${value}T00:00:00Z`);
const toKey = (date: Date) => date.toISOString().slice(0, 10);
const addDays = (value: string, days: number) => {
    const date = toDate(value);
    date.setUTCDate(date.getUTCDate() + days);
    return toKey(date);
};
const addMonths = (value: string, months: number) => {
    const date = toDate(value);
    return toKey(new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + months, 1)));
};
const format = (value: string, options: Intl.DateTimeFormatOptions) => toDate(value).toLocaleDateString(undefined, { timeZone: 'UTC', ...options });
const todayKey = () => {
    const now = new Date();
    return toKey(new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())));
};

export default function LeaveCalendar(props: Props) {
    const [selected, setSelected] = useState<string | null>(null);
    const today = todayKey();

    const days = useMemo(() => {
        const list: string[] = [];
        for (let day = props.range.start; day <= props.range.end; day = addDays(day, 1)) list.push(day);
        return list;
    }, [props.range.start, props.range.end]);

    const holidayOn = useMemo(() => new Map(props.holidays.map((h) => [h.date, h.name])), [props.holidays]);
    const entriesOn = (day: string) => props.entries.filter((e) => e.start <= day && e.end >= day);
    const warningsOn = (day: string) => props.warnings.filter((w) => w.date === day);
    const shortDays = new Set(props.warnings.filter((w) => w.kind === 'short').map((w) => w.date)).size;
    const clashDays = new Set(props.warnings.filter((w) => w.kind === 'clash').map((w) => w.date)).size;
    const anchorMonth = props.anchor.slice(0, 7);
    const types = useMemo(() => {
        const seen = new Map<string, string>();
        props.entries.forEach((e) => seen.set(e.type, e.color));
        return [...seen.entries()];
    }, [props.entries]);

    const go = (changes: { view?: 'month' | 'week'; date?: string; department_id?: string | number | null }) => {
        const next = { view: props.view, date: props.anchor, department_id: props.departmentId ?? '', ...changes };
        setSelected(null);
        router.get(
            route('erp.hrm.leave.calendar'),
            Object.fromEntries(Object.entries(next).filter(([, v]) => v !== '' && v !== null && v !== undefined)),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const step = (direction: 1 | -1) =>
        go({ date: props.view === 'week' ? addDays(props.anchor, 7 * direction) : addMonths(props.anchor, direction) });

    const heading =
        props.view === 'week'
            ? `${format(props.range.start, { day: 'numeric', month: 'short' })} – ${format(props.range.end, { day: 'numeric', month: 'short', year: 'numeric' })}`
            : format(`${anchorMonth}-01`, { month: 'long', year: 'numeric' });

    const subtitle =
        props.scope === 'all'
            ? `Approved and pending leave for everyone · ${props.company.name}`
            : props.scope === 'department'
              ? `Who is away in ${props.scopeLabel ?? 'your department'} · ${props.company.name}`
              : props.scope === 'self'
                ? `Your own leave · ${props.company.name}`
                : props.company.name;

    const chip = (entry: Entry, compact: boolean) => {
        const pending = entry.status !== 'approved';
        const body = (
            <span
                className={`block truncate rounded-md px-1.5 py-0.5 text-xs ${pending ? 'bg-background border border-dashed border-muted-foreground/60 italic text-muted-foreground' : 'bg-muted/60'} ${entry.mine ? 'font-semibold' : ''}`}
                style={{ borderLeft: `3px solid ${entry.color}` }}
                title={`${entry.employee} · ${entry.type}${pending ? ' (waiting for approval)' : ''}`}
            >
                {entry.employee}
                {!compact && <span className="text-muted-foreground"> · {entry.type}</span>}
            </span>
        );
        return <span key={entry.id} className="block">{body}</span>;
    };

    const selectedEntries = selected ? entriesOn(selected) : [];
    const pdfQuery = {
        view: props.view,
        date: props.anchor,
        ...(props.departmentId ? { department_id: props.departmentId } : {}),
    };

    return (
        <Page
            title="Leave calendar"
            subtitle={subtitle}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {props.scope !== 'none' && (
                        <a
                            href={route('erp.hrm.leave.calendar.pdf', pdfQuery)}
                            target="_blank"
                            rel="noopener"
                            className={`${secondaryButton} gap-1.5`}
                            title="Open this month or week as a printable PDF"
                        >
                            <FileDown className="size-4" /> Export PDF
                        </a>
                    )}
                    {props.canRequest && (
                        <Link href={route('erp.hrm.leave.requests.create')} className={`${primaryButton} gap-1.5`}>
                            <Plus className="size-4" /> Request leave
                        </Link>
                    )}
                </div>
            }
        >
            {props.scope === 'none' ? (
                <Empty>Your user is not linked to an employee record, so there is no team to show. Ask HR to link your employee file to your login.</Empty>
            ) : (
                <>
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-1">
                            <button type="button" onClick={() => step(-1)} className={`${secondaryButton} px-2.5`} aria-label="Previous">
                                <ChevronLeft className="size-4" />
                            </button>
                            <button type="button" onClick={() => go({ date: today })} className={secondaryButton}>
                                Today
                            </button>
                            <button type="button" onClick={() => step(1)} className={`${secondaryButton} px-2.5`} aria-label="Next">
                                <ChevronRight className="size-4" />
                            </button>
                        </div>
                        <h2 className="mr-auto min-w-40 text-lg font-semibold">{heading}</h2>
                        <div className="bg-muted/50 inline-flex rounded-xl p-1" role="tablist">
                            {(['month', 'week'] as const).map((view) => (
                                <button
                                    key={view}
                                    type="button"
                                    role="tab"
                                    aria-selected={props.view === view}
                                    onClick={() => go({ view })}
                                    className={`rounded-lg px-3 py-1.5 text-sm font-medium capitalize transition ${props.view === view ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                                >
                                    {view}
                                </button>
                            ))}
                        </div>
                        {props.departments.length > 0 && (
                            <div className="w-full sm:w-56">
                                <Select
                                    value={props.departmentId ?? ''}
                                    onChange={(value) => go({ department_id: value })}
                                    options={props.departments}
                                    placeholder="All departments"
                                />
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                        <span>
                            <span className="text-muted-foreground">Away today: </span>
                            {props.awayToday.length ? props.awayToday.join(', ') : 'nobody'}
                        </span>
                        {types.map(([type, color]) => (
                            <span key={type} className="inline-flex items-center gap-1.5">
                                <span aria-hidden className="size-2.5 rounded-sm" style={{ backgroundColor: color }} />
                                {type}
                            </span>
                        ))}
                        <span className="inline-flex items-center gap-1.5">
                            <span aria-hidden className="h-2.5 w-4 rounded-sm border border-dashed border-muted-foreground/70" />
                            Waiting for approval
                        </span>
                        {props.holidays.length > 0 && (
                            <span className="inline-flex items-center gap-1.5">
                                <span aria-hidden className="size-2.5 rounded-sm bg-amber-300 dark:bg-amber-500" />
                                Public holiday
                            </span>
                        )}
                    </div>

                    {props.warnings.length > 0 && (
                        <Card>
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm font-medium">
                                {shortDays > 0 && (
                                    <span className="inline-flex items-center gap-1.5 text-red-800 dark:text-red-300">
                                        <AlertTriangle className="size-4" aria-hidden />
                                        Short-staffed on {shortDays} working {shortDays === 1 ? 'day' : 'days'}
                                    </span>
                                )}
                                {clashDays > 0 && (
                                    <span className="inline-flex items-center gap-1.5 text-amber-900 dark:text-amber-300">
                                        <UsersRound className="size-4" aria-hidden />
                                        Leave clashes on {clashDays} working {clashDays === 1 ? 'day' : 'days'}
                                    </span>
                                )}
                            </div>
                            <ul className="text-muted-foreground space-y-0.5 text-sm">
                                {props.warnings.slice(0, WARNING_LIST_LIMIT).map((w) => (
                                    <li key={`${w.date}-${w.department_id}`}>
                                        <button type="button" onClick={() => setSelected(w.date)} className="hover:text-foreground text-left hover:underline">
                                            <span className="text-foreground font-medium">{format(w.date, { weekday: 'short', day: 'numeric', month: 'short' })}</span> ·{' '}
                                            {warningText(w)} ({w.away.map((a) => a.name).join(', ')})
                                        </button>
                                    </li>
                                ))}
                                {props.warnings.length > WARNING_LIST_LIMIT && <li>and {props.warnings.length - WARNING_LIST_LIMIT} more; click a day to see its warnings.</li>}
                            </ul>
                            <p className="text-muted-foreground text-xs">
                                Counts approved and pending leave on working days. A clash is two or more people from one department away on the same day;
                                short-staffed means fewer people at work than the department's minimum (set it on Organization → Departments).
                            </p>
                        </Card>
                    )}

                    {/* Grid: tablets and up */}
                    <div className="hidden overflow-hidden rounded-2xl border sm:block">
                        <div className="bg-muted/40 grid grid-cols-7 text-xs font-medium">
                            {WEEKDAYS.map((d) => (
                                <div key={d} className="px-2 py-2">
                                    {d}
                                </div>
                            ))}
                        </div>
                        <div className="grid grid-cols-7">
                            {days.map((day) => {
                                const list = entriesOn(day);
                                const holiday = holidayOn.get(day);
                                const outside = props.view === 'month' && day.slice(0, 7) !== anchorMonth;
                                const weekend = [0, 6].includes(toDate(day).getUTCDay());
                                const limit = props.view === 'month' ? MONTH_CELL_LIMIT : list.length;
                                return (
                                    <button
                                        key={day}
                                        type="button"
                                        onClick={() => setSelected(selected === day ? null : day)}
                                        className={`flex flex-col gap-1 border-t border-l p-1.5 text-left align-top transition [&:nth-child(7n+1)]:border-l-0 ${
                                            props.view === 'month' ? 'min-h-28' : 'min-h-64'
                                        } ${outside ? 'text-muted-foreground bg-muted/20' : weekend ? 'bg-muted/10' : ''} ${
                                            holiday ? 'bg-amber-50 dark:bg-amber-950/30' : ''
                                        } ${selected === day ? 'ring-primary ring-2 ring-inset' : 'hover:bg-muted/30'}`}
                                    >
                                        <span className="flex items-center justify-between gap-1">
                                            <span
                                                className={`inline-flex size-6 items-center justify-center rounded-full text-xs ${day === today ? 'bg-primary text-primary-foreground font-semibold' : ''}`}
                                            >
                                                {toDate(day).getUTCDate()}
                                            </span>
                                            {holiday && <span className="truncate text-[11px] font-medium text-amber-800 dark:text-amber-300">{holiday}</span>}
                                            <WarningMark warnings={warningsOn(day)} />
                                        </span>
                                        <span className="block space-y-1">{list.slice(0, limit).map((e) => chip(e, props.view === 'month'))}</span>
                                        {list.length > limit && <span className="text-muted-foreground text-xs">+{list.length - limit} more</span>}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* List: phones */}
                    <div className="space-y-2 sm:hidden">
                        {days
                            .filter(
                                (day) =>
                                    (props.view === 'week' || day.slice(0, 7) === anchorMonth) &&
                                    (entriesOn(day).length > 0 || holidayOn.has(day) || warningsOn(day).length > 0),
                            )
                            .map((day) => (
                                <Card key={day} className="!space-y-2 !p-3">
                                    <div className="flex items-center justify-between text-sm font-semibold">
                                        {format(day, { weekday: 'short', day: 'numeric', month: 'short' })}
                                        {holidayOn.get(day) && <span className="text-xs text-amber-800 dark:text-amber-300">{holidayOn.get(day)}</span>}
                                        <WarningMark warnings={warningsOn(day)} />
                                    </div>
                                    <div className="space-y-1">{entriesOn(day).map((e) => chip(e, false))}</div>
                                </Card>
                            ))}
                        {props.entries.length === 0 && props.holidays.length === 0 && <Empty>Nobody is away in this period.</Empty>}
                    </div>

                    {selected && (
                        <Card title={format(selected, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}>
                            {holidayOn.get(selected) && <p className="text-sm text-amber-800 dark:text-amber-300">Public holiday: {holidayOn.get(selected)}</p>}
                            {warningsOn(selected).map((w) => (
                                <p
                                    key={w.department_id}
                                    className={`inline-flex w-full items-start gap-1.5 text-sm ${w.kind === 'short' ? 'text-red-800 dark:text-red-300' : 'text-amber-900 dark:text-amber-300'}`}
                                >
                                    {w.kind === 'short' ? <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden /> : <UsersRound className="mt-0.5 size-4 shrink-0" aria-hidden />}
                                    <span>
                                        {w.kind === 'short' ? 'Short-staffed' : 'Leave clash'} · {warningText(w)}
                                    </span>
                                </p>
                            ))}
                            {selectedEntries.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Nobody is away on this day.</p>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/40 text-left">
                                            <tr>
                                                <th className="px-4 py-2 font-medium">Employee</th>
                                                <th className="px-4 py-2 font-medium">Leave</th>
                                                <th className="px-4 py-2 font-medium">Dates</th>
                                                <th className="px-4 py-2 font-medium">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {selectedEntries.map((e) => (
                                                <tr key={e.id} className="border-t">
                                                    <td className="px-4 py-2">
                                                        {e.href ? (
                                                            <Link href={e.href} className="text-primary font-medium hover:underline">
                                                                {e.employee}
                                                            </Link>
                                                        ) : (
                                                            <span className="font-medium">{e.employee}</span>
                                                        )}
                                                        {e.department && <div className="text-muted-foreground text-xs">{e.department}</div>}
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        <span className="inline-flex items-center gap-1.5">
                                                            <span aria-hidden className="size-2.5 rounded-sm" style={{ backgroundColor: e.color }} />
                                                            {e.type}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-2 whitespace-nowrap">
                                                        {format(e.start, { day: 'numeric', month: 'short' })}
                                                        {e.end !== e.start && ` – ${format(e.end, { day: 'numeric', month: 'short' })}`}
                                                        <span className="text-muted-foreground"> · {e.days} {e.days === 1 ? 'day' : 'days'}</span>
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        <StatusBadge value={e.status} label={e.status === 'approved' ? 'Approved' : 'Waiting for approval'} />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Card>
                    )}
                </>
            )}
        </Page>
    );
}
