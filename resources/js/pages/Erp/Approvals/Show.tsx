import { PriorityPill, readableDate, RequisitionLines, type RequisitionLineView } from '@/components/erp/requisition-lines';
import { money } from '@/components/erp/sales';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    CheckCircle2,
    Clock3,
    CornerUpLeft,
    ExternalLink,
    Hourglass,
    Info,
    MessageSquare,
    PencilLine,
    Send,
    ShieldCheck,
    UserRoundCheck,
    Users,
    X,
    XCircle,
    type LucideIcon,
} from 'lucide-react';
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
    edit_url?: string | null;
    lines: RequisitionLineView[];
};
type Step = {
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
};
type Action = {
    id: number;
    action: string;
    comment: string | null;
    acted_at: string;
    actor: { id: number; name: string };
    step_order: number;
    step_name?: string | null;
    signature: { name?: string; title?: string | null } | null;
};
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
        workflow: { name: string; is_map?: boolean; steps: Step[] };
        requester: Member;
        document: { type: string; id: number; reference: string | null; details?: RequisitionDetails | null } | null;
        actions: Action[];
    };
    canAct: boolean;
    /** The viewer approves at this office but raised or prepared the document. */
    ownRequest?: boolean;
    routes?: Array<{ id: number; kind: 'send_back' | 'forward'; label: string }>;
    members: Member[];
};

type StepState = 'done' | 'current' | 'upcoming' | 'stopped';

// Keys the workflow uses internally; the requester never typed them.
const HIDDEN_CONTEXT = ['document_type', 'requisition_type'];
const contextLabel = (key: string) => key.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

const STATUS_TONES: Record<string, string> = {
    pending: 'bg-amber-400/15 text-amber-200 ring-amber-300/30',
    approved: 'bg-emerald-400/15 text-emerald-200 ring-emerald-300/30',
    rejected: 'bg-rose-400/15 text-rose-200 ring-rose-300/30',
    returned: 'bg-orange-400/15 text-orange-200 ring-orange-300/30',
    cancelled: 'bg-white/10 text-white/70 ring-white/20',
};

const ACTION_LOOK: Record<string, { icon: LucideIcon; tone: string; verb: string }> = {
    approve: { icon: CheckCircle2, tone: 'bg-emerald-500 text-white', verb: 'approved' },
    reject: { icon: XCircle, tone: 'bg-rose-500 text-white', verb: 'rejected' },
    return: { icon: CornerUpLeft, tone: 'bg-amber-500 text-white', verb: 'returned it' },
    comment: { icon: MessageSquare, tone: 'bg-sky-500 text-white', verb: 'commented' },
    delegate: { icon: Users, tone: 'bg-violet-500 text-white', verb: 'delegated' },
};

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');

