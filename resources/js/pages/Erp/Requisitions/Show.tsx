import { ConfirmDialog } from '@/components/erp/form-dialog';
import { PriorityPill, readableDate, RequisitionLines } from '@/components/erp/requisition-lines';
import { money } from '@/components/erp/sales';
import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Building2,
    CalendarDays,
    Check,
    Download,
    FileCheck2,
    FileText,
    FolderKanban,
    Paperclip,
    PencilLine,
    Printer,
    Send,
    Trash2,
    UploadCloud,
    UserRound,
    Wallet,
    X,
    type LucideIcon,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type Requisition = {
    id: number;
    document_number: string;
    requisition_type: string;
    type_label: string;
    status: string;
    department: string | null;
    required_by: string | null;
    priority: string;
    justification: string;
    currency_code: string;
    estimated_total: string;
    submitted_at: string | null;
    created_at?: string | null;
    requester: { id: number; name: string; email: string };
    project: { id: number; title: string } | null;
    budget: { id: number; name: string; code: string | null } | null;
    lines: Array<{
        id: number;
        item: string;
        description: string | null;
        quantity: string;
        unit: string;
        estimated_unit_price: string;
        estimated_total: string;
        gl_account: string | null;
        budget_line: string | null;
    }>;
    attachments: Array<{ id: number; original_name: string; size: number; uploader: string; download_url: string }>;
    approval: { status: string; url: string } | null;
};

type Props = {
    requisition: Requisition;
    canEdit: boolean;
    canSubmit: boolean;
    canCancel: boolean;
    canDelete?: boolean;
};

/** Where the request is on its way: drafted, in approval, decided, then acted on. */
function trackFor(status: string): Array<{ label: string; state: 'done' | 'current' | 'todo' | 'stopped' }> {
    const stopped = ['rejected', 'cancelled'].includes(status);
    const position: Record<string, number> = {
        draft: 0,
        returned: 0,
        in_approval: 1,
        approved: 2,
        rejected: 2,
        cancelled: 1,
        converted: 3,
        issued: 3,
        paid: 3,
        closed: 3,
    };
    const at = position[status] ?? 0;
    const finished = ['converted', 'issued', 'paid', 'closed'].includes(status);
    const labels = ['Drafted', status === 'cancelled' ? 'Cancelled' : 'In approval', status === 'rejected' ? 'Rejected' : 'Approved', 'Fulfilled'];

    return labels.map((label, index) => ({
        label,
        state:
            index < at || (finished && index === at)
                ? 'done'
                : index === at
                  ? stopped
                      ? 'stopped'
                      : status === 'approved'
                        ? 'done'
                        : 'current'
                  : 'todo',
    }));
}

