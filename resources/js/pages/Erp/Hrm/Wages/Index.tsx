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
import { Building2, CalendarCheck, CheckCircle2, FileText, HandCoins, Upload, UserPlus, UserX, Users, Wallet, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type View = 'people' | 'departments' | 'employers';
type Status = 'owing' | 'settled' | 'all';
type Sort = 'balance' | 'name' | 'paid' | 'recent';
type List = 'current' | 'terminated';
type Filters = { list: List; view: View; status: Status; employer: string; department: string; search: string; sort: Sort };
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
    terminated: boolean;
    terminated_on: string | null;
};
type Group = { name: string; people: number; owing: number; owed: number; paid: number; balance: number; last_paid_on: string | null };
type Round = { date: string; people: number; amount: number };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    filters: Filters;
    people: PaginatedList<Person> | null;
    groups: Group[] | null;
    totals: { people: number; owing: number; owed: number; paid: number; balance: number };
    employers: string[];
    departments: string[];
    employerCards: Group[];
    departmentBars: Group[];
    rounds: Round[];
    canManage: boolean;
    lists: Record<List, { people: number; balance: number }>;
    notOnStaffList: number;
    canAddEmployees: boolean;
};

const money = (amount: number) => amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const compact = (amount: number) => amount.toLocaleString(undefined, { notation: 'compact', maximumFractionDigits: 1 });
const share = (part: number, whole: number) => (whole > 0 ? Math.min(100, Math.max(0, (part / whole) * 100)) : 0);
const shortDate = (value: string) => new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join('');
const selectClass = 'border-input bg-background/70 min-h-10 rounded-xl border px-3 text-sm';
const card = 'bg-card/70 rounded-2xl border p-5';

/** A paid-versus-owed meter: the filled part is what has been paid. */
function PaidMeter({ paid, owed, className = 'h-2' }: { paid: number; owed: number; className?: string }) {
    const percent = share(paid, owed);
    return (
        <div
            className={`bg-primary/15 overflow-hidden rounded-full ${className}`}
            role="meter"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(percent)}
            aria-label={`${Math.round(percent)}% paid`}
            title={`${money(paid)} paid of ${money(owed)} (${Math.round(percent)}%)`}
        >
            <div className="bg-primary h-full rounded-full transition-[width] duration-500" style={{ width: `${percent}%` }} />
        </div>
    );
}

function Tile({ icon, label, value, hint }: { icon: ReactNode; label: string; value: ReactNode; hint?: ReactNode }) {
    return (
        <div className={`${card} flex items-start gap-3`}>
            <div className="bg-primary/10 text-primary rounded-xl p-2.5">{icon}</div>
            <div className="min-w-0">
                <p className="text-muted-foreground text-xs tracking-wide uppercase">{label}</p>
                <p className="mt-0.5 truncate text-xl font-semibold tabular-nums">{value}</p>
                {hint && <p className="text-muted-foreground truncate text-xs">{hint}</p>}
            </div>
        </div>
    );
}

/** Paid per payment date, as columns; hovering a column shows its amount and people. */
function RoundsChart({ rounds, currency }: { rounds: Round[]; currency: string }) {
    const [hover, setHover] = useState<number | null>(null);
    const max = Math.max(...rounds.map((round) => round.amount), 1);
    const active = hover ?? rounds.length - 1;
    return (
        <div className={`${card} h-full`}>
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-semibold">Payment rounds</h2>
                <p className="text-muted-foreground text-xs">Latest {rounds.length}</p>
            </div>
            {rounds.length === 0 ? (
                <p className="text-muted-foreground py-10 text-center text-sm">No payments yet.</p>
            ) : (
                <>
                    <p className="mt-3 text-sm" aria-live="polite">
                        <span className="font-semibold tabular-nums">
                            {currency} {money(rounds[active].amount)}
                        </span>{' '}
                        <span className="text-muted-foreground">
                            to {rounds[active].people} {rounds[active].people === 1 ? 'person' : 'people'} on {readableDate(rounds[active].date)}
                        </span>
                    </p>
                    <div className="mt-4 flex h-40 items-end gap-2" onMouseLeave={() => setHover(null)}>
                        {rounds.map((round, index) => (
                            <button
                                key={round.date}
                                type="button"
                                onMouseEnter={() => setHover(index)}
                                onFocus={() => setHover(index)}
                                className="group flex h-full flex-1 flex-col items-center justify-end gap-1.5 focus:outline-none"
                                aria-label={`${readableDate(round.date)}: ${money(round.amount)} to ${round.people} people`}
                            >
                                <div
                                    className={`w-full max-w-10 rounded-t-[4px] transition-colors ${index === active ? 'bg-primary' : 'bg-primary/35 group-hover:bg-primary/60'}`}
                                    style={{ height: `${Math.max(3, (round.amount / max) * 100)}%` }}
                                />
                                <span className="text-muted-foreground text-[10px] whitespace-nowrap">{shortDate(round.date)}</span>
                            </button>
                        ))}
                    </div>
                </>
            )}
        </div>
    );
}

