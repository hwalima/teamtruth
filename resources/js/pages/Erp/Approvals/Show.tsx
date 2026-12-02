import { PriorityPill, readableDate, RequisitionLines, type RequisitionLineView } from '@/components/erp/requisition-lines';
import { money } from '@/components/erp/sales';
import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type Member = { id: number; name: string; email: string };
type RequisitionDetails = {
    type_label: string;
    department: string | null;
    priority: string;
    required_by: string | null;
    justification: string;
    project: string | null;
    budget: string | null;
    currency_code: string;
    estimated_total: string;
    url: string;
    lines: RequisitionLineView[];
};

// Keys the workflow uses internally; the requester never typed them.
const HIDDEN_CONTEXT = ['document_type'];
const contextLabel = (key: string) => key.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
type Props = {
    approval: {
        id: number;
        status: string;
        current_step: number;
        amount: string;
        currency_code: string | null;
        context: Record<string, unknown>;
        submitted_at: string;
        completed_at: string | null;
        workflow: {
            name: string;
            is_map?: boolean;
            steps: Array<{
                step_order: number;
                name?: string | null;
                approver_type: string;
                approver_id: string;
                approvers?: string;
                min_amount: string | null;
                max_amount: string | null;
                condition_json: Record<string, string>;
                require_all: boolean;
                sla_hours: number | null;
            }>;
        };
        requester: Member;
        document: {
            type: string;
            id: number;
            reference: string | null;
            details?: RequisitionDetails | null;
        } | null;
        actions: Array<{
            id: number;
            action: string;
            comment: string | null;
            acted_at: string;
            actor: { id: number; name: string };
            step_order: number;
            step_name?: string | null;
            signature: { name?: string; title?: string | null } | null;
        }>;
    };
    canAct: boolean;
    routes?: Array<{ id: number; kind: 'send_back' | 'forward'; label: string }>;
    members: Member[];
};

