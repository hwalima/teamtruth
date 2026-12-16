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
import { FileText, Upload } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type View = 'people' | 'departments' | 'employers';
type Status = 'owing' | 'settled' | 'all';
type Filters = { view: View; status: Status; employer: string; department: string; search: string };
type Person = {
    id: number;
    code: string | null;
    name: string;
    employer: string | null;
    department: string | null;
    owed: number;
    paid: number;
    balance: number;
    last_paid_on: string | null;
};
type Group = { name: string; people: number; owing: number; owed: number; paid: number; balance: number; last_paid_on: string | null };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    filters: Filters;
    people: PaginatedList<Person> | null;
    groups: Group[] | null;
    totals: { people: number; owing: number; owed: number; paid: number; balance: number };
    employers: string[];
    departments: string[];
    canManage: boolean;
};

const money = (amount: number) => amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const selectClass = 'border-input bg-background/70 min-h-10 rounded-xl border px-3 text-sm';
const outlineButton =
    'border-border/70 bg-background/40 hover:bg-primary/10 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium transition-colors';

export default function WagesIndex({ company, filters, people, groups, totals, employers, departments, canManage }: Props) {
    const [search, setSearch] = useState(filters.search);
    const go = (changes: Partial<Filters> & { page?: number }) =>
        visitList(route('erp.hrm.wages.index'), {
            ...filters,
            search,
            page: undefined,
            ...changes,
            view: (changes.view ?? filters.view) === 'people' ? '' : (changes.view ?? filters.view),
            status: (changes.status ?? filters.status) === 'owing' ? '' : (changes.status ?? filters.status),
        });
    useLiveSearch(search, () => go({ search }));

    const query = cleanQuery({
        view: filters.view === 'people' ? '' : filters.view,
        status: filters.status === 'owing' ? '' : filters.status,
        employer: filters.employer,
        department: filters.department,
        search: filters.search,
    });
    const groupKey = filters.view === 'departments' ? 'department' : 'employer';

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">Human Resources · {company.name}</p>
                    <h1 className="text-2xl font-semibold">Wages owed</h1>
                    <p className="text-muted-foreground mt-1 text-sm">What each person was due, less what has been paid to them as money came in.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <ExportButtons href={(format) => route('erp.hrm.wages.export', { format, ...query })} />
                    {canManage && (
                        <Link href={route('erp.hrm.wages.import')} className={outlineButton}>
                            <Upload className="size-4" /> Import spreadsheets
                        </Link>
                    )}
                </div>
            </header>

            <section className="grid gap-3 sm:grid-cols-4">
                {[
                    { label: 'Owed in all', value: money(totals.owed), hint: `${totals.people} people` },
                    {
                        label: 'Paid so far',
                        value: money(totals.paid),
                        hint: totals.owed > 0 ? `${Math.round((totals.paid / totals.owed) * 100)}% of what was owed` : '',
                    },
                    { label: 'Still owed', value: money(totals.balance), hint: `to ${totals.owing} people`, strong: true },
                    { label: 'Paid in full', value: String(totals.people - totals.owing), hint: 'people' },
                ].map((card) => (
                    <div key={card.label} className={`bg-card/70 rounded-xl border p-4 ${card.strong ? 'border-primary/40' : ''}`}>
                        <p className="text-muted-foreground text-xs tracking-wide uppercase">{card.label}</p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">
                            {card.label === 'Paid in full' ? '' : `${company.default_currency} `}
                            {card.value}
                        </p>
                        <p className="text-muted-foreground text-xs">{card.hint}</p>
                    </div>
                ))}
            </section>

            {totals.people === 0 ? (
                <section className="text-muted-foreground rounded-xl border border-dashed px-4 py-12 text-center text-sm">
                    Nothing here yet.{' '}
                    {canManage ? (
                        <Link href={route('erp.hrm.wages.import')} className="text-primary underline">
                            Import the amounts owed, then the payments
                        </Link>
                    ) : (
                        'Ask payroll to import the amounts owed.'
                    )}
                </section>
            ) : (
                <>
                    <section className="flex flex-wrap items-center justify-between gap-3">
                        <StatusTabs<View>
                            tabs={[
                                { key: 'people', label: 'People' },
                                { key: 'departments', label: 'Departments' },
                                { key: 'employers', label: 'Employers' },
                            ]}
                            active={filters.view}
                            onChange={(view) => go({ view })}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <select
                                aria-label="Employer"
                                value={filters.employer}
                                onChange={(e) => go({ employer: e.target.value })}
                                className={selectClass}
                            >
                                <option value="">All employers</option>
                                {employers.map((name) => (
                                    <option key={name}>{name}</option>
                                ))}
                            </select>
                            <select
                                aria-label="Department"
                                value={filters.department}
                                onChange={(e) => go({ department: e.target.value })}
                                className={selectClass}
                            >
                                <option value="">All departments</option>
                                {departments.map((name) => (
                                    <option key={name}>{name}</option>
                                ))}
                            </select>
                            <SearchBox
                                value={search}
                                onChange={setSearch}
                                onSubmit={() => go({ search })}
                                placeholder="Name or ID"
                                label="Search people"
                            />
                        </div>
                    </section>

                    {people && (
                        <>
                            <StatusTabs<Status>
                                tabs={[
                                    { key: 'owing', label: 'Still owed' },
                                    { key: 'settled', label: 'Paid in full' },
                                    { key: 'all', label: 'Everyone' },
                                ]}
                                active={filters.status}
                                onChange={(status) => go({ status })}
                            />
                            <ListTable empty={people.data.length === 0} emptyMessage="Nobody matches these filters.">
                                <table className="w-full min-w-[860px] text-sm">
                                    <thead className={theadClass}>
                                        <tr>
                                            <th className={thClass}>Person</th>
                                            <th className={thClass}>Department</th>
                                            <th className={`${thClass} text-right`}>Owed</th>
                                            <th className={`${thClass} text-right`}>Paid</th>
                                            <th className={`${thClass} text-right`}>Still owed</th>
                                            <th className={thClass}>Last paid</th>
                                            <th className={`${thClass} text-right`}>Statement</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {people.data.map((person) => (
                                            <tr key={person.id}>
                                                <td className="px-4 py-3">
                                                    <Link
                                                        href={route('erp.hrm.wages.statement', { account: person.id })}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {person.name}
                                                    </Link>
                                                    <div className="text-muted-foreground text-xs">
                                                        {[person.code, person.employer].filter(Boolean).join(' · ')}
                                                    </div>
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3">{person.department ?? '—'}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(person.owed)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(person.paid)}</td>
                                                <td
                                                    className={`px-4 py-3 text-right font-semibold tabular-nums ${person.balance < 0 ? 'text-amber-600' : ''}`}
                                                    title={person.balance < 0 ? 'Paid more than was owed' : undefined}
                                                >
                                                    {money(person.balance)}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3 whitespace-nowrap">
                                                    {readableDate(person.last_paid_on)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex justify-end gap-1.5">
                                                        <ActionButton
                                                            icon={FileText}
                                                            label="Statement"
                                                            tone="view"
                                                            href={route('erp.hrm.wages.statement', { account: person.id })}
                                                        />
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </ListTable>
                            <ListPager page={people} onPage={(page) => go({ page })} />
                        </>
                    )}

                    {groups && (
                        <ListTable empty={groups.length === 0} emptyMessage="Nothing matches these filters.">
                            <table className="w-full min-w-[760px] text-sm">
                                <thead className={theadClass}>
                                    <tr>
                                        <th className={thClass}>{filters.view === 'departments' ? 'Department' : 'Employer'}</th>
                                        <th className={`${thClass} text-right`}>People</th>
                                        <th className={`${thClass} text-right`}>Owed</th>
                                        <th className={`${thClass} text-right`}>Paid</th>
                                        <th className={`${thClass} text-right`}>Still owed</th>
                                        <th className={thClass}>Last paid</th>
                                        <th className={`${thClass} text-right`}>Statement</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {groups.map((group) => {
                                        const href = route('erp.hrm.wages.statement', { [groupKey]: group.name });
                                        return (
                                            <tr key={group.name}>
                                                <td className="px-4 py-3">
                                                    <Link href={href} className="font-medium hover:underline">
                                                        {group.name}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">
                                                    {group.people}
                                                    <div className="text-muted-foreground text-xs">{group.owing} still owed</div>
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(group.owed)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(group.paid)}</td>
                                                <td className="px-4 py-3 text-right font-semibold tabular-nums">{money(group.balance)}</td>
                                                <td className="text-muted-foreground px-4 py-3 whitespace-nowrap">
                                                    {readableDate(group.last_paid_on)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex justify-end">
                                                        <ActionButton icon={FileText} label="Statement" tone="view" href={href} />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot className="border-t font-semibold">
                                    <tr>
                                        <td className="px-4 py-3">Total</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{groups.reduce((sum, g) => sum + g.people, 0)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{money(groups.reduce((sum, g) => sum + g.owed, 0))}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{money(groups.reduce((sum, g) => sum + g.paid, 0))}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{money(groups.reduce((sum, g) => sum + g.balance, 0))}</td>
                                        <td colSpan={2} />
                                    </tr>
                                </tfoot>
                            </table>
                        </ListTable>
                    )}
                </>
            )}
        </main>
    );
}
