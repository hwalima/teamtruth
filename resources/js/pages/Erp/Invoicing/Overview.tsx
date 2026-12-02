import { money } from '@/components/erp/sales';
import { StatusBadge, formatDate, inputClass, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { Link, router } from '@inertiajs/react';
import { FileText, Plus, ReceiptText, Wallet } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Period = 'month' | 'last_month' | 'year' | 'all' | 'custom';
type CurrencyStats = {
    code: string;
    quotations: { count: number; total: string; won_count: number; won_total: string };
    invoices: { count: number; total: string; outstanding: string };
    receipts: { count: number; total: string };
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    filters: { period: Period; from: string | null; to: string | null };
    showQuotations: boolean;
    currencies: CurrencyStats[];
    recentInvoices: {
        id: number;
        document_number: string;
        status: string;
        type: string;
        invoice_date: string;
        currency_code: string;
        total_amount: string;
        balance_due: string;
        customer: { id: number; name: string } | null;
    }[];
    recentReceipts: {
        id: number;
        receipt_number: string | null;
        payment_date: string;
        currency_code: string;
        amount: string;
        invoice: { id: number; document_number: string; customer: { id: number; name: string } | null } | null;
    }[];
    canManageInvoices: boolean;
    canManageQuotations: boolean;
};

const PERIODS: { key: Period; label: string }[] = [
    { key: 'month', label: 'This month' },
    { key: 'last_month', label: 'Last month' },
    { key: 'year', label: 'This year' },
    { key: 'all', label: 'All time' },
    { key: 'custom', label: 'Dates' },
];

export default function Overview({
    company,
    filters,
    showQuotations,
    currencies,
    recentInvoices,
    recentReceipts,
    canManageInvoices,
    canManageQuotations,
}: Props) {
    const [code, setCode] = useState(currencies[0]?.code ?? company.default_currency);
    const stats: CurrencyStats = currencies.find((row) => row.code === code) ?? {
        code,
        quotations: { count: 0, total: '0', won_count: 0, won_total: '0' },
        invoices: { count: 0, total: '0', outstanding: '0' },
        receipts: { count: 0, total: '0' },
    };
    const go = (change: Partial<Props['filters']>) => {
        const next = { ...filters, ...change };
        router.get(
            route('erp.invoicing.overview'),
            { period: next.period, ...(next.period === 'custom' ? { from: next.from ?? '', to: next.to ?? '' } : {}) },
            { preserveState: true, preserveScroll: true },
        );
    };
    const range = { from: filters.from ?? '', to: filters.to ?? '' };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">{company.name}</p>
                    <h1 className="text-2xl font-semibold">Quotes, invoices and receipts</h1>
                </div>
                <div className="flex flex-wrap gap-2">
                    {showQuotations && canManageQuotations && (
                        <Link href={route('erp.sales.quotations.create')} className={`${secondaryButton}`}>
                            <Plus className="size-4" /> New quotation
                        </Link>
                    )}
                    {canManageInvoices && (
                        <Link href={route('erp.invoicing.create')} className={`${primaryButton} gap-2`}>
                            <Plus className="size-4" /> New invoice
                        </Link>
                    )}
                </div>
            </header>

            <section className="flex flex-wrap items-center gap-3">
                <div className="bg-muted/50 inline-flex flex-wrap rounded-xl p-1" role="tablist" aria-label="Period">
                    {PERIODS.map((period) => (
                        <button
                            key={period.key}
                            type="button"
                            role="tab"
                            aria-selected={filters.period === period.key}
                            onClick={() => go({ period: period.key })}
                            className={`rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                                filters.period === period.key ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {period.label}
                        </button>
                    ))}
                </div>
                {filters.period === 'custom' && (
                    <div className="flex gap-2">
                        <input
                            type="date"
                            value={range.from}
                            onChange={(e) => go({ from: e.target.value })}
                            aria-label="From"
                            className={`${inputClass} w-auto`}
                        />
                        <input
                            type="date"
                            value={range.to}
                            onChange={(e) => go({ to: e.target.value })}
                            aria-label="To"
                            className={`${inputClass} w-auto`}
                        />
                    </div>
                )}
                {currencies.length > 1 && (
                    <div className="ml-auto inline-flex rounded-xl border p-1" aria-label="Currency">
                        {currencies.map((row) => (
                            <button
                                key={row.code}
                                type="button"
                                onClick={() => setCode(row.code)}
                                className={`rounded-lg px-3 py-1 text-sm font-medium ${row.code === code ? 'bg-primary text-primary-foreground' : 'text-muted-foreground'}`}
                            >
                                {row.code}
                            </button>
                        ))}
                    </div>
                )}
            </section>

            <section className={`grid gap-4 ${showQuotations ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>
                {showQuotations && (
                    <Tile
                        icon={<FileText className="size-5" />}
                        label="Quoted"
                        amount={money(stats.code, stats.quotations.total)}
                        count={`${stats.quotations.count} ${stats.quotations.count === 1 ? 'quotation' : 'quotations'}`}
                        note={`${stats.quotations.won_count} turned into orders · ${money(stats.code, stats.quotations.won_total)}`}
                        href={route('erp.sales.quotations.index', range.from || range.to ? range : {})}
                    />
                )}
                <Tile
                    icon={<ReceiptText className="size-5" />}
                    label="Invoiced"
                    amount={money(stats.code, stats.invoices.total)}
                    count={`${stats.invoices.count} ${stats.invoices.count === 1 ? 'invoice' : 'invoices'}`}
                    note={`Still owed: ${money(stats.code, stats.invoices.outstanding)}`}
                    href={route('erp.invoicing.index', range.from || range.to ? { date_from: range.from, date_to: range.to } : {})}
                />
                <Tile
                    icon={<Wallet className="size-5" />}
                    label="Received"
                    amount={money(stats.code, stats.receipts.total)}
                    count={`${stats.receipts.count} ${stats.receipts.count === 1 ? 'receipt' : 'receipts'}`}
                    note="Payments recorded against invoices"
                    href={route('erp.invoicing.receipts.index', range.from || range.to ? range : {})}
                    strong
                />
            </section>

            <section className="grid gap-4 lg:grid-cols-2">
                <List title="Latest invoices" href={route('erp.invoicing.index')} empty="No invoices yet.">
                    {recentInvoices.map((invoice) => (
                        <li key={invoice.id}>
                            <Link
                                href={route('erp.invoicing.show', invoice.id)}
                                className="hover:bg-muted/30 flex items-center justify-between gap-3 px-4 py-3"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-medium">{invoice.customer?.name ?? '—'}</p>
                                    <p className="text-muted-foreground text-xs">
                                        {invoice.document_number} · {formatDate(invoice.invoice_date)}
                                    </p>
                                </div>
                                <div className="shrink-0 text-right">
                                    <p className="font-medium tabular-nums">{money(invoice.currency_code, invoice.total_amount)}</p>
                                    <StatusBadge value={invoice.status} />
                                </div>
                            </Link>
                        </li>
                    ))}
                </List>
                <List title="Latest receipts" href={route('erp.invoicing.receipts.index')} empty="No receipts yet.">
                    {recentReceipts.map((receipt) => (
                        <li key={receipt.id}>
                            <a
                                href={route('erp.invoicing.receipts.pdf', receipt.id)}
                                target="_blank"
                                rel="noopener"
                                className="hover:bg-muted/30 flex items-center justify-between gap-3 px-4 py-3"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-medium">{receipt.invoice?.customer?.name ?? '—'}</p>
                                    <p className="text-muted-foreground text-xs">
                                        {receipt.receipt_number ?? 'Receipt'} · {formatDate(receipt.payment_date)}
                                        {receipt.invoice && ` · for ${receipt.invoice.document_number}`}
                                    </p>
                                </div>
                                <p className="shrink-0 font-medium tabular-nums">{money(receipt.currency_code, receipt.amount)}</p>
                            </a>
                        </li>
                    ))}
                </List>
            </section>
        </main>
    );
}

function Tile({
    icon,
    label,
    amount,
    count,
    note,
    href,
    strong = false,
}: {
    icon: ReactNode;
    label: string;
    amount: string;
    count: string;
    note: string;
    href: string;
    strong?: boolean;
}) {
    return (
        <Link
            href={href}
            className={`group rounded-2xl border p-5 transition hover:-translate-y-0.5 hover:shadow-md ${strong ? 'border-primary/30 bg-primary/5' : 'bg-card/70'}`}
        >
            <div className="text-muted-foreground flex items-center justify-between text-sm">
                <span className="flex items-center gap-2 font-medium">
                    {icon} {label}
                </span>
                <span>{count}</span>
            </div>
            <p className="mt-3 text-3xl font-semibold tracking-tight tabular-nums">{amount}</p>
            <p className="text-muted-foreground mt-2 text-sm">{note}</p>
            <p className="text-primary mt-3 text-sm font-medium opacity-80 group-hover:opacity-100">View all →</p>
        </Link>
    );
}

function List({ title, href, empty, children }: { title: string; href: string; empty: string; children: ReactNode[] }) {
    return (
        <section className="bg-card/70 overflow-hidden rounded-2xl border">
            <header className="flex items-center justify-between border-b px-4 py-3">
                <h2 className="font-medium">{title}</h2>
                <Link href={href} className="text-primary text-sm hover:underline">
                    See all
                </Link>
            </header>
            {children.length === 0 ? (
                <p className="text-muted-foreground px-4 py-8 text-center text-sm">{empty}</p>
            ) : (
                <ul className="divide-y">{children}</ul>
            )}
        </section>
    );
}