export default function Show({ approval, canAct, routes = [], members }: Props) {
    const actionForm = useForm({ action: 'approve', comment: '' });
    const stepName = (order: number) => approval.workflow.steps.find((s) => s.step_order === order)?.name || `Step ${order}`;
    const sendAlong = (linkId: number) =>
        router.post(route('erp.approvals.route', approval.id), { link_id: linkId, comment: actionForm.data.comment }, { preserveScroll: true });
    const delegationForm = useForm({
        to_user_id: members[0]?.id.toString() ?? '',
        starts_at: localDateTimeValue(),
        ends_at: '',
    });
    const actionErrors = actionForm.errors as Record<string, string>;
    const details = approval.document?.details ?? null;
    const contextEntries = Object.entries(approval.context)
        .filter(([key]) => !HIDDEN_CONTEXT.includes(key))
        // The request type reads as its name, as on the requisition itself.
        .map(([key, value]): [string, unknown] => (key === 'requisition_type' && details ? [key, details.type_label] : [key, value]));
    const delegationErrors = delegationForm.errors as Record<string, string>;

    const act = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        actionForm.post(route('erp.approvals.act', approval.id));
    };
    const submitAction = (action: string) => {
        actionForm.transform((data) => ({ ...data, action }));
        actionForm.post(route('erp.approvals.act', approval.id), { preserveScroll: true });
    };
    const delegate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        delegationForm.post(route('erp.approvals.delegate', approval.id));
    };

    return (
        <main className="mx-auto max-w-5xl space-y-8 p-6">
            <section>
                <a href={route('erp.approvals.index')} className="text-primary text-sm underline">
                    Back to approvals
                </a>
                <div className="mt-3 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">Approval #{approval.id}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {approval.workflow.name} · {approval.status}
                        </p>
                    </div>
                    <p className="text-lg font-medium">{approval.currency_code ? money(approval.currency_code, approval.amount) : approval.amount}</p>
                </div>
            </section>

            <section className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
                <Detail label="Requester" value={`${approval.requester.name} (${approval.requester.email})`} />
                <Detail label="Submitted" value={new Date(approval.submitted_at).toLocaleString()} />
                <Detail
                    label="Document"
                    value={
                        approval.document
                            ? `${approval.document.reference ? `${approval.document.reference} · ` : ''}${approval.document.type} #${approval.document.id}`
                            : 'Document record unavailable'
                    }
                />
                <Detail
                    label="Current step"
                    value={
                        approval.workflow.is_map ? stepName(approval.current_step) : `${approval.current_step} of ${approval.workflow.steps.length}`
                    }
                />
                {approval.completed_at && <Detail label="Completed" value={new Date(approval.completed_at).toLocaleString()} />}
                {contextEntries.length > 0 && (
                    <div className="sm:col-span-2">
                        <h2 className="text-sm font-medium">Submitted context</h2>
                        <dl className="mt-2 grid gap-2 sm:grid-cols-2">
                            {contextEntries.map(([key, value]) => (
                                <Detail key={key} label={contextLabel(key)} value={String(value)} />
                            ))}
                        </dl>
                    </div>
                )}
            </section>

            {details && (
                <section className="space-y-4">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p className="text-muted-foreground text-xs tracking-wide uppercase">What is being requested</p>
                            <h2 className="mt-1 text-lg font-semibold">{details.type_label}</h2>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <PriorityPill priority={details.priority} />
                            <a href={details.url} className="text-primary text-sm underline">
                                Open requisition
                            </a>
                        </div>
                    </div>
                    <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <Detail label="Department" value={details.department || '—'} />
                        <Detail label="Required by" value={readableDate(details.required_by)} />
                        <Detail label="Project" value={details.project || '—'} />
                        <Detail label="Budget" value={details.budget || '—'} />
                    </dl>
                    <div className="border-primary/40 bg-muted/30 rounded-xl border-l-4 px-4 py-3">
                        <p className="text-muted-foreground text-xs tracking-wide uppercase">Justification</p>
                        <p className="mt-1 text-sm whitespace-pre-wrap">{details.justification}</p>
                    </div>
                    <RequisitionLines lines={details.lines} currency={details.currency_code} total={details.estimated_total} />
                </section>
            )}

            <section className="space-y-3">
                <h2 className="text-lg font-medium">Workflow progress</h2>
                <ol className="grid gap-3 sm:grid-cols-2">
                    {approval.workflow.steps.map((step) => (
                        <li
                            key={step.step_order}
                            className={`rounded-md border p-4 ${step.step_order === approval.current_step && approval.status === 'pending' ? 'border-primary' : ''}`}
                        >
                            <h3 className="font-medium">
                                {step.name || `Step ${step.step_order}`}
                                {step.step_order === approval.current_step && approval.status === 'pending' ? ' · Current' : ''}
                            </h3>
                            <p className="text-muted-foreground mt-1 text-sm">
                                {step.approvers || step.approver_id}
                                {step.require_all ? ' · All must approve' : ' · Any may approve'}
                            </p>
                            {(step.min_amount || step.max_amount) && (
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Amount range: {step.min_amount ?? '0'} to {step.max_amount ?? 'no maximum'}
                                </p>
                            )}
                            {Object.keys(step.condition_json).length > 0 && (
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Conditions:{' '}
                                    {Object.entries(step.condition_json)
                                        .map(([key, value]) => `${key} = ${value}`)
                                        .join(', ')}
                                </p>
                            )}
                            {step.sla_hours && <p className="text-muted-foreground mt-1 text-sm">SLA: {step.sla_hours} hours</p>}
                        </li>
                    ))}
                </ol>
            </section>

            <section className="space-y-3">
                <h2 className="text-lg font-medium">Activity</h2>
                {approval.actions.length === 0 ? (
                    <p className="text-muted-foreground rounded-md border p-4 text-sm">No actions have been recorded.</p>
                ) : (
                    <ol className="space-y-3">
                        {approval.actions.map((action) => (
                            <li key={action.id} className="rounded-md border p-4">
                                <div className="flex flex-wrap justify-between gap-2">
                                    <strong>
                                        {action.actor.name} · {action.action} · {action.step_name || `Step ${action.step_order}`}
                                    </strong>
                                    <time className="text-muted-foreground text-sm">{new Date(action.acted_at).toLocaleString()}</time>
                                </div>
                                {action.signature?.name && (
                                    <p className="text-muted-foreground mt-1 text-sm">
                                        Signed as {action.signature.name}
                                        {action.signature.title ? `, ${action.signature.title}` : ''}
                                    </p>
                                )}
                                {action.comment && <p className="mt-2 text-sm whitespace-pre-wrap">{action.comment}</p>}
                            </li>
                        ))}
                    </ol>
                )}
            </section>

            {canAct && (
                <section className="grid gap-6 rounded-md border p-4 lg:grid-cols-2">
                    <form onSubmit={act} className="space-y-3">
                        <h2 className="text-lg font-medium">Record a decision</h2>
                        <label className="grid gap-1 text-sm">
                            Comment
                            <textarea
                                value={actionForm.data.comment}
                                onChange={(event) => actionForm.setData('comment', event.target.value)}
                                className="bg-background min-h-24 rounded-md border px-3 py-2"
                            />
                            {actionErrors.comment && <span className="text-destructive">{actionErrors.comment}</span>}
                        </label>
                        <div className="flex flex-wrap gap-2">
                            <ActionButton form={actionForm} action="approve" onClick={submitAction} />
                            <ActionButton form={actionForm} action="return" onClick={submitAction} secondary />
                            <ActionButton form={actionForm} action="reject" onClick={submitAction} destructive />
                            <ActionButton form={actionForm} action="comment" onClick={submitAction} secondary />
                        </div>
                        {routes.length > 0 && (
                            <div className="space-y-2 border-t pt-3">
                                <p className="text-muted-foreground text-sm">Or send it along another line (the comment above goes with it):</p>
                                <div className="flex flex-wrap gap-2">
                                    {routes.map((line) => (
                                        <button
                                            key={line.id}
                                            type="button"
                                            onClick={() => sendAlong(line.id)}
                                            className={`rounded-md border px-4 py-2 text-sm font-medium ${line.kind === 'forward' ? 'border-blue-400 text-blue-700 dark:text-blue-300' : 'border-amber-400 text-amber-800 dark:text-amber-300'}`}
                                        >
                                            {line.label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}
                    </form>

                    {members.length > 0 && (
                        <form onSubmit={delegate} className="space-y-3">
                            <h2 className="text-lg font-medium">Delegate this approval</h2>
                            <label className="grid gap-1 text-sm">
                                Company member
                                <select
                                    value={delegationForm.data.to_user_id}
                                    onChange={(event) => delegationForm.setData('to_user_id', event.target.value)}
                                    className="bg-background rounded-md border px-3 py-2"
                                >
                                    {members.map((member) => (
                                        <option key={member.id} value={member.id}>
                                            {member.name} — {member.email}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <DateField
                                label="Starts at"
                                value={delegationForm.data.starts_at}
                                onChange={(value) => delegationForm.setData('starts_at', value)}
                                error={delegationErrors.starts_at}
                            />
                            <DateField
                                label="Ends at"
                                value={delegationForm.data.ends_at}
                                onChange={(value) => delegationForm.setData('ends_at', value)}
                                error={delegationErrors.ends_at}
                            />
                            <button
                                type="submit"
                                disabled={delegationForm.processing}
                                className="rounded-md border px-4 py-2 text-sm font-medium disabled:opacity-60"
                            >
                                {delegationForm.processing ? 'Delegating…' : 'Delegate'}
                            </button>
                        </form>
                    )}
                </section>
            )}
        </main>
    );
}

function ActionButton({
    form,
    action,
    onClick,
    secondary = false,
    destructive = false,
}: {
    form: ReturnType<typeof useForm<{ action: string; comment: string }>>;
    action: string;
    onClick: (action: string) => void;
    secondary?: boolean;
    destructive?: boolean;
}) {
    return (
        <button
            type="button"
            disabled={form.processing}
            onClick={() => onClick(action)}
            className={`rounded-md px-4 py-2 text-sm font-medium disabled:opacity-60 ${destructive ? 'bg-destructive text-destructive-foreground' : secondary ? 'border' : 'bg-primary text-primary-foreground'}`}
        >
            {action[0].toUpperCase() + action.slice(1)}
        </button>
    );
}

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-muted-foreground text-sm">{label}</dt>
            <dd className="font-medium">{value}</dd>
        </div>
    );
}

function DateField({ label, value, onChange, error }: { label: string; value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <label className="grid gap-1 text-sm">
            {label}
            <input
                type="datetime-local"
                required
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="bg-background rounded-md border px-3 py-2"
            />
            {error && <span className="text-destructive">{error}</span>}
        </label>
    );
}

function localDateTimeValue(): string {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}