export default function SalariesIndex({
    company,
    filters,
    people,
    groups,
    totals,
    employers,
    departments,
    employerCards,
    departmentBars,
    rounds,
    canManage,
    lists,
    notOnStaffList,
    canAddEmployees,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [adding, setAdding] = useState(false);
    const addEmployees = () =>
        router.post(
            route('erp.hrm.wages.employees.store'),
            {},
            { preserveScroll: true, onStart: () => setAdding(true), onFinish: () => setAdding(false) },
        );
    const go = (changes: Partial<Filters> & { page?: number }) => {
        const next = { ...filters, search, ...changes };
        visitList(route('erp.hrm.wages.index'), {
            ...next,
            page: changes.page,
            list: next.list === 'current' ? '' : next.list,
            view: next.view === 'people' ? '' : next.view,
            status: next.status === 'owing' ? '' : next.status,
            sort: next.sort === 'balance' ? '' : next.sort,
        });
    };
    useLiveSearch(search, () => go({ search }));

    const query = cleanQuery({
        list: filters.list === 'current' ? '' : filters.list,
        view: filters.view === 'people' ? '' : filters.view,
        status: filters.status === 'owing' ? '' : filters.status,
        employer: filters.employer,
        department: filters.department,
        search: filters.search,
        sort: filters.sort === 'balance' ? '' : filters.sort,
    });
    const groupKey = filters.view === 'departments' ? 'department' : 'employer';
    const paidPercent = share(totals.paid, totals.owed);
    const lastRound = rounds.length > 0 ? rounds[rounds.length - 1] : null;
    const filtered = filters.employer !== '' || filters.department !== '' || filters.search !== '';
    const maxDepartment = Math.max(...departmentBars.map((group) => group.owed), 1);
    const terminatedList = filters.list === 'terminated';
    const listQuery = terminatedList ? { list: 'terminated' } : {};
    const nothingYet = totals.people === 0 && !filtered;

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            {/* Headline: what is still owed, and how far along the paying is. */}
            <section className="from-primary/15 via-card to-card relative overflow-hidden rounded-3xl border bg-gradient-to-br p-6 sm:p-8">
                <div className="bg-primary/10 pointer-events-none absolute -top-24 -right-24 size-72 rounded-full blur-3xl" />
                <div className="relative flex flex-wrap items-start justify-between gap-6">
                    <div className="min-w-0 flex-1">
                        <p className="text-muted-foreground text-sm">Human Resources · {company.name}</p>
                        <h1 className="mt-1 text-3xl font-bold tracking-tight">Salaries owed</h1>
                        <p className="text-muted-foreground mt-1 max-w-xl text-sm">
                            What each person was due, less what has been paid to them as money came in.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <ExportButtons href={(format) => route('erp.hrm.wages.export', { format, ...query })} />
                        {canManage && (
                            <Link
                                href={route('erp.hrm.wages.import')}
                                className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm"
                            >
                                <Upload className="size-4" /> Import spreadsheets
                            </Link>
                        )}
                    </div>
                </div>

                <div
                    className="bg-background/60 relative mt-6 inline-flex flex-wrap gap-1 rounded-2xl border p-1 backdrop-blur"
                    role="tablist"
                    aria-label="Which list"
                >
                    {(
                        [
                            ['current', 'Current staff', Users],
                            ['terminated', 'Terminated', UserX],
                        ] as const
                    ).map(([key, label, Icon]) => {
                        const selected = filters.list === key;
                        return (
                            <button
                                key={key}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                onClick={() => go({ list: key, employer: '', department: '', search: '', status: 'owing', page: undefined })}
                                className={`inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-medium transition ${selected ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-muted'}`}
                            >
                                <Icon className="size-4" aria-hidden />
                                {label}
                                <span
                                    className={`rounded-full px-2 py-0.5 text-xs tabular-nums ${selected ? 'bg-primary-foreground/20' : 'bg-muted'}`}
                                >
                                    {lists[key].people}
                                </span>
                                {lists[key].balance > 0.004 && (
                                    <span className={`hidden text-xs tabular-nums sm:inline ${selected ? 'text-primary-foreground/80' : ''}`}>
                                        {compact(lists[key].balance)} owed
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
                {terminatedList && (
                    <p className="text-muted-foreground relative mt-3 max-w-2xl text-sm">
                        People whose employee record is terminated. What they are still owed is paid from here, the same way as for current staff.
                    </p>
                )}

                {!nothingYet && (
                    <div className="relative mt-8 grid gap-6 lg:grid-cols-[1fr_auto] lg:items-end">
                        <div>
                            <p className="text-muted-foreground text-xs font-medium tracking-widest uppercase">
                                Still owed{filtered ? ' · filtered' : ''}
                            </p>
                            <p className="mt-1 text-4xl font-bold tracking-tight tabular-nums sm:text-5xl">
                                <span className="text-muted-foreground mr-2 text-2xl font-semibold">{company.default_currency}</span>
                                {money(totals.balance)}
                            </p>
                            <div className="mt-4 max-w-2xl">
                                <PaidMeter paid={totals.paid} owed={totals.owed} className="h-3" />
                                <div className="text-muted-foreground mt-2 flex flex-wrap justify-between gap-2 text-xs">
                                    <span>
                                        <span className="bg-primary mr-1.5 inline-block size-2 rounded-full" />
                                        Paid {money(totals.paid)} · {Math.round(paidPercent)}%
                                    </span>
                                    <span>
                                        <span className="bg-primary/20 mr-1.5 inline-block size-2 rounded-full" />
                                        Owed in all {money(totals.owed)}
                                    </span>
                                </div>
                            </div>
                        </div>
                        {lastRound && (
                            <div className="bg-background/60 rounded-2xl border px-5 py-4 backdrop-blur">
                                <p className="text-muted-foreground text-xs tracking-wide uppercase">Last payment round</p>
                                <p className="mt-1 text-lg font-semibold">{readableDate(lastRound.date)}</p>
                                <p className="text-muted-foreground text-sm tabular-nums">
                                    {money(lastRound.amount)} to {lastRound.people} {lastRound.people === 1 ? 'person' : 'people'}
                                </p>
                            </div>
                        )}
                    </div>
                )}
            </section>

            {canAddEmployees && notOnStaffList > 0 && (
                <section className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300/60 bg-amber-50 px-5 py-4 dark:border-amber-500/30 dark:bg-amber-500/10">
                    <div className="flex items-start gap-3">
                        <UserPlus className="mt-0.5 size-5 text-amber-700 dark:text-amber-300" aria-hidden />
                        <div>
                            <p className="font-semibold">
                                {notOnStaffList} {notOnStaffList === 1 ? 'person on this register is' : 'people on this register are'} not on the
                                staff list yet
                            </p>
                            <p className="text-muted-foreground text-sm">
                                Each is matched to an existing employee by number or name; anyone not found is added as an employee in the department
                                the payments sheets list them under.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={addEmployees}
                        disabled={adding}
                        className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold shadow-sm disabled:opacity-60"
                    >
                        <UserPlus className="size-4" /> {adding ? 'Adding…' : 'Add them to employees'}
                    </button>
                </section>
            )}

            {nothingYet && terminatedList ? (
                <section className="text-muted-foreground rounded-2xl border border-dashed px-4 py-16 text-center text-sm">
                    <UserX className="text-primary mx-auto mb-3 size-10" />
                    No one on the register has been terminated. When an employee is terminated, they move here from the current staff list, with what
                    they are still owed.
                </section>
            ) : nothingYet ? (
                <section className="text-muted-foreground rounded-2xl border border-dashed px-4 py-16 text-center text-sm">
                    <Wallet className="text-primary mx-auto mb-3 size-10" />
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
                    <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <Tile
                            icon={<HandCoins className="size-5" />}
                            label="Owed in all"
                            value={money(totals.owed)}
                            hint={`${totals.people} people`}
                        />
                        <Tile
                            icon={<Wallet className="size-5" />}
                            label="Paid so far"
                            value={money(totals.paid)}
                            hint={`${Math.round(paidPercent)}% of what was owed`}
                        />
                        <Tile
                            icon={<Users className="size-5" />}
                            label="People still owed"
                            value={totals.owing}
                            hint={`on average ${money(totals.owing > 0 ? totals.balance / totals.owing : 0)} each`}
                        />
                        <Tile
                            icon={<CheckCircle2 className="size-5" />}
                            label="Paid in full"
                            value={totals.people - totals.owing}
                            hint={`${Math.round(share(totals.people - totals.owing, totals.people))}% of people`}
                        />
                    </section>

                    <section className="grid gap-4 lg:grid-cols-5">
                        <div className="lg:col-span-3">
                            <RoundsChart rounds={rounds} currency={company.default_currency} />
                        </div>
                        <div className={`${card} lg:col-span-2`}>
                            <h2 className="font-semibold">By employer</h2>
                            <p className="text-muted-foreground text-xs">Click one to show only its people.</p>
                            <div className="mt-3 space-y-3">
                                {employerCards.map((employer) => {
                                    const selected = filters.employer === employer.name;
                                    return (
                                        <button
                                            key={employer.name}
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() => go({ employer: selected ? '' : employer.name })}
                                            className={`w-full rounded-xl border p-3 text-left transition-colors ${selected ? 'border-primary bg-primary/5' : 'hover:bg-muted/40'}`}
                                        >
                                            <div className="flex items-center justify-between gap-3">
                                                <span className="flex min-w-0 items-center gap-2 font-medium">
                                                    <Building2 className="text-muted-foreground size-4 shrink-0" />
                                                    <span className="truncate">{employer.name}</span>
                                                </span>
                                                <span className="font-semibold tabular-nums">{money(employer.balance)}</span>
                                            </div>
                                            <PaidMeter paid={employer.paid} owed={employer.owed} className="mt-2 h-1.5" />
                                            <p className="text-muted-foreground mt-1.5 text-xs">
                                                {employer.owing} of {employer.people} people still owed ·{' '}
                                                {Math.round(share(employer.paid, employer.owed))}% paid
                                            </p>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </section>

                    {departmentBars.length > 0 && (
                        <section className={card}>
                            <div className="flex flex-wrap items-baseline justify-between gap-3">
                                <div>
                                    <h2 className="font-semibold">By department</h2>
                                    <p className="text-muted-foreground text-xs">
                                        Bar length is what was owed; click a department for its statement.
                                    </p>
                                </div>
                                <div className="text-muted-foreground flex gap-4 text-xs">
                                    <span>
                                        <span className="bg-primary mr-1.5 inline-block size-2 rounded-full" />
                                        Paid
                                    </span>
                                    <span>
                                        <span className="bg-primary/20 mr-1.5 inline-block size-2 rounded-full" />
                                        Still owed
                                    </span>
                                </div>
                            </div>
                            <div className="mt-4 space-y-2.5">
                                {departmentBars.map((department) => (
                                    <Link
                                        key={department.name}
                                        href={route('erp.hrm.wages.statement', { department: department.name, ...listQuery })}
                                        className="group grid grid-cols-[minmax(6rem,11rem)_1fr_7rem] items-center gap-3 text-sm"
                                        title={`${department.name}: ${money(department.paid)} paid, ${money(department.balance)} still owed`}
                                    >
                                        <span className="truncate group-hover:underline">{department.name}</span>
                                        <span className="block h-5" style={{ width: `${Math.max(2, (department.owed / maxDepartment) * 100)}%` }}>
                                            <span className="bg-primary/20 group-hover:bg-primary/30 flex h-full overflow-hidden rounded-[4px] transition-colors">
                                                <span
                                                    className="bg-primary border-card h-full border-r-2"
                                                    style={{ width: `${share(department.paid, department.owed)}%` }}
                                                />
                                            </span>
                                        </span>
                                        <span className="text-right font-medium tabular-nums">{money(department.balance)}</span>
                                    </Link>
                                ))}
                            </div>
                        </section>
                    )}

                    <section className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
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
                                {filters.view === 'people' && (
                                    <select
                                        aria-label="Sort"
                                        value={filters.sort}
                                        onChange={(e) => go({ sort: e.target.value as Sort })}
                                        className={selectClass}
                                    >
                                        <option value="balance">Most owed first</option>
                                        <option value="paid">Most paid first</option>
                                        <option value="recent">Paid most recently</option>
                                        <option value="name">Name A–Z</option>
                                    </select>
                                )}
                                <SearchBox
                                    value={search}
                                    onChange={setSearch}
                                    onSubmit={() => go({ search })}
                                    placeholder="Name or ID"
                                    label="Search people"
                                />
                                {filtered && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearch('');
                                            go({ employer: '', department: '', search: '' });
                                        }}
                                        className="text-muted-foreground hover:text-foreground inline-flex min-h-10 items-center gap-1 px-2 text-sm"
                                    >
                                        <X className="size-4" /> Clear filters
                                    </button>
                                )}
                            </div>
                        </div>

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
                                    <table className="w-full min-w-[920px] text-sm">
                                        <thead className={theadClass}>
                                            <tr>
                                                <th className={thClass}>Person</th>
                                                <th className={thClass}>Department</th>
                                                <th className={`${thClass} w-48`}>Paid so far</th>
                                                <th className={`${thClass} text-right`}>Owed</th>
                                                <th className={`${thClass} text-right`}>Still owed</th>
                                                <th className={thClass}>Last paid</th>
                                                <th className={`${thClass} text-right`}>Statement</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {people.data.map((person) => {
                                                const href = route('erp.hrm.wages.statement', { account: person.id });
                                                return (
                                                    <tr key={person.id} className="hover:bg-muted/30 transition-colors">
                                                        <td className="px-4 py-3">
                                                            <Link href={href} className="flex items-center gap-3">
                                                                <span className="bg-primary/10 text-primary grid size-9 shrink-0 place-items-center rounded-full text-xs font-semibold">
                                                                    {initials(person.name)}
                                                                </span>
                                                                <span className="min-w-0">
                                                                    <span className="block truncate font-medium hover:underline">{person.name}</span>
                                                                    <span className="text-muted-foreground block truncate text-xs">
                                                                        {[person.code, person.employer].filter(Boolean).join(' · ')}
                                                                    </span>
                                                                    {person.terminated && (
                                                                        <span className="mt-0.5 inline-flex items-center gap-1 rounded-full bg-rose-500/10 px-2 py-0.5 text-[11px] font-medium text-rose-700 dark:text-rose-400">
                                                                            <UserX className="size-3" aria-hidden />
                                                                            Terminated
                                                                            {person.terminated_on ? ` ${readableDate(person.terminated_on)}` : ''}
                                                                        </span>
                                                                    )}
                                                                </span>
                                                            </Link>
                                                        </td>
                                                        <td className="text-muted-foreground px-4 py-3">{person.department ?? '—'}</td>
                                                        <td className="px-4 py-3">
                                                            <PaidMeter paid={person.paid} owed={person.owed} />
                                                            <span className="text-muted-foreground mt-1 block text-xs tabular-nums">
                                                                {money(person.paid)} · {Math.round(share(person.paid, person.owed))}%
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-3 text-right tabular-nums">{money(person.owed)}</td>
                                                        <td className="px-4 py-3 text-right">
                                                            {person.balance > 0.004 ? (
                                                                <span className="font-semibold tabular-nums">{money(person.balance)}</span>
                                                            ) : person.balance < -0.004 ? (
                                                                <span
                                                                    className="font-semibold text-amber-600 tabular-nums"
                                                                    title="Paid more than was owed"
                                                                >
                                                                    {money(person.balance)}
                                                                </span>
                                                            ) : (
                                                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                                                    <CheckCircle2 className="size-3.5" /> Paid in full
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="text-muted-foreground px-4 py-3 whitespace-nowrap">
                                                            {person.last_paid_on ? (
                                                                <span className="inline-flex items-center gap-1.5">
                                                                    <CalendarCheck className="size-3.5" />
                                                                    {readableDate(person.last_paid_on)}
                                                                </span>
                                                            ) : (
                                                                'Not yet'
                                                            )}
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
                                    </table>
                                </ListTable>
                                <ListPager page={people} onPage={(page) => go({ page })} />
                            </>
                        )}

                        {groups && (
                            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                {groups.length === 0 && (
                                    <p className="text-muted-foreground col-span-full rounded-2xl border border-dashed py-10 text-center text-sm">
                                        Nothing matches these filters.
                                    </p>
                                )}
                                {groups.map((group) => (
                                    <Link
                                        key={group.name}
                                        href={route('erp.hrm.wages.statement', { [groupKey]: group.name, ...listQuery })}
                                        className={`${card} group hover:border-primary/50 transition-colors`}
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold group-hover:underline">{group.name}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {group.people} people · {group.owing} still owed
                                                </p>
                                            </div>
                                            <FileText className="text-muted-foreground size-4 shrink-0" />
                                        </div>
                                        <p className="mt-4 text-2xl font-bold tabular-nums">
                                            <span className="text-muted-foreground mr-1 text-sm font-medium">{company.default_currency}</span>
                                            {money(group.balance)}
                                        </p>
                                        <p className="text-muted-foreground text-xs">still owed</p>
                                        <PaidMeter paid={group.paid} owed={group.owed} className="mt-3 h-2" />
                                        <div className="text-muted-foreground mt-2 flex justify-between gap-2 text-xs tabular-nums">
                                            <span>
                                                Paid {compact(group.paid)} of {compact(group.owed)}
                                            </span>
                                            <span>Last paid {readableDate(group.last_paid_on)}</span>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </section>
                </>
            )}
        </main>
    );
}
