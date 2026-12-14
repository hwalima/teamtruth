import { readableDate } from '@/components/erp/list-tools';
import { Link, router } from '@inertiajs/react';
import {
    BookOpenCheck,
    Building2,
    CalendarDays,
    ChartNoAxesCombined,
    CircleDollarSign,
    Download,
    FilePlus2,
    FileSpreadsheet,
    FileText,
    Landmark,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { route } from 'ziggy-js';

type RecentEntry = {
    id: number;
    document_number: string;
    entry_date: string;
    description: string;
    debit_total: string;
    journal: { id: number; code: string } | null;
};
type TrialBalance = {
    asOf: string;
    rows: Array<{
        accountId: number;
        code: string;
        name: string;
        accountType: string;
        debit: string;
        credit: string;
    }>;
    totalDebit: string;
    totalCredit: string;
};
type GeneralLedger = {
    from: string;
    to: string;
    accountId: number | null;
    accounts: Array<{
        accountId: number;
        code: string;
        name: string;
        openingBalance: string;
        debitTotal: string;
        creditTotal: string;
        closingBalance: string;
        lines: Array<{
            date: string;
            documentNumber: string;
            journalCode: string;
            description: string;
            reference: string | null;
            debit: string;
            credit: string;
            balance: string;
        }>;
    }>;
};
type ProfitAndLoss = {
    from: string;
    to: string;
    income: Array<{ accountId: number; code: string; name: string; debit: string; credit: string; amount: string }>;
    expenses: Array<{ accountId: number; code: string; name: string; debit: string; credit: string; amount: string }>;
    incomeTotal: string;
    expenseTotal: string;
    netProfit: string;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    trialBalance: TrialBalance;
    generalLedger: GeneralLedger;
    profitAndLoss: ProfitAndLoss;
    ledgerAccounts: Array<{ id: number; code: string; name: string }>;
    stats: { accounts: number; journals: number; openPeriods: number; entries: number };
    recentEntries: RecentEntry[];
    canManage: boolean;
};
export default function AccountingIndex({
    company,
    trialBalance,
    generalLedger,
    profitAndLoss,
    ledgerAccounts,
    stats,
    recentEntries,
    canManage,
}: Props) {
    const [asOf, setAsOf] = useState(trialBalance.asOf);
    const [ledgerFrom, setLedgerFrom] = useState(generalLedger.from);
    const [ledgerTo, setLedgerTo] = useState(generalLedger.to);
    const [ledgerAccountId, setLedgerAccountId] = useState(generalLedger.accountId?.toString() ?? '');
    const [profitFrom, setProfitFrom] = useState(profitAndLoss.from);
    const [profitTo, setProfitTo] = useState(profitAndLoss.to);
    useEffect(() => setAsOf(trialBalance.asOf), [trialBalance.asOf]);
    useEffect(() => {
        setLedgerFrom(generalLedger.from);
        setLedgerTo(generalLedger.to);
        setLedgerAccountId(generalLedger.accountId?.toString() ?? '');
    }, [generalLedger]);
    useEffect(() => {
        setProfitFrom(profitAndLoss.from);
        setProfitTo(profitAndLoss.to);
    }, [profitAndLoss]);

    return (
        <main className="relative isolate mx-auto w-full max-w-[1500px] space-y-6 overflow-hidden p-4 sm:p-6 xl:p-8">
            <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[34rem] overflow-hidden">
                <div className="bg-primary/15 absolute -top-32 left-1/4 h-80 w-80 rounded-full blur-3xl" />
                <div className="absolute top-20 -right-32 h-96 w-96 rounded-full bg-blue-400/10 blur-3xl" />
            </div>

            <header className="erp-hero p-6 text-white sm:p-8">
                <div aria-hidden="true" className="bg-primary/20 absolute -top-24 right-10 h-64 w-64 rounded-full blur-3xl" />
                <div aria-hidden="true" className="absolute -right-20 -bottom-40 h-80 w-80 rounded-full bg-sky-300/10 blur-3xl" />
                <div className="relative">
                    <div className="flex flex-wrap items-start justify-between gap-5">
                        <div className="max-w-3xl">
                            <div className="mb-4 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-medium text-white/85 backdrop-blur">
                                <Building2 className="text-primary h-3.5 w-3.5" />
                                {company.code} <span className="text-white/40">/</span> Finance workspace
                            </div>
                            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{company.name}</h1>
                            <p className="mt-2 text-lg font-medium text-white/90">Accounting</p>
                            <p className="mt-3 max-w-2xl text-sm leading-6 text-white/65 sm:text-base">
                                The ledger at a glance: post entries, keep the chart of accounts, and run the trial balance, profit and loss and general ledger.
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {canManage && (
                                <Link
                                    href={route('erp.accounting.entries.create')}
                                    className="bg-primary text-primary-foreground inline-flex items-center gap-2 rounded-2xl px-4 py-3 text-sm font-semibold shadow-sm transition hover:shadow-md"
                                >
                                    <FilePlus2 className="h-5 w-5" />
                                    New journal entry
                                </Link>
                            )}
                            <a
                                href={route('erp.accounting.financial-reports.index')}
                                className="inline-flex items-center gap-2 rounded-2xl border border-white/15 bg-white/10 px-4 py-3 text-sm font-medium shadow-inner shadow-white/5 backdrop-blur-xl transition hover:bg-white/20"
                            >
                                <FileText className="text-primary h-5 w-5" />
                                Balance sheet & aged balances
                            </a>
                            <div className="inline-flex items-center gap-2 rounded-2xl border border-white/15 bg-white/10 px-4 py-3 text-sm shadow-inner shadow-white/5 backdrop-blur-xl">
                                <CircleDollarSign className="text-primary h-5 w-5" />
                                <span className="text-white/65">Base currency</span>
                                <strong className="font-semibold">{company.default_currency}</strong>
                            </div>
                        </div>
                    </div>
                    <div className="mt-7 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <OverviewStat icon={<FilePlus2 className="h-4 w-4" />} label="Journal entries" value={stats.entries} />
                        <OverviewStat icon={<Landmark className="h-4 w-4" />} label="Active accounts" value={stats.accounts} />
                        <OverviewStat icon={<BookOpenCheck className="h-4 w-4" />} label="Active journals" value={stats.journals} />
                        <OverviewStat icon={<CalendarDays className="h-4 w-4" />} label="Open periods" value={stats.openPeriods} />
                    </div>
                </div>
            </header>

            <section className="grid gap-5 lg:grid-cols-[1fr_1.2fr]">
                <nav className="grid gap-3 sm:grid-cols-2" aria-label="Accounting pages">
                    <QuickLink
                        href={route('erp.accounting.entries.index')}
                        icon={<BookOpenCheck className="h-5 w-5" />}
                        title="Journal entries"
                        text="List, search, export and reverse postings."
                    />
                    <QuickLink
                        href={route('erp.accounting.accounts.index')}
                        icon={<Landmark className="h-5 w-5" />}
                        title="Chart of accounts"
                        text="Add, edit and deactivate accounts; see balances."
                    />
                    <QuickLink
                        href={route('erp.accounting.journals.index')}
                        icon={<FileText className="h-5 w-5" />}
                        title="Journals"
                        text="Sales, purchase, bank, cash and general books."
                    />
                    <QuickLink
                        href={route('erp.accounting.fiscal-years.index')}
                        icon={<CalendarDays className="h-5 w-5" />}
                        title="Fiscal years"
                        text="Monthly periods, and locking closed months."
                    />
                </nav>
                <Panel title="Latest entries" icon={<FilePlus2 className="h-4 w-4" />}>
                    {recentEntries.length === 0 ? (
                        <Empty>No journal entries posted yet.</Empty>
                    ) : (
                        <ul className="divide-border/70 divide-y">
                            {recentEntries.map((entry) => (
                                <li key={entry.id} className="flex items-center justify-between gap-3 py-2.5 text-sm">
                                    <Link href={route('erp.accounting.entries.show', entry.id)} className="min-w-0 hover:underline">
                                        <span className="font-medium">{entry.document_number}</span>
                                        <span className="text-muted-foreground block truncate text-xs">
                                            {readableDate(entry.entry_date)} · {entry.journal?.code} · {entry.description}
                                        </span>
                                    </Link>
                                    <span className="shrink-0 font-medium tabular-nums">
                                        {Number(entry.debit_total).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Link href={route('erp.accounting.entries.index')} className="text-primary text-sm font-medium underline">
                        All journal entries
                    </Link>
                </Panel>
            </section>
            <Panel id="trial-balance" title="Trial balance" icon={<ChartNoAxesCombined className="h-4 w-4" />}>
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        router.get(
                            route('erp.accounting.index'),
                            {
                                as_of: asOf,
                                ledger_from: ledgerFrom,
                                ledger_to: ledgerTo,
                                ledger_account_id: ledgerAccountId || undefined,
                                profit_from: profitFrom,
                                profit_to: profitTo,
                            },
                            { preserveState: true, preserveScroll: true },
                        );
                    }}
                >
                    <TextField label="As of" type="date" value={asOf} onChange={setAsOf} required />
                    <SubmitButton processing={false}>Run report</SubmitButton>
                </form>
                <ReportExports report="trial-balance" params={{ as_of: asOf }} />
                <div className="border-border/70 bg-background/25 overflow-x-auto rounded-xl border">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="text-muted-foreground bg-muted/40 border-b">
                                <th className="px-3 py-3 font-medium">Account</th>
                                <th className="px-3 py-3 font-medium">Type</th>
                                <th className="px-3 py-3 text-right font-medium">Debit</th>
                                <th className="px-3 py-3 text-right font-medium">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {trialBalance.rows.map((row) => (
                                <tr key={row.accountId} className="border-border/60 hover:bg-muted/30 border-b transition-colors last:border-0">
                                    <td className="px-3 py-2.5">
                                        <strong>{row.code}</strong> — {row.name}
                                    </td>
                                    <td className="px-3 py-2.5">{titleCase(row.accountType)}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{row.debit}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{row.credit}</td>
                                </tr>
                            ))}
                            {trialBalance.rows.length > 0 && (
                                <tr className="bg-muted/30 border-t font-semibold">
                                    <td className="px-3 py-3" colSpan={2}>
                                        Total
                                    </td>
                                    <td className="px-3 py-3 text-right tabular-nums">{trialBalance.totalDebit}</td>
                                    <td className="px-3 py-3 text-right tabular-nums">{trialBalance.totalCredit}</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                {trialBalance.rows.length === 0 && <Empty>No account balances on or before {trialBalance.asOf}.</Empty>}
                {trialBalance.totalDebit !== trialBalance.totalCredit && (
                    <ErrorText>The trial balance is out of balance. Review posted journal entries before proceeding.</ErrorText>
                )}
            </Panel>

            <Panel id="profit-loss" title="Profit & loss" icon={<ChartNoAxesCombined className="h-4 w-4" />}>
                <form
                    className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (profitTo < profitFrom) {
                            return;
                        }
                        router.get(
                            route('erp.accounting.index'),
                            {
                                as_of: asOf,
                                ledger_from: ledgerFrom,
                                ledger_to: ledgerTo,
                                ledger_account_id: ledgerAccountId || undefined,
                                profit_from: profitFrom,
                                profit_to: profitTo,
                            },
                            { preserveState: true, preserveScroll: true },
                        );
                    }}
                >
                    <TextField label="From" type="date" value={profitFrom} onChange={setProfitFrom} required />
                    <TextField
                        label="To"
                        type="date"
                        value={profitTo}
                        onChange={setProfitTo}
                        error={profitTo < profitFrom ? 'End date must be on or after the start date.' : undefined}
                        required
                    />
                    <SubmitButton processing={false}>Run report</SubmitButton>
                </form>
                <ReportExports report="profit-and-loss" params={{ from: profitFrom, to: profitTo }} />

                <div className="grid gap-3 sm:grid-cols-3">
                    <ReportTotal label="Income" currency={company.default_currency} value={profitAndLoss.incomeTotal} />
                    <ReportTotal label="Expenses" currency={company.default_currency} value={profitAndLoss.expenseTotal} />
                    <ReportTotal
                        label={profitAndLoss.netProfit.startsWith('-') ? 'Net loss' : 'Net profit'}
                        currency={company.default_currency}
                        value={profitAndLoss.netProfit}
                        emphasis
                    />
                </div>

                <ProfitLossSection title="Income" rows={profitAndLoss.income} total={profitAndLoss.incomeTotal} currency={company.default_currency} />
                <ProfitLossSection
                    title="Expenses"
                    rows={profitAndLoss.expenses}
                    total={profitAndLoss.expenseTotal}
                    currency={company.default_currency}
                />
                {profitAndLoss.income.length === 0 && profitAndLoss.expenses.length === 0 && (
                    <Empty>No posted income or expense activity in this date range.</Empty>
                )}
            </Panel>

            <Panel id="general-ledger" title="General ledger" icon={<BookOpenCheck className="h-4 w-4" />}>
                <form
                    className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (ledgerTo < ledgerFrom) {
                            return;
                        }
                        router.get(
                            route('erp.accounting.index'),
                            {
                                as_of: asOf,
                                ledger_from: ledgerFrom,
                                ledger_to: ledgerTo,
                                ledger_account_id: ledgerAccountId || undefined,
                                profit_from: profitFrom,
                                profit_to: profitTo,
                            },
                            { preserveState: true, preserveScroll: true },
                        );
                    }}
                >
                    <TextField label="From" type="date" value={ledgerFrom} onChange={setLedgerFrom} required />
                    <TextField
                        label="To"
                        type="date"
                        value={ledgerTo}
                        onChange={setLedgerTo}
                        error={ledgerTo < ledgerFrom ? 'End date must be on or after the start date.' : undefined}
                        required
                    />
                    <SelectField
                        label="Account"
                        value={ledgerAccountId}
                        options={[
                            { value: '', label: 'All accounts' },
                            ...ledgerAccounts.map((account) => ({ value: account.id.toString(), label: `${account.code} — ${account.name}` })),
                        ]}
                        onChange={setLedgerAccountId}
                    />
                    <SubmitButton processing={false}>Run report</SubmitButton>
                </form>
                <ReportExports
                    report="general-ledger"
                    params={{
                        from: ledgerFrom,
                        to: ledgerTo,
                        account_id: ledgerAccountId || undefined,
                    }}
                />
                {generalLedger.accounts.map((account) => (
                    <section key={account.accountId} className="border-border/70 bg-background/25 space-y-3 rounded-xl border p-4">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 className="font-medium">
                                {account.code} — {account.name}
                            </h3>
                            <p className="text-muted-foreground text-xs">
                                Opening {company.default_currency} {account.openingBalance} · Debits {account.debitTotal} · Credits{' '}
                                {account.creditTotal} · Closing {company.default_currency} {account.closingBalance}
                            </p>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-left text-xs">
                                <thead>
                                    <tr className="text-muted-foreground bg-muted/40 border-b">
                                        <th className="px-3 py-2.5 font-medium">Date</th>
                                        <th className="px-3 py-2.5 font-medium">Entry</th>
                                        <th className="px-3 py-2.5 font-medium">Description</th>
                                        <th className="px-3 py-2.5 text-right font-medium">Debit</th>
                                        <th className="px-3 py-2.5 text-right font-medium">Credit</th>
                                        <th className="px-3 py-2.5 text-right font-medium">Balance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr className="border-border/60 bg-primary/5 border-b font-medium">
                                        <td className="px-3 py-2.5">{generalLedger.from}</td>
                                        <td className="px-3 py-2.5" colSpan={2}>
                                            Opening balance
                                        </td>
                                        <td className="px-3 py-2.5 text-right">—</td>
                                        <td className="px-3 py-2.5 text-right">—</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{account.openingBalance}</td>
                                    </tr>
                                    {account.lines.map((line, index) => (
                                        <tr
                                            key={`${line.documentNumber}-${index}`}
                                            className="border-border/60 hover:bg-muted/30 border-b transition-colors last:border-0"
                                        >
                                            <td className="px-3 py-2.5">{line.date}</td>
                                            <td className="px-3 py-2.5 font-medium">
                                                {line.documentNumber} · {line.journalCode}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                {line.description}
                                                {line.reference ? ` · Ref ${line.reference}` : ''}
                                            </td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">{line.debit}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">{line.credit}</td>
                                            <td className="px-3 py-2.5 text-right font-medium tabular-nums">{line.balance}</td>
                                        </tr>
                                    ))}
                                    <tr className="bg-muted/30 border-t font-semibold">
                                        <td className="px-3 py-2.5">{generalLedger.to}</td>
                                        <td className="px-3 py-2.5" colSpan={2}>
                                            Closing balance
                                        </td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{account.debitTotal}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{account.creditTotal}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{account.closingBalance}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                ))}
                {generalLedger.accounts.length === 0 && <Empty>No posted account activity in this date range.</Empty>}
            </Panel>

        </main>
    );
}

function titleCase(value: string) {
    return value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function Panel({ id, title, icon, children }: { id?: string; title: string; icon: ReactNode; children: ReactNode }) {
    return (
        <section
            id={id}
            className="bg-card/70 scroll-mt-20 space-y-4 rounded-2xl border border-white/60 p-5 shadow-[0_8px_32px_rgba(0,26,77,0.06)] backdrop-blur-xl transition-shadow hover:shadow-[0_12px_40px_rgba(0,26,77,0.09)] sm:p-6 dark:border-white/10"
        >
            <div className="flex items-center gap-3">
                <span className="bg-primary/15 text-primary flex h-9 w-9 shrink-0 items-center justify-center rounded-xl">{icon}</span>
                <h2 className="text-lg font-semibold tracking-tight">{title}</h2>
            </div>
            {children}
        </section>
    );
}

function QuickLink({ href, icon, title, text }: { href: string; icon: ReactNode; title: string; text: string }) {
    return (
        <Link
            href={href}
            className="bg-card/70 hover:border-primary/40 hover:bg-primary/5 group flex gap-3 rounded-2xl border p-4 shadow-[0_8px_32px_rgba(0,26,77,0.06)] transition"
        >
            <span className="bg-primary/15 text-primary flex h-10 w-10 shrink-0 items-center justify-center rounded-xl">{icon}</span>
            <span>
                <span className="block font-semibold group-hover:underline">{title}</span>
                <span className="text-muted-foreground block text-sm">{text}</span>
            </span>
        </Link>
    );
}

function OverviewStat({ icon, label, value }: { icon: ReactNode; label: string; value: number }) {
    return (
        <div className="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[0.08] px-4 py-3 backdrop-blur-xl">
            <span className="text-primary flex h-9 w-9 items-center justify-center rounded-xl bg-white/10">{icon}</span>
            <div>
                <p className="text-xs text-white/60">{label}</p>
                <p className="mt-0.5 text-xl font-semibold tabular-nums">{value.toLocaleString()}</p>
            </div>
        </div>
    );
}

function ReportTotal({ label, currency, value, emphasis = false }: { label: string; currency: string; value: string; emphasis?: boolean }) {
    return (
        <div className={`rounded-2xl border p-4 ${emphasis ? 'border-primary/25 bg-primary/10' : 'border-border/70 bg-background/35'}`}>
            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
            <p className="mt-1 text-xl font-semibold tabular-nums sm:text-2xl">
                <span className="text-muted-foreground mr-1 text-sm font-medium">{currency}</span>
                {value}
            </p>
        </div>
    );
}

function ReportExports({
    report,
    params,
}: {
    report: 'trial-balance' | 'profit-and-loss' | 'general-ledger';
    params: Record<string, string | undefined>;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className="text-muted-foreground mr-1 inline-flex items-center gap-1.5 text-xs font-medium">
                <Download className="h-3.5 w-3.5" />
                Export
            </span>
            {(['pdf', 'csv'] as const).map((format) => (
                <a
                    key={format}
                    href={route('erp.accounting.reports.export', { report, format, ...params })}
                    className="border-border/70 bg-background/40 hover:bg-primary/10 hover:border-primary/30 inline-flex min-h-9 items-center gap-2 rounded-xl border px-3 text-xs font-medium transition-colors"
                >
                    {format === 'pdf' ? <FileText className="text-primary h-4 w-4" /> : <FileSpreadsheet className="text-primary h-4 w-4" />}
                    {format.toUpperCase()}
                </a>
            ))}
        </div>
    );
}

function ProfitLossSection({ title, rows, total, currency }: { title: string; rows: ProfitAndLoss['income']; total: string; currency: string }) {
    return (
        <section className="space-y-2">
            <h3 className="text-sm font-semibold tracking-tight">{title}</h3>
            {rows.length === 0 ? (
                <p className="text-muted-foreground border-border/70 rounded-xl border border-dashed px-4 py-3 text-sm">
                    No {title.toLowerCase()} activity.
                </p>
            ) : (
                <div className="border-border/70 bg-background/25 overflow-x-auto rounded-xl border">
                    <table className="w-full min-w-[560px] text-left text-sm">
                        <thead>
                            <tr className="border-b">
                                <th>Account</th>
                                <th className="text-right">Debit</th>
                                <th className="text-right">Credit</th>
                                <th className="text-right">Net {title.toLowerCase()}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.accountId} className="border-border/60 border-b last:border-0">
                                    <td>
                                        <span className="font-medium">{row.code}</span> — {row.name}
                                    </td>
                                    <td className="text-right tabular-nums">{row.debit}</td>
                                    <td className="text-right tabular-nums">{row.credit}</td>
                                    <td className="text-right font-medium tabular-nums">{row.amount}</td>
                                </tr>
                            ))}
                            <tr className="bg-muted/30 font-semibold">
                                <td>{title} total</td>
                                <td colSpan={2} className="text-muted-foreground text-right text-xs font-normal">
                                    {currency}
                                </td>
                                <td className="text-right tabular-nums">{total}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

function TextField({
    label,
    value,
    onChange,
    error,
    type = 'text',
    required = false,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    required?: boolean;
}) {
    return (
        <label className="grid gap-1.5 text-sm">
            <span className="text-foreground/85 font-medium">{label}</span>
            <input
                required={required}
                min={type === 'number' ? '0' : undefined}
                step={type === 'number' ? '0.0001' : undefined}
                type={type}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
            />
            {error && <ErrorText>{error}</ErrorText>}
        </label>
    );
}

function SelectField({
    label,
    value,
    options,
    onChange,
    error,
}: {
    label: string;
    value: string;
    options: Array<{ value: string; label: string }>;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <label className="grid gap-1.5 text-sm">
            <span className="text-foreground/85 font-medium">{label}</span>
            <select
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            {error && <ErrorText>{error}</ErrorText>}
        </label>
    );
}

function SubmitButton({ processing, children }: { processing: boolean; children: ReactNode }) {
    return (
        <button
            type="submit"
            disabled={processing}
            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center justify-center rounded-xl px-4 py-2 text-sm font-semibold shadow-sm transition hover:-translate-y-0.5 hover:shadow-md active:translate-y-0 disabled:pointer-events-none disabled:opacity-50"
        >
            {children}
        </button>
    );
}

function ErrorText({ children }: { children: ReactNode }) {
    return <span className="text-destructive text-sm">{children}</span>;
}

function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="border-border/80 bg-muted/20 text-muted-foreground rounded-xl border border-dashed px-4 py-5 text-sm leading-6">{children}</p>
    );
}
