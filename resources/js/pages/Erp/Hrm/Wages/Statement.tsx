import { ExportButtons, readableDate, thClass, theadClass } from '@/components/erp/list-tools';
import { ActionButton } from '@/components/erp/record-actions';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil, Trash2 } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Line = {
    date: string;
    description: string;
    owed: number;
    paid: number;
    balance: number;
    people: number;
    entry_id: number | null;
    manual: boolean;
    entry: {
        kind: 'owed' | 'paid';
        date: string;
        amount: number;
        period_label: string | null;
        reference: string | null;
        notes: string | null;
        source: string;
    } | null;
};
type Person = {
    id: number;
    code: string | null;
    name: string;
    employer: string | null;
    department: string | null;
    owed: number;
    paid: number;
    balance: number;
    last_paid_on: string | null;
    terminated?: boolean;
    terminated_on?: string | null;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    scope: { type: 'person' | 'department' | 'employer'; value: string | number; list?: 'current' | 'terminated' | null };
    title: string;
    account: (Person & { aliases: string[] }) | null;
    statement: { lines: Line[]; owed: number; paid: number; balance: number };
    people: Person[];
    canManage: boolean;
};

const money = (amount: number) => amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const inputClass = 'border-input bg-background/70 min-h-10 w-full rounded-xl border px-3 text-sm';

