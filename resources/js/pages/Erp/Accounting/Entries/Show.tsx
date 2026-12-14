import { readableDate } from '@/components/erp/list-tools';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, RotateCcw } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Line = {
    id: number;
    description: string | null;
    currency_debit: string;
    currency_credit: string;
    debit: string;
    credit: string;
    account: { id: number; code: string; name: string };
    project: { id: number; title: string } | null;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    entry: {
        id: number;
        document_number: string;
        entry_date: string;
        currency_code: string;
        exchange_rate: string;
        description: string;
        reference: string | null;
        debit_total: string;
        credit_total: string;
        posted_at: string | null;
        reversal_of_id: number | null;
        source: string;
        status: 'posted' | 'reversed' | 'reversal';
        journal: { id: number; code: string; name: string } | null;
        period: { id: number; name: string; status: string } | null;
        creator: { id: number; name: string } | null;
        reversal: { id: number; document_number: string } | null;
        reversal_of: { id: number; document_number: string } | null;
        lines: Line[];
    };
    canManage: boolean;
};

const money = (value: string | number) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function todayLocal() {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

export default function JournalEntryShow({ company, entry, canManage }: Props) {
    const [reversalDate, setReversalDate] = useState(todayLocal());
    const [reversing, setReversing] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const foreign = entry.currency_code !== company.default_currency;
    const canReverse = canManage && entry.status === 'posted';

    const reverse = () => {
        if (!window.confirm(`Post a reversing entry for ${entry.document_number} dated ${readableDate(reversalDate)}? This cannot be undone.`))
            return;
        setReversing(true);
        router.post(route('erp.accounting.entries.reverse', entry.id), { reversal_date: reversalDate }, { onFinish: () => setReversing(false) });
    };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <Link
                        href={route('erp.accounting.entries.index')}
                        className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Journal entries
                    </Link>
                    <h1 className="mt-1 text-2xl font-semibold">{entry.document_number}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">{entry.description}</p>
                </div>
                <span
                    className={`rounded-full px-3 py-1 text-sm font-medium ${
                        entry.status === 'posted'
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300'
                            : entry.status === 'reversed'
                              ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300'
                              : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'
                    }`}
                >
                    {entry.status === 'posted' ? 'Posted' : entry.status === 'reversed' ? 'Reversed' : 'Reversal'}
                </span>
            </header>

            <section className="bg-card/70 grid gap-4 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                <Detail label="Date" value={readableDate(entry.entry_date)} />
                <Detail label="Journal" value={entry.journal ? `${entry.journal.code} — ${entry.journal.name}` : '—'} />
                <Detail label="Period" value={entry.period ? `${entry.period.name}${entry.period.status !== 'open' ? ' (locked)' : ''}` : '—'} />
                <Detail label="Source" value={entry.source} />
                <Detail label="Reference" value={entry.reference || '—'} />
                <Detail label="Currency" value={foreign ? `${entry.currency_code} at ${Number(entry.exchange_rate)}` : entry.currency_code} />
                <Detail label="Posted by" value={entry.creator?.name ?? 'System'} />
                <Detail label="Posted on" value={readableDate(entry.posted_at)} />
                {entry.reversal_of && (
                    <Detail
                        label="Reverses"
                        value={
                            <Link href={route('erp.accounting.entries.show', entry.reversal_of.id)} className="text-primary underline">
                                {entry.reversal_of.document_number}
                            </Link>
                        }
                    />
                )}
                {entry.reversal && (
                    <Detail
                        label="Reversed by"
                        value={
                            <Link href={route('erp.accounting.entries.show', entry.reversal.id)} className="text-primary underline">
                                {entry.reversal.document_number}
                            </Link>
                        }
                    />
                )}
            </section>

            <section className="bg-card/70 overflow-hidden rounded-xl border">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-3 font-medium">Account</th>
                                <th className="px-4 py-3 font-medium">Memo</th>
                                {foreign && <th className="px-4 py-3 text-right font-medium">{entry.currency_code}</th>}
                                <th className="px-4 py-3 text-right font-medium">Debit ({company.default_currency})</th>
                                <th className="px-4 py-3 text-right font-medium">Credit ({company.default_currency})</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {entry.lines.map((line) => (
                                <tr key={line.id}>
                                    <td className="px-4 py-3">
                                        <Link href={route('erp.accounting.accounts.show', line.account.id)} className="hover:underline">
                                            <strong>{line.account.code}</strong> — {line.account.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3">
                                        {line.description}
                                        {line.project && <span className="text-muted-foreground block text-xs">Project: {line.project.title}</span>}
                                    </td>
                                    {foreign && (
                                        <td className="text-muted-foreground px-4 py-3 text-right tabular-nums">
                                            {Number(line.currency_debit) > 0 ? money(line.currency_debit) : money(line.currency_credit)}
                                        </td>
                                    )}
                                    <td className="px-4 py-3 text-right tabular-nums">{Number(line.debit) > 0 ? money(line.debit) : ''}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">{Number(line.credit) > 0 ? money(line.credit) : ''}</td>
                                </tr>
                            ))}
                            <tr className="bg-muted/30 font-semibold">
                                <td className="px-4 py-3" colSpan={foreign ? 3 : 2}>
                                    Total
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">{money(entry.debit_total)}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{money(entry.credit_total)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            {canReverse && (
                <section className="bg-card/70 flex flex-wrap items-end justify-between gap-4 rounded-xl border p-5">
                    <div className="max-w-xl">
                        <h2 className="font-semibold">Reverse this entry</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Posted entries are never edited. To correct one, post a reversing entry that swaps every debit and credit, then post the
                            right entry.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-end gap-2">
                        <label className="grid gap-1 text-sm">
                            <span className="text-muted-foreground text-xs">Reversal date</span>
                            <input
                                type="date"
                                value={reversalDate}
                                onChange={(event) => setReversalDate(event.target.value)}
                                className="border-input bg-background/70 min-h-10 rounded-xl border px-3"
                            />
                        </label>
                        <button
                            type="button"
                            onClick={reverse}
                            disabled={reversing || !reversalDate}
                            className="border-destructive/40 text-destructive hover:bg-destructive/10 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium disabled:opacity-60"
                        >
                            <RotateCcw className="size-4" /> Post reversal
                        </button>
                    </div>
                    {(errors.entry || errors.reversal_date) && (
                        <p className="text-destructive w-full text-sm">{errors.entry ?? errors.reversal_date}</p>
                    )}
                </section>
            )}
        </main>
    );
}

function Detail({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs tracking-wide uppercase">{label}</dt>
            <dd className="mt-0.5 text-sm">{value}</dd>
        </div>
    );
}
