import { StatusBadge, inputClass, instalmentStatus, money, type CreditorRow } from '@/components/erp/creditors';
import { ExportButtons, readableDate, thClass, theadClass } from '@/components/erp/list-tools';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarRange, Pencil, Trash2 } from 'lucide-react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Creditor = CreditorRow & { due_date: string | null; terms: string | null; vendor_id: number | null };
type Instalment = { number: number; due_date: string; amount: number; paid: number; outstanding: number; balance_after: number; status: string };
type Line = {
    id: number;
    date: string;
    kind: 'owed' | 'paid';
    description: string;
    owed: number;
    paid: number;
    balance: number;
    amount: number;
    reference: string | null;
    notes: string | null;
    source: string;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    creditor: Creditor;
    schedule: Instalment[];
    statement: Line[];
    categories: string[];
    currencies: string[];
    vendors: { id: number; code: string | null; name: string }[];
    canManage: boolean;
};

const card = 'bg-card/70 rounded-2xl border p-5';
const today = () => new Date().toISOString().slice(0, 10);

export default function CreditorShow({ creditor, schedule, statement, categories, currencies, vendors, canManage }: Props) {
    const cur = creditor.currency;
    const hasPlan = schedule.length > 0;
    const remove = () => {
        if (confirm(`Remove ${creditor.name} and everything recorded for them? This cannot be undone.`)) {
            router.delete(route('erp.accounting.creditors.destroy', creditor.id));
        }
    };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <Link
                href={route('erp.accounting.creditors.index')}
                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
            >
                <ArrowLeft className="size-4" /> Creditors
            </Link>

            <section className="from-primary/15 via-card to-card rounded-3xl border bg-gradient-to-br p-6 sm:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <p className="text-muted-foreground text-sm">
                            {creditor.category}
                            {creditor.project && ` · ${creditor.project}`}
                        </p>
                        <h1 className="mt-1 text-3xl font-bold tracking-tight">{creditor.name}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {[creditor.service, creditor.service_dates].filter(Boolean).join(' · ')}
                            {creditor.vendor && (
                                <>
                                    {' · Supplier '}
                                    <Link href={route('erp.purchase.vendors.show', creditor.vendor.id)} className="text-primary hover:underline">
                                        {creditor.vendor.name}
                                    </Link>
                                </>
                            )}
                        </p>
                        <div className="mt-2">
                            <StatusBadge row={creditor} />
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <ExportButtons href={(format) => route('erp.accounting.creditors.statement', { creditor: creditor.id, format })} />
                        {canManage && (
                            <button
                                type="button"
                                onClick={remove}
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm text-rose-700 hover:bg-rose-500/10 dark:text-rose-400"
                            >
                                <Trash2 className="size-4" /> Remove
                            </button>
                        )}
                    </div>
                </div>
                <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Tile label={hasPlan ? 'Agreed amount' : 'Total owed'} value={`${cur} ${money(creditor.owed)}`} />
                    <Tile label="Total paid" value={`${cur} ${money(creditor.paid)}`} />
                    <Tile label="Balance outstanding" value={`${cur} ${money(creditor.balance)}`} strong />
                    {hasPlan ? (
                        <Tile label="Arrears" value={`${cur} ${money(creditor.arrears)}`} warn={creditor.arrears > 0} />
                    ) : (
                        <Tile
                            label="Next due"
                            value={creditor.next_due ? readableDate(creditor.next_due) : '—'}
                            warn={creditor.status === 'overdue'}
                        />
                    )}
                </div>
                {creditor.terms && <p className="text-muted-foreground mt-4 text-sm">{creditor.terms}</p>}
            </section>

            {(hasPlan || canManage) && <Plan creditor={creditor} schedule={schedule} canManage={canManage} />}

            <Statement creditor={creditor} statement={statement} canManage={canManage} />

            {canManage && <Details creditor={creditor} categories={categories} currencies={currencies} vendors={vendors} />}
        </main>
    );
}

function Tile({ label, value, strong, warn }: { label: string; value: string; strong?: boolean; warn?: boolean }) {
    return (
        <div className={`bg-background/60 rounded-2xl border p-4 ${warn ? 'border-rose-300 dark:border-rose-500/40' : ''}`}>
            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
            <p className={`mt-1 font-bold tabular-nums ${strong ? 'text-2xl' : 'text-xl'} ${warn ? 'text-rose-700 dark:text-rose-400' : ''}`}>
                {value}
            </p>
        </div>
    );
}

