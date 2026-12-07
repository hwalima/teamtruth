import { SignaturePad } from '@/components/banking/signature-pad';
import { AmountInput, CancelButton, FancyField, FieldError, FormDialog, SubmitButton, fancyInput, rise } from '@/components/erp/form-dialog';
import { useForm } from '@inertiajs/react';
import { ArrowLeftRight, CalendarDays, FileText, Hash, Landmark, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

export type TransferAccount = {
    id: number;
    label: string;
    company: string;
    company_id: number;
    currency?: string;
    projects?: { id: number; title: string }[];
};

/**
 * Moves money between accounts. Within one company the transfer is made at
 * once. To another company it becomes a fund request that the paying
 * company's manager must approve and sign first.
 */
export function TransferDialog({
    open,
    onClose,
    accounts,
    fromAccount,
    savedSignatureUrl,
}: {
    open: boolean;
    onClose: () => void;
    accounts: TransferAccount[];
    fromAccount?: TransferAccount;
    savedSignatureUrl?: string | null;
}) {
    const form = useForm({
        from_account_id: fromAccount ? String(fromAccount.id) : '',
        to_account_id: '',
        transfer_date: new Date().toISOString().slice(0, 10),
        amount: '',
        description: '',
        reference: '',
        purpose: '',
        project_id: '',
        signature: null as string | null,
    });
    const all = fromAccount ? [fromAccount, ...accounts.filter((a) => a.id !== fromAccount.id)] : accounts;
    const from = all.find((a) => String(a.id) === form.data.from_account_id);
    const to = all.find((a) => String(a.id) === form.data.to_account_id);
    const needsApproval = Boolean(from && to && from.company_id !== to.company_id);
    const options = all.map((a) => ({ value: String(a.id), label: `${a.label} (${a.company})` }));

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (needsApproval) {
            form.transform((data) => ({
                from_account_id: data.from_account_id,
                to_account_id: data.to_account_id,
                amount: data.amount,
                purpose: data.purpose,
                project_id: data.project_id || null,
                signature: data.signature,
            }));
            form.post(route('erp.banking.fund-requests.store'), { onSuccess: close });
            return;
        }
        form.transform((data) => data);
        form.post(route('erp.banking.transfers.store'), { preserveScroll: true, onSuccess: close });
    };

    const tone = needsApproval ? 'amber' : 'sky';
    const errors = form.errors as Record<string, string | undefined>;
    const select = (value: string, onChange: (value: string) => void, list: typeof options) => (
        <select value={value} onChange={(e) => onChange(e.target.value)} className={`${fancyInput} pl-10`}>
            <option value="">Choose…</option>
            {list.map((o) => (
                <option key={o.value} value={o.value}>
                    {o.label}
                </option>
            ))}
        </select>
    );

    return (
        <FormDialog
            open={open}
            onClose={close}
            busy={form.processing}
            tone={tone}
            icon={needsApproval ? ShieldCheck : ArrowLeftRight}
            title={needsApproval ? 'Request funds' : 'Move funds'}
            description={
                needsApproval
                    ? `${from?.company} must approve and sign before the money can move.`
                    : fromAccount
                      ? `From ${fromAccount.label}`
                      : 'Within one company the transfer is made at once.'
            }
            size="lg"
            onSubmit={submit}
            footer={
                <>
                    <CancelButton onClick={close} disabled={form.processing} />
                    <SubmitButton
                        tone={tone}
                        busy={form.processing}
                        icon={needsApproval ? ShieldCheck : ArrowLeftRight}
                        disabled={(needsApproval && !form.data.purpose.trim()) || (needsApproval && !form.data.signature && !savedSignatureUrl)}
                    >
                        {needsApproval ? 'Sign and send for approval' : 'Transfer'}
                    </SubmitButton>
                </>
            }
        >
            <div className="grid gap-4 sm:grid-cols-2" style={rise(0)}>
                {!fromAccount && (
                    <FancyField label="From account" icon={Landmark} error={errors.from_account_id} className="sm:col-span-2">
                        {select(form.data.from_account_id, (v) => form.setData('from_account_id', v), options)}
                    </FancyField>
                )}
                <FancyField label="To account" icon={Landmark} error={errors.to_account_id} className="sm:col-span-2">
                    {select(
                        form.data.to_account_id,
                        (v) => form.setData('to_account_id', v),
                        options.filter((o) => o.value !== form.data.from_account_id),
                    )}
                </FancyField>
                {fromAccount && <FieldError message={errors.from_account_id} />}
            </div>

            {needsApproval && (
                <div
                    className="flex gap-3 rounded-2xl border border-amber-300/70 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
                    style={rise(1)}
                >
                    <ShieldCheck className="mt-0.5 size-4 shrink-0" />
                    <span>
                        {from?.company}'s manager gets an email and approves it under <strong>Fund requests</strong>. You are told when it is
                        approved, and then you make the transfer to {to?.company}.
                    </span>
                </div>
            )}

            <div style={rise(2)}>
                <AmountInput
                    value={form.data.amount}
                    onChange={(v) => form.setData('amount', v)}
                    currency={from?.currency}
                    tone={tone}
                    invalid={Boolean(errors.amount)}
                />
                <FieldError message={errors.amount} />
            </div>

            {needsApproval ? (
                <>
                    <FancyField label="What is it for?" error={errors.purpose} style={rise(3)}>
                        <textarea
                            value={form.data.purpose}
                            onChange={(e) => form.setData('purpose', e.target.value)}
                            rows={3}
                            className={fancyInput}
                        />
                    </FancyField>
                    {(to?.projects?.length ?? 0) > 0 && (
                        <FancyField label={`Project at ${to?.company} (optional)`} error={errors.project_id} style={rise(3)}>
                            <select value={form.data.project_id} onChange={(e) => form.setData('project_id', e.target.value)} className={fancyInput}>
                                <option value="">No project</option>
                                {to?.projects?.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.title}
                                    </option>
                                ))}
                            </select>
                        </FancyField>
                    )}
                    <div className="grid gap-1.5" style={rise(4)}>
                        <span className="text-muted-foreground text-xs font-medium tracking-wide uppercase">Your signature</span>
                        <SignaturePad
                            savedSignatureUrl={savedSignatureUrl}
                            onChange={(value) => form.setData('signature', value)}
                            error={errors.signature}
                        />
                    </div>
                </>
            ) : (
                <>
                    <div className="grid gap-4 sm:grid-cols-2" style={rise(3)}>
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
                    <FancyField label="Description" icon={FileText} error={errors.description} style={rise(4)}>
                        <input
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            className={`${fancyInput} pl-10`}
                        />
                    </FancyField>
                </>
            )}
        </FormDialog>
    );
}
