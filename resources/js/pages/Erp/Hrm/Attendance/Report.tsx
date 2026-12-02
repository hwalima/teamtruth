import { type AttendancePerson, type AttendanceTotals, hours } from '@/components/hrm/attendance';
import { Card, Empty, Field, Page, Select, TextInput, idOptions, personName, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type Props = {
    company: { name: string };
    from: string;
    to: string;
    rows: { employee: AttendancePerson; totals: AttendanceTotals }[];
    filters: Record<string, string | undefined>;
    departments: { id: number; name: string }[];
    hasOldTimesheets: boolean;
};

export default function AttendanceReport(props: Props) {
    const filters = useForm({
        from: props.from,
        to: props.to,
        search: props.filters.search ?? '',
        department_id: props.filters.department_id ?? '',
    });
    const params = () => Object.fromEntries(Object.entries(filters.data).filter(([, v]) => v !== ''));
    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('erp.hrm.attendance.report'), params(), { preserveState: true });
    };
    useLiveSearch(filters.data.search, () => apply());

    const sum = (key: keyof AttendanceTotals) => props.rows.reduce((total, row) => total + row.totals[key], 0);

    return (
        <Page
            title="Attendance report"
            subtitle={`${props.company.name} · days, lateness and hours from clock-ins`}
            actions={
                <>
                    <Link href={route('erp.hrm.attendance.board')} className={secondaryButton}>
                        Day view
                    </Link>
                    <a href={route('erp.hrm.attendance.report', { ...params(), export: 'csv' })} className={primaryButton}>
                        <Download className="mr-1.5 size-4" /> Export CSV
                    </a>
                </>
            }
        >
            <Head title="Attendance report" />
            <Card>
                <form onSubmit={apply} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <Field label="From">
                        <TextInput type="date" value={filters.data.from} onChange={(v) => filters.setData('from', v)} />
                    </Field>
                    <Field label="To">
                        <TextInput type="date" value={filters.data.to} onChange={(v) => filters.setData('to', v)} />
                    </Field>
                    <Field label="Person">
                        <TextInput value={filters.data.search} onChange={(v) => filters.setData('search', v)} placeholder="Name or staff no." />
                    </Field>
                    {props.departments.length > 0 && (
                        <Field label="Department">
                            <Select
                                value={filters.data.department_id}
                                onChange={(v) => filters.setData('department_id', v)}
                                options={idOptions(props.departments, (d) => d.name)}
                                placeholder="All"
                            />
                        </Field>
                    )}
                    <div className="flex items-end">
                        <button type="submit" className={primaryButton}>
                            Show
                        </button>
                    </div>
                </form>
                <p className="text-muted-foreground text-xs">
                    Up to three months at a time. A day counts as late when the first clock-in is after the shift start plus grace.
                </p>
            </Card>

            {props.rows.length === 0 ? (
                <Empty>Nobody matches these filters.</Empty>
            ) : (
                <div className="bg-card/70 overflow-x-auto rounded-2xl border">
                    <table className="w-full min-w-[56rem] text-sm">
                        <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-3">Person</th>
                                <th className="px-3 py-3 text-right">Work days</th>
                                <th className="px-3 py-3 text-right">Days in</th>
                                <th className="px-3 py-3 text-right">Absent</th>
                                <th className="px-3 py-3 text-right">Late</th>
                                <th className="px-3 py-3 text-right">Left early</th>
                                <th className="px-3 py-3 text-right">No clock-out</th>
                                <th className="px-3 py-3 text-right">Leave</th>
                                <th className="px-3 py-3 text-right">Worked</th>
                                <th className="px-4 py-3 text-right">Overtime</th>
                            </tr>
                        </thead>
                        <tbody>
                            {props.rows.map(({ employee, totals }) => (
                                <tr key={employee.id} className="hover:bg-muted/30 border-t">
                                    <td className="px-4 py-3">
                                        <Link
                                            href={route('erp.hrm.attendance.show', { employee: employee.id, month: props.from.slice(0, 7) })}
                                            className="font-medium hover:underline"
                                        >
                                            {personName(employee)}
                                        </Link>
                                        <div className="text-muted-foreground text-xs">
                                            {employee.employee_number}
                                            {employee.department && ` · ${employee.department}`}
                                        </div>
                                    </td>
                                    <td className="px-3 py-3 text-right tabular-nums">{totals.scheduled_days}</td>
                                    <td className="px-3 py-3 text-right tabular-nums">{totals.present_days}</td>
                                    <td className={`px-3 py-3 text-right tabular-nums ${totals.absent_days ? 'text-red-700 dark:text-red-400' : ''}`}>
                                        {totals.absent_days}
                                    </td>
                                    <td className="px-3 py-3 text-right tabular-nums">
                                        {totals.late_days}
                                        {totals.late_minutes > 0 && <div className="text-muted-foreground text-xs">{hours(totals.late_minutes)}</div>}
                                    </td>
                                    <td className="px-3 py-3 text-right tabular-nums">{hours(totals.early_minutes)}</td>
                                    <td className="px-3 py-3 text-right tabular-nums">{totals.missing_out_days}</td>
                                    <td className="px-3 py-3 text-right tabular-nums">{totals.leave_days}</td>
                                    <td className="px-3 py-3 text-right font-medium tabular-nums">{hours(totals.worked_minutes)}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{hours(totals.overtime_minutes)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="bg-muted/30 border-t font-semibold">
                            <tr>
                                <td className="px-4 py-3">Total ({props.rows.length})</td>
                                <td className="px-3 py-3 text-right tabular-nums">{sum('scheduled_days')}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{sum('present_days')}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{sum('absent_days')}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{sum('late_days')}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{hours(sum('early_minutes'))}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{sum('missing_out_days')}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{sum('leave_days')}</td>
                                <td className="px-3 py-3 text-right tabular-nums">{hours(sum('worked_minutes'))}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{hours(sum('overtime_minutes'))}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            )}

            {props.hasOldTimesheets && (
                <p className="text-muted-foreground text-sm">
                    Looking for hours logged on the old weekly timesheets?{' '}
                    <Link href={route('erp.hrm.timesheets.report')} className="text-primary hover:underline">
                        Open the older timesheets
                    </Link>
                    .
                </p>
            )}
        </Page>
    );
}
