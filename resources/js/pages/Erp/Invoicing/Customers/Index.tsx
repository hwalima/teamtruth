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
import { Link, router } from '@inertiajs/react';
import { Copy, Eye, FilePlus2, Pencil, Plus, Power, RotateCcw, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type Customer = {
    id: number;
    code: string;
    name: string;
    email: string | null;
    phone: string | null;
    tax_no: string | null;
    currency_code: string;
    is_active: boolean;
    credit_limit: string;
    created_at: string;
    payment_term: { id: number; name: string; net_days: number } | null;
    outstanding: string;
    over_limit: boolean;
};
type Filters = { search: string; status: 'active' | 'inactive' | 'all' };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    customers: PaginatedList<Customer>;
    filters: Filters;
    counts: { active: number; inactive: number };
    canManage: boolean;
};

const money = (currency: string, amount: string) =>
    `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const outlineButton =
    'border-border/70 bg-background/40 hover:bg-primary/10 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium transition-colors';

export default function CustomersIndex({ company, customers, filters, counts, canManage }: Props) {
    const [search, setSearch] = useState(filters.search);
    const go = (changes: Partial<Filters> & { page?: number }) =>
        visitList(route('erp.invoicing.customers.index'), { ...filters, search, page: undefined, ...changes });
    useLiveSearch(search, () => go({ search }));

    const toggle = (customer: Customer) => {
        const message = customer.is_active
            ? `Deactivate ${customer.name}? Their invoices stay; they are no longer offered on new ones.`
            : `Reactivate ${customer.name}?`;
        if (window.confirm(message)) router.post(route('erp.invoicing.customers.toggle', customer.id), {}, { preserveScroll: true });
    };
    const remove = (customer: Customer) => {
        if (window.confirm(`Delete ${customer.name}? Only customers with no invoices or credit notes can be deleted.`)) {
            router.delete(route('erp.invoicing.customers.destroy', customer.id), { preserveScroll: true });
        }
    };

    const query = cleanQuery({ search: filters.search, status: filters.status === 'active' ? '' : filters.status });

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">
                        <Link href={route('erp.invoicing.overview')} className="hover:underline">
                            Invoicing
                        </Link>{' '}
                        · {company.name}
                    </p>
                    <h1 className="text-2xl font-semibold">Customers</h1>
                    <p className="text-muted-foreground mt-1 text-sm">The people and companies you invoice, and what each owes you.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <ExportButtons href={(format) => route('erp.invoicing.customers.export', { format, ...query })} />
                    {canManage && (
                        <>
                            <a href={route('erp.data-import.index')} className={outlineButton}>
                                <Upload className="size-4" /> Import
                            </a>
                            <a href={route('erp.data-import.cleanup', { type: 'customer' })} className={outlineButton}>
                                <Copy className="size-4" /> Duplicates
                            </a>
                            <Link
                                href={route('erp.invoicing.customers.create')}
                                className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm transition hover:shadow-md"
                            >
                                <Plus className="size-4" /> Add customer
                            </Link>
                        </>
                    )}
                </div>
            </header>

            <section className="flex flex-wrap items-center justify-between gap-3">
                <StatusTabs
                    tabs={[
                        { key: 'active', label: 'Active', count: counts.active },
                        { key: 'inactive', label: 'Inactive', count: counts.inactive },
                        { key: 'all', label: 'All', count: counts.active + counts.inactive },
                    ]}
                    active={filters.status}
                    onChange={(status) => go({ status })}
                />
                <SearchBox
                    value={search}
                    onChange={setSearch}
                    onSubmit={() => go({ search })}
                    placeholder="Name, code, tax number, email or phone"
                    label="Search customers"
                />
            </section>

            <ListTable
                empty={customers.data.length === 0}
                emptyMessage={filters.search ? `No customers match “${filters.search}”.` : 'No customers here yet.'}
            >
                <table className="w-full min-w-[820px] text-sm">
                    <thead className={theadClass}>
                        <tr>
                            <th className={thClass}>Customer</th>
                            <th className={thClass}>Contact</th>
                            <th className={thClass}>Terms</th>
                            <th className={thClass}>Since</th>
                            <th className={`${thClass} text-right`}>Owes</th>
                            <th className={`${thClass} text-right`}>Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {customers.data.map((customer) => (
                            <tr key={customer.id} className={customer.is_active ? '' : 'opacity-70'}>
                                <td className="px-4 py-3">
                                    <Link href={route('erp.invoicing.customers.show', customer.id)} className="font-medium hover:underline">
                                        {customer.name}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">
                                        {customer.code}
                                        {customer.tax_no && <> · TIN {customer.tax_no}</>}
                                        {!customer.is_active && <span className="bg-muted ml-2 rounded px-1.5 py-0.5">Inactive</span>}
                                    </div>
                                </td>
                                <td className="text-muted-foreground px-4 py-3">
                                    <div className="max-w-[16rem] truncate">{customer.email ?? '—'}</div>
                                    {customer.phone && <div className="text-xs">{customer.phone}</div>}
                                </td>
                                <td className="text-muted-foreground px-4 py-3">
                                    {customer.payment_term ? `${customer.payment_term.name}` : 'No terms'} · {customer.currency_code}
                                </td>
                                <td className="text-muted-foreground px-4 py-3 whitespace-nowrap">{readableDate(customer.created_at)}</td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    <span className={`font-medium ${customer.over_limit ? 'text-destructive' : ''}`}>
                                        {money(customer.currency_code, customer.outstanding)}
                                    </span>
                                    {Number(customer.credit_limit) > 0 && (
                                        <div className={`text-xs ${customer.over_limit ? 'text-destructive' : 'text-muted-foreground'}`}>
                                            {customer.over_limit ? 'Over limit of ' : 'Limit '}
                                            {money(customer.currency_code, customer.credit_limit)}
                                        </div>
                                    )}
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex justify-end gap-1.5">
                                        <ActionButton icon={Eye} label="View" tone="view" href={route('erp.invoicing.customers.show', customer.id)} />
                                        {canManage && (
                                            <>
                                                <ActionButton
                                                    icon={Pencil}
                                                    label="Edit"
                                                    tone="edit"
                                                    href={route('erp.invoicing.customers.edit', customer.id)}
                                                />
                                                {customer.is_active && (
                                                    <ActionButton
                                                        icon={FilePlus2}
                                                        label="New invoice"
                                                        href={route('erp.invoicing.create', { customer_id: customer.id })}
                                                    />
                                                )}
                                                <ActionButton
                                                    icon={customer.is_active ? Power : RotateCcw}
                                                    label={customer.is_active ? 'Deactivate' : 'Reactivate'}
                                                    tone="neutral"
                                                    onClick={() => toggle(customer)}
                                                />
                                                <ActionButton icon={Trash2} label="Delete" tone="delete" onClick={() => remove(customer)} />
                                            </>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </ListTable>

            <ListPager page={customers} onPage={(page) => go({ page })} />
        </main>
    );
}
