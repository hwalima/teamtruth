import {
    ExportButtons,
    ListPager,
    ListTable,
    SearchBox,
    StatusTabs,
    cleanQuery,
    thClass,
    theadClass,
    visitList,
    type PaginatedList,
} from '@/components/erp/list-tools';
import { ActionButton } from '@/components/erp/record-actions';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus, Power, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'expense';
type Account = {
    id: number;
    code: string;
    name: string;
    account_type: AccountType;
    is_group: boolean;
    is_active: boolean;
    allow_reconciliation: boolean;
    parent_id: number | null;
    parent: { id: number; code: string; name: string } | null;
    balance: string | null;
};
type Filters = { search: string; status: 'active' | 'inactive' | 'all'; type: AccountType | null };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    accounts: PaginatedList<Account>;
    filters: Filters;
    counts: { active: number; inactive: number };
    canManage: boolean;
};

const types: AccountType[] = ['asset', 'liability', 'equity', 'income', 'expense'];
const label = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);
const money = (value: string) => Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function AccountsIndex({ company, accounts, filters, counts, canManage }: Props) {
    const [search, setSearch] = useState(filters.search);
    const go = (changes: Partial<Filters> & { page?: number }) =>
        visitList(route('erp.accounting.accounts.index'), { ...filters, search, page: undefined, ...changes });
    useLiveSearch(search, () => go({ search }));

    const toggle = (account: Account) => {
        const message = account.is_active
            ? `Deactivate ${account.code} — ${account.name}? Its history stays; it can no longer be posted to.`
            : `Reactivate ${account.code} — ${account.name}?`;
        if (!window.confirm(message)) return;
        router.post(route('erp.accounting.accounts.toggle', account.id), {}, { preserveScroll: true });
    };

    const query = cleanQuery({ ...filters, status: filters.status === 'active' ? '' : filters.status });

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
                    <h1 className="text-2xl font-semibold">Chart of accounts</h1>
                    <p className="text-muted-foreground mt-1 text-sm">The ledger accounts every posting goes to, with what each holds today.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <ExportButtons href={(format) => route('erp.accounting.accounts.export', { format, ...query })} />
                    {canManage && (
                        <Link
                            href={route('erp.accounting.accounts.create', filters.type ? { type: filters.type } : {})}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm transition hover:shadow-md"
                        >
                            <Plus className="size-4" /> Add account
                        </Link>
                    )}
                </div>
            </header>

            <section className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-3">
                    <StatusTabs
                        tabs={[
                            { key: 'active', label: 'Active', count: counts.active },
                            { key: 'inactive', label: 'Inactive', count: counts.inactive },
                            { key: 'all', label: 'All', count: counts.active + counts.inactive },
                        ]}
                        active={filters.status}
                        onChange={(status) => go({ status })}
                    />
                    <select
                        value={filters.type ?? ''}
                        onChange={(event) => go({ type: (event.target.value || null) as AccountType | null })}
                        className="border-input bg-background/70 min-h-10 rounded-xl border px-3 text-sm"
                        aria-label="Account type"
                    >
                        <option value="">All types</option>
                        {types.map((type) => (
                            <option key={type} value={type}>
                                {label(type)}
                            </option>
                        ))}
                    </select>
                </div>
                <SearchBox value={search} onChange={setSearch} onSubmit={() => go({ search })} placeholder="Code or name" label="Search accounts" />
            </section>

            <ListTable
                empty={accounts.data.length === 0}
                emptyMessage={filters.search ? `No accounts match “${filters.search}”.` : 'No accounts here yet.'}
            >
                <table className="w-full min-w-[720px] text-sm">
                    <thead className={theadClass}>
                        <tr>
                            <th className={thClass}>Account</th>
                            <th className={thClass}>Type</th>
                            <th className={thClass}>Parent</th>
                            <th className={`${thClass} text-right`}>Balance ({company.default_currency})</th>
                            <th className={`${thClass} text-right`}>Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {accounts.data.map((account) => (
                            <tr key={account.id} className={account.is_active ? '' : 'opacity-70'}>
                                <td className="px-4 py-3">
                                    <Link href={route('erp.accounting.accounts.show', account.id)} className="font-medium hover:underline">
                                        {account.code} — {account.name}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">
                                        {account.is_group ? 'Group' : 'Posting'}
                                        {account.allow_reconciliation && ' · Reconciled'}
                                        {!account.is_active && <span className="bg-muted ml-2 rounded px-1.5 py-0.5">Inactive</span>}
                                    </div>
                                </td>
                                <td className="px-4 py-3">{label(account.account_type)}</td>
                                <td className="text-muted-foreground px-4 py-3">
                                    {account.parent ? `${account.parent.code} — ${account.parent.name}` : '—'}
                                </td>
                                <td className="px-4 py-3 text-right font-medium tabular-nums">
                                    {account.balance === null ? '' : money(account.balance)}
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex justify-end gap-1.5">
                                        <ActionButton icon={Eye} label="View" tone="view" href={route('erp.accounting.accounts.show', account.id)} />
                                        {canManage && (
                                            <>
                                                <ActionButton
                                                    icon={Pencil}
                                                    label="Edit"
                                                    tone="edit"
                                                    href={route('erp.accounting.accounts.edit', account.id)}
                                                />
                                                <ActionButton
                                                    icon={account.is_active ? Power : RotateCcw}
                                                    label={account.is_active ? 'Deactivate' : 'Reactivate'}
                                                    tone={account.is_active ? 'delete' : 'neutral'}
                                                    onClick={() => toggle(account)}
                                                />
                                            </>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </ListTable>

            <ListPager page={accounts} onPage={(page) => go({ page })} />
        </main>
    );
}
