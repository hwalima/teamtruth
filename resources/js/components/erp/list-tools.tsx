import { router } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Search } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';

/**
 * The pieces every ERP list page shares, so they all look and behave like the
 * vendor list: status tabs with counts, a search box, PDF and Excel export
 * buttons, readable dates and a pager.
 */

export type PaginatedList<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

const dateFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });

/** "2026-12-14" or an ISO timestamp as "14 Dec 2026". */
export function readableDate(value: string | null | undefined, empty = '—'): string {
    if (!value) return empty;
    const date = new Date(value.length === 10 ? `${value}T00:00:00` : value);
    return Number.isNaN(date.getTime()) ? value : dateFormat.format(date);
}

export function StatusTabs<K extends string>({
    tabs,
    active,
    onChange,
}: {
    tabs: { key: K; label: string; count?: number }[];
    active: K;
    onChange: (key: K) => void;
}) {
    return (
        <div className="bg-muted/50 inline-flex flex-wrap rounded-xl p-1" role="tablist">
            {tabs.map((tab) => (
                <button
                    key={tab.key}
                    type="button"
                    role="tab"
                    aria-selected={active === tab.key}
                    onClick={() => onChange(tab.key)}
                    className={`rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                        active === tab.key ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground'
                    }`}
                >
                    {tab.label} {tab.count !== undefined && <span className="text-muted-foreground tabular-nums">{tab.count}</span>}
                </button>
            ))}
        </div>
    );
}

export function SearchBox({
    value,
    onChange,
    onSubmit,
    placeholder,
    label,
}: {
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    placeholder: string;
    label: string;
}) {
    return (
        <form
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onSubmit();
            }}
            className="flex w-full gap-2 sm:w-auto"
        >
            <input
                type="search"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={placeholder}
                aria-label={label}
                className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 min-h-10 min-w-0 flex-1 rounded-xl border px-3.5 text-sm shadow-sm transition outline-none focus:ring-4 sm:w-80"
            />
            <button
                type="submit"
                className="border-border/70 hover:bg-primary/10 inline-flex size-10 shrink-0 items-center justify-center rounded-xl border"
                aria-label="Search"
                title="Search"
            >
                <Search className="size-4" />
            </button>
        </form>
    );
}

/** "Export PDF" and "Export Excel" buttons; `href` builds the link for a format. */
export function ExportButtons({ href }: { href: (format: 'pdf' | 'xlsx') => string }) {
    const className =
        'border-border/70 bg-background/40 hover:bg-primary/10 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium transition-colors';
    return (
        <>
            <a href={href('pdf')} className={className}>
                <FileText className="size-4" /> Export PDF
            </a>
            <a href={href('xlsx')} className={className}>
                <FileSpreadsheet className="size-4" /> Export Excel
            </a>
        </>
    );
}

export function ListPager<T>({ page, onPage }: { page: PaginatedList<T>; onPage: (page: number) => void }) {
    if (page.last_page <= 1) return null;
    const button = 'hover:bg-primary/10 inline-flex min-h-9 items-center rounded-xl border px-3 font-medium disabled:opacity-40';
    return (
        <nav className="flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="Pagination">
            <span className="text-muted-foreground">
                {page.from}–{page.to} of {page.total}
            </span>
            <div className="flex items-center gap-2">
                <button type="button" disabled={page.current_page <= 1} onClick={() => onPage(page.current_page - 1)} className={button}>
                    Previous
                </button>
                <span className="text-muted-foreground">
                    Page {page.current_page} of {page.last_page}
                </span>
                <button type="button" disabled={page.current_page >= page.last_page} onClick={() => onPage(page.current_page + 1)} className={button}>
                    Next
                </button>
            </div>
        </nav>
    );
}

/** The bordered table card every list sits in, with its empty message. */
export function ListTable({ empty, emptyMessage, children }: { empty: boolean; emptyMessage: ReactNode; children: ReactNode }) {
    return (
        <section className="bg-card/70 overflow-hidden rounded-xl border shadow-[0_8px_32px_rgba(0,26,77,0.06)]">
            {empty ? (
                <div className="text-muted-foreground px-4 py-12 text-center text-sm">{emptyMessage}</div>
            ) : (
                <div className="overflow-x-auto">{children}</div>
            )}
        </section>
    );
}

/** Drops empty values so list URLs stay short: { search: '', page: 2 } → { page: 2 }. */
export function cleanQuery(query: Record<string, string | number | null | undefined>): Record<string, string | number> {
    return Object.fromEntries(Object.entries(query).filter(([, value]) => value !== '' && value !== null && value !== undefined)) as Record<
        string,
        string | number
    >;
}

/** Reloads the current list with new filters, keeping scroll and state. */
export function visitList(url: string, query: Record<string, string | number | null | undefined>) {
    router.get(url, cleanQuery(query), { preserveState: true, preserveScroll: true, replace: true });
}

export const thClass = 'px-4 py-3 font-medium';
export const theadClass = 'bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase';
