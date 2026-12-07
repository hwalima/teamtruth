import { type AttendancePerson } from '@/components/hrm/attendance';
import { Card, Checkbox, Empty, Field, Page, Select, TextInput, dangerButton, personName, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CircleAlert, Fingerprint, Pencil, Send, Trash2, Wifi, WifiOff } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { route } from 'ziggy-js';

type Device = {
    id: number;
    name: string;
    serial_number: string;
    location: string | null;
    is_active: boolean;
    last_seen_at: string | null;
    last_ip: string | null;
    last_punch_at: string | null;
    punches_count: number;
    commands_waiting: number;
    commands_done: number;
    commands_failed: number;
};

type Schedule = {
    id: number;
    name: string;
    start_time: string;
    end_time: string;
    break_minutes: number;
    grace_minutes: number;
    work_days: number[];
    is_default: boolean;
    employees_count: number;
    label: string;
};

type Staff = AttendancePerson & { clock_id: string | null; work_schedule_id: number | null };

type Props = {
    company: { name: string };
    devices: Device[];
    unknownDevices: { serial_number: string; ip: string; inactive: boolean; seen_at: string }[];
    schedules: Schedule[];
    staff: Staff[];
    unmatched: { clock_id: string; punches: number; last_punch: string }[];
    filters: { search?: string };
    endpoint: string;
    host: string;
};

const DAYS: [number, string][] = [
    [1, 'Mon'],
    [2, 'Tue'],
    [3, 'Wed'],
    [4, 'Thu'],
    [5, 'Fri'],
    [6, 'Sat'],
    [7, 'Sun'],
];

