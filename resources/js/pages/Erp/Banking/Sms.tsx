import { CancelButton, FancyField, FormDialog, SubmitButton, fancyInput, rise } from '@/components/erp/form-dialog';
import { ActionButton, RecordActions, useConfirmDelete } from '@/components/erp/record-actions';
import { Card, Checkbox, Empty, Page, StatusBadge, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { router, useForm } from '@inertiajs/react';
import { Building2, MessageSquareText, Pencil, Phone, Plus, Send, UserRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Recipient = {
    id: number;
    company_id: number | null;
    company: string | null;
    name: string;
    title: string | null;
    phone: string;
    active: boolean;
    on_transactions: boolean;
    on_transfers: boolean;
    on_requests: boolean;
};

type Message = {
    id: number;
    event: string;
    phone: string;
    body: string;
    status: string;
    delivery_status: 'delivered' | 'failed' | null;
    delivery_at: string | null;
    wording: string;
    response: string | null;
    recipient: string | null;
    sent_at: string | null;
};

type Props = {
    recipients: Recipient[];
    messages: Message[];
    companies: { id: number; name: string }[];
    heading: string;
    gateway: { configured: boolean; balance: number | null; webhook: boolean; webhook_url: string };
};

const events: Record<string, string> = {
    'transaction.credit': 'Money in',
    'transaction.debit': 'Money out',
    transfer: 'Transfer',
    'request.submitted': 'Fund request asked',
    'request.approved': 'Fund request approved',
    'request.rejected': 'Fund request declined',
    'request.transferred': 'Fund request paid',
    test: 'Test',
};

const statusLabels: Record<string, string> = { sent: 'Sent', held: 'Held by Omniflex', failed: 'Failed', skipped: 'Not sent' };

/** What the network finally said once the webhook reports it; until then, what Omniflex said when the text was handed over. */
const statusBadge = (m: Message) => {
    if (m.delivery_status === 'delivered') return { value: 'approved', label: 'Delivered' };
    if (m.delivery_status === 'failed') return { value: 'rejected', label: 'Not delivered' };
    return { value: m.status === 'sent' ? 'open' : m.status === 'held' ? 'pending' : 'rejected', label: statusLabels[m.status] ?? m.status };
};

const LOW_CREDIT = 50;

/** 263771234567 → +263 77 123 4567 */
const prettyPhone = (phone: string) => (/^263\d{9}$/.test(phone) ? `+263 ${phone.slice(3, 5)} ${phone.slice(5, 8)} ${phone.slice(8)}` : phone);

const alertsFor = (r: Recipient) =>
    [r.on_transactions && 'statement lines', r.on_transfers && 'transfers', r.on_requests && 'fund requests'].filter(Boolean).join(', ') || 'nothing';

export default function BankingSms({ recipients, messages, companies, heading, gateway }: Props) {
    const [editing, setEditing] = useState<Recipient | 'new' | null>(null);
    const [testing, setTesting] = useState<number | null>(null);
    const { askDelete, deleteDialog } = useConfirmDelete();

    const sendTest = (recipient: Recipient) =>
        router.post(
            route('erp.banking.sms.test', recipient.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setTesting(recipient.id),
                onFinish: () => setTesting(null),
            },
        );

    return (
        <Page
            title="SMS alerts"
            subtitle="A text to the people below whenever money moves: statement lines, transfers and fund requests, with the new balance"
            actions={
                <>
                    <a href={route('erp.banking.index')} className={secondaryButton}>
                        Accounts
                    </a>
                    <button type="button" className={primaryButton} onClick={() => setEditing('new')}>
                        <Plus className="mr-1.5 size-4" /> Add person
                    </button>
                </>
            }
        >
            {!gateway.configured && (
                <div className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                    Texts are not being sent yet: add <code className="font-mono">OMNIFLEX_API_KEY</code> to the server’s .env file. Until then each
                    alert is listed below as “Not sent”.
                </div>
            )}

            {gateway.configured && (
                <div className="grid gap-3 sm:grid-cols-2">
                    <div
                        className={`rounded-xl border p-4 ${gateway.balance !== null && gateway.balance < LOW_CREDIT ? 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200' : ''}`}
                    >
                        <div className="text-muted-foreground text-xs">Omniflex credit</div>
                        <div className="mt-1 text-2xl font-semibold tabular-nums">
                            {gateway.balance === null ? '—' : gateway.balance.toLocaleString()}
                        </div>
                        <div className="text-muted-foreground mt-1 text-xs">
                            {gateway.balance === null
                                ? 'Could not read the balance from Omniflex just now.'
                                : gateway.balance < LOW_CREDIT
                                  ? 'Running low: top up in Omniflex before alerts stop going out.'
                                  : 'One credit is one SMS part of 160 characters; most alerts use two.'}
                        </div>
                    </div>
                    <div className="rounded-xl border p-4">
                        <div className="text-muted-foreground text-xs">Delivery reports</div>
                        <div className="mt-1 font-semibold">{gateway.webhook ? 'On' : 'Not set up'}</div>
                        <div className="text-muted-foreground mt-1 text-xs break-all">
                            {gateway.webhook ? (
                                'Texts show Delivered or Not delivered once the network reports back.'
                            ) : (
                                <>
                                    In Omniflex, Settings → Webhooks, register <code className="font-mono">{gateway.webhook_url}</code> with both
                                    events, then put the secret it shows in the server .env as{' '}
                                    <code className="font-mono">OMNIFLEX_WEBHOOK_SECRET</code>.
                                </>
                            )}
                        </div>
                    </div>
                </div>
            )}

            <HeadingCard heading={heading} />

            <Card title="Who gets a text">
                {recipients.length === 0 ? (
                    <Empty>Nobody yet. Add the CEO and the finance manager.</Empty>
                ) : (
                    <div className="divide-y">
                        {recipients.map((r) => (
                            <div key={r.id} className="flex flex-wrap items-center gap-3 py-3">
                                <div className="bg-primary/10 text-primary grid size-10 shrink-0 place-items-center rounded-full">
                                    <UserRound className="size-5" />
                                </div>
                                <div className="min-w-0 flex-1">
                                    <div className="font-medium">
                                        {r.name}
                                        {r.title && <span className="text-muted-foreground font-normal"> · {r.title}</span>}
                                        {!r.active && (
                                            <span className="ml-2">
                                                <StatusBadge value="inactive" label="Paused" />
                                            </span>
                                        )}
                                    </div>
                                    <div className="text-muted-foreground text-xs">
                                        {prettyPhone(r.phone)} · {r.company ?? 'Every company'} · {alertsFor(r)}
                                    </div>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <ActionButton
                                        icon={Send}
                                        label={testing === r.id ? 'Sending…' : 'Send test'}
                                        showLabel
                                        disabled={testing !== null}
                                        onClick={() => sendTest(r)}
                                    />
                                    <ActionButton icon={Pencil} label="Edit" tone="edit" onClick={() => setEditing(r)} />
                                    <RecordActions
                                        onDelete={() => askDelete({ url: route('erp.banking.sms.destroy', r.id), title: `Stop texting ${r.name}?` })}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                )}
                <p className="text-muted-foreground mt-3 text-xs">
                    Every alert uses one fixed, formal format (CREDIT ALERT, DEBIT ALERT, TRANSFER, FUND REQUEST) with the account, amount, date and
                    time, purpose and balance always in the same order. Statement imports do not send texts.
                </p>
            </Card>

            <Card title="Texts sent">
                {messages.length === 0 ? (
                    <Empty>No texts yet.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="py-2 pr-4 font-medium">When</th>
                                    <th className="py-2 pr-4 font-medium">To</th>
                                    <th className="py-2 pr-4 font-medium">For</th>
                                    <th className="py-2 pr-4 font-medium">Message</th>
                                    <th className="py-2 font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {messages.map((m) => (
                                    <tr key={m.id} className="border-t align-top">
                                        <td className="py-2 pr-4 whitespace-nowrap">
                                            {m.sent_at
                                                ? new Date(m.sent_at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
                                                : '—'}
                                        </td>
                                        <td className="py-2 pr-4 whitespace-nowrap">{m.recipient ?? prettyPhone(m.phone)}</td>
                                        <td className="py-2 pr-4 whitespace-nowrap">{events[m.event] ?? m.event}</td>
                                        <td className="min-w-72 py-2 pr-4 whitespace-pre-line">
                                            {m.body}
                                            {m.wording === 'ai' && <span className="text-muted-foreground ml-1 text-xs">(AI wording)</span>}
                                        </td>
                                        <td className="py-2" title={m.response ?? undefined}>
                                            <span className="whitespace-nowrap">
                                                <StatusBadge {...statusBadge(m)} />
                                            </span>
                                            {m.status !== 'sent' && m.response && (
                                                <div className="text-muted-foreground mt-1 line-clamp-3 max-w-56 text-xs">
                                                    {m.response.split('\n')[0]}
                                                </div>
                                            )}
                                            {m.delivery_at && (
                                                <div className="text-muted-foreground mt-1 text-xs">
                                                    {new Date(m.delivery_at).toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' })}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>

            {editing && <RecipientDialog recipient={editing === 'new' ? null : editing} companies={companies} onClose={() => setEditing(null)} />}
            {deleteDialog}
        </Page>
    );
}

/** The line every text starts with, so nobody mistakes an alert for an unknown message. */
function HeadingCard({ heading }: { heading: string }) {
    const form = useForm({ heading });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('erp.banking.sms.settings'), { preserveScroll: true });
    };

    return (
        <Card title="Message heading">
            <form onSubmit={save} className="flex flex-wrap items-start gap-2">
                <div className="min-w-0 flex-1">
                    <input
                        className={fancyInput}
                        value={form.data.heading}
                        maxLength={60}
                        placeholder="e.g. From the Banking Agency"
                        aria-label="Message heading"
                        onChange={(e) => form.setData('heading', e.target.value)}
                    />
                    {form.errors.heading && <p className="mt-1 text-xs text-rose-600">{form.errors.heading}</p>}
                </div>
                <button type="submit" className={primaryButton} disabled={form.processing || !form.isDirty}>
                    {form.processing ? 'Saving…' : 'Save'}
                </button>
            </form>
            <p className="text-muted-foreground mt-2 text-xs">
                {form.data.heading.trim()
                    ? `Every text starts with “${form.data.heading.trim()}” on its own line, so people know who it is from.`
                    : 'Every text starts with this line, so people know who it is from. Leave it empty for no heading.'}{' '}
                Plain letters only; it adds to the length of each text.
            </p>
        </Card>
    );
}

function RecipientDialog({ recipient, companies, onClose }: { recipient: Recipient | null; companies: Props['companies']; onClose: () => void }) {
    const form = useForm({
        name: recipient?.name ?? '',
        title: recipient?.title ?? '',
        phone: recipient ? `0${recipient.phone.slice(3)}` : '',
        company_id: recipient?.company_id ? String(recipient.company_id) : '',
        active: recipient?.active ?? true,
        on_transactions: recipient?.on_transactions ?? true,
        on_transfers: recipient?.on_transfers ?? true,
        on_requests: recipient?.on_requests ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, company_id: data.company_id || null }));
        const options = { preserveScroll: true, onSuccess: onClose };
        if (recipient) form.put(route('erp.banking.sms.update', recipient.id), options);
        else form.post(route('erp.banking.sms.store'), options);
    };

    return (
        <FormDialog
            onClose={onClose}
            busy={form.processing}
            tone="sky"
            icon={MessageSquareText}
            title={recipient ? `Edit ${recipient.name}` : 'Add someone to text'}
            description="They get a text whenever money moves in the accounts below."
            onSubmit={submit}
            footer={
                <>
                    <CancelButton onClick={onClose} disabled={form.processing} />
                    <SubmitButton tone="sky" busy={form.processing}>
                        {recipient ? 'Save' : 'Add'}
                    </SubmitButton>
                </>
            }
        >
            <div className="grid gap-4 sm:grid-cols-2" style={rise(0)}>
                <FancyField label="Name" icon={UserRound} error={form.errors.name}>
                    <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={`${fancyInput} pl-10`} />
                </FancyField>
                <FancyField label="Title" error={form.errors.title}>
                    <input
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        placeholder="e.g. CEO"
                        className={fancyInput}
                    />
                </FancyField>
            </div>
            <div className="grid gap-4 sm:grid-cols-2" style={rise(1)}>
                <FancyField label="Mobile number" icon={Phone} error={form.errors.phone}>
                    <input
                        required
                        inputMode="tel"
                        value={form.data.phone}
                        onChange={(e) => form.setData('phone', e.target.value)}
                        placeholder="0771 234 567"
                        className={`${fancyInput} pl-10`}
                    />
                </FancyField>
                <FancyField label="Accounts of" icon={Building2} error={form.errors.company_id}>
                    <select
                        value={form.data.company_id}
                        onChange={(e) => form.setData('company_id', e.target.value)}
                        className={`${fancyInput} pl-10`}
                    >
                        <option value="">Every company</option>
                        {companies.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </select>
                </FancyField>
            </div>
            <div className="space-y-2 rounded-xl border p-3" style={rise(2)}>
                <div className="text-muted-foreground text-xs font-medium tracking-wide uppercase">Text them about</div>
                <Checkbox
                    label="Every statement line (money in and out)"
                    checked={form.data.on_transactions}
                    onChange={(v) => form.setData('on_transactions', v)}
                />
                <Checkbox label="Transfers between accounts" checked={form.data.on_transfers} onChange={(v) => form.setData('on_transfers', v)} />
                <Checkbox
                    label="Fund requests: asked, approved or declined, and paid"
                    checked={form.data.on_requests}
                    onChange={(v) => form.setData('on_requests', v)}
                />
                <div className="border-t pt-2">
                    <Checkbox label="Texts are on (untick to pause)" checked={form.data.active} onChange={(v) => form.setData('active', v)} />
                </div>
            </div>
        </FormDialog>
    );
}
