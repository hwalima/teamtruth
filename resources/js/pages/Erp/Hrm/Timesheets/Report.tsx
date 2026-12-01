import { Card, Checkbox, Empty, Field, Page, Select, TextInput, idOptions, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type Person = {
    employee_id: number | null;
    name: string;
    number: string | null;
    department: string | null;
    total: number;
    billable: number;
    project: number;
    other: number;
};

type ProjectLine = { key: string; name: string; is_project: boolean; hours: number; billable: number; people: number };

type Props = {
    company: { name: string };
    filters: { from: string; to: string; include_pending: boolean; department_id: number | null };
    departments: { id: number; name: string }[];
    people: Person[];
    projects: ProjectLine[];
    totals: { hours: number; billable: number; project: number; people: number };
};

const fmt = (value: number) => (Math.round(value * 100) / 100).toLocaleString();

export default function TimesheetsReport(props: Props) {
    const form = useForm({
        from: props.filters.from,
        to: props.filters.to,
        include_pending: props.filters.include_pending,
        department_id: props.filters.department_id ? String(props.filters.department_id) : '',
    });

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = { from: form.data.from, to: form.data.to };
        if (form.data.include_pending) query.include_pending = '1';
        if (form.data.department_id) query.department_id = form.data.department_id;
        router.get(route('erp.hrm.timesheets.report'), query, { preserveState: true });
    };

    const stats = [
        { label: 'Hours', value: fmt(props.totals.hours) },
        { label: 'Billable hours', value: fmt(props.totals.billable) },
        { label: 'On projects', value: props.totals.hours ? `${Math.round((props.totals.project / props.totals.hours) * 100)}%` : '–' },
        { label: 'People', value: String(props.totals.people) },
    ];

    return (
        <Page
            title="Hours report"
            subtitle={`${props.filters.include_pending ? 'Approved and pending' : 'Approved'} timesheet hours in ${props.company.name}`}
            actions={
                <a href={route('erp.hrm.timesheets.index')} className={secondaryButton}>
                    Timesheets
                </a>
            }
        >
            <Card>
                <form onSubmit={apply} className="grid items-end gap-3 sm:grid-cols-3 xl:grid-cols-5">
                    <Field label="From">
                        <TextInput type="date" value={form.data.from} onChange={(v) => form.setData('from', v)} />
                    </Field>
                    <Field label="To">
                        <TextInput type="date" value={form.data.to} onChange={(v) => form.setData('to', v)} />
                    </Field>
                    <Field label="Department">
                        <Select
                            value={form.data.department_id}
                            onChange={(v) => form.setData('department_id', v)}
                            options={idOptions(props.departments, (d) => d.name)}
                            placeholder="All"
                        />
                    </Field>
                    <div className="pb-2">
                        <Checkbox
                            label="Include waiting for approval"
                            checked={form.data.include_pending}
                            onChange={(v) => form.setData('include_pending', v)}
                        />
                    </div>
                    <div>
                        <button type="submit" className={primaryButton}>
                            Show
                        </button>
                    </div>
                </form>
            </Card>

            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                {stats.map((stat) => (
                    <div key={stat.label} className="rounded-xl border p-4">
                        <div className="text-muted-foreground text-xs">{stat.label}</div>
                        <div className="mt-1 text-2xl font-semibold tabular-nums">{stat.value}</div>
                    </div>
                ))}
            </div>

            {props.people.length === 0 ? (
                <Empty>No timesheet hours in this period.</Empty>
            ) : (
                <>
                    <Card title="By person">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="py-2 pr-4 font-medium">Employee</th>
                                        <th className="py-2 pr-4 font-medium">Department</th>
                                        <th className="py-2 pr-4 text-right font-medium">Projects</th>
                                        <th className="py-2 pr-4 text-right font-medium">Other work</th>
                                        <th className="py-2 pr-4 text-right font-medium">Billable</th>
                                        <th className="py-2 text-right font-medium">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.people.map((person) => (
                                        <tr key={person.employee_id ?? person.name} className="border-t">
                                            <td className="py-2 pr-4">
                                                {person.name}
                                                {person.number && <span className="text-muted-foreground ml-2 text-xs">{person.number}</span>}
                                            </td>
                                            <td className="py-2 pr-4">{person.department ?? '—'}</td>
                                            <td className="py-2 pr-4 text-right tabular-nums">{fmt(person.project)}</td>
                                            <td className="py-2 pr-4 text-right tabular-nums">{fmt(person.other)}</td>
                                            <td className="py-2 pr-4 text-right tabular-nums">{fmt(person.billable)}</td>
                                            <td className="py-2 text-right font-medium tabular-nums">{fmt(person.total)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    <Card title="By project and activity">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="py-2 pr-4 font-medium">Project / activity</th>
                                        <th className="py-2 pr-4 text-right font-medium">People</th>
                                        <th className="py-2 pr-4 text-right font-medium">Billable</th>
                                        <th className="py-2 text-right font-medium">Hours</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.projects.map((line) => (
                                        <tr key={line.key} className="border-t">
                                            <td className="py-2 pr-4">
                                                {line.name}
                                                {!line.is_project && <span className="text-muted-foreground ml-2 text-xs">non-project</span>}
                                            </td>
                                            <td className="py-2 pr-4 text-right tabular-nums">{line.people}</td>
                                            <td className="py-2 pr-4 text-right tabular-nums">{fmt(line.billable)}</td>
                                            <td className="py-2 text-right font-medium tabular-nums">{fmt(line.hours)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                </>
            )}
        </Page>
    );
}
