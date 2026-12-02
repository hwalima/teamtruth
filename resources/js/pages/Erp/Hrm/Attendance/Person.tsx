import {
    AttendanceBadge,
    type AttendanceDay,
    type AttendancePerson,
    type AttendanceTotals,
    hours,
    monthLabel,
    shiftMonth,
} from '@/components/hrm/attendance';
import { Card, Empty, Field, Page, TextInput, personName, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronRight, Fingerprint, PenLine } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { route } from 'ziggy-js';

type Punch = {
    id: number;
    date: string;
    time: string;
    source: 'device' | 'manual';
    device: string | null;
    note: string | null;
    created_by: string | null;
    voided: boolean;
    void_reason: string | null;
    voided_by: string | null;
};

type Props = {
    company: { name: string };
    employee: (AttendancePerson & { clock_id: string | null }) | null;
    own: boolean;
    month: string;
    thisMonth: string;
    days: AttendanceDay[];
    punches: Record<string, Punch[]>;
    totals: AttendanceTotals;
    schedule: string | null;
    today: string;
    canFix: boolean;
    canSeeTeam: boolean;
};

export default function AttendancePersonPage(props: Props) {
    const [open, setOpen] = useState<string | null>(null);
    const title = props.own ? 'My attendance' : `${personName(props.employee)}: attendance`;
    const goMonth = (month: string) =>
        router.get(
            props.own ? route('erp.hrm.attendance.mine', { month }) : route('erp.hrm.attendance.show', { employee: props.employee!.id, month }),
            {},
            { preserveScroll: true },
        );

    if (!props.employee) {
        return (
            <Page title="My attendance">
                <Head title="My attendance" />
                <Empty>
                    Your user account is not linked to a staff record in {props.company.name}, so there is no attendance to show. Ask HR to link it.
                </Empty>
            </Page>
        );
    }

    const t = props.totals;
    const tiles = [
        { label: 'Days in', value: `${t.present_days} of ${t.scheduled_days}` },
        { label: 'Worked', value: hours(t.worked_minutes) },
        { label: 'Late', value: t.late_days ? `${t.late_days} day${t.late_days === 1 ? '' : 's'} · ${hours(t.late_minutes)}` : 'None' },
        { label: 'Overtime', value: hours(t.overtime_minutes) },
        { label: 'Absent', value: t.absent_days },
        { label: 'No clock-out', value: t.missing_out_days },
    ];

    return (
        <Page
            title={title}
            subtitle={
                <>
                    {props.employee.employee_number}
                    {props.employee.department && ` · ${props.employee.department}`}
                    {` · Clock ID ${props.employee.clock_id ?? 'not set'}`}
                    {props.schedule && <span className="block">Shift: {props.schedule}</span>}
                </>
            }
            actions={
                props.canSeeTeam && (
                    <Link href={route('erp.hrm.attendance.board')} className={secondaryButton}>
                        Everyone today
                    </Link>
                )
            }
        >
            <Head title={title} />

            <div className="flex items-center justify-between gap-3">
                <button type="button" onClick={() => goMonth(shiftMonth(props.month, -1))} className={secondaryButton}>
                    <ChevronLeft className="size-4" /> <span className="hidden sm:inline">Previous</span>
                </button>
                <h2 className="text-lg font-semibold">{monthLabel(props.month)}</h2>
                <button
                    type="button"
                    disabled={props.month >= props.thisMonth}
                    onClick={() => goMonth(shiftMonth(props.month, 1))}
                    className={secondaryButton}
                >
                    <span className="hidden sm:inline">Next</span> <ChevronRight className="size-4" />
                </button>
            </div>

            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {tiles.map((tile) => (
                    <div key={tile.label} className="bg-card/70 rounded-2xl border px-4 py-3">
                        <div className="text-muted-foreground text-xs">{tile.label}</div>
                        <div className="mt-1 text-lg font-semibold tabular-nums">{tile.value}</div>
                    </div>
                ))}
            </div>

            {props.canFix && <AddPunch employeeId={props.employee.id} today={props.today} />}

            <Card title="Day by day">
                {props.days.filter((d) => d.status !== 'upcoming').length === 0 ? (
                    <Empty>Nothing to show for this month yet.</Empty>
                ) : (
                    <ul className="divide-y">
                        {props.days
                            .filter((d) => d.status !== 'upcoming')
                            .map((day) => {
                                const punches = props.punches[day.date] ?? [];
                                const expanded = open === day.date;
                                return (
                                    <li key={day.date} className="py-3">
                                        <button
                                            type="button"
                                            onClick={() => setOpen(expanded ? null : day.date)}
                                            className="flex w-full flex-wrap items-center gap-x-4 gap-y-2 text-left"
                                            aria-expanded={expanded}
                                        >
                                            <span className="w-20 shrink-0">
                                                <span className="block text-sm font-medium">{day.weekday}</span>
                                                <span className="text-muted-foreground text-xs">{day.date.slice(8)}</span>
                                            </span>
                                            <span className="min-w-28">
                                                <AttendanceBadge status={day.status} />
                                                {day.note && <span className="text-muted-foreground mt-0.5 block text-xs">{day.note}</span>}
                                            </span>
                                            <span className="text-sm tabular-nums">
                                                {day.in ?? '—'} → {day.out ?? '—'}
                                            </span>
                                            <span className="text-muted-foreground ml-auto flex items-center gap-3 text-xs tabular-nums">
                                                {day.worked_minutes > 0 && (
                                                    <span className="text-foreground font-medium">{hours(day.worked_minutes)}</span>
                                                )}
                                                {day.late_minutes > 0 && (
                                                    <span className="text-amber-700 dark:text-amber-400">{hours(day.late_minutes)} late</span>
                                                )}
                                                {day.early_minutes > 0 && <span>left {hours(day.early_minutes)} early</span>}
                                                {day.overtime_minutes > 0 && (
                                                    <span className="text-green-700 dark:text-green-400">+{hours(day.overtime_minutes)}</span>
                                                )}
                                                {punches.length > 0 && (
                                                    <ChevronDown className={`size-4 transition-transform ${expanded ? 'rotate-180' : ''}`} />
                                                )}
                                            </span>
                                        </button>
                                        {expanded && punches.length > 0 && (
                                            <ul className="bg-muted/30 mt-3 space-y-2 rounded-xl p-3">
                                                {punches.map((punch) => (
                                                    <PunchRow key={punch.id} punch={punch} canFix={props.canFix} />
                                                ))}
                                            </ul>
                                        )}
                                    </li>
                                );
                            })}
                    </ul>
                )}
                <p className="text-muted-foreground text-xs">
                    The first punch of a day is taken as the clock-in and the last as the clock-out. A break is taken off days of five hours or more.
                </p>
            </Card>
        </Page>
    );
}

