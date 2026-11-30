import { balanceClass, money, shortDate } from '@/components/banking/money';
import { TransferDialog, type TransferAccount } from '@/components/banking/transfer-dialog';
import { ActionButton } from '@/components/erp/record-actions';
import { Card, Field, Page, TextArea, TextInput, dangerButton, inputClass, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    CalendarDays,
    Check,
    FileDown,
    FileSpreadsheet,
    FileText,
    Hash,
    History,
    LoaderCircle,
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
    filters: { from?: string; to?: string };
    canManage: boolean;
    transferAccounts: TransferAccount[];
    savedSignatureUrl: string | null;
    history: HistoryEvent[];
};

export default function BankStatement({ account, statement, filters, canManage, transferAccounts, savedSignatureUrl, history }: Props) {
    const [lineOpen, setLineOpen] = useState(false);
    const [editing, setEditing] = useState<Line | null>(null);
    const [deleting, setDeleting] = useState<Line | null>(null);
    const [transferOpen, setTransferOpen] = useState(false);
    const [period, setPeriod] = useState({ from: filters.from ?? statement.from, to: filters.to ?? statement.to });
    const query = filters.from || filters.to ? { from: statement.from, to: statement.to } : {};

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
                            {canManage && <th className="px-3 py-2.5" />}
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
                            {canManage && <td />}
                        </tr>
                        {statement.lines.length === 0 && (
                            <tr className="border-t">
                                <td colSpan={canManage ? 8 : 7} className="text-muted-foreground px-3 py-8 text-center">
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
                                    {canManage && (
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
                            {canManage && <td />}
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

function ReasonField({ value, onChange, error }: { value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <Field label="Reason for the change (kept on the history)" error={error}>
            <TextArea value={value} onChange={onChange} rows={2} />
        </Field>
    );
}

/** Fades and lifts each block in, one after another. */
const rise = (step: number) => ({ animation: 'fadeInUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) both', animationDelay: `${80 + step * 60}ms` });

function FieldError({ message }: { message?: string }) {
    return message ? <p className="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{message}</p> : null;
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
    const cents = Math.max(0, Math.round((Number.parseFloat(form.data.amount) || 0) * 100));
    // The balance without this line, then with it as entered.
    const before = account.balance - (line ? line.credit - line.debit : 0);
    const after = before + (isCredit ? cents : -cents);
    const short = !isCredit && after < 0;
    const tone = isCredit
        ? {
              band: 'from-emerald-500/20 via-emerald-500/5',
              icon: 'bg-emerald-500 shadow-emerald-500/40',
              ring: 'bg-emerald-400/40',
              text: 'text-emerald-700 dark:text-emerald-300',
              button: 'bg-emerald-600! hover:bg-emerald-500! shadow-emerald-600/30',
              focus: 'focus-within:border-emerald-500/60 focus-within:ring-emerald-500/15',
          }
        : {
              band: 'from-rose-500/20 via-rose-500/5',
              icon: 'bg-rose-500 shadow-rose-500/40',
              ring: 'bg-rose-400/40',
              text: 'text-rose-700 dark:text-rose-300',
              button: 'bg-rose-600! hover:bg-rose-500! shadow-rose-600/30',
              focus: 'focus-within:border-rose-500/60 focus-within:ring-rose-500/15',
          };
    const Icon = isCredit ? ArrowDownLeft : ArrowUpRight;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (line) {
            form.put(route('erp.banking.transactions.update', line.id), { preserveScroll: true, onSuccess: onClose });
        } else {
            form.post(route('erp.banking.transactions.store', account.id), { preserveScroll: true, onSuccess: onClose });
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-lg">
                <form onSubmit={submit}>
                    {/* Header: its colour and icon follow deposit or withdrawal. */}
                    <div className={`relative bg-gradient-to-br ${tone.band} to-transparent px-6 pt-6 pb-5 transition-colors duration-500`}>
                        <div className="flex items-center gap-4">
                            <div className="relative grid size-12 shrink-0 place-items-center">
                                <span className={`absolute inset-0 animate-ping rounded-2xl ${tone.ring} [animation-duration:2.4s]`} />
                                <span
                                    key={form.data.direction}
                                    className={`relative grid size-12 place-items-center rounded-2xl text-white shadow-lg transition-colors duration-500 ${tone.icon}`}
                                    style={{ animation: 'fadeInUp 0.35s ease both' }}
                                >
                                    <Icon className="size-6" strokeWidth={2.5} />
                                </span>
                            </div>
                            <DialogHeader className="space-y-0.5 text-left">
                                <DialogTitle className="text-xl">{line ? 'Edit this line' : isCredit ? 'Money in' : 'Money out'}</DialogTitle>
                                <DialogDescription>
                                    {account.account_name} · {account.account_number}
                                </DialogDescription>
                            </DialogHeader>
                        </div>

                        {/* Deposit / withdrawal switch with a sliding pill. */}
                        <div
                            className="bg-background/70 relative mt-5 grid grid-cols-2 rounded-2xl border p-1 shadow-inner backdrop-blur"
                            role="radiogroup"
                            aria-label="Kind"
                        >
                            <span
                                aria-hidden
                                className={`absolute inset-y-1 left-1 w-[calc(50%-0.25rem)] rounded-xl shadow-md transition-all duration-300 ease-out ${isCredit ? 'translate-x-0 bg-emerald-500' : 'translate-x-full bg-rose-500'}`}
                            />
                            {(
                                [
                                    ['credit', 'Deposit', ArrowDownLeft],
                                    ['debit', 'Withdrawal', ArrowUpRight],
                                ] as const
                            ).map(([value, label, ItemIcon]) => {
                                const active = form.data.direction === value;
                                return (
                                    <button
                                        key={value}
                                        type="button"
                                        role="radio"
                                        aria-checked={active}
                                        onClick={() => form.setData('direction', value)}
                                        className={`relative z-10 flex min-h-10 items-center justify-center gap-2 rounded-xl text-sm font-semibold transition-colors duration-300 ${active ? 'text-white' : 'text-muted-foreground hover:text-foreground'}`}
                                    >
                                        <ItemIcon className="size-4" /> {label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <div className="space-y-4 px-6 py-5">
                        {/* The amount, large, with the balance it leaves. */}
                        <div style={rise(0)}>
                            <label
                                className={`bg-background/70 flex items-baseline gap-3 rounded-2xl border px-4 py-3 shadow-sm transition focus-within:ring-4 ${tone.focus} ${errors.amount || short ? 'border-rose-400' : ''}`}
                            >
                                <span className="text-muted-foreground text-sm font-semibold tracking-wide">{account.currency}</span>
                                <input
                                    type="number"
                                    inputMode="decimal"
                                    step="0.01"
                                    min="0.01"
                                    required
                                    autoFocus
                                    placeholder="0.00"
                                    value={form.data.amount}
                                    onChange={(e) => form.setData('amount', e.target.value)}
                                    className="placeholder:text-muted-foreground/40 min-h-0 w-full [appearance:textfield] border-0 bg-transparent p-0 text-3xl font-bold tabular-nums shadow-none ring-0 outline-none outline-none! focus:ring-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                    aria-label="Amount"
                                />
                            </label>
                            <div className="mt-2 flex flex-wrap items-center justify-between gap-2 px-1 text-xs">
                                <span className="text-muted-foreground">
                                    Balance {money(before)} <span className="mx-1">→</span>
                                    <span
                                        className={`font-semibold tabular-nums transition-colors ${short ? 'text-rose-600 dark:text-rose-400' : tone.text}`}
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
                            <label className="block">
                                <span className="text-muted-foreground mb-1.5 block text-xs font-medium tracking-wide uppercase">Date</span>
                                <span className="relative block">
                                    <CalendarDays className="text-muted-foreground pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2" />
                                    <input
                                        type="date"
                                        required
                                        min={account.opening_date ?? undefined}
                                        value={form.data.transaction_date}
                                        onChange={(e) => form.setData('transaction_date', e.target.value)}
                                        className={`${inputClass} pl-10`}
                                    />
                                </span>
                                <FieldError message={errors.transaction_date} />
                            </label>
                            <label className="block">
                                <span className="text-muted-foreground mb-1.5 block text-xs font-medium tracking-wide uppercase">Reference</span>
                                <span className="relative block">
                                    <Hash className="text-muted-foreground pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2" />
                                    <input
                                        value={form.data.reference}
                                        onChange={(e) => form.setData('reference', e.target.value)}
                                        placeholder="Receipt or slip no."
                                        className={`${inputClass} pl-10`}
                                    />
                                </span>
                                <FieldError message={errors.reference} />
                            </label>
                        </div>

                        <label className="block" style={rise(2)}>
                            <span className="text-muted-foreground mb-1.5 block text-xs font-medium tracking-wide uppercase">Description</span>
                            <span className="relative block">
                                <FileText className="text-muted-foreground pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2" />
                                <input
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    placeholder={isCredit ? 'e.g. Gold sales' : 'e.g. ZESA payment'}
                                    className={`${inputClass} pl-10`}
                                />
                            </span>
                            <FieldError message={errors.description} />
                        </label>

                        {line && (
                            <div
                                className="rounded-2xl border border-amber-300/60 bg-amber-50/70 p-3 dark:border-amber-500/30 dark:bg-amber-500/5"
                                style={rise(3)}
                            >
                                <label className="block">
                                    <span className="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                        <History className="size-3.5" /> Reason for the change, kept on the history with your name
                                    </span>
                                    <textarea
                                        rows={2}
                                        required
                                        value={form.data.reason}
                                        onChange={(e) => form.setData('reason', e.target.value)}
                                        className={inputClass}
                                    />
                                </label>
                                <FieldError message={errors.reason} />
                            </div>
                        )}
                        {errors.transaction && <p className="text-sm font-medium text-rose-600 dark:text-rose-400">{errors.transaction}</p>}
                    </div>

                    <DialogFooter className="bg-muted/30 gap-2 border-t px-6 py-4">
                        <button type="button" className={secondaryButton} onClick={onClose} disabled={form.processing}>
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing || cents <= 0 || short}
                            className={`inline-flex min-h-10 items-center justify-center gap-2 rounded-xl px-5 py-2 text-sm font-semibold text-white shadow-lg transition-all duration-300 hover:-translate-y-0.5 disabled:translate-y-0 disabled:opacity-50 disabled:shadow-none ${tone.button}`}
                        >
                            {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Check className="size-4" />}
                            {line ? 'Save changes' : `Record ${isCredit ? 'deposit' : 'withdrawal'}`}
                            {cents > 0 && <span className="tabular-nums opacity-90">· {money(cents)}</span>}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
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

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.banking.transfers.update', transfer.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Edit this transfer</DialogTitle>
                        <DialogDescription>
                            The change applies to both accounts’ statements, and goes on both histories with your name and reason.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Date" error={form.errors.transfer_date}>
                            <TextInput type="date" value={form.data.transfer_date} onChange={(v) => form.setData('transfer_date', v)} required />
                        </Field>
                        <Field label="Amount" error={form.errors.amount}>
                            <TextInput
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={form.data.amount}
                                onChange={(v) => form.setData('amount', v)}
                                required
                            />
                        </Field>
                        <Field label="Description" error={form.errors.description}>
                            <TextInput value={form.data.description} onChange={(v) => form.setData('description', v)} />
                        </Field>
                        <Field label="Reference" error={form.errors.reference}>
                            <TextInput value={form.data.reference} onChange={(v) => form.setData('reference', v)} />
                        </Field>
                    </div>
                    <ReasonField value={form.data.reason} onChange={(v) => form.setData('reason', v)} error={form.errors.reason} />
                    {(form.errors as Record<string, string>).transfer && (
                        <p className="text-sm text-rose-600">{(form.errors as Record<string, string>).transfer}</p>
                    )}
                    <DialogFooter className="gap-2">
                        <button type="button" className={secondaryButton} onClick={onClose} disabled={form.processing}>
                            Cancel
                        </button>
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            Save changes
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteLineDialog({ line, onClose }: { line: Line; onClose: () => void }) {
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.delete(route('erp.banking.transactions.destroy', line.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Delete this line?</DialogTitle>
                        <DialogDescription>
                            {line.description ?? line.type ?? 'Line'} on {shortDate(line.date)} for {money(line.debit || line.credit)}. The balance
                            below it is worked out again. A record of the line, who deleted it and why stays on the history.
                        </DialogDescription>
                    </DialogHeader>
                    <ReasonField value={form.data.reason} onChange={(v) => form.setData('reason', v)} error={form.errors.reason} />
                    <DialogFooter className="gap-2">
                        <button type="button" className={secondaryButton} onClick={onClose} disabled={form.processing}>
                            Cancel
                        </button>
                        <button type="submit" className={dangerButton} disabled={form.processing}>
                            Delete line
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
