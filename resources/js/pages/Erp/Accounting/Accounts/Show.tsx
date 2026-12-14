import { readableDate } from '@/components/erp/list-tools';
import { Link } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Pencil } from 'lucide-react';
import { type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    account: {
        id: number;
        code: string;
        name: string;
        account_type: string;
        is_group: boolean;
        is_active: boolean;
        allow_reconciliation: boolean;
        parent: { id: number; code: string; name: string } | null;
        balance: string | null;
        children: { id: number; code: string; name: string; is_active: boolean }[];
        lines_count: number;
    };
    lines: {
        id: number;
        description: string | null;
        debit: string;
        credit: string;
        entry: { id: number; document_number: string; entry_date: string; description: string; reference: string | null } | null;
    }[];
    canManage: boolean;
};

const money = (value: string | number) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const label = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

export default function AccountShow({ company, account, lines, canManage }: Props) {
    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <Link
                        href={route('erp.accounting.accounts.index')}
                        className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Chart of accounts
                    </Link>
                    <h1 className="mt-1 text-2xl font-semibold">
                        {account.code} — {account.name}
                    </h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {label(account.account_type)} · {account.is_group ? 'Group account' : 'Posting account'}
                        {!account.is_active && ' · Inactive'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {!account.is_group && (
                        <Link
                            href={`${route('erp.accounting.index', { ledger_account_id: account.id })}#general-ledger`}
                            className="border-border/70 bg-background/40 hover:bg-primary/10 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium"
                        >
                            <BookOpenCheck className="size-4" /> General ledger
                        </Link>
                    )}
                    {canManage && (
                        <Link
                            href={route('erp.accounting.accounts.edit', account.id)}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm"
                        >
                            <Pencil className="size-4" /> Edit
                        </Link>
                    )}
                </div>
            </header>

            <section className="bg-card/70 grid gap-4 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                <Detail label="Balance" value={account.balance === null ? '—' : `${company.default_currency} ${money(account.balance)}`} />
                <Detail
                    label="Parent"
                    value={
                        account.parent ? (
                            <Link href={route('erp.accounting.accounts.show', account.parent.id)} className="text-primary underline">
                                {account.parent.code} — {account.parent.name}
                            </Link>
                        ) : (
                            '—'
                        )
                    }
                />
                <Detail label="Postings" value={account.lines_count.toLocaleString()} />
                <Detail label="Reconciliation" value={account.allow_reconciliation ? 'Allowed' : 'No'} />
            </section>

            {account.children.length > 0 && (
                <section className="bg-card/70 space-y-3 rounded-xl border p-5">
                    <h2 className="font-semibold">Sub-accounts</h2>
                    <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {account.children.map((child) => (
                            <li key={child.id}>
                                <Link
                                    href={route('erp.accounting.accounts.show', child.id)}
                                    className={`text-sm hover:underline ${child.is_active ? '' : 'opacity-60'}`}
                                >
                                    <strong>{child.code}</strong> — {child.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {!account.is_group && (
                <section className="bg-card/70 overflow-hidden rounded-xl border">
                    <h2 className="px-5 pt-5 pb-3 font-semibold">Latest postings</h2>
                    {lines.length === 0 ? (
                        <p className="text-muted-foreground px-5 pb-6 text-sm">Nothing has been posted to this account yet.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">Date</th>
                                        <th className="px-4 py-3 font-medium">Entry</th>
                                        <th className="px-4 py-3 font-medium">Description</th>
                                        <th className="px-4 py-3 text-right font-medium">Debit</th>
                                        <th className="px-4 py-3 text-right font-medium">Credit</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {lines.map((line) => (
                                        <tr key={line.id}>
                                            <td className="px-4 py-3 whitespace-nowrap">{readableDate(line.entry?.entry_date)}</td>
                                            <td className="px-4 py-3">
                                                {line.entry && (
                                                    <Link
                                                        href={route('erp.accounting.entries.show', line.entry.id)}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {line.entry.document_number}
                                                    </Link>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">{line.description || line.entry?.description}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{Number(line.debit) > 0 ? money(line.debit) : ''}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{Number(line.credit) > 0 ? money(line.credit) : ''}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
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
            <dd className="mt-0.5 text-sm font-medium">{value}</dd>
        </div>
    );
}