export default function Show({ requisition, canEdit, canSubmit, canCancel, canDelete = false }: Props) {
    const [dialogAction, setDialogAction] = useState<'submit' | 'cancel' | 'delete' | null>(null);
    // Why the last submit, cancel or delete was refused; without it a refused submit looked like nothing happened.
    const [actionErrors, setActionErrors] = useState<string[]>([]);
    const actionOptions = {
        preserveScroll: true,
        onStart: () => setActionErrors([]),
        onError: (errs: Record<string, string>) => setActionErrors(Object.values(errs)),
    };
    const destructive = dialogAction === 'cancel' || dialogAction === 'delete';
    const upload = useForm<{ attachments: File[] }>({ attachments: [] });
    const errors = upload.errors as Record<string, string>;
    const submitFiles = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        upload.post(route('erp.requisitions.attachments.store', requisition.id), { forceFormData: true });
    };
    const track = trackFor(requisition.status);
    const statusLabel = requisition.status.replaceAll('_', ' ');

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-6">
            <section className="erp-hero p-6 sm:p-8">
                <a href={route('erp.requisitions.index')} className="text-sm text-white/70 transition hover:text-white">
                    ← Requisitions
                </a>
                <div className="mt-4 flex flex-wrap items-start justify-between gap-6">
                    <div className="min-w-0">
                        <div className="erp-hero-chip mb-4 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs text-white/85">
                            <FileText className="h-3.5 w-3.5 text-[#E3B448]" />
                            {requisition.type_label}
                        </div>
                        <h1 className="text-3xl font-bold tracking-tight text-white sm:text-4xl">
                            <span className="erp-hero-shimmer">{requisition.document_number}</span>
                        </h1>
                        <div className="mt-3 flex flex-wrap items-center gap-2 text-sm text-white/75">
                            <span className="rounded-full bg-white/10 px-2.5 py-0.5 text-xs font-semibold text-white capitalize">{statusLabel}</span>
                            <PriorityPill priority={requisition.priority} />
                            <span>by {requisition.requester.name}</span>
                        </div>
                    </div>
                    <div className="erp-hero-stat rounded-2xl px-5 py-4 text-right">
                        <p className="text-xs text-white/60">Estimated total</p>
                        <p className="text-3xl font-bold text-white tabular-nums">{money(requisition.currency_code, requisition.estimated_total)}</p>
                        <p className="mt-1 text-xs text-white/60">
                            {requisition.lines.length} {requisition.lines.length === 1 ? 'item' : 'items'}
                        </p>
                    </div>
                </div>

                <ol className="mt-8 flex items-center" aria-label="Progress">
                    {track.map((step, index) => (
                        <li key={step.label} className="req-track-step flex flex-1 items-center last:flex-none" data-state={step.state}>
                            <div className="flex flex-col items-center gap-1.5">
                                <span className="req-track-dot flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold">
                                    {step.state === 'done' ? (
                                        <Check className="h-4 w-4" />
                                    ) : step.state === 'stopped' ? (
                                        <X className="h-4 w-4" />
                                    ) : (
                                        index + 1
                                    )}
                                </span>
                                <span className="text-[11px] whitespace-nowrap text-white/75 sm:text-xs">{step.label}</span>
                            </div>
                            {index < track.length - 1 && (
                                <span
                                    className="req-track-line mx-2 mb-5 h-0.5 flex-1 rounded-full"
                                    data-filled={track[index + 1].state !== 'todo'}
                                />
                            )}
                        </li>
                    ))}
                </ol>

                <div className="mt-7 flex flex-wrap gap-2">
                    <HeroLink href={route('erp.requisitions.pdf', { requisition: requisition.id, print: 1 })} icon={Printer} newTab>
                        Print
                    </HeroLink>
                    <HeroLink href={route('erp.requisitions.pdf', requisition.id)} icon={Download}>
                        Download PDF
                    </HeroLink>
                    {canEdit && (
                        <HeroLink href={route('erp.requisitions.edit', requisition.id)} icon={PencilLine}>
                            {['draft', 'returned'].includes(requisition.status) ? 'Edit draft' : 'Edit requisition'}
                        </HeroLink>
                    )}
                    {requisition.approval && (
                        <HeroLink href={requisition.approval.url} icon={FileCheck2}>
                            Approval record · <span className="capitalize">{requisition.approval.status}</span>
                        </HeroLink>
                    )}
                    {canCancel && (
                        <button
                            type="button"
                            onClick={() => setDialogAction('cancel')}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-rose-300/40 bg-rose-500/10 px-4 py-2 text-sm font-medium text-rose-100 transition hover:bg-rose-500/20"
                        >
                            <X className="h-4 w-4" /> Cancel requisition
                        </button>
                    )}
                    {canDelete && (
                        <button
                            type="button"
                            onClick={() => setDialogAction('delete')}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-rose-300/40 bg-rose-500/10 px-4 py-2 text-sm font-medium text-rose-100 transition hover:bg-rose-500/20"
                        >
                            <Trash2 className="h-4 w-4" /> Delete
                        </button>
                    )}
                    {actionErrors.length > 0 && (
                        <div role="alert" className="flex w-full items-start gap-2 rounded-xl border border-rose-300/50 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <div>
                                <p className="font-semibold">This was not done:</p>
                                {actionErrors.map((message) => (
                                    <p key={message}>{message}</p>
                                ))}
                            </div>
                        </div>
                    )}
                    {canSubmit && (
                        <button
                            type="button"
                            onClick={() => setDialogAction('submit')}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-gradient-to-br from-[#f0c766] to-[#cf9c33] px-4 py-2 text-sm font-semibold text-[#001a4d] shadow-lg shadow-amber-500/25 transition hover:-translate-y-0.5"
                        >
                            <Send className="h-4 w-4" /> Submit for approval
                        </button>
                    )}
                </div>
            </section>

            <ConfirmDialog
                open={dialogAction !== null}
                onClose={() => setDialogAction(null)}
                onConfirm={() => {
                    if (dialogAction === 'submit') {
                        router.post(route('erp.requisitions.submit', requisition.id), {}, actionOptions);
                    } else if (dialogAction === 'cancel') {
                        router.post(route('erp.requisitions.cancel', requisition.id), {}, actionOptions);
                    } else if (dialogAction === 'delete') {
                        router.delete(route('erp.requisitions.destroy', requisition.id), actionOptions);
                    }
                    setDialogAction(null);
                }}
                tone={destructive ? 'rose' : 'emerald'}
                icon={destructive ? AlertTriangle : FileCheck2}
                title={
                    dialogAction === 'delete'
                        ? 'Delete this requisition?'
                        : dialogAction === 'cancel'
                          ? 'Cancel this requisition?'
                          : 'Submit for approval?'
                }
                description={
                    dialogAction === 'delete'
                        ? `Requisition ${requisition.document_number}, its items and attached documents will be deleted for good. Any approval still waiting on it is cancelled.`
                        : dialogAction === 'cancel'
                          ? `Requisition ${requisition.document_number} will be cancelled. You cannot resume this request afterward.`
                          : `Requisition ${requisition.document_number} will be sent to your company’s active approval workflow. You will no longer be able to edit it while it is under review.`
                }
                confirmLabel={
                    dialogAction === 'delete' ? 'Yes, delete it' : dialogAction === 'cancel' ? 'Yes, cancel requisition' : 'Submit requisition'
                }
                cancelLabel={destructive ? 'Keep it' : 'Keep editing'}
            >
                <div className="bg-muted/30 rounded-2xl border p-3 text-sm">
                    <p className="font-medium">{requisition.type_label}</p>
                    <p className="text-muted-foreground mt-1">
                        {money(requisition.currency_code, requisition.estimated_total)} · {requisition.lines.length}{' '}
                        {requisition.lines.length === 1 ? 'line' : 'lines'}
                    </p>
                </div>
            </ConfirmDialog>

            <section aria-label="Details" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <InfoTile icon={UserRound} label="Requester" value={requisition.requester.name} />
                <InfoTile icon={Building2} label="Department" value={requisition.department} />
                <InfoTile icon={CalendarDays} label="Required by" value={readableDate(requisition.required_by)} />
                <InfoTile icon={FolderKanban} label="Project" value={requisition.project?.title ?? null} />
                <InfoTile icon={Wallet} label="Budget" value={requisition.budget?.name ?? null} />
            </section>

            <section aria-label="Justification" className="req-card p-5 sm:p-6">
                <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Why it is needed</p>
                <p className="mt-2 border-l-4 border-[#E3B448] pl-4 leading-relaxed whitespace-pre-wrap">{requisition.justification}</p>
            </section>

            <section aria-label="Items" className="space-y-3">
                <h2 className="text-lg font-semibold">Requested items</h2>
                <RequisitionLines lines={requisition.lines} currency={requisition.currency_code} total={requisition.estimated_total} />
            </section>

            <section aria-label="Supporting documents" className="req-card space-y-4 p-5 sm:p-6">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    <Paperclip className="text-primary h-5 w-5" /> Supporting documents
                </h2>
                {requisition.attachments.length > 0 ? (
                    <ul className="grid gap-2 sm:grid-cols-2">
                        {requisition.attachments.map((attachment) => (
                            <li key={attachment.id}>
                                <a
                                    className="bg-background/60 hover:border-primary/30 flex items-center gap-3 rounded-xl border p-3 text-sm transition hover:-translate-y-0.5"
                                    href={attachment.download_url}
                                >
                                    <span className="bg-primary/10 text-primary flex h-9 w-9 shrink-0 items-center justify-center rounded-lg">
                                        <FileText className="h-4 w-4" />
                                    </span>
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{attachment.original_name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {attachment.uploader} · {Math.ceil(attachment.size / 1024)} KB
                                        </span>
                                    </span>
                                </a>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-muted-foreground text-sm">No supporting documents attached.</p>
                )}
                {canEdit && (
                    <form onSubmit={submitFiles} className="space-y-3">
                        <label className="hover:border-primary/50 hover:bg-primary/5 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed p-6 text-center transition">
                            <UploadCloud className="text-primary h-7 w-7" />
                            <span className="text-sm font-medium">
                                {upload.data.attachments.length > 0
                                    ? `${upload.data.attachments.length} ${upload.data.attachments.length === 1 ? 'file' : 'files'} chosen`
                                    : 'Choose quotes, invoices or other documents'}
                            </span>
                            <span className="text-muted-foreground text-xs">
                                PDF, images, Word or Excel. Up to 10 files, 10 MB each. Only authorised company users can open them.
                            </span>
                            <input
                                type="file"
                                multiple
                                accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.xls,.xlsx"
                                onChange={(event) => upload.setData('attachments', Array.from(event.target.files ?? []))}
                                className="sr-only"
                            />
                        </label>
                        {errors.attachments && <p className="text-destructive text-sm">{errors.attachments}</p>}
                        <button
                            disabled={upload.processing || upload.data.attachments.length === 0}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition hover:-translate-y-0.5 disabled:opacity-50"
                        >
                            <UploadCloud className="h-4 w-4" /> {upload.processing ? 'Uploading…' : 'Upload files'}
                        </button>
                    </form>
                )}
            </section>
        </main>
    );
}

function HeroLink({ href, icon: Icon, newTab = false, children }: { href: string; icon: LucideIcon; newTab?: boolean; children: ReactNode }) {
    return (
        <a
            href={href}
            target={newTab ? '_blank' : undefined}
            rel={newTab ? 'noopener' : undefined}
            className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-2 text-sm font-medium text-white backdrop-blur transition hover:-translate-y-0.5 hover:border-[#E3B448]/60 hover:bg-white/15"
        >
            <Icon className="h-4 w-4" />
            {children}
        </a>
    );
}

function InfoTile({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: string | null }) {
    return (
        <div className="req-card flex items-center gap-3 p-4">
            <span className="req-step-badge flex h-10 w-10 shrink-0 items-center justify-center rounded-xl">
                <Icon className="h-4 w-4" />
            </span>
            <div className="min-w-0">
                <p className="text-muted-foreground text-xs tracking-wide uppercase">{label}</p>
                <p className="truncate text-sm font-semibold" title={value ?? undefined}>
                    {value || '—'}
                </p>
            </div>
        </div>
    );
}