function PunchRow({ punch, canFix }: { punch: Punch; canFix: boolean }) {
    const [voiding, setVoiding] = useState(false);
    const form = useForm({ reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.hrm.attendance.punches.void', punch.id), { preserveScroll: true, onSuccess: () => setVoiding(false) });
    };

    return (
        <li className="text-sm">
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                {punch.source === 'device' ? (
                    <Fingerprint className="text-muted-foreground size-4" />
                ) : (
                    <PenLine className="text-muted-foreground size-4" />
                )}
                <span className={`font-medium tabular-nums ${punch.voided ? 'text-muted-foreground line-through' : ''}`}>{punch.time}</span>
                <span className="text-muted-foreground text-xs">
                    {punch.source === 'device' ? (punch.device ?? 'Terminal') : `Added by ${punch.created_by ?? 'HR'}: ${punch.note}`}
                </span>
                {punch.voided && (
                    <span className="text-xs text-red-700 dark:text-red-400">
                        Voided by {punch.voided_by ?? 'HR'}: {punch.void_reason}
                    </span>
                )}
                {canFix && !punch.voided && !voiding && (
                    <button type="button" onClick={() => setVoiding(true)} className="text-destructive ml-auto text-xs hover:underline">
                        Void
                    </button>
                )}
            </div>
            {voiding && (
                <form onSubmit={submit} className="mt-2 flex flex-wrap items-start gap-2">
                    <div className="min-w-48 flex-1">
                        <TextInput
                            value={form.data.reason}
                            onChange={(v) => form.setData('reason', v)}
                            placeholder="Why is this punch wrong?"
                            required
                        />
                        {form.errors.reason && <span className="text-destructive text-xs">{form.errors.reason}</span>}
                    </div>
                    <button type="submit" disabled={form.processing} className={primaryButton}>
                        Void punch
                    </button>
                    <button type="button" onClick={() => setVoiding(false)} className={secondaryButton}>
                        Cancel
                    </button>
                </form>
            )}
        </li>
    );
}

function AddPunch({ employeeId, today }: { employeeId: number; today: string }) {
    const [show, setShow] = useState(false);
    const form = useForm({ date: today, time: '', reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.hrm.attendance.punches.store', employeeId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('time', 'reason');
                setShow(false);
            },
        });
    };

    if (!show) {
        return (
            <button type="button" onClick={() => setShow(true)} className={secondaryButton}>
                <PenLine className="size-4" /> Add a missed punch
            </button>
        );
    }

    return (
        <Card title="Add a missed punch">
            <form onSubmit={submit} className="grid gap-3 sm:grid-cols-4">
                <Field label="Date" error={form.errors.date}>
                    <TextInput type="date" value={form.data.date} max={today} onChange={(v) => form.setData('date', v)} required />
                </Field>
                <Field label="Time" error={form.errors.time}>
                    <TextInput type="time" value={form.data.time} onChange={(v) => form.setData('time', v)} required />
                </Field>
                <Field label="Reason (kept on record)" error={form.errors.reason} className="sm:col-span-2">
                    <TextInput
                        value={form.data.reason}
                        onChange={(v) => form.setData('reason', v)}
                        placeholder="e.g. Terminal was offline"
                        required
                    />
                </Field>
                <div className="flex gap-2 sm:col-span-4">
                    <button type="submit" disabled={form.processing} className={primaryButton}>
                        Add punch
                    </button>
                    <button type="button" onClick={() => setShow(false)} className={secondaryButton}>
                        Cancel
                    </button>
                </div>
            </form>
        </Card>
    );
}
