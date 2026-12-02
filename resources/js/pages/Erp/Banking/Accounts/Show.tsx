import { balanceClass, money, shortDate } from '@/components/banking/money';
import { TransferDialog, type TransferAccount } from '@/components/banking/transfer-dialog';
import {
    AmountInput,
    CancelButton,
    FancyField,
    FieldError,
    FormDialog,
    ReasonBox,
    SegmentedSwitch,
    SubmitButton,
    fancyInput,
    rise,
    tones,
} from '@/components/erp/form-dialog';
import { ActionButton } from '@/components/erp/record-actions';
import { Card, Field, Page, TextInput, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    CalendarDays,
    FileDown,
    FileSpreadsheet,
    FileText,
    Hash,
    History,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Line = {
    id: number;
    date: string;
    type: string | null;
    description: string | null;
    reference: string | null;
    debit: number;
    credit: number;
    balance: number;
    stated_balance: number | null;
    source: string | null;
    kind: 'imported' | 'manual' | 'transfer';
    transfer: { id: number; date: string; amount: number; description: string | null; reference: string | null } | null;
    edits: number;
    last_edit: { by: string; at: string } | null;
};

type HistoryEvent = {
    id: number;
    event: string;
    at: string;
    by: string;
    line_id: number | null;
    transfer_id: number | null;
    reason: string | null;
    summary: string | null;
    changes: { field: string; old: string | number | null; new: string | number | null }[];
};

const EVENT_LABELS: Record<string, { label: string; tone: string }> = {
    'banking.line.created': { label: 'Line added', tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' },
    'banking.line.updated': { label: 'Line edited', tone: 'bg-amber-500/10 text-amber-700 dark:text-amber-300' },
    'banking.line.deleted': { label: 'Line deleted', tone: 'bg-rose-500/10 text-rose-700 dark:text-rose-300' },
    'banking.transfer.created': { label: 'Transfer made', tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' },
    'banking.transfer.updated': { label: 'Transfer edited', tone: 'bg-amber-500/10 text-amber-700 dark:text-amber-300' },
    'banking.transfer.deleted': { label: 'Transfer deleted', tone: 'bg-rose-500/10 text-rose-700 dark:text-rose-300' },
    'banking.account.updated': { label: 'Account edited', tone: 'bg-amber-500/10 text-amber-700 dark:text-amber-300' },
    'banking.account.reset': { label: 'Account reset', tone: 'bg-rose-500/10 text-rose-700 dark:text-rose-300' },
    'banking.reconciliation.matched': { label: 'Reconciled', tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300' },
    'banking.reconciliation.explained': { label: 'Explained', tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300' },
    'banking.reconciliation.undone': { label: 'Reconciliation undone', tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300' },
};

const when = (iso: string) =>
    new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

const decimal = (cents: number) => (cents / 100).toFixed(2);

type Difference = { date: string; description: string | null; source: string; stated_balance: number; balance: number; difference: number };

type Props = {
    account: {
        id: number;
        account_number: string;
        source_account_number: string | null;
        account_name: string;
        currency: string;
        status: string;
        bank: string;
        company: { id: number; code: string; name: string };
        opening_balance: number;
        opening_date: string | null;
        balance: number;
    };
    statement: {
        from: string;
        to: string;
        opening: number;
        lines: Line[];
        debits: number;
        credits: number;
        closing: number;
        count: number;
        differences: Difference[];
    };
    filters: { from?: string; to?: string; full?: boolean };
    canManage: boolean;
    canCorrect: boolean;
    transferAccounts: TransferAccount[];
    savedSignatureUrl: string | null;
    history: HistoryEvent[];
};

export default function BankStatement({ account, statement, filters, canManage, canCorrect, transferAccounts, savedSignatureUrl, history }: Props) {
    const [lineOpen, setLineOpen] = useState(false);
    const [editing, setEditing] = useState<Line | null>(null);
    const [deleting, setDeleting] = useState<Line | null>(null);
    const [transferOpen, setTransferOpen] = useState(false);
    const [period, setPeriod] = useState({ from: filters.from ?? statement.from, to: filters.to ?? statement.to });
    const query = filters.full ? {} : { from: statement.from, to: statement.to };

    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(route('erp.banking.accounts.show', account.id), period, { preserveScroll: true });
    };

    return (
        <Page
            title={`${account.account_name} · ${account.account_number}`}
            subtitle={
                <>
                    {account.bank} · held by {account.company.name} · {account.currency}
                    {account.source_account_number && account.source_account_number !== account.account_number && (
                        <> · number on source statement {account.source_account_number}</>
                    )}
                    {account.status !== 'active' && <> · closed</>}
                </>
            }
            actions={
                <>
                    <a href={route('erp.banking.index')} className={secondaryButton}>
                        All accounts
                    </a>
                    <div className="inline-flex overflow-hidden rounded-xl border shadow-sm" role="group" aria-label="Download statement">
                        <a
                            href={route('erp.banking.accounts.statement', { account: account.id, format: 'pdf', ...query })}
                            className="bg-background hover:bg-muted inline-flex h-10 items-center gap-1.5 px-3 text-sm font-medium"
                            title="Branded statement to print or send"
                        >
                            <FileDown className="text-primary size-4" /> PDF
                        </a>
                        <a
                            href={route('erp.banking.accounts.statement', { account: account.id, format: 'xlsx', ...query })}
                            className="bg-background hover:bg-muted inline-flex h-10 items-center gap-1.5 border-l px-3 text-sm font-medium"
                            title="Statement with numbers you can add up"
                        >
                            <FileSpreadsheet className="text-primary size-4" /> Excel
                        </a>
                    </div>
                    {canManage && account.status === 'active' && (
                        <>
                            <button
                                type="button"
                                className={secondaryButton}
                                onClick={() => setTransferOpen(true)}
                                disabled={transferAccounts.length === 0}
                            >
                                <ArrowLeftRight className="mr-1.5 size-4" /> Move funds
                            </button>
                            <button type="button" className={primaryButton} onClick={() => setLineOpen(true)}>
                                <Plus className="mr-1.5 size-4" /> Record transaction
                            </button>
                        </>
                    )}
                </>
            }
        >
            <Card>
                <form onSubmit={apply} className="flex flex-wrap items-end gap-3">
                    <Field label="From">
                        <TextInput type="date" value={period.from} onChange={(v) => setPeriod({ ...period, from: v })} />
                    </Field>
                    <Field label="To">
                        <TextInput type="date" value={period.to} onChange={(v) => setPeriod({ ...period, to: v })} />
                    </Field>
                    <button type="submit" className={primaryButton}>
                        Show period
                    </button>
                    <a href={route('erp.banking.accounts.show', account.id)} className={secondaryButton}>
                        Today
                    </a>
                    <a href={route('erp.banking.accounts.show', { account: account.id, full: 1 })} className={secondaryButton}>
                        Full history
                    </a>
                </form>
            </Card>

            <div className="grid gap-3 sm:grid-cols-4">
                <Stat label={`Opening · ${shortDate(statement.from)}`} value={money(statement.opening)} negative={statement.opening < 0} />
                <Stat label="Total credits" value={money(statement.credits)} />
                <Stat label="Total debits" value={money(statement.debits)} />
                <Stat label={`Closing · ${shortDate(statement.to)}`} value={money(statement.closing)} negative={statement.closing < 0} />
            </div>

            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/40 text-left">
                        <tr>
                            <th className="px-3 py-2.5 font-medium">Date</th>
                            <th className="px-3 py-2.5 font-medium">Txn type</th>
                            <th className="px-3 py-2.5 font-medium">Description</th>
                            <th className="px-3 py-2.5 font-medium">Ref no.</th>
                            <th className="px-3 py-2.5 text-right font-medium">Debit</th>
                            <th className="px-3 py-2.5 text-right font-medium">Credit</th>
                            <th className="px-3 py-2.5 text-right font-medium">Balance</th>
                            {canCorrect && <th className="px-3 py-2.5" />}
                        </tr>
                    </thead>
                    <tbody>
                        <tr className="bg-muted/30 border-t font-medium">
                            <td className="px-3 py-2">{shortDate(statement.from)}</td>
                            <td className="px-3 py-2" />
                            <td className="px-3 py-2">Balance brought forward</td>
                            <td className="px-3 py-2" />
                            <td className="px-3 py-2" />
                            <td className="px-3 py-2" />
                            <td className={`px-3 py-2 text-right tabular-nums ${balanceClass(statement.opening)}`}>{money(statement.opening)}</td>
                            {canCorrect && <td />}
                        </tr>
                        {statement.lines.length === 0 && (
                            <tr className="border-t">
                                <td colSpan={canCorrect ? 8 : 7} className="text-muted-foreground px-3 py-8 text-center">
                                    No transactions in this period.
                                </td>
                            </tr>
                        )}
                        {statement.lines.map((line) => {
                            const differs = line.stated_balance !== null && line.stated_balance !== line.balance;
                            return (
                                <tr key={line.id} className="hover:bg-muted/20 border-t">
                                    <td className="px-3 py-2 whitespace-nowrap">{shortDate(line.date)}</td>
                                    <td className="px-3 py-2 whitespace-nowrap">{line.type}</td>
                                    <td className="px-3 py-2">
                                        {line.description}
                                        {line.kind === 'transfer' && (
                                            <span className="bg-primary/10 text-primary ml-2 rounded px-1.5 py-0.5 text-[11px] font-medium">
                                                Transfer
                                            </span>
                                        )}
                                        {line.kind === 'manual' && (
                                            <span className="bg-muted text-muted-foreground ml-2 rounded px-1.5 py-0.5 text-[11px] font-medium">
                                                Entered here
                                            </span>
                                        )}
                                        {line.edits > 0 && (
                                            <span
                                                className="ml-2 inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-[11px] font-medium text-amber-700 dark:text-amber-300"
                                                title={
                                                    line.last_edit ? `Last edited by ${line.last_edit.by} on ${when(line.last_edit.at)}` : undefined
                                                }
                                            >
                                                <History className="size-3" /> Edited{line.edits > 1 ? ` ×${line.edits}` : ''}
                                                {line.last_edit && <span className="font-normal">· {line.last_edit.by}</span>}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2">{line.reference}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{line.debit !== 0 ? money(line.debit) : ''}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{line.credit !== 0 ? money(line.credit) : ''}</td>
                                    <td className={`px-3 py-2 text-right whitespace-nowrap tabular-nums ${balanceClass(line.balance)}`}>
                                        {differs && (
                                            <span title={`The source statement shows ${money(line.stated_balance)} here (${line.source})`}>
                                                <TriangleAlert
                                                    className="mr-1 inline size-3.5 text-amber-500"
                                                    aria-label="Balance differs from the source"
                                                />
                                            </span>
                                        )}
                                        {money(line.balance)}
                                    </td>
                                    {canCorrect && (
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            <div className="inline-flex gap-1">
                                                <ActionButton
                                                    icon={Pencil}
                                                    label={line.kind === 'transfer' ? 'Edit transfer' : 'Edit'}
                                                    tone="edit"
                                                    onClick={() => setEditing(line)}
                                                />
                                                {line.kind !== 'transfer' && (
                                                    <ActionButton icon={Trash2} label="Delete" tone="delete" onClick={() => setDeleting(line)} />
                                                )}
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                        <tr className="bg-muted/30 border-t font-semibold">
                            <td className="px-3 py-2">{shortDate(statement.to)}</td>
                            <td className="px-3 py-2" />
                            <td className="px-3 py-2">Totals and closing balance · {statement.count.toLocaleString()} transaction(s)</td>
                            <td className="px-3 py-2" />
                            <td className="px-3 py-2 text-right tabular-nums">{money(statement.debits)}</td>
                            <td className="px-3 py-2 text-right tabular-nums">{money(statement.credits)}</td>
                            <td className={`px-3 py-2 text-right tabular-nums ${balanceClass(statement.closing)}`}>{money(statement.closing)}</td>
                            {canCorrect && <td />}
                        </tr>
                    </tbody>
                </table>
            </div>

            {statement.differences.length > 0 && (
                <Card
                    title={
                        <span className="flex items-center gap-2">
                            <TriangleAlert className="size-5 text-amber-500" /> Balance note
                        </span>
                    }
                >
                    <p className="text-muted-foreground text-sm">
                        On {statement.differences.length} line(s) the source statement printed a balance that does not follow from the amounts. The
                        statement above works each balance out from the opening balance, credits and debits; no amount was changed.
                    </p>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/40 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Date</th>
                                    <th className="px-3 py-2 font-medium">Description</th>
                                    <th className="px-3 py-2 font-medium">Source</th>
                                    <th className="px-3 py-2 text-right font-medium">Balance on source</th>
                                    <th className="px-3 py-2 text-right font-medium">Correct balance</th>
                                    <th className="px-3 py-2 text-right font-medium">Difference</th>
                                </tr>
                            </thead>
                            <tbody>
                                {statement.differences.map((d, i) => (
                                    <tr key={i} className="border-t">
                                        <td className="px-3 py-2">{shortDate(d.date)}</td>
                                        <td className="px-3 py-2">{d.description}</td>
                                        <td className="text-muted-foreground px-3 py-2">{d.source}</td>
                                        <td className="px-3 py-2 text-right tabular-nums">{money(d.stated_balance)}</td>
                                        <td className="px-3 py-2 text-right tabular-nums">{money(d.balance)}</td>
                                        <td className="px-3 py-2 text-right font-medium tabular-nums">{money(d.difference)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            <Card
                title={
                    <span className="flex items-center gap-2">
                        <History className="text-primary size-5" /> History
                    </span>
                }
            >
                <p className="text-muted-foreground text-sm">
                    Every line or transfer added, changed or deleted on this account, with who did it, when, what changed and why. Entries cannot be
                    edited or removed.
                </p>
                {history.length === 0 ? (
                    <p className="text-muted-foreground py-4 text-center text-sm">No changes recorded yet.</p>
                ) : (
                    <ol className="divide-y rounded-lg border">
                        {history.map((event) => {
                            const meta = EVENT_LABELS[event.event] ?? {
                                label: event.event.replace('banking.', ''),
                                tone: 'bg-muted text-muted-foreground',
                            };
                            return (
                                <li key={event.id} className="space-y-1.5 px-3 py-2.5 text-sm">
                                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span className={`rounded px-1.5 py-0.5 text-[11px] font-medium ${meta.tone}`}>{meta.label}</span>
                                        <span className="font-medium">{event.by}</span>
                                        <span className="text-muted-foreground text-xs">{when(event.at)}</span>
                                    </div>
                                    {event.summary && <div>{event.summary}</div>}
                                    {event.changes.length > 0 && (
                                        <ul className="text-muted-foreground space-y-0.5 text-xs">
                                            {event.changes.map((change, i) => (
                                                <li key={i}>
                                                    <span className="text-foreground font-medium">{change.field}:</span>{' '}
                                                    <span className="line-through decoration-rose-400/70">
                                                        {change.old === null || change.old === '' ? '—' : String(change.old)}
                                                    </span>
                                                    {' → '}
                                                    <span className="text-foreground">
                                                        {change.new === null || change.new === '' ? '—' : String(change.new)}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {event.reason && (
                                        <div className="text-muted-foreground text-xs">
                                            <span className="font-medium">Reason:</span> {event.reason}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                )}
            </Card>

            {lineOpen && <LineDialog account={account} onClose={() => setLineOpen(false)} />}
            {editing && editing.kind !== 'transfer' && <LineDialog account={account} line={editing} onClose={() => setEditing(null)} />}
            {editing && editing.kind === 'transfer' && editing.transfer && (
                <TransferEditDialog transfer={editing.transfer} onClose={() => setEditing(null)} />
            )}
            {deleting && <DeleteLineDialog line={deleting} onClose={() => setDeleting(null)} />}
            <TransferDialog
                open={transferOpen}
                onClose={() => setTransferOpen(false)}
                accounts={transferAccounts}
                fromAccount={{
                    id: account.id,
                    label: `${account.account_number} · ${account.account_name}`,
                    company: account.company.name,
                    company_id: account.company.id,
                    currency: account.currency,
                }}
                savedSignatureUrl={savedSignatureUrl}
            />
        </Page>
    );
}

function Stat({ label, value, negative = false }: { label: string; value: string; negative?: boolean }) {
    return (
        <div className="bg-card/70 rounded-xl border p-4">
            <div className="text-muted-foreground text-xs tracking-wide uppercase">{label}</div>
            <div className={`mt-1 text-xl font-semibold tabular-nums ${negative ? 'text-rose-600 dark:text-rose-400' : ''}`}>{value}</div>
        </div>
    );
}

function LineDialog({ account, line, onClose }: { account: Props['account']; line?: Line; onClose: () => void }) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        direction: line ? (line.credit > 0 ? 'credit' : 'debit') : 'credit',
        // A new line defaults to today, or the opening date for an account that has not opened yet.
        transaction_date: line?.date ?? [today, account.opening_date ?? ''].sort().at(-1)!,
        amount: line ? decimal(line.credit || line.debit) : '',
        description: line?.description ?? '',
        reference: line?.reference ?? '',
        reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const isCredit = form.data.direction === 'credit';
    const tone = isCredit ? 'emerald' : 'rose';
    const cents = Math.max(0, Math.round((Number.parseFloat(form.data.amount) || 0) * 100));
    // The balance without this line, then with it as entered.
    const before = account.balance - (line ? line.credit - line.debit : 0);
    const after = before + (isCredit ? cents : -cents);
    const short = !isCredit && after < 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (line) {
            form.put(route('erp.banking.transactions.update', line.id), { preserveScroll: true, onSuccess: onClose });
        } else {
            form.post(route('erp.banking.transactions.store', account.id), { preserveScroll: true, onSuccess: onClose });
        }
    };

    return (
        <FormDialog
            onClose={onClose}
            busy={form.processing}
            tone={tone}
            icon={isCredit ? ArrowDownLeft : ArrowUpRight}
            title={line ? 'Edit this line' : isCredit ? 'Money in' : 'Money out'}
            description={`${account.account_name} · ${account.account_number}`}
            header={
                <SegmentedSwitch
                    label="Kind"
                    value={form.data.direction}
                    onChange={(value) => form.setData('direction', value)}
                    options={[
                        { value: 'credit', label: 'Deposit', icon: ArrowDownLeft, tone: 'emerald' },
                        { value: 'debit', label: 'Withdrawal', icon: ArrowUpRight, tone: 'rose' },
                    ]}
                />
            }
            onSubmit={submit}
            footer={
                <>
                    <CancelButton onClick={onClose} disabled={form.processing} />
                    <SubmitButton tone={tone} busy={form.processing} disabled={cents <= 0 || short}>
                        {line ? 'Save changes' : `Record ${isCredit ? 'deposit' : 'withdrawal'}`}
                        {cents > 0 && <span className="tabular-nums opacity-90">· {money(cents)}</span>}
                    </SubmitButton>
                </>
            }
        >
            <div style={rise(0)}>
                <AmountInput
                    value={form.data.amount}
                    onChange={(v) => form.setData('amount', v)}
                    currency={account.currency}
                    tone={tone}
                    invalid={Boolean(errors.amount) || short}
                    autoFocus
                />
                <div className="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-1 text-xs">
                    <span className="text-muted-foreground">
                        Balance {money(before)} <span className="mx-1">→</span>
                        <span
                            className={`font-semibold tabular-nums transition-colors ${short ? 'text-rose-600 dark:text-rose-400' : tones[tone].text}`}
                        >
                            {money(after)}
                        </span>
                    </span>
                    {short && (
                        <span className="inline-flex items-center gap-1 font-medium text-rose-600 dark:text-rose-400">
                            <TriangleAlert className="size-3.5" /> Only {money(Math.max(0, before))} available
                        </span>
                    )}
                </div>
                <FieldError message={errors.amount} />
            </div>

            <div className="grid gap-4 sm:grid-cols-2" style={rise(1)}>
                <FancyField label="Date" icon={CalendarDays} error={errors.transaction_date}>
                    <input
                        type="date"
                        required
                        min={account.opening_date ?? undefined}
                        value={form.data.transaction_date}
                        onChange={(e) => form.setData('transaction_date', e.target.value)}
                        className={`${fancyInput} pl-10`}
                    />
                </FancyField>
                <FancyField label="Reference" icon={Hash} error={errors.reference}>
                    <input
                        value={form.data.reference}
                        onChange={(e) => form.setData('reference', e.target.value)}
                        placeholder="Receipt or slip no."
                        className={`${fancyInput} pl-10`}
                    />
                </FancyField>
            </div>

            <FancyField label="Description" icon={FileText} error={errors.description} style={rise(2)}>
                <input
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    placeholder={isCredit ? 'e.g. Gold sales' : 'e.g. ZESA payment'}
                    className={`${fancyInput} pl-10`}
                />
            </FancyField>

            {line && <ReasonBox value={form.data.reason} onChange={(v) => form.setData('reason', v)} error={errors.reason} style={rise(3)} />}
            {errors.transaction && <p className="text-sm font-medium text-rose-600 dark:text-rose-400">{errors.transaction}</p>}
        </FormDialog>
    );
}

function TransferEditDialog({ transfer, onClose }: { transfer: NonNullable<Line['transfer']>; onClose: () => void }) {
    const form = useForm({
        transfer_date: transfer.date,
        amount: decimal(transfer.amount),
        description: transfer.description ?? '',
        reference: transfer.reference ?? '',
        reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const cents = Math.max(0, Math.round((Number.parseFloat(form.data.amount) || 0) * 100));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.banking.transfers.update', transfer.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <FormDialog
            onClose={onClose}
            busy={form.processing}
            tone="sky"
            icon={ArrowLeftRight}
            title="Edit this transfer"
            description="The change shows on both accounts’ statements and histories."
            onSubmit={submit}
            footer={
                <>
                    <CancelButton onClick={onClose} disabled={form.processing} />
                    <SubmitButton tone="sky" busy={form.processing} disabled={cents <= 0}>
                        Save changes
                    </SubmitButton>
                </>
            }
        >
            <div style={rise(0)}>
                <AmountInput
                    value={form.data.amount}
                    onChange={(v) => form.setData('amount', v)}
                    tone="sky"
                    invalid={Boolean(errors.amount)}
                    autoFocus
                />
                <FieldError message={errors.amount} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2" style={rise(1)}>
                <FancyField label="Date" icon={CalendarDays} error={errors.transfer_date}>
                    <input
                        type="date"
                        required
                        value={form.data.transfer_date}
                        onChange={(e) => form.setData('transfer_date', e.target.value)}
                        className={`${fancyInput} pl-10`}
                    />
                </FancyField>
                <FancyField label="Reference" icon={Hash} error={errors.reference}>
                    <input
                        value={form.data.reference}
                        onChange={(e) => form.setData('reference', e.target.value)}
                        className={`${fancyInput} pl-10`}
                    />
                </FancyField>
            </div>
            <FancyField label="Description" icon={FileText} error={errors.description} style={rise(2)}>
                <input
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    className={`${fancyInput} pl-10`}
                />
            </FancyField>
            <ReasonBox value={form.data.reason} onChange={(v) => form.setData('reason', v)} error={errors.reason} style={rise(3)} />
            {errors.transfer && <p className="text-sm font-medium text-rose-600 dark:text-rose-400">{errors.transfer}</p>}
        </FormDialog>
    );
}

function DeleteLineDialog({ line, onClose }: { line: Line; onClose: () => void }) {
    const form = useForm({ reason: '' });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.delete(route('erp.banking.transactions.destroy', line.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <FormDialog
            onClose={onClose}
            busy={form.processing}
            tone="rose"
            icon={Trash2}
            title="Delete this line?"
            description="The balances below it are worked out again."
            onSubmit={submit}
            footer={
                <>
                    <CancelButton onClick={onClose} disabled={form.processing} />
                    <SubmitButton tone="rose" busy={form.processing} icon={Trash2}>
                        Delete line
                    </SubmitButton>
                </>
            }
        >
            <div className="bg-muted/40 flex items-center justify-between gap-3 rounded-2xl border px-4 py-3" style={rise(0)}>
                <div className="min-w-0">
                    <div className="truncate font-semibold">{line.description ?? line.type ?? 'Line'}</div>
                    <div className="text-muted-foreground text-xs">
                        {shortDate(line.date)}
                        {line.reference ? ` · ${line.reference}` : ''}
                    </div>
                </div>
                <div
                    className={`shrink-0 text-lg font-bold tabular-nums ${line.credit > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}`}
                >
                    {line.credit > 0 ? '+' : '−'}
                    {money(line.credit || line.debit)}
                </div>
            </div>
            <ReasonBox
                value={form.data.reason}
                onChange={(v) => form.setData('reason', v)}
                error={errors.reason}
                label="Why is it being deleted? A record of the line stays on the history with your name."
                required={false}
                style={rise(1)}
            />
            {errors.transaction && <p className="text-sm font-medium text-rose-600 dark:text-rose-400">{errors.transaction}</p>}
        </FormDialog>
    );
}
