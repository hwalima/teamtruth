import { StatusBadge, inputClass, money, type CreditorRow, type Totals } from '@/components/erp/creditors';
import { ExportButtons, SearchBox, StatusTabs, cleanQuery, readableDate, thClass, theadClass, visitList } from '@/components/erp/list-tools';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Link, useForm } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, HandCoins, Landmark, Plus, Upload, Wallet } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Status = 'owing' | 'overdue' | 'settled' | 'all';
type Filters = { search: string; category: string; status: Status; bills: boolean };
type Group = { name: string; rows: CreditorRow[]; totals: Totals };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    filters: Filters;
    groups: Group[];
    totals: Totals;
    overall: Totals;
    overdue: number;
    dueSoon: CreditorRow[];
    categories: string[];
    currencies: string[];
    canManage: boolean;
    hasBills: boolean;
};

const card = 'bg-card/70 rounded-2xl border p-5';

export default function CreditorsIndex({
    company,
    filters,
    groups,
    totals,
    overall,
    overdue,
    dueSoon,
    categories,
    currencies,
    canManage,
    hasBills,
}: Props) {
    const cur = company.default_currency;
    const [search, setSearch] = useState(filters.search);
    const [adding, setAdding] = useState(false);
    const query = cleanQuery({
        search: filters.search,
        category: filters.category,
        status: filters.status === 'owing' ? '' : filters.status,
        bills: filters.bills ? '' : '0',
    });
    const go = (changes: Partial<Filters>) => {
        const next = { ...filters, search, ...changes };
        visitList(route('erp.accounting.creditors.index'), {
            search: next.search,
            category: next.category,
            status: next.status === 'owing' ? '' : next.status,
            bills: next.bills ? '' : '0',
        });
    };
    useLiveSearch(search, () => go({ search }));

    const main = overall[cur] ?? { owed: 0, paid: 0, balance: 0, arrears: 0, count: 0 };
    const shown = totals[cur] ?? { owed: 0, paid: 0, balance: 0, arrears: 0, count: 0 };
    const others = Object.entries(overall).filter(([code]) => code !== cur);
    const paidShare = main.owed > 0 ? Math.min(100, Math.round((main.paid / main.owed) * 100)) : 0;
    const amount = (row: CreditorRow, value: number) => (row.currency !== cur ? `${row.currency} ${money(value)}` : money(value));

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <section className="from-primary/15 via-card to-card relative overflow-hidden rounded-3xl border bg-gradient-to-br p-6 sm:p-8">
                <div className="bg-primary/10 pointer-events-none absolute -top-24 -right-24 size-72 rounded-full blur-3xl" />
                <div className="relative flex flex-wrap items-start justify-between gap-6">
                    <div className="min-w-0 flex-1">
                        <p className="text-muted-foreground text-sm">Accounting · {company.name}</p>
                        <h1 className="mt-1 text-3xl font-bold tracking-tight">Creditors</h1>
                        <p className="text-muted-foreground mt-1 max-w-xl text-sm">
                            Everyone the company owes in one place: service providers, tax, project consultants and loans, with what has been paid and
                            what falls due next.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <ExportButtons href={(format) => route('erp.accounting.creditors.export', { format, ...query })} />
                        {canManage && (
                            <>
                                <Link
                                    href={route('erp.accounting.creditors.import')}
                                    className="bg-background/60 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium"
                                >
                                    <Upload className="size-4" /> Import
                                </Link>
                                <button
                                    type="button"
                                    onClick={() => setAdding(true)}
                                    className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm"
                                >
                                    <Plus className="size-4" /> Add creditor
                                </button>
                            </>
                        )}
                    </div>
                </div>

                <div className="relative mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Tile icon={<Wallet className="size-4" />} label="Balance owing" value={`${cur} ${money(main.balance)}`} strong>
                        {main.count} {main.count === 1 ? 'creditor' : 'creditors'} still owed
                        {others.map(([code, t]) => (
                            <span key={code} className="block">
                                plus {code} {money(t.balance)}
                            </span>
                        ))}
                    </Tile>
                    <Tile icon={<Landmark className="size-4" />} label="Total owed" value={`${cur} ${money(main.owed)}`}>
                        to those still owed
                    </Tile>
                    <Tile icon={<HandCoins className="size-4" />} label="Paid so far" value={`${cur} ${money(main.paid)}`}>
                        <span className="bg-muted mt-2 block h-1.5 overflow-hidden rounded-full">
                            <span className="bg-primary block h-full rounded-full" style={{ width: `${paidShare}%` }} />
                        </span>
                        <span className="mt-1 block">{paidShare}% of what is owed</span>
                    </Tile>
                    <Tile
                        icon={<AlertTriangle className="size-4" />}
                        label="Overdue"
                        value={`${overdue} ${overdue === 1 ? 'creditor' : 'creditors'}`}
                    >
                        {main.arrears > 0 ? `${cur} ${money(main.arrears)} in instalment arrears` : 'No instalments in arrears'}
                    </Tile>
                </div>
            </section>

            {dueSoon.length > 0 && (
                <section className={card}>
                    <h2 className="flex items-center gap-2 font-semibold">
                        <CalendarClock className="text-primary size-4" /> Due in the next 30 days
                    </h2>
                    <ul className="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        {dueSoon.map((row) => (
                            <li key={`${row.bills ? 'b' : 'c'}${row.id}`}>
                                <Link
                                    href={row.bills ? route('erp.purchase.vendors.show', row.id) : route('erp.accounting.creditors.show', row.id)}
                                    className="hover:border-primary/50 block rounded-xl border p-3 transition-colors"
                                >
                                    <span className="block truncate text-sm font-medium">{row.name}</span>
                                    <span className="text-muted-foreground block text-xs">{readableDate(row.next_due)}</span>
                                    <span className="mt-1 block text-sm font-semibold tabular-nums">
                                        {row.currency} {money(row.next_amount ?? row.balance)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section className="space-y-4">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="min-w-56 flex-1">
                        <SearchBox
                            value={search}
                            onChange={setSearch}
                            onSubmit={() => go({ search })}
                            placeholder="Search creditor, service, project"
                            label="Search creditors"
                        />
                    </div>
                    <select
                        value={filters.category}
                        onChange={(e) => go({ category: e.target.value })}
                        className={`${inputClass} w-auto`}
                        aria-label="Group"
                    >
                        <option value="">Every group</option>
                        {categories.map((c) => (
                            <option key={c} value={c}>
                                {c}
                            </option>
                        ))}
                        {hasBills && <option value="Supplier bills (Purchases)">Supplier bills (Purchases)</option>}
                    </select>
                    {hasBills && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={filters.bills} onChange={(e) => go({ bills: e.target.checked })} />
                            Include unpaid supplier bills
                        </label>
                    )}
                </div>
                <StatusTabs<Status>
                    tabs={[
                        { key: 'owing', label: 'Still owed' },
                        { key: 'overdue', label: 'Overdue' },
                        { key: 'settled', label: 'Paid in full' },
                        { key: 'all', label: 'Everyone' },
                    ]}
                    active={filters.status}
                    onChange={(status) => go({ status })}
                />

                <div className="bg-card/70 overflow-x-auto rounded-2xl border">
                    <table className="w-full min-w-[1000px] text-sm">
                        <thead className={theadClass}>
                            <tr>
                                <th className={thClass}>Creditor</th>
                                <th className={thClass}>Nature of service</th>
                                <th className={`${thClass} text-right`}>Total owed</th>
                                <th className={`${thClass} text-right`}>Total paid</th>
                                <th className={`${thClass} text-right`}>Balance owing</th>
                                <th className={thClass}>Next due</th>
                                <th className={thClass}>Status</th>
                                <th className={thClass}>Notes</th>
                            </tr>
                        </thead>
                        {groups.length === 0 && (
                            <tbody>
                                <tr>
                                    <td colSpan={8} className="text-muted-foreground px-4 py-12 text-center">
                                        {filters.search || filters.category || filters.status !== 'owing'
                                            ? 'No creditors match these filters.'
                                            : 'No creditors yet. Import your creditors list or add one.'}
                                    </td>
                                </tr>
                            </tbody>
                        )}
                        {groups.map((group) => {
                            const t = group.totals[cur];
                            return (
                                <tbody key={group.name} className="divide-y border-b">
                                    <tr className="bg-primary/5">
                                        <th colSpan={8} className="px-4 py-2.5 text-left font-semibold">
                                            {group.name}
                                        </th>
                                    </tr>
                                    {group.rows.map((row) => (
                                        <tr key={`${row.bills ? 'b' : 'c'}${row.id}`} className="hover:bg-muted/30 transition-colors">
                                            <td className="px-4 py-2.5">
                                                <Link
                                                    href={
                                                        row.bills
                                                            ? route('erp.purchase.vendors.show', row.id)
                                                            : route('erp.accounting.creditors.show', row.id)
                                                    }
                                                    className="font-medium hover:underline"
                                                >
                                                    {row.name}
                                                </Link>
                                                {row.project && <span className="text-muted-foreground block text-xs">{row.project}</span>}
                                            </td>
                                            <td className="text-muted-foreground px-4 py-2.5">
                                                {row.service}
                                                {row.service_dates && <span className="block text-xs">{row.service_dates}</span>}
                                            </td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">{amount(row, row.owed)}</td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">{money(row.paid)}</td>
                                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums">{money(row.balance)}</td>
                                            <td className="px-4 py-2.5 whitespace-nowrap">{row.next_due ? readableDate(row.next_due) : '—'}</td>
                                            <td className="px-4 py-2.5">
                                                <StatusBadge row={row} />
                                                {row.arrears > 0 && (
                                                    <span className="mt-0.5 block text-xs text-rose-700 tabular-nums dark:text-rose-400">
                                                        {money(row.arrears)} in arrears
                                                    </span>
                                                )}
                                            </td>
                                            <td className="text-muted-foreground max-w-48 px-4 py-2.5 text-xs">{row.notes}</td>
                                        </tr>
                                    ))}
                                    {t && (
                                        <tr className="bg-muted/30 font-semibold">
                                            <td className="px-4 py-2.5">Total</td>
                                            <td />
                                            <td className="px-4 py-2.5 text-right tabular-nums">{money(t.owed)}</td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">{money(t.paid)}</td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">{money(t.balance)}</td>
                                            <td colSpan={3} />
                                        </tr>
                                    )}
                                </tbody>
                            );
                        })}
                        {groups.length > 0 && (
                            <tfoot>
                                <tr className="bg-amber-400/90 font-bold text-amber-950">
                                    <td className="px-4 py-3">Grand total ({cur})</td>
                                    <td />
                                    <td className="px-4 py-3 text-right tabular-nums">{money(shown.owed)}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{money(shown.paid)}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{money(shown.balance)}</td>
                                    <td colSpan={3} className="px-4 py-3 text-xs font-medium">
                                        {Object.entries(totals)
                                            .filter(([code]) => code !== cur)
                                            .map(([code, t]) => `Plus ${code} ${money(t.balance)} owing`)
                                            .join(' · ')}
                                    </td>
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            </section>

            {canManage && (
                <AddCreditor open={adding} onClose={() => setAdding(false)} categories={categories} currencies={currencies} currency={cur} />
            )}
        </main>
    );
}

function Tile({ icon, label, value, strong, children }: { icon: ReactNode; label: string; value: string; strong?: boolean; children?: ReactNode }) {
    return (
        <div className="bg-background/60 rounded-2xl border p-4 backdrop-blur">
            <p className="text-muted-foreground flex items-center gap-2 text-xs font-medium tracking-wide uppercase">
                {icon} {label}
            </p>
            <p className={`mt-2 font-bold tracking-tight tabular-nums ${strong ? 'text-2xl' : 'text-xl'}`}>{value}</p>
            <div className="text-muted-foreground mt-1 text-xs">{children}</div>
        </div>
    );
}

function AddCreditor({
    open,
    onClose,
    categories,
    currencies,
    currency,
}: {
    open: boolean;
    onClose: () => void;
    categories: string[];
    currencies: string[];
    currency: string;
}) {
    const form = useForm({
        name: '',
        category: categories[0] ?? 'Service providers',
        service: '',
        project: '',
        currency_code: currency,
        amount: '',
        entry_date: new Date().toISOString().slice(0, 10),
        due_date: '',
        notes: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.accounting.creditors.store'), { onSuccess: () => form.reset() });
    };
    const field = (key: keyof typeof form.data, label: string, props: Record<string, unknown> = {}) => (
        <label className="grid gap-1 text-sm">
            <span>{label}</span>
            <input value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} className={inputClass} {...props} />
            {form.errors[key] && <span className="text-destructive text-xs">{form.errors[key]}</span>}
        </label>
    );
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Add a creditor</DialogTitle>
                    <DialogDescription>Payments and an instalment plan can be added on the creditor's page.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <div className="sm:col-span-2">{field('name', 'Creditor name', { required: true, maxLength: 160 })}</div>
                    <label className="grid gap-1 text-sm">
                        <span>Group</span>
                        <input
                            list="creditor-groups"
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                            className={inputClass}
                            required
                            maxLength={80}
                        />
                        <datalist id="creditor-groups">
                            {categories.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                    </label>
                    {field('service', 'Nature of service', { maxLength: 200 })}
                    {field('project', 'Project (optional)', { maxLength: 120 })}
                    <label className="grid gap-1 text-sm">
                        <span>Currency</span>
                        <select
                            value={form.data.currency_code}
                            onChange={(e) => form.setData('currency_code', e.target.value)}
                            className={inputClass}
                        >
                            {currencies.map((c) => (
                                <option key={c} value={c}>
                                    {c}
                                </option>
                            ))}
                        </select>
                    </label>
                    {field('amount', 'Amount owed', { type: 'number', min: '0.01', step: '0.01' })}
                    {field('entry_date', 'Owed since', { type: 'date' })}
                    {field('due_date', 'Next due date (optional)', { type: 'date' })}
                    {field('notes', 'Notes', { maxLength: 500 })}
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        <button type="button" onClick={onClose} className="min-h-10 rounded-xl border px-4 text-sm">
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-primary text-primary-foreground min-h-10 rounded-xl px-4 text-sm font-semibold disabled:opacity-60"
                        >
                            Add creditor
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
