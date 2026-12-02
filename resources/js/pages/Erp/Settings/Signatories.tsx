import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { router, useForm } from '@inertiajs/react';
import { FileSignature, ImageUp, Pencil, Plus, Stamp, Trash2, UserRound } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Member = { id: number; name: string; email: string };
type DocumentType = { value: string; label: string };
type Signatory = {
    id: number;
    user_id: number | null;
    name: string;
    title: string;
    applies_to_document_type: string | null;
    approval_level: string | null;
    is_active: boolean;
    sort_order: number;
    signature_url: string | null;
    stamp_url: string | null;
    user: Member | null;
};

type Props = {
    signatories: Signatory[];
    members: Member[];
    documentTypes: DocumentType[];
};

const inputClass =
    'border-input bg-background focus-visible:ring-ring/40 h-10 w-full min-w-0 rounded-lg border px-3 text-sm shadow-xs outline-none transition focus-visible:ring-2';

export default function Signatories({ signatories, members, documentTypes }: Props) {
    // null = closed, 'new' = adding, a signatory = editing that one.
    const [editing, setEditing] = useState<Signatory | 'new' | null>(null);
    const typeLabel = (value: string | null) => documentTypes.find((type) => type.value === (value ?? ''))?.label ?? 'All document types';
    const active = signatories.filter((signatory) => signatory.is_active).length;

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <section className="erp-hero p-6 sm:p-8">
                <div className="flex flex-wrap items-end justify-between gap-6">
                    <div className="max-w-2xl min-w-0">
                        <div className="erp-hero-chip mb-4 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs text-white/85">
                            <FileSignature className="h-3.5 w-3.5 text-[#E3B448]" />
                            Settings
                        </div>
                        <h1 className="text-3xl font-bold tracking-tight text-white sm:text-4xl">Signatories</h1>
                        <p className="mt-3 text-sm leading-relaxed text-white/75">
                            The people whose name, title, signature and stamp are printed on invoices, credit notes and other PDFs. When a linked
                            person approves a document, this signature is the one recorded with their decision.
                        </p>
                    </div>
                    <div className="flex items-center gap-3">
                        <div className="erp-hero-stat rounded-2xl px-5 py-3 text-right">
                            <p className="text-xs text-white/60">Active</p>
                            <p className="text-2xl font-bold text-white tabular-nums">
                                {active}
                                <span className="text-base font-medium text-white/50"> / {signatories.length}</span>
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setEditing('new')}
                            className="inline-flex h-11 items-center gap-2 rounded-full bg-[#E3B448] px-5 text-sm font-semibold text-[#1b1407] shadow-sm transition hover:brightness-105"
                        >
                            <Plus className="h-4 w-4" />
                            Add signatory
                        </button>
                    </div>
                </div>
            </section>

            {signatories.length === 0 ? (
                <section className="flex flex-col items-center rounded-2xl border border-dashed px-6 py-14 text-center">
                    <span className="bg-primary/10 text-primary flex h-14 w-14 items-center justify-center rounded-full">
                        <FileSignature className="h-6 w-6" />
                    </span>
                    <h2 className="mt-4 text-lg font-semibold">No signatories yet</h2>
                    <p className="text-muted-foreground mt-1 max-w-md text-sm">
                        Add the director or finance officer who signs your documents. Their signature and stamp will appear on printed invoices.
                    </p>
                    <button
                        type="button"
                        onClick={() => setEditing('new')}
                        className="bg-primary text-primary-foreground mt-5 inline-flex h-10 items-center gap-2 rounded-full px-5 text-sm font-semibold"
                    >
                        <Plus className="h-4 w-4" />
                        Add the first signatory
                    </button>
                </section>
            ) : (
                <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {signatories.map((signatory) => (
                        <article
                            key={signatory.id}
                            className={`bg-card flex min-w-0 flex-col rounded-2xl border p-5 shadow-sm transition hover:shadow-md ${signatory.is_active ? '' : 'opacity-70'}`}
                        >
                            <div className="flex items-start gap-3">
                                <span className="bg-primary/10 text-primary flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold">
                                    {initials(signatory.name)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <h3 className="truncate font-semibold">{signatory.name}</h3>
                                    <p className="text-muted-foreground truncate text-sm">{signatory.title}</p>
                                </div>
                                <span
                                    className={`shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${signatory.is_active ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-muted-foreground'}`}
                                >
                                    {signatory.is_active ? 'Active' : 'Inactive'}
                                </span>
                            </div>

                            <div className="mt-4 grid grid-cols-2 gap-3">
                                <Preview label="Signature" url={signatory.signature_url} icon={<FileSignature className="h-4 w-4" />} />
                                <Preview label="Stamp" url={signatory.stamp_url} icon={<Stamp className="h-4 w-4" />} />
                            </div>

                            <div className="mt-4 mb-5 flex flex-wrap gap-1.5 text-xs">
                                <Chip>{typeLabel(signatory.applies_to_document_type)}</Chip>
                                {signatory.approval_level && <Chip>Level: {signatory.approval_level}</Chip>}
                                <Chip>
                                    <UserRound className="h-3 w-3" />
                                    {signatory.user ? signatory.user.name : 'Not linked to a user'}
                                </Chip>
                            </div>

                            <div className="mt-auto flex items-center justify-end gap-2 border-t pt-4">
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (window.confirm(`Delete signatory “${signatory.name}”? Documents already printed keep their signature.`)) {
                                            router.delete(route('erp.settings.signatories.destroy', signatory.id), { preserveScroll: true });
                                        }
                                    }}
                                    className="text-muted-foreground inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-sm transition hover:bg-red-500/10 hover:text-red-600"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Delete
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setEditing(signatory)}
                                    className="hover:bg-muted inline-flex h-9 items-center gap-1.5 rounded-full border px-4 text-sm font-medium transition"
                                >
                                    <Pencil className="h-4 w-4" />
                                    Edit
                                </button>
                            </div>
                        </article>
                    ))}
                </section>
            )}

            <Dialog open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing && editing !== 'new' ? `Edit ${editing.name}` : 'Add a signatory'}</DialogTitle>
                        <DialogDescription>Printed on documents exactly as entered here.</DialogDescription>
                    </DialogHeader>
                    {editing !== null && (
                        <SignatoryForm
                            key={editing === 'new' ? 'new' : editing.id}
                            signatory={editing === 'new' ? undefined : editing}
                            members={members}
                            documentTypes={documentTypes}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </main>
    );
}

