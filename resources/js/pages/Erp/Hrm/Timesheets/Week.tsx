import {
    Card,
    Detail,
    Field,
    Page,
    StatusBadge,
    TextArea,
    dangerButton,
    formatDate,
    inputClass,
    primaryButton,
    secondaryButton,
    type Options,
} from '@/components/hrm/ui';
import { router, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
type Day = (typeof DAYS)[number];

type Row = {
    activity: string;
    project_id: string;
    task_id: string;
    description: string;
    is_billable: boolean;
} & Record<Day, string>;

type SavedRow = {
    id: number;
    activity: string;
    project_id: number | null;
    task_id: number | null;
    description: string | null;
    is_billable: boolean;
    total_hours: number;
} & Record<Day, number>;

type Props = {
    company: { name: string };
    mode: 'own' | 'review';
    employee: { id: number; employee_number: string; full_name: string } | null;
    timesheet: {
        id: number;
        status: string;
        total_hours: number;
        billable_hours: number;
        notes: string | null;
        rejection_reason: string | null;
        submitted_at: string | null;
        reviewed_at: string | null;
        reviewer: string | null;
        rows: SavedRow[];
    } | null;
    week: {
        start: string;
        previous: string;
        next: string;
        days: { key: Day; date: string; label: string }[];
        notes: Partial<Record<Day, string[]>>;
    };
    projects: { id: number; title: string; status: string | null }[];
    tasks: { id: number; title: string; project_id: number }[];
    activities: Options;
    statusOptions: Options;
    workspaceLinked: boolean;
    canEdit: boolean;
    canWithdraw: boolean;
    canReview: boolean;
    canReopen: boolean;
    canSeeTeam: boolean;
};

const hours = (value: string | number) => {
    const n = Number(value);
    return Number.isFinite(n) && n > 0 ? n : 0;
};
const fmt = (value: number) => (Math.round(value * 100) / 100).toString();

const blankRow = (activity = 'project'): Row => ({
    activity,
    project_id: '',
    task_id: '',
    description: '',
    is_billable: false,
    mon: '',
    tue: '',
    wed: '',
    thu: '',
    fri: '',
    sat: '',
    sun: '',
});

const toRow = (row: SavedRow): Row => ({
    activity: row.activity,
    project_id: row.project_id ? String(row.project_id) : '',
    task_id: row.task_id ? String(row.task_id) : '',
    description: row.description ?? '',
    is_billable: row.is_billable,
    ...(Object.fromEntries(DAYS.map((d) => [d, row[d] ? String(row[d]) : ''])) as Record<Day, string>),
});

export default function TimesheetWeek(props: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const initialRows = props.timesheet?.rows.length ? props.timesheet.rows.map(toRow) : [blankRow(props.workspaceLinked ? 'project' : 'admin')];
    const form = useForm({
        week: props.week.start,
        notes: props.timesheet?.notes ?? '',
        rows: initialRows,
        submit: false,
    });
    const [rejecting, setRejecting] = useState(false);
    const [reason, setReason] = useState('');

    const rows = form.data.rows;
    const dayTotal = (day: Day) => rows.reduce((sum, row) => sum + hours(row[day]), 0);
    const rowTotal = (row: Row) => DAYS.reduce((sum, day) => sum + hours(row[day]), 0);
    const weekTotal = rows.reduce((sum, row) => sum + rowTotal(row), 0);
    const billableTotal = rows.reduce((sum, row) => sum + (row.activity === 'project' && row.is_billable ? rowTotal(row) : 0), 0);

    const setRow = (index: number, patch: Partial<Row>) =>
        form.setData(
            'rows',
            rows.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );

    const save = (submit: boolean) => {
        form.transform((data) => ({ ...data, submit }));
        form.put(route('erp.hrm.timesheets.save'), { preserveScroll: true });
    };

    const goToWeek = (week: string) => router.get(route('erp.hrm.timesheets.mine'), { week });
    const status = props.timesheet?.status ?? 'draft';
    const readOnly = !props.canEdit;
    const projectName = (id: string) => props.projects.find((p) => String(p.id) === id)?.title ?? 'Project';
    const taskName = (id: string) => props.tasks.find((t) => String(t.id) === id)?.title;
    const weekLabel = `${formatDate(props.week.days[0].date)} – ${formatDate(props.week.days[6].date)}`;

    return (
        <Page
            title={props.mode === 'own' ? 'My timesheet' : `Timesheet · ${props.employee?.full_name ?? ''}`}
            subtitle={
                <span className="flex flex-wrap items-center gap-2">
                    Week of {weekLabel}
                    <StatusBadge value={props.timesheet ? status : 'draft'} label={props.timesheet ? props.statusOptions[status] : 'Not started'} />
                </span>
            }
            actions={
                <>
                    {props.canSeeTeam && (
                        <a href={route('erp.hrm.timesheets.index')} className={secondaryButton}>
                            Team timesheets
                        </a>
                    )}
                    {props.mode === 'own' && (
                        <div className="flex items-center gap-1">
                            <button
                                type="button"
                                className={secondaryButton}
                                onClick={() => goToWeek(props.week.previous)}
                                aria-label="Previous week"
                            >
                                <ChevronLeft className="size-4" />
                            </button>
                            <input
                                type="date"
                                value={props.week.start}
                                onChange={(e) => e.target.value && goToWeek(e.target.value)}
                                className={`${inputClass} w-40`}
                                aria-label="Go to week"
                            />
                            <button type="button" className={secondaryButton} onClick={() => goToWeek(props.week.next)} aria-label="Next week">
                                <ChevronRight className="size-4" />
                            </button>
                        </div>
                    )}
                </>
            }
        >
            {props.mode === 'own' && !props.employee && (
                <p className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Your user account is not linked to an employee record yet, so you cannot fill in timesheets. Ask HR to link it on your employee
                    profile.
                </p>
            )}
            {props.canEdit && !props.workspaceLinked && (
                <p className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    This company is not linked to a project workspace yet, so only non-project time (admin, meetings, training…) can be entered. An
                    administrator can link it under Settings → Company details.
                </p>
            )}
            {status === 'rejected' && props.timesheet?.rejection_reason && (
                <p className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                    Sent back by {props.timesheet.reviewer ?? 'the approver'}: {props.timesheet.rejection_reason}
                </p>
            )}
            {(errors.rows || errors.timesheet) && (
                <p className="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">{errors.rows ?? errors.timesheet}</p>
            )}

            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full min-w-[1000px] text-sm">
                    <thead className="bg-muted/40 text-left align-bottom">
                        <tr>
                            <th className="px-3 py-2 font-medium">Work</th>
                            {props.week.days.map((day) => (
                                <th key={day.key} className="w-24 max-w-24 px-2 py-2 text-right font-medium">
                                    <div className="whitespace-nowrap">{day.label}</div>
                                    {(props.week.notes[day.key] ?? []).map((note) => (
                                        <div
                                            key={note}
                                            className="mt-0.5 text-[11px] leading-tight font-normal tracking-normal whitespace-normal text-amber-700 normal-case dark:text-amber-400"
                                        >
                                            {note}
                                        </div>
                                    ))}
                                </th>
                            ))}
                            <th className="w-20 px-3 py-2 text-right font-medium">Total</th>
                            {!readOnly && <th className="w-10" />}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row, index) => {
                            const projectTasks = props.tasks.filter((t) => String(t.project_id) === row.project_id);
                            return (
                                <tr key={index} className="border-t align-top">
                                    <td className="px-3 py-2">
                                        {readOnly ? (
                                            <div className="space-y-0.5">
                                                <div className="font-medium">
                                                    {row.activity === 'project' ? projectName(row.project_id) : props.activities[row.activity]}
                                                    {row.is_billable && (
                                                        <span className="ml-2 rounded bg-green-100 px-1.5 py-0.5 text-[11px] text-green-800">
                                                            Billable
                                                        </span>
                                                    )}
                                                </div>
                                                {row.task_id && <div className="text-muted-foreground text-xs">Task: {taskName(row.task_id)}</div>}
                                                {row.description && <div className="text-muted-foreground text-xs">{row.description}</div>}
                                            </div>
                                        ) : (
                                            <div className="grid gap-1.5 sm:grid-cols-2">
                                                <select
                                                    value={row.activity}
                                                    onChange={(e) =>
                                                        setRow(index, {
                                                            activity: e.target.value,
                                                            ...(e.target.value !== 'project'
                                                                ? { project_id: '', task_id: '', is_billable: false }
                                                                : {}),
                                                        })
                                                    }
                                                    className={inputClass}
                                                    aria-label="Activity"
                                                >
                                                    {Object.entries(props.activities)
                                                        .filter(([value]) => value !== 'project' || props.workspaceLinked)
                                                        .map(([value, label]) => (
                                                            <option key={value} value={value}>
                                                                {label}
                                                            </option>
                                                        ))}
                                                </select>
                                                {row.activity === 'project' ? (
                                                    <select
                                                        value={row.project_id}
                                                        onChange={(e) => setRow(index, { project_id: e.target.value, task_id: '' })}
                                                        className={inputClass}
                                                        aria-label="Project"
                                                    >
                                                        <option value="">Choose project…</option>
                                                        {props.projects.map((p) => (
                                                            <option key={p.id} value={p.id}>
                                                                {p.title}
                                                            </option>
                                                        ))}
                                                    </select>
                                                ) : (
                                                    <span />
                                                )}
                                                {row.activity === 'project' && (
                                                    <select
                                                        value={row.task_id}
                                                        onChange={(e) => setRow(index, { task_id: e.target.value })}
                                                        className={inputClass}
                                                        aria-label="Task"
                                                        disabled={!row.project_id}
                                                    >
                                                        <option value="">No specific task</option>
                                                        {projectTasks.map((t) => (
                                                            <option key={t.id} value={t.id}>
                                                                {t.title}
                                                            </option>
                                                        ))}
                                                    </select>
                                                )}
                                                <input
                                                    value={row.description}
                                                    onChange={(e) => setRow(index, { description: e.target.value })}
                                                    className={`${inputClass} ${row.activity === 'project' ? '' : 'sm:col-span-2'}`}
                                                    placeholder="What was done (optional)"
                                                    maxLength={500}
                                                    aria-label="Description"
                                                />
                                                {row.activity === 'project' && (
                                                    <label className="flex items-center gap-2 text-xs">
                                                        <input
                                                            type="checkbox"
                                                            checked={row.is_billable}
                                                            onChange={(e) => setRow(index, { is_billable: e.target.checked })}
                                                            className="size-4 rounded"
                                                        />
                                                        Billable to the client
                                                    </label>
                                                )}
                                                {(errors[`rows.${index}.project_id`] || errors[`rows.${index}.task_id`]) && (
                                                    <span className="text-destructive text-xs sm:col-span-2">
                                                        {errors[`rows.${index}.project_id`] ?? errors[`rows.${index}.task_id`]}
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                    </td>
                                    {DAYS.map((day) => (
                                        <td key={day} className="px-2 py-2 text-right">
                                            {readOnly ? (
                                                <span className={hours(row[day]) ? '' : 'text-muted-foreground'}>
                                                    {hours(row[day]) ? fmt(hours(row[day])) : '–'}
                                                </span>
                                            ) : (
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="24"
                                                    step="0.25"
                                                    inputMode="decimal"
                                                    value={row[day]}
                                                    onChange={(e) => setRow(index, { [day]: e.target.value } as Partial<Row>)}
                                                    className={`${inputClass} px-2 text-right ${errors[`rows.${index}.${day}`] ? 'border-destructive' : ''}`}
                                                    aria-label={`${day} hours`}
                                                />
                                            )}
                                        </td>
                                    ))}
                                    <td className="px-3 py-2 text-right font-medium tabular-nums">{fmt(rowTotal(row))}</td>
                                    {!readOnly && (
                                        <td className="px-1 py-2">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    form.setData('rows', rows.length > 1 ? rows.filter((_, i) => i !== index) : [blankRow()])
                                                }
                                                className="text-muted-foreground hover:text-destructive rounded p-1.5"
                                                aria-label="Remove line"
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                    <tfoot className="bg-muted/30 border-t">
                        <tr>
                            <td className="px-3 py-2 font-medium">
                                {!readOnly ? (
                                    <button
                                        type="button"
                                        onClick={() => form.setData('rows', [...rows, blankRow(props.workspaceLinked ? 'project' : 'admin')])}
                                        className="text-primary inline-flex items-center gap-1 text-sm font-medium hover:underline"
                                    >
                                        <Plus className="size-4" /> Add line
                                    </button>
                                ) : (
                                    'Day total'
                                )}
                            </td>
                            {DAYS.map((day) => (
                                <td
                                    key={day}
                                    className={`px-2 py-2 text-right tabular-nums ${dayTotal(day) > 24 ? 'text-destructive font-semibold' : ''}`}
                                >
                                    {fmt(dayTotal(day))}
                                </td>
                            ))}
                            <td className="px-3 py-2 text-right font-semibold tabular-nums">{fmt(weekTotal)}</td>
                            {!readOnly && <td />}
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div className="grid gap-4 md:grid-cols-3">
                <Card title="Summary">
                    <dl className="grid gap-3">
                        <Detail label="Total hours" value={fmt(weekTotal)} />
                        <Detail label="Billable hours" value={fmt(billableTotal)} />
                        {props.timesheet?.submitted_at && <Detail label="Submitted" value={formatDate(props.timesheet.submitted_at)} />}
                        {props.timesheet?.reviewed_at && (
                            <Detail
                                label={status === 'approved' ? 'Approved' : 'Reviewed'}
                                value={`${formatDate(props.timesheet.reviewed_at)} by ${props.timesheet.reviewer ?? '—'}`}
                            />
                        )}
                    </dl>
                </Card>
                <Card title="Notes" className="md:col-span-2">
                    {readOnly ? (
                        <p className="text-sm whitespace-pre-line">{form.data.notes || <span className="text-muted-foreground">No notes.</span>}</p>
                    ) : (
                        <Field label="Anything your approver should know" error={errors.notes}>
                            <TextArea value={form.data.notes} onChange={(v) => form.setData('notes', v)} />
                        </Field>
                    )}
                </Card>
            </div>

            {props.canEdit && (
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={primaryButton} disabled={form.processing} onClick={() => save(true)}>
                        Submit for approval
                    </button>
                    <button type="button" className={secondaryButton} disabled={form.processing} onClick={() => save(false)}>
                        Save draft
                    </button>
                </div>
            )}

            {props.canWithdraw && props.timesheet && (
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <span className="text-muted-foreground">Waiting for approval. Need to change something?</span>
                    <button
                        type="button"
                        className={secondaryButton}
                        onClick={() => router.post(route('erp.hrm.timesheets.reopen', props.timesheet!.id), {}, { preserveScroll: true })}
                    >
                        Withdraw and edit
                    </button>
                </div>
            )}

            {props.canReview && props.timesheet && (
                <Card title="Review">
                    {rejecting ? (
                        <div className="grid gap-3">
                            <Field label="Why is it being sent back?" error={errors.reason}>
                                <TextArea value={reason} onChange={setReason} />
                            </Field>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    className={dangerButton}
                                    disabled={!reason.trim()}
                                    onClick={() =>
                                        router.post(route('erp.hrm.timesheets.reject', props.timesheet!.id), { reason }, { preserveScroll: true })
                                    }
                                >
                                    Send back
                                </button>
                                <button type="button" className={secondaryButton} onClick={() => setRejecting(false)}>
                                    Cancel
                                </button>
                            </div>
                        </div>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                className={primaryButton}
                                onClick={() => router.post(route('erp.hrm.timesheets.approve', props.timesheet!.id), {}, { preserveScroll: true })}
                            >
                                Approve
                            </button>
                            <button type="button" className={secondaryButton} onClick={() => setRejecting(true)}>
                                Send back
                            </button>
                        </div>
                    )}
                </Card>
            )}

            {props.canReopen && props.timesheet && (
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <span className="text-muted-foreground">HR can reopen this timesheet so the employee can correct it.</span>
                    <button
                        type="button"
                        className={secondaryButton}
                        onClick={() => router.post(route('erp.hrm.timesheets.reopen', props.timesheet!.id), {}, { preserveScroll: true })}
                    >
                        Reopen
                    </button>
                </div>
            )}
        </Page>
    );
}
