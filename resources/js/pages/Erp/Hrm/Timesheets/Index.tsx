import { RecordActions } from '@/components/erp/record-actions';
import {
    Card,
    Empty,
    Field,
    Page,
    Pagination,
    Select,
    StatusBadge,
    TextInput,
    formatDate,
    idOptions,
    personName,
    primaryButton,
    secondaryButton,
    type Options,
    type Paginated,
} from '@/components/hrm/ui';
import { useLiveSearch } from '@/hooks/use-live-search';
import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type Row = {
    id: number;
    week_start: string;
    status: string;
    total_hours: number;
    billable_hours: number;
    submitted_at: string | null;
    employee: {
        id: number;
        employee_number: string;
        first_name: string;
        middle_name: string | null;
        last_name: string;
        department: { name: string } | null;
    } | null;
    reviewer: { name: string } | null;
};

type Props = {
    company: { name: string };
    timesheets: Paginated<Row>;
    filters: Record<string, string | undefined>;
    statusOptions: Options;
    departments: { id: number; name: string }[];
    scope: 'all' | 'team' | 'own';
    waitingCount: number;
    canReport: boolean;
};

const subtitles = {
    all: (company: string) => `Every timesheet in ${company}`,
    team: () => 'Your timesheets and those of the people who report to you',
    own: () => 'Your timesheets',
};

export default function TimesheetsIndex(props: Props) {
    const filters = useForm({
        search: props.filters.search ?? '',
        status: props.filters.status ?? '',
        week: props.filters.week ?? '',
        department_id: props.filters.department_id ?? '',
    });

    useLiveSearch(filters.data.search, () => apply());
    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('erp.hrm.timesheets.index'), Object.fromEntries(Object.entries(filters.data).filter(([, v]) => v !== '')), {
            preserveState: true,
        });
    };

    return (
        <Page
            title="Timesheets"
            subtitle={subtitles[props.scope](props.company.name)}
            actions={
                <>
                    {props.canReport && (
                        <a href={route('erp.hrm.timesheets.report')} className={secondaryButton}>
                            Hours report
                        </a>
                    )}
                    <a href={route('erp.hrm.timesheets.mine')} className={primaryButton}>
                        My timesheet
                    </a>
                </>
            }
        >
            {props.waitingCount > 0 && props.scope !== 'own' && (
                <button
                    type="button"
                    onClick={() => router.get(route('erp.hrm.timesheets.index'), { status: 'submitted' })}
                    className="w-full rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-left text-sm text-amber-900 hover:bg-amber-100"
                >
                    {props.waitingCount} timesheet{props.waitingCount === 1 ? ' is' : 's are'} waiting for approval. Show them.
                </button>
            )}

            <Card>
                <form onSubmit={apply} className="grid gap-3 sm:grid-cols-5">
                    {props.scope !== 'own' && (
                        <Field label="Employee" className="sm:col-span-2">
                            <TextInput value={filters.data.search} onChange={(v) => filters.setData('search', v)} placeholder="Name or number" />
                        </Field>
                    )}
                    <Field label="Status">
                        <Select
                            value={filters.data.status}
                            onChange={(v) => filters.setData('status', v)}
                            options={props.statusOptions}
                            placeholder="All"
                        />
                    </Field>
                    <Field label="Week containing">
                        <TextInput type="date" value={filters.data.week} onChange={(v) => filters.setData('week', v)} />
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
                    <div className="flex gap-2 sm:col-span-5">
                        <button type="submit" className={primaryButton}>
                            Apply filters
                        </button>
                        <a href={route('erp.hrm.timesheets.index')} className={secondaryButton}>
                            Clear
                        </a>
                    </div>
                </form>
            </Card>

            {props.timesheets.data.length === 0 ? (
                <Empty>No timesheets found.</Empty>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/40 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Employee</th>
                                <th className="px-4 py-3 font-medium">Week</th>
                                <th className="px-4 py-3 text-right font-medium">Hours</th>
                                <th className="px-4 py-3 text-right font-medium">Billable</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody>
                            {props.timesheets.data.map((row) => (
                                <tr key={row.id} className="hover:bg-muted/30 border-t">
                                    <td className="px-4 py-3">
                                        <div>{personName(row.employee)}</div>
                                        {row.employee?.department && (
                                            <div className="text-muted-foreground text-xs">{row.employee.department.name}</div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">{formatDate(row.week_start)}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{Number(row.total_hours)}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{Number(row.billable_hours)}</td>
                                    <td className="px-4 py-3">
                                        <StatusBadge value={row.status} label={props.statusOptions[row.status]} />
                                        {row.reviewer && row.status !== 'submitted' && (
                                            <div className="text-muted-foreground mt-1 text-xs">by {row.reviewer.name}</div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <RecordActions viewHref={route('erp.hrm.timesheets.show', row.id)} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination page={props.timesheets} />
        </Page>
    );
}
