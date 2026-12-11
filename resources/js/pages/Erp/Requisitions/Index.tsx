import { Link, router } from '@inertiajs/react';
import { FileDown, FileSpreadsheet, Search, X } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type RequisitionRow = {
    id: number;
    document_number: string;
    requisition_type: string;
    type_label: string;
    status: string;
    requester: string;
    department: string | null;
    currency_code: string;
    estimated_total: string;
    created_at: string;
};

type Filters = { q: string; from: string; to: string; status: string; type: string };

type Props = {
    requisitions: {
        data: RequisitionRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    canCreate: boolean;
    canViewAll: boolean;
    types: Record<string, string>;
    filters: Filters;
    totals: { currency_code: string; count: number; total: string }[];
    statuses: Record<string, string>;
};

const EMPTY: Filters = { q: '', from: '', to: '', status: '', type: '' };

/** Only the filters that are set, so URLs stay short. */
const activeFilters = (f: Filters) => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));

const formatDate = (value: string) => new Date(value).toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' });

export default function Index({ requisitions, canCreate, canViewAll, types, filters, totals, statuses }: Props) {
    const [form, setForm] = useState<Filters>(filters ?? EMPTY);
    const filtered = Object.keys(activeFilters(filters ?? EMPTY)).length > 0;

    const apply = (next: Filters) => {
        setForm(next);
        router.get(route('erp.requisitions.index'), activeFilters(next), { preserveState: true, preserveScroll: true, replace: true });
    };

    const exportUrl = (format: 'pdf' | 'csv') => route('erp.requisitions.export', { format, ...activeFilters(filters ?? EMPTY) });
    const field = 'border-input bg-background h-9 rounded-md border px-2 text-sm';

    return (
        <main className="mx-auto max-w-6xl space-y-4 p-3 sm:space-y-6 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">Requisitions</h1>
                    <p className="text-muted-foreground mt-2 text-sm">
                        Draft and track requests for company goods and services.
                        {!canViewAll && ' You see the requests you raised and the ones you have acted on.'}
                    </p>
                </div>
                <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                    <a href={exportUrl('pdf')} className="flex items-center gap-1 rounded-md border px-3 py-2 text-sm">
                        <FileDown className="h-4 w-4" /> Export PDF
                    </a>
                    <a href={exportUrl('csv')} className="flex items-center gap-1 rounded-md border px-3 py-2 text-sm">
                        <FileSpreadsheet className="h-4 w-4" /> Export CSV
                    </a>
                    {canCreate && (
                        <Link
                            href={route('erp.requisitions.create')}
                            className="bg-primary text-primary-foreground order-first w-full rounded-md px-4 py-2.5 text-center text-sm font-medium sm:order-none sm:w-auto sm:py-2"
                        >
                            New requisition
                        </Link>
                    )}
                </div>
            </header>

            <form
                className="flex flex-wrap items-end gap-3 rounded-md border p-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    apply(form);
                }}
            >
                <label className="grid w-full gap-1 text-xs sm:w-auto sm:min-w-[220px] sm:flex-1">
                    <span className="text-muted-foreground">Search</span>
                    <span className="relative">
                        <Search className="text-muted-foreground absolute top-2.5 left-2 h-4 w-4" />
                        <input
                            className={`${field} w-full pl-8`}
                            placeholder="Reference, requester or item…"
                            value={form.q}
                            maxLength={100}
                            onChange={(e) => setForm({ ...form, q: e.target.value })}
                        />
                    </span>
                </label>
                <label className="grid gap-1 text-xs">
                    <span className="text-muted-foreground">From</span>
                    <input type="date" className={field} value={form.from} onChange={(e) => apply({ ...form, from: e.target.value })} />
                </label>
                <label className="grid gap-1 text-xs">
                    <span className="text-muted-foreground">To</span>
                    <input
                        type="date"
                        className={field}
                        value={form.to}
                        min={form.from || undefined}
                        onChange={(e) => apply({ ...form, to: e.target.value })}
                    />
                </label>
                <label className="grid gap-1 text-xs">
                    <span className="text-muted-foreground">Type</span>
                    <select className={field} value={form.type} onChange={(e) => apply({ ...form, type: e.target.value })}>
                        <option value="">All types</option>
                        {Object.entries(types).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-1 text-xs">
                    <span className="text-muted-foreground">Status</span>
                    <select className={field} value={form.status} onChange={(e) => apply({ ...form, status: e.target.value })}>
                        <option value="">Any status</option>
                        {Object.entries(statuses).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                </label>
                <button type="submit" className="bg-primary text-primary-foreground h-9 rounded-md px-4 text-sm">
                    Search
                </button>
                {filtered && (
                    <button type="button" onClick={() => apply(EMPTY)} className="text-muted-foreground flex h-9 items-center gap-1 px-2 text-sm">
                        <X className="h-4 w-4" /> Clear
                    </button>
                )}
            </form>

            <section aria-label="Requisitions" className="space-y-2 sm:hidden">
                {requisitions.data.map((requisition) => (
                    <Link
                        key={requisition.id}
                        href={route('erp.requisitions.show', requisition.id)}
                        className="bg-card flex items-start justify-between gap-3 rounded-xl border p-3"
                    >
                        <span className="min-w-0">
                            <span className="text-primary block font-medium">{requisition.document_number}</span>
                            <span className="text-muted-foreground block truncate text-xs">
                                {types[requisition.requisition_type] ?? requisition.type_label} · {requisition.requester}
                            </span>
                            <span className="text-muted-foreground block text-xs">{formatDate(requisition.created_at)}</span>
                        </span>
                        <span className="shrink-0 text-right">
                            <span className="block text-sm font-semibold tabular-nums">
                                {requisition.currency_code} {requisition.estimated_total}
                            </span>
                            <span className="bg-muted mt-1 inline-block rounded-full px-2 py-0.5 text-xs capitalize">
                                {requisition.status.replaceAll('_', ' ')}
                            </span>
                        </span>
                    </Link>
                ))}
                {requisitions.data.length === 0 && (
                    <p className="text-muted-foreground rounded-xl border p-6 text-center text-sm">
                        {filtered ? 'No requisitions match these filters.' : 'No requisitions yet. Create one to start the approval process.'}
                    </p>
                )}
                {totals.map((t) => (
                    <p key={t.currency_code} className="bg-muted/30 flex justify-between rounded-xl border p-3 text-sm font-medium">
                        <span>
                            Total, {t.count} {t.count === 1 ? 'request' : 'requests'}
                        </span>
                        <span className="tabular-nums">
                            {t.currency_code} {t.total}
                        </span>
                    </p>
                ))}
            </section>

            <section className="hidden overflow-x-auto rounded-md border sm:block">
                <table className="w-full min-w-[700px] text-left text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            <th className="p-3 font-medium">Reference</th>
                            <th className="p-3 font-medium">Date</th>
                            <th className="p-3 font-medium">Type</th>
                            <th className="p-3 font-medium">Requester</th>

                            <th className="p-3 text-right font-medium">Estimate</th>
                            <th className="p-3 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {requisitions.data.map((requisition) => (
                            <tr key={requisition.id} className="border-t">
                                <td className="p-3">
                                    <Link href={route('erp.requisitions.show', requisition.id)} className="text-primary font-medium underline">
                                        {requisition.document_number}
                                    </Link>
                                </td>
                                <td className="p-3 whitespace-nowrap">{formatDate(requisition.created_at)}</td>
                                <td className="p-3">{types[requisition.requisition_type] ?? requisition.type_label}</td>
                                <td className="p-3">{requisition.requester}</td>

                                <td className="p-3 text-right tabular-nums">
                                    {requisition.currency_code} {requisition.estimated_total}
                                </td>
                                <td className="p-3 capitalize">{requisition.status.replaceAll('_', ' ')}</td>
                            </tr>
                        ))}
                        {requisitions.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="text-muted-foreground p-8 text-center">
                                    {filtered
                                        ? 'No requisitions match these filters.'
                                        : 'No requisitions yet. Create one to start the approval process.'}
                                </td>
                            </tr>
                        )}
                    </tbody>
                    {totals.length > 0 && (
                        <tfoot className="bg-muted/30 border-t-2">
                            {totals.map((t) => (
                                <tr key={t.currency_code}>
                                    <td colSpan={4} className="p-3 font-medium">
                                        Total, {t.count} {t.count === 1 ? 'request' : 'requests'}
                                        <span className="text-muted-foreground font-normal"> (all pages, excludes cancelled and rejected)</span>
                                    </td>
                                    <td className="p-3 text-right font-semibold tabular-nums">
                                        {t.currency_code} {t.total}
                                    </td>
                                    <td />
                                </tr>
                            ))}
                        </tfoot>
                    )}
                </table>
            </section>

            <nav className="flex flex-wrap gap-2" aria-label="Pagination">
                {requisitions.links.map((link, index) => (
                    <Link
                        key={`${link.label}-${index}`}
                        href={link.url ?? '#'}
                        preserveScroll
                        className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-primary text-primary-foreground' : ''} ${!link.url ? 'pointer-events-none opacity-50' : ''}`}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ))}
            </nav>
        </main>
    );
}
