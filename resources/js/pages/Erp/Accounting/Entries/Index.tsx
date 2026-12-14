import {
    ExportButtons,
    ListPager,
    ListTable,
    SearchBox,
    StatusTabs,
    cleanQuery,
    readableDate,
    thClass,
    theadClass,
    visitList,
    type PaginatedList,
} from '@/components/erp/list-tools';
import { ActionButton } from '@/components/erp/record-actions';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Link } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type Status = 'all' | 'posted' | 'reversed' | 'reversals';
type Entry = {
    id: number;
    document_number: string;
    entry_date: string;
    description: string;
    reference: string | null;
    currency_code: string;
    debit_total: string;
    lines_count: number;
    source: string;
    status: 'posted' | 'reversed' | 'reversal';
    journal: { id: number; code: string; name: string } | null;
    reversal: { id: number; document_number: string } | null;
};
type Filters = { search: string; status: Status; journal_id: number | null; from: string | null; to: string | null };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    entries: PaginatedList<Entry>;
    filters: Filters;
    counts: Record<Status, number>;
    journals: { id: number; code: string; name: string }[];
    canManage: boolean;
};

const statusStyles: Record<Entry['status'], string> = {
    posted: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
    reversed: 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300',
    reversal: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
};
const statusLabels: Record<Entry['status'], string> = { posted: 'Posted', reversed: 'Reversed', reversal: 'Reversal' };

const money = (value: string) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function JournalEntriesIndex({ company, entries, filters, counts, journals, canManage }: Props) {
    const [search, setSearch] = useState(filters.search);
    const go = (changes: Partial<Filters> & { page?: number }) =>
        visitList(route('erp.accounting.entries.index'), { ...filters, search, page: undefined, ...changes });
    useLiveSearch(search, () => go({ search }));

    const query = cleanQuery({ ...filters, status: filters.status === 'all' ? '' : filters.status });

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">
                        <Link href={route('erp.accounting.index')} className="hover:underline">
                            Accounting
                        </Link>{' '}
                        · {company.name}
                    </p>
                    <h1 className="text-2xl font-semibold">Journal entries</h1>
                    <p className="text-muted-foreground mt-1 text-sm">Every posting to the ledger, from invoices, bills, payments and by hand.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <ExportButtons href={(format) => route('erp.accounting.entries.export', { format, ...query })} />
                    {canManage && (
                        <Link
                            href={route('erp.accounting.entries.create')}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm transition hover:shadow-md"
                        >
                            <Plus className="size-4" /> New entry
                        </Link>
                    )}
                </div>
            </header>

            <section className="flex flex-wrap items-center justify-between gap-3">
                <StatusTabs
                    tabs={[
                        { key: 'all', label: 'All', count: counts.all },
                        { key: 'posted', label: 'Posted', count: counts.posted },
                        { key: 'reversed', label: 'Reversed', count: counts.reversed },
                        { key: 'reversals', label: 'Reversals', count: counts.reversals },
                    ]}
                    active={filters.status}
                    onChange={(status) => go({ status })}
                />
                <SearchBox
                    value={search}
                    onChange={setSearch}
                    onSubmit={() => go({ search })}
                    placeholder="Number, description or reference"
                    label="Search journal entries"
                />
            </section>

            <section className="flex flex-wrap items-end gap-3 text-sm">
                <label className="grid gap-1">
                    <span className="text-muted-foreground text-xs">Journal</span>
                    <select
                        value={filters.journal_id ?? ''}
                        onChange={(event) => go({ journal_id: event.target.value ? Number(event.target.value) : null })}
                        className="border-input bg-background/70 min-h-10 rounded-xl border px-3"
                    >
                        <option value="">All journals</option>
                        {journals.map((journal) => (
                            <option key={journal.id} value={journal.id}>
                                {journal.code} — {journal.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="grid gap-1">
                    <span className="text-muted-foreground text-xs">From</span>
                    <input
                        type="date"
                        value={filters.from ?? ''}
                        onChange={(event) => go({ from: event.target.value || null })}
                        className="border-input bg-background/70 min-h-10 rounded-xl border px-3"
                    />
                </label>
                <label className="grid gap-1">
                    <span className="text-muted-foreground text-xs">To</span>
                    <input
                        type="date"
                        value={filters.to ?? ''}
                        onChange={(event) => go({ to: event.target.value || null })}
                        className="border-input bg-background/70 min-h-10 rounded-xl border px-3"
                    />
                </label>
                {(filters.journal_id || filters.from || filters.to) && (
                    <button type="button" onClick={() => go({ journal_id: null, from: null, to: null })} className="text-primary min-h-10 underline">
                        Clear filters
                    </button>
                )}
            </section>

            <ListTable
                empty={entries.data.length === 0}
                emptyMessage={filters.search ? `No journal entries match “${filters.search}”.` : 'No journal entries here yet.'}
            >
                <table className="w-full min-w-[820px] text-sm">
                    <thead className={theadClass}>
                        <tr>
                            <th className={thClass}>Entry</th>
                            <th className={thClass}>Date</th>
                            <th className={thClass}>Description</th>
                            <th className={thClass}>Source</th>
                            <th className={thClass}>Status</th>
                            <th className={`${thClass} text-right`}>Amount ({company.default_currency})</th>
                            <th className={`${thClass} text-right`}>Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {entries.data.map((entry) => (
                            <tr key={entry.id}>
                                <td className="px-4 py-3">
                                    <Link href={route('erp.accounting.entries.show', entry.id)} className="font-medium hover:underline">
                                        {entry.document_number}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">
                                        {entry.journal?.code} · {entry.lines_count} lines
                                    </div>
                                </td>
                                <td className="px-4 py-3 whitespace-nowrap">{readableDate(entry.entry_date)}</td>
                                <td className="px-4 py-3">
                                    <div className="max-w-[22rem] truncate">{entry.description}</div>
                                    {entry.reference && <div className="text-muted-foreground text-xs">Ref {entry.reference}</div>}
                                </td>
                                <td className="text-muted-foreground px-4 py-3">{entry.source}</td>
                                <td className="px-4 py-3">
                                    <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${statusStyles[entry.status]}`}>
                                        {statusLabels[entry.status]}
                                    </span>
                                    {entry.reversal && <div className="text-muted-foreground mt-1 text-xs">by {entry.reversal.document_number}</div>}
                                </td>
                                <td className="px-4 py-3 text-right font-medium tabular-nums">{money(entry.debit_total)}</td>
                                <td className="px-4 py-3">
                                    <div className="flex justify-end">
                                        <ActionButton icon={Eye} label="View" tone="view" href={route('erp.accounting.entries.show', entry.id)} />
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </ListTable>

            <ListPager page={entries} onPage={(page) => go({ page })} />
        </main>
    );
}