function ago(value: string | null): string {
    if (!value) return 'never';
    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);
    if (minutes < 2) return 'just now';
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)} h ago`;
    return new Date(value).toLocaleDateString();
}

export default function AttendanceSetup(props: Props) {
    return (
        <Page
            title="Clock setup"
            subtitle={`Terminals, shifts and staff clock IDs for ${props.company.name}`}
            actions={
                <Link href={route('erp.hrm.attendance.board')} className={secondaryButton}>
                    Back to attendance
                </Link>
            }
        >
            <Head title="Clock setup" />
            <Devices {...props} />
            <Shifts schedules={props.schedules} />
            <StaffIds staff={props.staff} schedules={props.schedules} unmatched={props.unmatched} search={props.filters.search ?? ''} />
        </Page>
    );
}

function Devices({ devices, unknownDevices, host, endpoint }: Props) {
    const blank = { name: '', serial_number: '', location: '', is_active: true };
    const [editing, setEditing] = useState<number | null>(null);
    const form = useForm(blank);
    const edit = (device: Device) => {
        setEditing(device.id);
        form.setData({ name: device.name, serial_number: device.serial_number, location: device.location ?? '', is_active: device.is_active });
    };
    const done = () => {
        setEditing(null);
        form.setData(blank);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: done };
        if (editing) form.put(route('erp.hrm.attendance.devices.update', editing), options);
        else form.post(route('erp.hrm.attendance.devices.store'), options);
    };
    const pushStaff = (device: Device) => {
        if (confirm(`Send every current member of staff's name and clock ID to ${device.name}? Faces and fingers already enrolled are kept.`)) {
            router.post(route('erp.hrm.attendance.devices.push-staff', device.id), {}, { preserveScroll: true });
        }
    };
    const remove = (device: Device) => {
        if (confirm(`Remove ${device.name}? Punches it already sent are kept.`)) {
            router.delete(route('erp.hrm.attendance.devices.destroy', device.id), { preserveScroll: true });
        }
    };

    return (
        <Card title="Clock terminals">
            <details className="bg-muted/30 rounded-xl p-4 text-sm">
                <summary className="cursor-pointer font-medium">How to connect a terminal</summary>
                <ol className="text-muted-foreground mt-3 list-decimal space-y-1.5 pl-5">
                    <li>Register the terminal below with its serial number (on the terminal: Menu → System Info → Device Info).</li>
                    <li>
                        On the terminal open Menu → COMM. → Cloud Server Setting. Set the server address to{' '}
                        <code className="text-foreground">{host}</code>, turn on domain name, and use port 443 with HTTPS on (or port 80 with HTTPS
                        off).
                    </li>
                    <li>Check the terminal&apos;s date, time and time zone (GMT+2) are right.</li>
                    <li>
                        Press <strong className="text-foreground">Send staff to terminal</strong>. Everyone&apos;s name and clock ID go across the
                        next time it checks in, and new starters follow by themselves. Then enrol each person&apos;s face or finger under their
                        number.
                    </li>
                    <li>
                        Within a minute the terminal shows as online here. It sends punches to <code className="text-foreground">{endpoint}</code> as
                        they happen.
                    </li>
                </ol>
            </details>

            {unknownDevices.length > 0 && (
                <div className="space-y-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                    <div className="flex items-center gap-2 font-medium">
                        <CircleAlert className="size-4" /> Terminals trying to connect that are not registered (or are switched off here)
                    </div>
                    {unknownDevices.map((device) => (
                        <div key={device.serial_number} className="flex flex-wrap items-center gap-3">
                            <code>{device.serial_number}</code>
                            <span className="text-xs opacity-80">
                                from {device.ip}, {ago(device.seen_at)}
                            </span>
                            {!device.inactive && (
                                <button
                                    type="button"
                                    onClick={() => form.setData({ ...blank, serial_number: device.serial_number })}
                                    className="text-xs font-semibold underline"
                                >
                                    Register it
                                </button>
                            )}
                        </div>
                    ))}
                </div>
            )}

            {devices.length === 0 ? (
                <Empty>No terminal is registered for this company yet.</Empty>
            ) : (
                <ul className="grid gap-3 md:grid-cols-2">
                    {devices.map((device) => {
                        const online = device.is_active && device.last_seen_at && Date.now() - new Date(device.last_seen_at).getTime() < 10 * 60000;
                        return (
                            <li key={device.id} className="bg-background/50 rounded-xl border p-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2 font-medium">
                                            <Fingerprint className="text-primary size-4" /> {device.name}
                                        </div>
                                        <div className="text-muted-foreground mt-0.5 text-xs">
                                            {device.serial_number}
                                            {device.location && ` · ${device.location}`}
                                        </div>
                                    </div>
                                    <span
                                        className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ${online ? 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300' : 'bg-muted text-muted-foreground'}`}
                                    >
                                        {online ? <Wifi className="size-3" /> : <WifiOff className="size-3" />}
                                        {!device.is_active ? 'Switched off' : online ? 'Online' : 'Offline'}
                                    </span>
                                </div>
                                <div className="text-muted-foreground mt-3 text-xs">
                                    Last contact {ago(device.last_seen_at)} · last punch {ago(device.last_punch_at)} · {device.punches_count} punches
                                </div>
                                {device.commands_waiting + device.commands_done + device.commands_failed > 0 && (
                                    <div className="text-muted-foreground mt-1 text-xs">
                                        Staff sent: {device.commands_done} done
                                        {device.commands_waiting > 0 && ` · ${device.commands_waiting} waiting for the terminal`}
                                        {device.commands_failed > 0 && (
                                            <span className="text-destructive"> · {device.commands_failed} refused (send again)</span>
                                        )}
                                    </div>
                                )}
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {device.is_active && (
                                        <button type="button" onClick={() => pushStaff(device)} className={secondaryButton}>
                                            <Send className="size-3.5" /> Send staff to terminal
                                        </button>
                                    )}
                                    <button type="button" onClick={() => edit(device)} className={secondaryButton}>
                                        <Pencil className="size-3.5" /> Edit
                                    </button>
                                    <button type="button" onClick={() => remove(device)} className={dangerButton}>
                                        <Trash2 className="size-3.5" />
                                    </button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}

            <form onSubmit={submit} className="grid gap-3 border-t pt-4 sm:grid-cols-4">
                <h3 className="text-sm font-semibold sm:col-span-4">{editing ? 'Edit terminal' : 'Register a terminal'}</h3>
                <Field label="Name" error={form.errors.name}>
                    <TextInput value={form.data.name} onChange={(v) => form.setData('name', v)} placeholder="e.g. Main gate" required />
                </Field>
                <Field label="Serial number" error={form.errors.serial_number}>
                    <TextInput value={form.data.serial_number} onChange={(v) => form.setData('serial_number', v.trim())} required />
                </Field>
                <Field label="Location" error={form.errors.location}>
                    <TextInput value={form.data.location} onChange={(v) => form.setData('location', v)} placeholder="Optional" />
                </Field>
                <div className="flex items-end pb-3">
                    <Checkbox label="Accept punches" checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
                </div>
                <div className="flex gap-2 sm:col-span-4">
                    <button type="submit" disabled={form.processing} className={primaryButton}>
                        {editing ? 'Save terminal' : 'Register terminal'}
                    </button>
                    {editing && (
                        <button type="button" onClick={done} className={secondaryButton}>
                            Cancel
                        </button>
                    )}
                </div>
            </form>
        </Card>
    );
}

function Shifts({ schedules }: { schedules: Schedule[] }) {
    const blank = {
        name: '',
        start_time: '08:00',
        end_time: '17:00',
        break_minutes: 60,
        grace_minutes: 10,
        work_days: [1, 2, 3, 4, 5],
        is_default: false,
    };
    const [editing, setEditing] = useState<number | null>(null);
    const form = useForm(blank);
    const edit = (s: Schedule) => {
        setEditing(s.id);
        form.setData({
            name: s.name,
            start_time: s.start_time,
            end_time: s.end_time,
            break_minutes: s.break_minutes,
            grace_minutes: s.grace_minutes,
            work_days: s.work_days,
            is_default: s.is_default,
        });
    };
    const done = () => {
        setEditing(null);
        form.setData(blank);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: done };
        if (editing) form.put(route('erp.hrm.attendance.shifts.update', editing), options);
        else form.post(route('erp.hrm.attendance.shifts.store'), options);
    };
    const remove = (s: Schedule) => {
        if (confirm(`Remove the ${s.name} shift? Staff on it will follow the default shift.`)) {
            router.delete(route('erp.hrm.attendance.shifts.destroy', s.id), { preserveScroll: true });
        }
    };
    const toggleDay = (day: number) =>
        form.setData(
            'work_days',
            form.data.work_days.includes(day) ? form.data.work_days.filter((d) => d !== day) : [...form.data.work_days, day].sort(),
        );

    return (
        <Card title="Shifts">
            <p className="text-muted-foreground text-sm">
                Lateness, early leaving and overtime are measured against each person&apos;s shift. Anyone without one follows the default shift.
            </p>
            {schedules.length === 0 ? (
                <Empty>No shift yet. Add one below; the first becomes the default.</Empty>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {schedules.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                            <div className="min-w-0 flex-1">
                                <div className="font-medium">
                                    {s.name}
                                    {s.is_default && (
                                        <span className="bg-primary/10 text-primary ml-2 rounded-full px-2 py-0.5 text-xs">Default</span>
                                    )}
                                </div>
                                <div className="text-muted-foreground text-xs">
                                    {s.start_time}–{s.end_time} · {s.break_minutes} min break · {s.grace_minutes} min grace ·{' '}
                                    {DAYS.filter(([d]) => s.work_days.includes(d))
                                        .map(([, n]) => n)
                                        .join(', ')}{' '}
                                    · {s.employees_count} assigned
                                </div>
                            </div>
                            <button type="button" onClick={() => edit(s)} className={secondaryButton}>
                                <Pencil className="size-3.5" /> Edit
                            </button>
                            <button type="button" onClick={() => remove(s)} className={dangerButton}>
                                <Trash2 className="size-3.5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={submit} className="grid gap-3 border-t pt-4 sm:grid-cols-5">
                <h3 className="text-sm font-semibold sm:col-span-5">{editing ? 'Edit shift' : 'Add a shift'}</h3>
                <Field label="Name" error={form.errors.name} className="sm:col-span-1">
                    <TextInput value={form.data.name} onChange={(v) => form.setData('name', v)} placeholder="e.g. Office" required />
                </Field>
                <Field label="Starts" error={form.errors.start_time}>
                    <TextInput type="time" value={form.data.start_time} onChange={(v) => form.setData('start_time', v)} required />
                </Field>
                <Field label="Ends" error={form.errors.end_time}>
                    <TextInput type="time" value={form.data.end_time} onChange={(v) => form.setData('end_time', v)} required />
                </Field>
                <Field label="Break (min)" error={form.errors.break_minutes}>
                    <TextInput
                        type="number"
                        min={0}
                        max={240}
                        value={form.data.break_minutes}
                        onChange={(v) => form.setData('break_minutes', Number(v))}
                    />
                </Field>
                <Field label="Grace (min)" error={form.errors.grace_minutes}>
                    <TextInput
                        type="number"
                        min={0}
                        max={120}
                        value={form.data.grace_minutes}
                        onChange={(v) => form.setData('grace_minutes', Number(v))}
                    />
                </Field>
                <div className="grid gap-1.5 text-sm sm:col-span-5">
                    <span className="font-medium">Working days</span>
                    <div className="flex flex-wrap gap-2">
                        {DAYS.map(([day, name]) => (
                            <button
                                key={day}
                                type="button"
                                aria-pressed={form.data.work_days.includes(day)}
                                onClick={() => toggleDay(day)}
                                className={`min-h-10 min-w-12 rounded-xl border px-3 text-sm font-medium transition ${form.data.work_days.includes(day) ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted'}`}
                            >
                                {name}
                            </button>
                        ))}
                    </div>
                    {form.errors.work_days && <span className="text-destructive text-xs">{form.errors.work_days}</span>}
                </div>
                <div className="sm:col-span-5">
                    <Checkbox
                        label="Default shift for anyone without one"
                        checked={form.data.is_default}
                        onChange={(v) => form.setData('is_default', v)}
                    />
                </div>
                <div className="flex gap-2 sm:col-span-5">
                    <button type="submit" disabled={form.processing} className={primaryButton}>
                        {editing ? 'Save shift' : 'Add shift'}
                    </button>
                    {editing && (
                        <button type="button" onClick={done} className={secondaryButton}>
                            Cancel
                        </button>
                    )}
                </div>
            </form>
        </Card>
    );
}

function StaffIds({ staff, schedules, unmatched, search }: { staff: Staff[]; schedules: Schedule[]; unmatched: Props['unmatched']; search: string }) {
    const [query, setQuery] = useState(search);
    useLiveSearch(query, () =>
        router.get(route('erp.hrm.attendance.setup'), query ? { search: query } : {}, { preserveState: true, preserveScroll: true }),
    );
    const missing = staff.filter((s) => !s.clock_id).length;

    return (
        <Card title="Staff clock IDs">
            <p className="text-muted-foreground text-sm">
                The system gives everyone the next free clock ID when they are added, and the number never changes. Names and numbers are sent to the
                terminals for you; enrol each person&apos;s face or finger under the number shown here.
            </p>
            {missing > 0 && (
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <span>
                        {missing} of {staff.length} people have no clock ID.
                    </span>
                    <button
                        type="button"
                        className={secondaryButton}
                        onClick={() => router.post(route('erp.hrm.attendance.staff.clock-ids'), {}, { preserveScroll: true })}
                    >
                        Give them the next free numbers
                    </button>
                </div>
            )}
            {unmatched.length > 0 && (
                <div className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                    <div className="font-medium">Clock IDs with punches but no person</div>
                    <p className="mt-1 text-xs opacity-80">
                        Someone was enrolled on the terminal under a number nobody has. Re-enrol them under their own clock ID below; punches under
                        these numbers are not counted.
                    </p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {unmatched.map((u) => (
                            <span key={u.clock_id} className="rounded-lg bg-white/60 px-2.5 py-1 text-xs dark:bg-black/20">
                                <strong>{u.clock_id}</strong> · {u.punches} punches · last {u.last_punch.slice(0, 16)}
                            </span>
                        ))}
                    </div>
                </div>
            )}
            <div className="max-w-sm">
                <TextInput value={query} onChange={setQuery} placeholder="Find a person" />
            </div>
            {staff.length === 0 ? (
                <Empty>No active staff match.</Empty>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {staff.map((person) => (
                        <StaffRow key={person.id} person={person} schedules={schedules} />
                    ))}
                </ul>
            )}
        </Card>
    );
}

function StaffRow({ person, schedules }: { person: Staff; schedules: Schedule[] }) {
    const form = useForm({ work_schedule_id: person.work_schedule_id ? String(person.work_schedule_id) : '' });
    const dirty = form.data.work_schedule_id !== (person.work_schedule_id ? String(person.work_schedule_id) : '');
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.hrm.attendance.staff.update', person.id), { preserveScroll: true, preserveState: true });
    };

    return (
        <li>
            <form onSubmit={submit} className="grid items-start gap-3 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_8rem_12rem_auto]">
                <div className="min-w-0 pt-2">
                    <div className="truncate text-sm font-medium">{personName(person)}</div>
                    <div className="text-muted-foreground truncate text-xs">
                        {person.employee_number}
                        {person.department && ` · ${person.department}`}
                    </div>
                </div>
                <div className="pt-2 text-sm" title="Handed out by the system; cannot be changed">
                    <span className="text-muted-foreground text-xs">Clock ID </span>
                    <span className="font-mono font-semibold tabular-nums">{person.clock_id ?? '—'}</span>
                </div>
                <Select
                    value={form.data.work_schedule_id}
                    onChange={(v) => form.setData('work_schedule_id', v)}
                    options={schedules.map((s) => ({ value: String(s.id), label: s.name }))}
                    placeholder="Default shift"
                />
                <button type="submit" disabled={!dirty || form.processing} className={primaryButton}>
                    Save
                </button>
            </form>
        </li>
    );
}