const when = (value: string) =>
    new Date(value).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export default function Show({ approval, canAct, ownRequest = false, routes = [], members }: Props) {
    const actionForm = useForm({ action: 'approve', comment: '' });
    const delegationForm = useForm({ to_user_id: members[0]?.id.toString() ?? '', starts_at: localDateTimeValue(), ends_at: '' });
    const actionErrors = actionForm.errors as Record<string, string>;
    const delegationErrors = delegationForm.errors as Record<string, string>;
    const details = approval.document?.details ?? null;
    const currency = approval.currency_code ?? details?.currency_code ?? '';
    const contextEntries = Object.entries(approval.context).filter(([key]) => !HIDDEN_CONTEXT.includes(key) && !(details && key === 'department'));

    const decisions = approval.actions.filter((action) => ['approve', 'reject', 'return'].includes(action.action));
    const lastDecision = decisions[decisions.length - 1];
    const stateOf = (step: Step): StepState => {
        const stoppedHere =
            ['rejected', 'returned'].includes(approval.status) &&
            lastDecision &&
            lastDecision.step_order === step.step_order &&
            lastDecision.action !== 'approve';
        if (stoppedHere) return 'stopped';
        if (approval.status === 'approved' && !approval.workflow.is_map) return 'done';
        if (decisions.some((action) => action.step_order === step.step_order && action.action === 'approve')) return 'done';
        if (approval.status === 'pending' && step.step_order === approval.current_step) return 'current';
        return 'upcoming';
    };
    const steps = approval.workflow.steps.map((step) => ({ step, state: stateOf(step) }));
    const doneCount = steps.filter((item) => item.state === 'done').length;
    const progress = steps.length ? Math.round((doneCount / steps.length) * 100) : 0;
    const currentStep = steps.find((item) => item.state === 'current')?.step;

    const submitAction = (action: string) => {
        actionForm.transform((data) => ({ ...data, action }));
        actionForm.post(route('erp.approvals.act', approval.id), { preserveScroll: true });
    };
    const sendAlong = (linkId: number) =>
        router.post(route('erp.approvals.route', approval.id), { link_id: linkId, comment: actionForm.data.comment }, { preserveScroll: true });
    const delegate = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        delegationForm.post(route('erp.approvals.delegate', approval.id));
    };

    return (
        <main className="mx-auto max-w-6xl space-y-4 p-3 sm:space-y-6 sm:p-6">
            <section className="erp-hero p-6 sm:p-8">
                <a href={route('erp.approvals.index')} className="inline-flex items-center gap-1.5 text-sm text-white/70 transition hover:text-white">
                    <ArrowLeft className="h-4 w-4" /> Approvals
                </a>
                <div className="mt-4 flex flex-wrap items-start justify-between gap-6">
                    <div className="min-w-0">
                        <div className="erp-hero-chip mb-4 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs text-white/85">
                            <ShieldCheck className="h-3.5 w-3.5 text-[#E3B448]" />
                            Approval #{approval.id} · {approval.workflow.name}
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-white sm:text-4xl">
                            <span className="erp-hero-shimmer break-all">
                                {approval.document?.reference ?? `${approval.document?.type ?? 'Document'} #${approval.document?.id ?? ''}`}
                            </span>
                        </h1>
                        <div className="mt-3 flex flex-wrap items-center gap-2 text-sm text-white/75">
                            <span
                                className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ${STATUS_TONES[approval.status] ?? STATUS_TONES.cancelled}`}
                            >
                                {approval.status}
                            </span>
                            {details && <span>{details.type_label}</span>}
                        </div>
                        <div className="mt-5 flex items-center gap-3">
                            <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-[#f0c766] to-[#cf9c33] text-sm font-bold text-[#001a4d]">
                                {initials(approval.requester.name)}
                            </span>
                            <div className="text-sm">
                                <p className="font-semibold text-white">{approval.requester.name}</p>
                                <p className="text-white/60">Submitted {when(approval.submitted_at)}</p>
                            </div>
                        </div>
                    </div>
                    <div className="erp-hero-stat rounded-2xl px-5 py-4 text-right">
                        <p className="text-xs text-white/60">Amount</p>
                        <p className="text-3xl font-bold text-white tabular-nums">{currency ? money(currency, approval.amount) : approval.amount}</p>
                        <p className="mt-1 text-xs text-white/60">
                            {approval.status === 'pending' && currentStep
                                ? `Waiting on ${currentStep.name || `step ${currentStep.step_order}`}`
                                : approval.completed_at
                                  ? `Closed ${when(approval.completed_at)}`
                                  : ''}
                        </p>
                    </div>
                </div>
                <div className="mt-7 flex flex-wrap gap-2">
                    {details && (
                        <a
                            href={details.url}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-2 text-sm font-medium text-white backdrop-blur transition hover:-translate-y-0.5"
                        >
                            <ExternalLink className="h-4 w-4" /> Open requisition
                        </a>
                    )}
                    {details?.edit_url && (
                        <a
                            href={details.edit_url}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-2 text-sm font-medium text-white backdrop-blur transition hover:-translate-y-0.5"
                        >
                            <PencilLine className="h-4 w-4" /> Edit requisition
                        </a>
                    )}
                </div>
            </section>

            {/* The journey: every office the request passes through, and where it is now. */}
            <section aria-label="Workflow" className="apv-journey req-card p-5 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Approval journey</p>
                        <h2 className="mt-1 text-lg font-semibold">
                            {doneCount} of {steps.length} {steps.length === 1 ? 'office' : 'offices'} approved
                        </h2>
                    </div>
                    <span className="text-2xl font-bold tabular-nums">{progress}%</span>
                </div>
                <div className="bg-muted mt-3 h-2 overflow-hidden rounded-full">
                    <div className="apv-progress h-full rounded-full" style={{ width: `${progress}%` }} />
                </div>

                <ol
                    className="apv-steps mt-6 grid gap-3"
                    style={{ ['--apv-cols' as string]: `repeat(${Math.min(Math.max(steps.length, 1), 5)}, minmax(0, 1fr))` }}
                >
                    {steps.map(({ step, state }, index) => {
                        const decided = approval.actions.filter(
                            (action) => action.step_order === step.step_order && ['approve', 'reject', 'return'].includes(action.action),
                        );
                        return (
                            <li key={step.step_order} className="apv-step relative" data-state={state} style={{ animationDelay: `${index * 80}ms` }}>
                                {index < steps.length - 1 && <span className="apv-connector" data-filled={state === 'done'} aria-hidden />}
                                <div className="apv-step-card h-full rounded-2xl border p-4">
                                    <div className="flex items-center gap-3">
                                        <span className="apv-orb flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-sm font-bold">
                                            {state === 'done' ? (
                                                <Check className="h-5 w-5" />
                                            ) : state === 'stopped' ? (
                                                <X className="h-5 w-5" />
                                            ) : state === 'current' ? (
                                                <Hourglass className="h-5 w-5" />
                                            ) : (
                                                index + 1
                                            )}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">{step.name || `Step ${step.step_order}`}</p>
                                            <p className="apv-state text-xs font-semibold tracking-wide uppercase">
                                                {state === 'done'
                                                    ? 'Approved'
                                                    : state === 'current'
                                                      ? 'Deciding now'
                                                      : state === 'stopped'
                                                        ? 'Stopped here'
                                                        : 'Up next'}
                                            </p>
                                        </div>
                                    </div>
                                    <p className="text-muted-foreground mt-3 flex items-start gap-1.5 text-xs leading-relaxed">
                                        <UserRoundCheck className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                        <span>
                                            {step.approvers || step.approver_id}
                                            <span className="opacity-70"> · {step.require_all ? 'all must approve' : 'any one may approve'}</span>
                                        </span>
                                    </p>
                                    {(step.min_amount || step.max_amount) && (
                                        <p className="text-muted-foreground mt-1 text-xs">
                                            For amounts {step.min_amount ? `from ${money(currency, step.min_amount)}` : ''}{' '}
                                            {step.max_amount ? `up to ${money(currency, step.max_amount)}` : 'and above'}
                                        </p>
                                    )}
                                    {step.sla_hours && (
                                        <p className="text-muted-foreground mt-1 flex items-center gap-1.5 text-xs">
                                            <Clock3 className="h-3.5 w-3.5" /> Within {step.sla_hours} hours
                                        </p>
                                    )}
                                    {decided.length > 0 && (
                                        <div className="mt-3 space-y-1 border-t pt-2">
                                            {decided.map((action) => (
                                                <p key={action.id} className="text-xs">
                                                    <span className="font-semibold">{action.actor.name}</span>{' '}
                                                    <span className="text-muted-foreground">
                                                        {ACTION_LOOK[action.action]?.verb ?? action.action} · {when(action.acted_at)}
                                                    </span>
                                                </p>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ol>
            </section>

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="min-w-0 space-y-6">
                    {details && (
                        <section aria-label="Request" className="req-card space-y-4 p-5 sm:p-6">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">What is being requested</p>
                                    <h2 className="mt-1 text-lg font-semibold">{details.type_label}</h2>
                                </div>
                                <PriorityPill priority={details.priority} />
                            </div>
                            {(details.department || details.required_by || details.project || details.budget) && (
                                <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                                    {details.department && <Fact label="Department" value={details.department} />}
                                    {details.required_by && <Fact label="Required by" value={readableDate(details.required_by)} />}
                                    {details.project && <Fact label="Project" value={details.project} />}
                                    {details.budget && <Fact label="Budget" value={details.budget} />}
                                </dl>
                            )}
                            {details.justification?.trim() && (
                                <div className="rounded-xl border-l-4 border-[#E3B448] bg-[#E3B448]/5 px-4 py-3">
                                    <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Note from the requester</p>
                                    <p className="mt-1 text-sm whitespace-pre-wrap">{details.justification}</p>
                                </div>
                            )}
                            <RequisitionLines lines={details.lines} currency={details.currency_code} total={details.estimated_total} />
                        </section>
                    )}

                    {(!details || contextEntries.length > 0) && (
                        <section aria-label="Submitted details" className="req-card p-5 sm:p-6">
                            <h2 className="text-lg font-semibold">Submitted details</h2>
                            <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                                {!details && (
                                    <Fact
                                        label="Document"
                                        value={
                                            approval.document
                                                ? `${approval.document.reference ?? ''} · ${approval.document.type} #${approval.document.id}`
                                                : 'Document record unavailable'
                                        }
                                    />
                                )}
                                {contextEntries.map(([key, value]) => (
                                    <Fact key={key} label={contextLabel(key)} value={String(value)} />
                                ))}
                            </dl>
                        </section>
                    )}

                    <section aria-label="Activity" className="req-card p-5 sm:p-6">
                        <h2 className="text-lg font-semibold">Activity</h2>
                        <ol className="apv-timeline mt-4 space-y-5">
                            <TimelineItem
                                icon={Send}
                                tone="bg-[#001a4d] text-[#f0c766]"
                                title={`${approval.requester.name} submitted the request`}
                                time={approval.submitted_at}
                            />
                            {approval.actions.map((action) => {
                                const look = ACTION_LOOK[action.action] ?? ACTION_LOOK.comment;
                                return (
                                    <TimelineItem
                                        key={action.id}
                                        icon={look.icon}
                                        tone={look.tone}
                                        title={`${action.actor.name} ${look.verb}`}
                                        subtitle={`${action.step_name || `Step ${action.step_order}`}${action.signature?.title ? ` · signed as ${action.signature.title}` : ''}`}
                                        time={action.acted_at}
                                        comment={action.comment}
                                    />
                                );
                            })}
                            {approval.status === 'pending' && currentStep && (
                                <li className="relative flex gap-3 pl-0">
                                    <span className="apv-wait flex h-9 w-9 shrink-0 items-center justify-center rounded-full border-2 border-dashed border-[#E3B448] text-[#cf9c33]">
                                        <Hourglass className="h-4 w-4" />
                                    </span>
                                    <p className="text-muted-foreground self-center text-sm">
                                        Waiting for{' '}
                                        <strong className="text-foreground">{currentStep.name || `step ${currentStep.step_order}`}</strong>
                                        {currentStep.approvers ? ` (${currentStep.approvers})` : ''}
                                    </p>
                                </li>
                            )}
                        </ol>
                    </section>
                </div>

                <aside className="space-y-6 lg:sticky lg:top-20 lg:self-start">
                    {canAct ? (
                        <section aria-label="Your decision" className="apv-decision req-card p-5">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Your decision</p>
                            <h2 className="mt-1 text-lg font-semibold">{currentStep?.name || 'This step'}</h2>
                            <label className="mt-4 grid gap-1.5 text-sm">
                                <span className="text-muted-foreground font-medium">Comment (required to reject or return)</span>
                                <textarea
                                    value={actionForm.data.comment}
                                    onChange={(event) => actionForm.setData('comment', event.target.value)}
                                    rows={4}
                                    placeholder="Add a note for the requester and the next office…"
                                    className="border-input bg-background/70 focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3.5 py-2.5 text-sm shadow-sm transition outline-none focus:ring-4"
                                />
                                {actionErrors.comment && <span className="text-destructive text-xs">{actionErrors.comment}</span>}
                            </label>
                            <div className="mt-4 grid gap-2">
                                <DecisionButton
                                    label="Approve"
                                    icon={CheckCircle2}
                                    className="apv-approve bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-lg shadow-emerald-500/25"
                                    disabled={actionForm.processing}
                                    onClick={() => submitAction('approve')}
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <DecisionButton
                                        label="Return"
                                        icon={CornerUpLeft}
                                        className="border border-amber-400/60 text-amber-700 hover:bg-amber-500/10 dark:text-amber-300"
                                        disabled={actionForm.processing}
                                        onClick={() => submitAction('return')}
                                    />
                                    <DecisionButton
                                        label="Reject"
                                        icon={XCircle}
                                        className="border border-rose-400/60 text-rose-700 hover:bg-rose-500/10 dark:text-rose-300"
                                        disabled={actionForm.processing}
                                        onClick={() => submitAction('reject')}
                                    />
                                </div>
                                <DecisionButton
                                    label="Comment only"
                                    icon={MessageSquare}
                                    className="text-muted-foreground hover:bg-muted border"
                                    disabled={actionForm.processing}
                                    onClick={() => submitAction('comment')}
                                />
                            </div>
                            {routes.length > 0 && (
                                <div className="mt-4 space-y-2 border-t pt-4">
                                    <p className="text-muted-foreground text-xs">Or send it along another line (the comment goes with it):</p>
                                    {routes.map((line) => (
                                        <button
                                            key={line.id}
                                            type="button"
                                            onClick={() => sendAlong(line.id)}
                                            className={`w-full rounded-xl border px-4 py-2 text-sm font-medium transition hover:-translate-y-0.5 ${line.kind === 'forward' ? 'border-blue-400 text-blue-700 dark:text-blue-300' : 'border-amber-400 text-amber-800 dark:text-amber-300'}`}
                                        >
                                            {line.label}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </section>
                    ) : (
                        <section aria-label="Status" className="req-card p-5">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Status</p>
                            <p className="mt-1 text-lg font-semibold capitalize">{approval.status}</p>
                            <p className="text-muted-foreground mt-2 text-sm">
                                {approval.status === 'pending'
                                    ? `It is with ${currentStep?.name || 'the next office'}. You will see each decision here as it happens.`
                                    : 'This approval is closed.'}
                            </p>
                            {ownRequest && (
                                <p
                                    role="note"
                                    className="mt-3 flex items-start gap-2 rounded-xl border border-amber-300/60 bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
                                >
                                    <Info className="mt-0.5 h-4 w-4 shrink-0" />
                                    <span>
                                        You raised this request, so another approver at {currentStep?.name || 'this office'} must approve it. Nobody can
                                        approve their own request.
                                    </span>
                                </p>
                            )}
                        </section>
                    )}

                    {canAct && members.length > 0 && (
                        <details className="req-card group p-5">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-2 font-semibold">
                                <span className="flex items-center gap-2">
                                    <Users className="text-primary h-4 w-4" /> Delegate this approval
                                </span>
                                <span className="text-muted-foreground text-xs transition group-open:rotate-180">▾</span>
                            </summary>
                            <form onSubmit={delegate} className="mt-4 space-y-3">
                                <label className="grid gap-1.5 text-sm">
                                    <span className="text-muted-foreground font-medium">Company member</span>
                                    <select
                                        value={delegationForm.data.to_user_id}
                                        onChange={(event) => delegationForm.setData('to_user_id', event.target.value)}
                                        className="border-input bg-background/70 w-full rounded-xl border px-3 py-2.5 text-sm"
                                    >
                                        {members.map((member) => (
                                            <option key={member.id} value={member.id}>
                                                {member.name}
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
                                    className="hover:bg-muted w-full rounded-xl border px-4 py-2 text-sm font-medium transition disabled:opacity-60"
                                >
                                    {delegationForm.processing ? 'Delegating…' : 'Delegate'}
                                </button>
                            </form>
                        </details>
                    )}
                </aside>
            </div>
        </main>
    );
}

function DecisionButton({
    label,
    icon: Icon,
    className,
    disabled,
    onClick,
}: {
    label: string;
    icon: LucideIcon;
    className: string;
    disabled: boolean;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onClick}
            className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition hover:-translate-y-0.5 disabled:opacity-60 ${className}`}
        >
            <Icon className="h-4 w-4" /> {label}
        </button>
    );
}

function TimelineItem({
    icon: Icon,
    tone,
    title,
    subtitle,
    time,
    comment,
}: {
    icon: LucideIcon;
    tone: string;
    title: string;
    subtitle?: string;
    time: string;
    comment?: string | null;
}) {
    return (
        <li className="apv-event relative flex gap-3">
            <span className={`relative z-10 flex h-9 w-9 shrink-0 items-center justify-center rounded-full shadow-md ${tone}`}>
                <Icon className="h-4 w-4" />
            </span>
            <div className="min-w-0 flex-1 pt-1">
                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                    <p className="text-sm font-semibold">{title}</p>
                    <time className="text-muted-foreground text-xs">{when(time)}</time>
                </div>
                {subtitle && <p className="text-muted-foreground text-xs">{subtitle}</p>}
                {comment && <p className="bg-muted/50 mt-2 rounded-xl rounded-tl-sm px-3 py-2 text-sm whitespace-pre-wrap">{comment}</p>}
            </div>
        </li>
    );
}

function Fact({ label, value }: { label: string; value: string }) {
    return (
        <div className="bg-muted/30 rounded-xl px-3 py-2.5">
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="mt-0.5 text-sm font-semibold">{value}</dd>
        </div>
    );
}

function DateField({ label, value, onChange, error }: { label: string; value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <label className="grid gap-1.5 text-sm">
            <span className="text-muted-foreground font-medium">{label}</span>
            <input
                type="datetime-local"
                required
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="border-input bg-background/70 w-full rounded-xl border px-3 py-2.5 text-sm"
            />
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}

function localDateTimeValue(): string {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}