function SignatoryForm({
    signatory,
    members,
    documentTypes,
    onDone,
}: {
    signatory?: Signatory;
    members: Member[];
    documentTypes: DocumentType[];
    onDone: () => void;
}) {
    const form = useForm({
        user_id: signatory?.user_id?.toString() ?? '',
        name: signatory?.name ?? '',
        title: signatory?.title ?? '',
        applies_to_document_type: signatory?.applies_to_document_type ?? '',
        approval_level: signatory?.approval_level ?? '',
        is_active: signatory?.is_active ?? true,
        sort_order: signatory?.sort_order ?? 0,
        signature: null as File | null,
        stamp: null as File | null,
    });
    const errors = form.errors as Record<string, string>;

    // Picking a member fills in the printed name when it is still empty.
    const pickMember = (value: string) => {
        form.setData((data) => {
            const member = members.find((m) => m.id.toString() === value);
            return { ...data, user_id: value, name: data.name.trim() === '' && member ? member.name : data.name };
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = { forceFormData: true, preserveScroll: true, onSuccess: onDone };
        if (signatory) {
            // Files only travel with POST, so the update is sent as POST with _method=PATCH.
            form.transform((data) => ({ ...data, _method: 'patch' }));
            form.post(route('erp.settings.signatories.update', signatory.id), options);
        } else {
            form.transform((data) => data);
            form.post(route('erp.settings.signatories.store'), options);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Name on document" error={errors.name}>
                    <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={inputClass} />
                </Field>
                <Field label="Title" hint="e.g. Managing Director" error={errors.title}>
                    <input required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} className={inputClass} />
                </Field>
                <Field label="Linked person" hint="Their approvals use this signature" error={errors.user_id}>
                    <select value={form.data.user_id} onChange={(e) => pickMember(e.target.value)} className={inputClass}>
                        <option value="">Not linked</option>
                        {members.map((member) => (
                            <option key={member.id} value={member.id}>
                                {member.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Signs" error={errors.applies_to_document_type}>
                    <select
                        value={form.data.applies_to_document_type}
                        onChange={(e) => form.setData('applies_to_document_type', e.target.value)}
                        className={inputClass}
                    >
                        {documentTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Approval level" hint="Optional" error={errors.approval_level}>
                    <input value={form.data.approval_level} onChange={(e) => form.setData('approval_level', e.target.value)} className={inputClass} />
                </Field>
                <Field label="Order on the page" hint="Lower prints first" error={errors.sort_order}>
                    <input
                        type="number"
                        min={0}
                        value={form.data.sort_order}
                        onChange={(e) => form.setData('sort_order', Number(e.target.value))}
                        className={inputClass}
                    />
                </Field>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <ImageDrop
                    label="Signature"
                    icon={<FileSignature className="h-5 w-5" />}
                    currentUrl={signatory?.signature_url}
                    file={form.data.signature}
                    error={errors.signature}
                    onChange={(file) => form.setData('signature', file)}
                />
                <ImageDrop
                    label="Company stamp"
                    icon={<Stamp className="h-5 w-5" />}
                    currentUrl={signatory?.stamp_url}
                    file={form.data.stamp}
                    error={errors.stamp}
                    onChange={(file) => form.setData('stamp', file)}
                />
            </div>

            <label className="bg-muted/40 flex items-center justify-between gap-4 rounded-xl border px-4 py-3">
                <span>
                    <span className="block text-sm font-medium">Active</span>
                    <span className="text-muted-foreground block text-xs">Inactive signatories are not printed.</span>
                </span>
                <Switch checked={form.data.is_active} onCheckedChange={(checked) => form.setData('is_active', checked)} />
            </label>

            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" onClick={onDone} className="hover:bg-muted h-10 rounded-full border px-5 text-sm font-medium transition">
                    Cancel
                </button>
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-primary text-primary-foreground h-10 rounded-full px-6 text-sm font-semibold transition disabled:opacity-60"
                >
                    {form.processing ? 'Saving…' : signatory ? 'Save changes' : 'Add signatory'}
                </button>
            </div>
        </form>
    );
}

function Field({ label, hint, error, children }: { label: string; hint?: string; error?: string; children: ReactNode }) {
    return (
        <label className="flex min-w-0 flex-col gap-1.5">
            <span className="flex items-baseline justify-between gap-2 text-sm font-medium">
                <span className="truncate">{label}</span>
                {hint && <span className="text-muted-foreground truncate text-xs font-normal">{hint}</span>}
            </span>
            {children}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}

function ImageDrop({
    label,
    icon,
    currentUrl,
    file,
    error,
    onChange,
}: {
    label: string;
    icon: ReactNode;
    currentUrl?: string | null;
    file: File | null;
    error?: string;
    onChange: (file: File | null) => void;
}) {
    const [preview, setPreview] = useState<string | null>(null);
    useEffect(() => {
        if (!file) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);
    const shown = preview ?? currentUrl ?? null;

    return (
        <div className="flex min-w-0 flex-col gap-1.5">
            <span className="text-sm font-medium">{label}</span>
            <label className="hover:border-primary/60 hover:bg-primary/5 group relative flex h-32 cursor-pointer flex-col items-center justify-center gap-1 overflow-hidden rounded-xl border-2 border-dashed px-3 text-center transition">
                {shown ? (
                    <>
                        <img src={shown} alt={label} className="max-h-20 max-w-full object-contain" />
                        <span className="text-muted-foreground group-hover:text-primary text-xs">{file ? file.name : 'Click to replace'}</span>
                    </>
                ) : (
                    <>
                        <span className="text-muted-foreground group-hover:text-primary">{icon}</span>
                        <span className="text-sm font-medium">
                            <ImageUp className="mr-1 inline h-4 w-4" />
                            Upload image
                        </span>
                        <span className="text-muted-foreground text-xs">PNG, JPEG or GIF, up to 2 MB</span>
                    </>
                )}
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/gif"
                    className="sr-only"
                    onChange={(event) => onChange(event.target.files?.[0] ?? null)}
                />
            </label>
            {error && <span className="text-destructive text-xs">{error}</span>}
        </div>
    );
}

function Preview({ label, url, icon }: { label: string; url: string | null; icon: ReactNode }) {
    return (
        <div className="bg-muted/30 flex h-20 min-w-0 flex-col items-center justify-center rounded-xl border px-2">
            {url ? (
                <img src={url} alt={label} className="max-h-14 max-w-full object-contain" />
            ) : (
                <span className="text-muted-foreground flex items-center gap-1.5 text-xs">
                    {icon}
                    No {label.toLowerCase()}
                </span>
            )}
        </div>
    );
}

function Chip({ children }: { children: ReactNode }) {
    return (
        <span className="bg-muted text-muted-foreground inline-flex max-w-full items-center gap-1 truncate rounded-full px-2.5 py-1">{children}</span>
    );
}

function initials(name: string): string {
    return (
        name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase())
            .join('') || '?'
    );
}