function Section({ title, icon, children, action }: { title: string; icon?: ReactNode; children: ReactNode; action?: ReactNode }) {
    return (
        <section className={card}>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    {icon}
                    {title}
                </h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function Plan({ creditor, schedule, canManage }: { creditor: Creditor; schedule: Instalment[]; canManage: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        count: String(schedule.length || 10),
        first_due: schedule[0]?.due_date ?? today(),
        total: String(creditor.owed || ''),
    });
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.accounting.creditors.plan', creditor.id), { preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    const clear = () => {
        if (confirm('Remove the instalment plan? Payments stay as they are.')) {
            router.put(route('erp.accounting.creditors.plan', creditor.id), { count: 0 }, { preserveScroll: true });
        }
    };
    return (
        <Section
            title={schedule.length ? `Payment schedule (${schedule.length} instalments)` : 'Payment schedule'}
            icon={<CalendarRange className="text-primary size-5" />}
            action={
                canManage && (
                    <span className="flex gap-2">
                        <button type="button" onClick={() => setOpen(!open)} className="text-primary text-sm font-medium hover:underline">
                            {schedule.length ? 'Change plan' : 'Set up instalments'}
                        </button>
                        {schedule.length > 0 && (
                            <button type="button" onClick={clear} className="text-muted-foreground text-sm hover:underline">
                                Remove plan
                            </button>
                        )}
                    </span>
                )
            }
        >
            {open && (
                <form onSubmit={save} className="bg-muted/30 mb-4 grid gap-3 rounded-xl border p-4 sm:grid-cols-4">
                    <label className="grid gap-1 text-sm">
                        <span>Amount to spread</span>
                        <input
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                            value={form.data.total}
                            onChange={(e) => form.setData('total', e.target.value)}
                            className={inputClass}
                        />
                        {form.errors.total && <span className="text-destructive text-xs">{form.errors.total}</span>}
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>Monthly instalments</span>
                        <input
                            type="number"
                            min="1"
                            max="120"
                            required
                            value={form.data.count}
                            onChange={(e) => form.setData('count', e.target.value)}
                            className={inputClass}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>First due</span>
                        <input
                            type="date"
                            required
                            value={form.data.first_due}
                            onChange={(e) => form.setData('first_due', e.target.value)}
                            className={inputClass}
                        />
                        {form.errors.first_due && <span className="text-destructive text-xs">{form.errors.first_due}</span>}
                    </label>
                    <div className="flex items-end">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-primary text-primary-foreground min-h-10 w-full rounded-xl px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            Save plan
                        </button>
                    </div>
                    <p className="text-muted-foreground text-xs sm:col-span-4">
                        Equal monthly amounts on the same day each month; the last one takes up any rounding. Payments are counted against the oldest
                        instalment first.
                    </p>
                </form>
            )}
            {schedule.length === 0 ? (
                !open && <p className="text-muted-foreground text-sm">No instalment plan. Set one up when payment is agreed in instalments.</p>
            ) : (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className={theadClass}>
                            <tr>
                                <th className={thClass}>No.</th>
                                <th className={thClass}>Due date</th>
                                <th className={`${thClass} text-right`}>Instalment</th>
                                <th className={`${thClass} text-right`}>Paid towards it</th>
                                <th className={`${thClass} text-right`}>Balance after</th>
                                <th className={thClass}>Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {schedule.map((i) => {
                                const s = instalmentStatus[i.status] ?? instalmentStatus.upcoming;
                                return (
                                    <tr key={i.number}>
                                        <td className="px-4 py-2.5">{i.number}</td>
                                        <td className="px-4 py-2.5 whitespace-nowrap">{readableDate(i.due_date)}</td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">{money(i.amount)}</td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">{i.paid ? money(i.paid) : '—'}</td>
                                        <td className="px-4 py-2.5 text-right tabular-nums">{money(i.balance_after)}</td>
                                        <td className="px-4 py-2.5">
                                            <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${s.className}`}>
                                                {s.label}
                                            </span>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </Section>
    );
}

function Statement({ creditor, statement, canManage }: { creditor: Creditor; statement: Line[]; canManage: boolean }) {
    const blank = { kind: 'paid' as 'owed' | 'paid', entry_date: today(), amount: '', reference: '', notes: '' };
    const form = useForm(blank);
    const [editing, setEditing] = useState<Line | null>(null);
    const formRef = useRef<HTMLFormElement>(null);
    const stop = () => {
        setEditing(null);
        form.clearErrors();
        form.setData(blank);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (editing) {
            form.put(route('erp.accounting.creditors.entries.update', editing.id), { preserveScroll: true, onSuccess: stop });
        } else {
            form.post(route('erp.accounting.creditors.entries.store', creditor.id), { preserveScroll: true, onSuccess: () => form.setData(blank) });
        }
    };
    const edit = (line: Line) => {
        setEditing(line);
        form.clearErrors();
        form.setData({
            kind: line.kind,
            entry_date: line.date,
            amount: String(line.amount),
            reference: line.reference ?? '',
            notes: line.notes ?? '',
        });
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };
    const remove = (line: Line) => {
        const note = line.source === 'import' ? '\n\nThis line came from an import; importing that file again brings it back.' : '';
        if (confirm(`Remove "${line.description}" of ${money(line.amount)}?${note}`)) {
            router.delete(route('erp.accounting.creditors.entries.destroy', line.id), {
                preserveScroll: true,
                onSuccess: () => editing?.id === line.id && stop(),
            });
        }
    };

    return (
        <Section title="Statement">
            {canManage && (
                <form
                    ref={formRef}
                    onSubmit={submit}
                    className={`mb-4 grid gap-3 rounded-xl border p-4 sm:grid-cols-6 ${editing ? 'border-primary ring-primary/20 ring-2' : 'bg-muted/30'}`}
                >
                    <p className="text-sm font-semibold sm:col-span-6">{editing ? 'Correct this line' : 'Record a payment or an amount owed'}</p>
                    <label className="grid gap-1 text-sm">
                        <span>What</span>
                        <select
                            value={form.data.kind}
                            onChange={(e) => form.setData('kind', e.target.value as 'owed' | 'paid')}
                            className={inputClass}
                        >
                            <option value="paid">Payment made</option>
                            <option value="owed">Amount owed</option>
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
                        <span>Amount ({creditor.currency})</span>
                        <input
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                            value={form.data.amount}
                            onChange={(e) => form.setData('amount', e.target.value)}
                            className={inputClass}
                        />
                        {form.errors.amount && <span className="text-destructive text-xs">{form.errors.amount}</span>}
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>Reference</span>
                        <input
                            value={form.data.reference}
                            onChange={(e) => form.setData('reference', e.target.value)}
                            placeholder="Bank ref, invoice no."
                            maxLength={120}
                            className={inputClass}
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span>Note</span>
                        <input
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            maxLength={1000}
                            className={inputClass}
                        />
                    </label>
                    <div className="flex items-end gap-2">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-primary text-primary-foreground min-h-10 w-full rounded-xl px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            {editing ? 'Save' : 'Record'}
                        </button>
                        {editing && (
                            <button type="button" onClick={stop} className="min-h-10 rounded-xl border px-3 text-sm">
                                Cancel
                            </button>
                        )}
                    </div>
                </form>
            )}
            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full min-w-[720px] text-sm">
                    <thead className={theadClass}>
                        <tr>
                            <th className={thClass}>Date</th>
                            <th className={thClass}>Description</th>
                            <th className={thClass}>Reference</th>
                            <th className={`${thClass} text-right`}>Owed</th>
                            <th className={`${thClass} text-right`}>Paid</th>
                            <th className={`${thClass} text-right`}>Balance</th>
                            {canManage && <th className={thClass} />}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {statement.length === 0 && (
                            <tr>
                                <td colSpan={7} className="text-muted-foreground px-4 py-10 text-center">
                                    Nothing recorded yet.
                                </td>
                            </tr>
                        )}
                        {statement.map((line) => (
                            <tr key={line.id} className={editing?.id === line.id ? 'bg-primary/5' : ''}>
                                <td className="px-4 py-2.5 whitespace-nowrap">{readableDate(line.date)}</td>
                                <td className="px-4 py-2.5">{line.description}</td>
                                <td className="text-muted-foreground px-4 py-2.5">{line.reference}</td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{line.owed ? money(line.owed) : ''}</td>
                                <td className="px-4 py-2.5 text-right text-emerald-700 tabular-nums dark:text-emerald-400">
                                    {line.paid ? money(line.paid) : ''}
                                </td>
                                <td className="px-4 py-2.5 text-right font-medium tabular-nums">{money(line.balance)}</td>
                                {canManage && (
                                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                                        <button
                                            type="button"
                                            onClick={() => edit(line)}
                                            className="text-muted-foreground hover:text-foreground p-1"
                                            aria-label={`Edit ${line.description}`}
                                        >
                                            <Pencil className="size-4" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => remove(line)}
                                            className="text-muted-foreground p-1 hover:text-rose-600"
                                            aria-label={`Remove ${line.description}`}
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Section>
    );
}

function Details({
    creditor,
    categories,
    currencies,
    vendors,
}: {
    creditor: Creditor;
    categories: string[];
    currencies: string[];
    vendors: Props['vendors'];
}) {
    const form = useForm({
        name: creditor.name,
        category: creditor.category,
        service: creditor.service ?? '',
        project: creditor.project ?? '',
        service_dates: creditor.service_dates ?? '',
        currency_code: creditor.currency,
        due_date: creditor.due_date ?? '',
        notes: creditor.notes ?? '',
        terms: creditor.terms ?? '',
        vendor_id: creditor.vendor_id ? String(creditor.vendor_id) : '',
    });
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.accounting.creditors.update', creditor.id), { preserveScroll: true });
    };
    type Key = keyof typeof form.data;
    const field = (key: Key, label: string, props: Record<string, unknown> = {}) => (
        <label className="grid gap-1 text-sm">
            <span>{label}</span>
            <input value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} className={inputClass} {...props} />
            {form.errors[key] && <span className="text-destructive text-xs">{form.errors[key]}</span>}
        </label>
    );
    return (
        <Section title="Details">
            <form onSubmit={save} className="grid gap-4 sm:grid-cols-3">
                {field('name', 'Creditor name', { required: true, maxLength: 160 })}
                <label className="grid gap-1 text-sm">
                    <span>Group</span>
                    <input
                        list="creditor-groups-edit"
                        value={form.data.category}
                        onChange={(e) => form.setData('category', e.target.value)}
                        required
                        maxLength={80}
                        className={inputClass}
                    />
                    <datalist id="creditor-groups-edit">
                        {categories.map((c) => (
                            <option key={c} value={c} />
                        ))}
                    </datalist>
                </label>
                {field('service', 'Nature of service', { maxLength: 200 })}
                {field('project', 'Project', { maxLength: 120 })}
                {field('service_dates', 'Date(s) service provided', { maxLength: 120 })}
                <label className="grid gap-1 text-sm">
                    <span>Currency</span>
                    <select value={form.data.currency_code} onChange={(e) => form.setData('currency_code', e.target.value)} className={inputClass}>
                        {currencies.map((c) => (
                            <option key={c} value={c}>
                                {c}
                            </option>
                        ))}
                    </select>
                </label>
                {field('due_date', 'Next due date (when there is no plan)', { type: 'date' })}
                <label className="grid gap-1 text-sm">
                    <span>Supplier in Purchases</span>
                    <select value={form.data.vendor_id} onChange={(e) => form.setData('vendor_id', e.target.value)} className={inputClass}>
                        <option value="">Not linked</option>
                        {vendors.map((v) => (
                            <option key={v.id} value={v.id}>
                                {[v.code, v.name].filter(Boolean).join(' · ')}
                            </option>
                        ))}
                    </select>
                </label>
                {field('notes', 'Notes', { maxLength: 500 })}
                <label className="grid gap-1 text-sm sm:col-span-3">
                    <span>Terms</span>
                    <textarea
                        rows={2}
                        value={form.data.terms}
                        onChange={(e) => form.setData('terms', e.target.value)}
                        maxLength={2000}
                        className={`${inputClass} py-2`}
                    />
                </label>
                <div className="flex justify-end sm:col-span-3">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-primary text-primary-foreground min-h-10 rounded-xl px-4 text-sm font-semibold disabled:opacity-60"
                    >
                        Save details
                    </button>
                </div>
            </form>
        </Section>
    );
}