export default function WagesStatement({ company, scope, title, account, statement, people, canManage }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const grouped = scope.type !== 'person';
    const query = { [scope.type === 'person' ? 'account' : scope.type]: scope.value, ...(scope.list ? { list: scope.list } : {}) };
    const toTerminated = scope.list === 'terminated' || account?.terminated === true;
    const kindLabel = { person: 'Person', department: 'Department', employer: 'Employer' }[scope.type];

    const form = useForm({
        wage_account_id: account?.id ?? 0,
        kind: 'paid',
        entry_date: new Date().toISOString().slice(0, 10),
        amount: '',
        period_label: '',
        reference: '',
        notes: '',
    });
    const [editing, setEditing] = useState<Line | null>(null);
    const formRef = useRef<HTMLFormElement>(null);
    const fromSheet = editing?.entry !== null && editing?.entry?.source !== 'manual';
    const stopEditing = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            ...form.data,
            kind: 'paid',
            entry_date: new Date().toISOString().slice(0, 10),
            amount: '',
            period_label: '',
            reference: '',
            notes: '',
        });
    };
    const record = (event: FormEvent) => {
        event.preventDefault();
        if (editing?.entry_id) {
            form.put(route('erp.hrm.wages.entries.update', editing.entry_id), { preserveScroll: true, onSuccess: stopEditing });
            return;
        }
        form.post(route('erp.hrm.wages.entries.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset('amount', 'period_label', 'reference', 'notes'),
        });
    };
    const edit = (line: Line) => {
        if (!line.entry) return;
        setEditing(line);
        form.clearErrors();
        form.setData({
            ...form.data,
            kind: line.entry.kind,
            entry_date: line.entry.date,
            amount: String(line.entry.amount),
            period_label: line.entry.period_label ?? '',
            reference: line.entry.reference ?? '',
            notes: line.entry.notes ?? '',
        });
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };
    const remove = (line: Line) => {
        const sheetNote = line.manual
            ? ''
            : '\n\nThis line came from a spreadsheet. Importing that spreadsheet again brings it back, so correct the spreadsheet too.';
        if (line.entry_id && window.confirm(`Remove "${line.description}" of ${money(line.owed || line.paid)}?${sheetNote}`)) {
            router.delete(route('erp.hrm.wages.entries.destroy', line.entry_id), {
                preserveScroll: true,
                onSuccess: () => editing?.entry_id === line.entry_id && stopEditing(),
            });
        }
    };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <Link
                        href={toTerminated ? route('erp.hrm.wages.index', { list: 'terminated' }) : route('erp.hrm.wages.index')}
                        className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline"
                    >
                        <ArrowLeft className="size-4" /> {toTerminated ? 'Salaries owed · terminated staff' : 'Salaries owed'}
                    </Link>
                    <p className="text-muted-foreground mt-2 text-xs tracking-wide uppercase">Salary statement · {kindLabel}</p>
                    <h1 className="text-2xl font-semibold">{title}</h1>
                    {account?.terminated && (
                        <p className="mt-1 inline-flex items-center gap-1 rounded-full bg-rose-500/10 px-2.5 py-0.5 text-xs font-medium text-rose-700 dark:text-rose-400">
                            Terminated{account.terminated_on ? ` ${readableDate(account.terminated_on)}` : ''} · still paid from here
                        </p>
                    )}
                    {account && (
                        <p className="text-muted-foreground mt-1 text-sm">
                            {[account.employer, account.department].filter(Boolean).join(' · ') || 'No employer or department yet'}
                            {account.aliases.length > 0 && <> · also written as {account.aliases.join(', ')}</>}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    <ExportButtons href={(format) => route('erp.hrm.wages.statement.export', { format, ...query })} />
                </div>
            </header>

            <section className="grid gap-3 sm:grid-cols-3">
                {[
                    ['Owed', statement.owed],
                    ['Paid', statement.paid],
                    ['Still owed', statement.balance],
                ].map(([label, value]) => (
                    <div key={label as string} className={`bg-card/70 rounded-xl border p-4 ${label === 'Still owed' ? 'border-primary/40' : ''}`}>
                        <p className="text-muted-foreground text-xs tracking-wide uppercase">{label}</p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                            {company.default_currency} {money(value as number)}
                        </p>
                    </div>
                ))}
            </section>

            {errors.entry && <p className="text-destructive text-sm">{errors.entry}</p>}

            {account && canManage && (
                <form
                    ref={formRef}
                    onSubmit={record}
                    className={`bg-card/70 grid gap-3 rounded-xl border p-4 sm:grid-cols-6 ${editing ? 'border-primary ring-primary/20 ring-2' : ''}`}
                >
                    <div className="flex flex-wrap items-baseline justify-between gap-2 sm:col-span-6">
                        <h2 className="font-medium">{editing ? `Edit line: ${editing.description}` : 'Record a payment'}</h2>
                        {editing && fromSheet && (
                            <p className="text-xs text-amber-700 dark:text-amber-400">
                                From a spreadsheet: importing that spreadsheet again replaces this with what the spreadsheet says.
                            </p>
                        )}
                    </div>
                    <label className="grid gap-1 text-sm">
                        <span>What</span>
                        <select value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)} className={inputClass}>
                            <option value="paid">Payment made</option>
                            <option value="owed">More owed</option>
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>Date</span>
                        <input
                            type="date"
                            required
                            value={form.data.entry_date}
                            onChange={(e) => form.setData('entry_date', e.target.value)}
                            className={inputClass}
                        />
                        {form.errors.entry_date && <span className="text-destructive text-xs">{form.errors.entry_date}</span>}
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>Amount ({company.default_currency})</span>
                        <input
                            type="number"
                            required
                            min="0.01"
                            step="0.01"
                            value={form.data.amount}
                            onChange={(e) => form.setData('amount', e.target.value)}
                            className={inputClass}
                        />
                        {form.errors.amount && <span className="text-destructive text-xs">{form.errors.amount}</span>}
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>{form.data.kind === 'owed' ? 'For (e.g. Dec 2026)' : 'Period (optional)'}</span>
                        <input
                            value={form.data.period_label}
                            onChange={(e) => form.setData('period_label', e.target.value)}
                            className={inputClass}
                            maxLength={80}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>Reference</span>
                        <input
                            value={form.data.reference}
                            onChange={(e) => form.setData('reference', e.target.value)}
                            placeholder="Cash, bank, voucher no."
                            className={inputClass}
                            maxLength={120}
                        />
                    </label>
                    <div className="flex items-end gap-2">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-primary text-primary-foreground min-h-10 w-full rounded-xl px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            {editing ? 'Save changes' : 'Save'}
                        </button>
                        {editing && (
                            <button type="button" onClick={stopEditing} className="min-h-10 rounded-xl border px-3 text-sm">
                                Cancel
                            </button>
                        )}
                    </div>
                </form>
            )}

            <section className="bg-card/70 overflow-hidden rounded-xl border">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[720px] text-sm">
                        <thead className={theadClass}>
                            <tr>
                                <th className={thClass}>Date</th>
                                <th className={thClass}>Description</th>
                                {grouped && <th className={`${thClass} text-right`}>People</th>}
                                <th className={`${thClass} text-right`}>Owed</th>
                                <th className={`${thClass} text-right`}>Paid</th>
                                <th className={`${thClass} text-right`}>Balance</th>
                                {canManage && !grouped && <th className={thClass} />}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {statement.lines.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-muted-foreground px-4 py-10 text-center">
                                        Nothing has been owed or paid yet.
                                    </td>
                                </tr>
                            )}
                            {statement.lines.map((line, index) => (
                                <tr key={index} className={editing && editing.entry_id === line.entry_id ? 'bg-primary/5' : ''}>
                                    <td className="px-4 py-2.5 whitespace-nowrap">{readableDate(line.date)}</td>
                                    <td className="px-4 py-2.5">{line.description}</td>
                                    {grouped && <td className="text-muted-foreground px-4 py-2.5 text-right tabular-nums">{line.people}</td>}
                                    <td className="px-4 py-2.5 text-right tabular-nums">{line.owed ? money(line.owed) : ''}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums">{line.paid ? money(line.paid) : ''}</td>
                                    <td className="px-4 py-2.5 text-right font-medium tabular-nums">{money(line.balance)}</td>
                                    {canManage && !grouped && (
                                        <td className="px-2 py-1.5 text-right">
                                            {line.entry_id && (
                                                <span className="inline-flex gap-1">
                                                    <ActionButton icon={Pencil} label="Edit" tone="edit" onClick={() => edit(line)} />
                                                    <ActionButton icon={Trash2} label="Remove" tone="delete" onClick={() => remove(line)} />
                                                </span>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            {grouped && people.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-medium">People ({people.length})</h2>
                    <div className="bg-card/70 overflow-x-auto rounded-xl border">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className={theadClass}>
                                <tr>
                                    <th className={thClass}>Person</th>
                                    <th className={`${thClass} text-right`}>Owed</th>
                                    <th className={`${thClass} text-right`}>Paid</th>
                                    <th className={`${thClass} text-right`}>Still owed</th>
                                    <th className={thClass}>Last paid</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {people.map((person) => (
                                    <tr key={person.id}>
                                        <td className="px-4 py-2.5">
                                            <Link
                                                href={route('erp.hrm.wages.statement', { account: person.id })}
                                                className="font-medium hover:underline"
                                            >
                                                {person.name}
                                            </Link>
                                            {person.code && <span className="text-muted-foreground ml-2 text-xs">{person.code}</span>}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">{money(person.owed)}</td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">{money(person.paid)}</td>
                                        <td className="px-4 py-2.5 text-right font-medium tabular-nums">{money(person.balance)}</td>
                                        <td className="text-muted-foreground px-4 py-2.5">{readableDate(person.last_paid_on)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </main>
    );
}
