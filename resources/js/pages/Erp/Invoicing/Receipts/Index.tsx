import { money } from '@/components/erp/sales';
import { Empty, Pagination, formatDate, humanize, inputClass, secondaryButton, type Paginated } from '@/components/hrm/ui';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type Receipt = {
    id: number;
    receipt_number: string | null;
    payment_date: string;
    currency_code: string;
    amount: string;
    payment_method: string | null;
    reference: string | null;
    invoice: { id: number; document_number: string; customer: { id: number; name: string } | null } | null;
};
type Filters = { q: string; from: string; to: string; method: string };
type Props = {
    company: { id: number; code: string; name: string };
    receipts: Paginated<Receipt> & { from: number | null; to: number | null };
    totals: { currency_code: string; count: number; total: string }[];
    filters: Filters;
    methods: string[];
};

export default function ReceiptsIndex({ company, receipts, totals, filters, methods }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (change: Partial<Filters>) => {
        const next = { ...filters, ...change };
        router.get(route('erp.invoicing.receipts.index'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), {
            preserveState: true,
            preserveScroll: true,
        });
    };
    useLiveSearch(q, () => go({ q: q.trim() }));
    const filtered = filters.q || filters.from || filters.to || filters.method;

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p className="text-muted-foreground text-sm">
                    <Link href={route('erp.invoicing.overview')} className="hover:underline">
                        Overview
                    </Link>{' '}
                    · {company.name}
                </p>
                <h1 className="text-2xl font-semibold">Receipts</h1>
                <p className="text-muted-foreground mt-1 text-sm">
                    Money received against invoices. Record a payment on an invoice and its receipt appears here, ready to print.
                </p>
            </header>

            <section className="grid gap-2 sm:grid-cols-[1fr_auto_auto_auto_auto]">
                <input
                    type="search"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder="Receipt, invoice, customer or reference"
                    aria-label="Search receipts"
                    className={inputClass}
                />
                <input
                    type="date"
                    value={filters.from}
                    onChange={(e) => go({ from: e.target.value })}
                    aria-label="From"
                    title="From"
                    className={inputClass}
                />
                <input
                    type="date"
                    value={filters.to}
                    onChange={(e) => go({ to: e.target.value })}
                    aria-label="To"
                    title="To"
                    className={inputClass}
                />
                <select value={filters.method} onChange={(e) => go({ method: e.target.value })} aria-label="Payment method" className={inputClass}>
                    <option value="">Any method</option>
                    {methods.map((method) => (
                        <option key={method} value={method}>
                            {humanize(method)}
                        </option>
                    ))}
                </select>
                {filtered && (
                    <button
                        type="button"
                        className={secondaryButton}
                        onClick={() => {
                            setQ('');
                            router.get(route('erp.invoicing.receipts.index'));
                        }}
                    >
                        Clear
                    </button>
                )}
            </section>

            {totals.length > 0 && (
                <section className="flex flex-wrap gap-3">
                    {totals.map((row) => (
                        <div key={row.currency_code} className="bg-card/70 rounded-xl border px-4 py-3">
                            <p className="text-muted-foreground text-xs">
                                {row.count} {row.count === 1 ? 'receipt' : 'receipts'}
                            </p>
                            <p className="text-lg font-semibold tabular-nums">{money(row.currency_code, row.total)}</p>
                        </div>
                    ))}
                </section>
            )}

            {receipts.data.length === 0 ? (
                <Empty>{filtered ? 'No receipts match these filters.' : 'No receipts yet. Open an invoice and record a payment to issue one.'}</Empty>
            ) : (
                <section className="bg-card/70 overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-3 font-medium">Receipt</th>
                                <th className="px-4 py-3 font-medium">Customer</th>
                                <th className="px-4 py-3 font-medium">Invoice</th>
                                <th className="px-4 py-3 font-medium">Method</th>
                                <th className="px-4 py-3 text-right font-medium">Amount</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {receipts.data.map((receipt) => (
                                <tr key={receipt.id} className="hover:bg-muted/20">
                                    <td className="px-4 py-3">
                                        <span className="font-medium">{receipt.receipt_number ?? '—'}</span>
                                        <div className="text-muted-foreground text-xs">{formatDate(receipt.payment_date)}</div>
                                    </td>
                                    <td className="px-4 py-3">{receipt.invoice?.customer?.name ?? '—'}</td>
                                    <td className="px-4 py-3">
                                        {receipt.invoice ? (
                                            <Link href={route('erp.invoicing.show', receipt.invoice.id)} className="hover:underline">
                                                {receipt.invoice.document_number}
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="text-muted-foreground px-4 py-3">
                                        {receipt.payment_method ? humanize(receipt.payment_method) : '—'}
                                        {receipt.reference && <div className="text-xs">Ref {receipt.reference}</div>}
                                    </td>
                                    <td className="px-4 py-3 text-right font-medium tabular-nums">{money(receipt.currency_code, receipt.amount)}</td>
                                    <td className="px-4 py-3 text-right">
                                        <a
                                            href={route('erp.invoicing.receipts.pdf', receipt.id)}
                                            target="_blank"
                                            rel="noopener"
                                            className={`${secondaryButton} min-h-8 px-3 py-1 text-xs`}
                                        >
                                            <Printer className="size-3.5" /> Print
                                        </a>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            )}

            {receipts.total > 0 && (
                <p className="text-muted-foreground text-center text-sm">
                    Showing {receipts.from}–{receipts.to} of {receipts.total}
                </p>
            )}
            <Pagination page={receipts} />
        </main>
    );
}
