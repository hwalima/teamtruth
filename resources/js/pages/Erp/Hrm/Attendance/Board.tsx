import { AttendanceBadge, hours, longDate, shiftDate, type AttendanceDay, type AttendancePerson } from '@/components/hrm/attendance';
import { Card, Empty, Field, Hero, Select, TextInput, heroButton, heroButtonSolid, idOptions, personName, type Options } from '@/components/hrm/ui';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlarmClock, ChevronLeft, ChevronRight, LogIn, Palmtree, Settings2, UserX } from 'lucide-react';
import { route } from 'ziggy-js';

type Props = {
    company: { name: string };
    date: string;
    today: string;
    rows: { employee: AttendancePerson; day: AttendanceDay }[];
    counts: Record<string, number>;
    total: number;
    lateCount: number;
    filters: Record<string, string | undefined>;
    statusOptions: Options;
    departments: { id: number; name: string }[];
    canSetup: boolean;
    hasDevices: boolean;
    hasSchedule: boolean;
};

export default function AttendanceBoard(props: Props) {
    const filters = useForm({
        search: props.filters.search ?? '',
        status: props.filters.status ?? '',
        department_id: props.filters.department_id ?? '',
    });
    const c = (key: string) => props.counts[key] ?? 0;
    const inCount = c('present') + c('late') + c('at_work') + c('missing_out');

    const go = (params: Record<string, string>) =>
        router.get(
            route('erp.hrm.attendance.board'),
            Object.fromEntries(Object.entries({ date: props.date, ...filters.data, ...params }).filter(([, v]) => v !== '')),
            { preserveState: true, preserveScroll: true },
        );
    useLiveSearch(filters.data.search, () => go({}));

    const isToday = props.date === props.today;

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <Head title="Attendance" />
            <Hero
                eyebrow={props.company.name}
                title="Attendance"
                highlight={isToday ? 'today' : undefined}
                subtitle={`${longDate(props.date)} · clock-ins from the terminals`}
                actions={
                    <>
                        <Link href={route('erp.hrm.attendance.report')} className={heroButton}>
                            Report
                        </Link>
                        {props.canSetup && (
                            <Link href={route('erp.hrm.attendance.setup')} className={heroButton}>
                                <Settings2 className="size-4" /> Clock setup
                            </Link>
                        )}
                        <Link href={route('erp.hrm.attendance.mine')} className={heroButtonSolid}>
                            My attendance
                        </Link>
                    </>
                }
                stats={[
                    { icon: <LogIn className="size-5" />, label: `Clocked in (of ${props.total})`, value: inCount },
                    { icon: <AlarmClock className="size-5" />, label: 'Late', value: props.lateCount },
                    { icon: <UserX className="size-5" />, label: 'Absent', value: c('absent') },
                    { icon: <Palmtree className="size-5" />, label: 'On leave', value: c('leave') },
                ]}
            />

            {props.canSetup && (!props.hasDevices || !props.hasSchedule) && (
                <Link
                    href={route('erp.hrm.attendance.setup')}
                    className="block rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
                >
                    {!props.hasDevices
                        ? 'No clock terminal is registered for this company yet.'
                        : 'No shift is set up yet, so lateness cannot be worked out.'}{' '}
                    Open clock setup.
                </Link>
            )}

            <Card>
                <div className="flex flex-wrap items-end gap-3">
                    <div className="flex items-end gap-1">
                        <button
                            type="button"
                            aria-label="Previous day"
                            onClick={() => go({ date: shiftDate(props.date, -1) })}
                            className="hover:bg-muted rounded-xl border p-2.5"
                        >
                            <ChevronLeft className="size-4" />
                        </button>
                        <Field label="Day">
                            <TextInput type="date" value={props.date} max={props.today} onChange={(v) => v && go({ date: v })} />
                        </Field>
                        <button
                            type="button"
                            aria-label="Next day"
                            disabled={isToday}
                            onClick={() => go({ date: shiftDate(props.date, 1) })}
                            className="hover:bg-muted rounded-xl border p-2.5 disabled:opacity-40"
                        >
                            <ChevronRight className="size-4" />
                        </button>
                    </div>
                    <Field label="Person" className="min-w-48 flex-1">
                        <TextInput
                            value={filters.data.search}
                            onChange={(v) => filters.setData('search', v)}
                            placeholder="Name, staff no. or clock ID"
                        />
                    </Field>
                    <Field label="Status" className="min-w-40">
                        <Select
                            value={filters.data.status}
                            onChange={(v) => {
                                filters.setData('status', v);
                                go({ status: v });
                            }}
                            options={{ in: 'Clocked in', ...props.statusOptions }}
                            placeholder="Everyone"
                        />
                    </Field>
                    {props.departments.length > 0 && (
                        <Field label="Department" className="min-w-40">
                            <Select
                                value={filters.data.department_id}
                                onChange={(v) => {
                                    filters.setData('department_id', v);
                                    go({ department_id: v });
                                }}
                                options={idOptions(props.departments, (d) => d.name)}
                                placeholder="All"
                            />
                        </Field>
                    )}
                </div>
            </Card>

            {props.rows.length === 0 ? (
                <Empty>Nobody matches these filters.</Empty>
            ) : (
                <>
                    <div className="bg-card/70 hidden overflow-x-auto rounded-2xl border md:block">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                                <tr>
                                    <th className="px-4 py-3">Person</th>
                                    <th className="px-4 py-3">In</th>
                                    <th className="px-4 py-3">Out</th>
                                    <th className="px-4 py-3 text-right">Worked</th>
                                    <th className="px-4 py-3 text-right">Late</th>
                                    <th className="px-4 py-3 text-right">Overtime</th>
                                    <th className="px-4 py-3">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.rows.map(({ employee, day }) => (
                                    <tr
                                        key={employee.id}
                                        onClick={() =>
                                            router.get(route('erp.hrm.attendance.show', { employee: employee.id, month: props.date.slice(0, 7) }))
                                        }
                                        className="hover:bg-muted/30 cursor-pointer border-t"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium">{personName(employee)}</div>
                                            <div className="text-muted-foreground text-xs">
                                                {employee.employee_number}
                                                {employee.department && ` · ${employee.department}`}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 tabular-nums">{day.in ?? '—'}</td>
                                        <td className="px-4 py-3 tabular-nums">{day.out ?? '—'}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{hours(day.worked_minutes)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{hours(day.late_minutes)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{hours(day.overtime_minutes)}</td>
                                        <td className="px-4 py-3">
                                            <AttendanceBadge status={day.status} />
                                            {day.note && <div className="text-muted-foreground mt-1 text-xs">{day.note}</div>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="grid gap-3 md:hidden">
                        {props.rows.map(({ employee, day }) => (
                            <Link
                                key={employee.id}
                                href={route('erp.hrm.attendance.show', { employee: employee.id, month: props.date.slice(0, 7) })}
                                className="bg-card/70 block rounded-2xl border p-4"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="truncate font-medium">{personName(employee)}</div>
                                        <div className="text-muted-foreground truncate text-xs">
                                            {employee.department ?? employee.employee_number}
                                        </div>
                                    </div>
                                    <AttendanceBadge status={day.status} />
                                </div>
                                <div className="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
                                    <div className="bg-muted/40 rounded-lg py-2">
                                        <div className="text-muted-foreground">In</div>
                                        <div className="text-sm font-semibold tabular-nums">{day.in ?? '—'}</div>
                                    </div>
                                    <div className="bg-muted/40 rounded-lg py-2">
                                        <div className="text-muted-foreground">Out</div>
                                        <div className="text-sm font-semibold tabular-nums">{day.out ?? '—'}</div>
                                    </div>
                                    <div className="bg-muted/40 rounded-lg py-2">
                                        <div className="text-muted-foreground">Worked</div>
                                        <div className="text-sm font-semibold tabular-nums">{hours(day.worked_minutes)}</div>
                                    </div>
                                </div>
                                {(day.late_minutes > 0 || day.note) && (
                                    <div className="text-muted-foreground mt-2 text-xs">
                                        {day.late_minutes > 0 && `${hours(day.late_minutes)} late`}
                                        {day.late_minutes > 0 && day.note && ' · '}
                                        {day.note}
                                    </div>
                                )}
                            </Link>
                        ))}
                    </div>
                </>
            )}
        </main>
    );
}
