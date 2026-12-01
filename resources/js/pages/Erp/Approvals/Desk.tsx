import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { Banknote, Check, CornerUpLeft, ExternalLink, Forward, X } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type Item = {
    id: number;
    company: string;
    type: string;
    reference: string | null;
    summary: string | null;
    lines: { text: string; qty: string | null; total: string | null }[];
    amount: string;
    currency: string | null;
    requester: string | null;
    office: string | null;
    submitted_at: string | null;
    history: { who: string | null; office: string | null; action: string; comment: string | null; at: string | null }[];
    routes: { id: number; kind: 'send_back' | 'forward'; label: string }[];
    open_url: string;
};
type FundItem = {
    id: number;
    reference: string;
    from: string | null;
    to: string | null;
    amount: string;
    currency: string;
    purpose: string | null;
    requester: string | null;
    requested_at: string | null;
    open_url: string;
};

const money = (amount: string, currency: string | null) =>
    `${currency ?? ''} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`.trim();
const ago = (iso: string | null) => {
    if (!iso) return '';
    const hours = Math.floor((Date.now() - new Date(iso).getTime()) / 3_600_000);
    return hours < 1 ? 'just now' : hours < 24 ? `${hours} h ago` : `${Math.floor(hours / 24)} d ago`;
};
const ACTION_WORD: Record<string, string> = {
    approve: 'approved',
    return: 'sent back',
    reject: 'rejected',
    comment: 'commented',
    forward: 'forwarded',
};

export default function Desk({ items, fundRequests }: { items: Item[]; fundRequests: FundItem[] }) {
    const total = items.length + fundRequests.length;

    return (
        <main className="mx-auto max-w-3xl space-y-5 p-4 sm:p-6">
            <header>
                <h1 className="text-2xl font-semibold">Decision desk</h1>
                <p className="text-muted-foreground mt-1 text-sm">
                    {total === 0
                        ? 'Nothing is waiting for you. 🎉'
                        : `${total} item${total === 1 ? '' : 's'} waiting for your decision, oldest first, from every company you sign for.`}
                </p>
            </header>

            {items.map((item) => (
                <DecisionCard key={item.id} item={item} />
            ))}

            {fundRequests.length > 0 && (
                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 text-lg font-medium">
                        <Banknote className="h-5 w-5" /> Money transfer requests
                    </h2>
                    {fundRequests.map((f) => (
                        <article key={f.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                            <div className="min-w-0">
                                <p className="text-xl font-semibold tabular-nums">{money(f.amount, f.currency)}</p>
                                <p className="text-sm">
                                    {f.from} → {f.to}
                                </p>
                                <p className="text-muted-foreground text-sm">
                                    {f.reference} · {f.requester} · {ago(f.requested_at)}
                                </p>
                                {f.purpose && <p className="mt-1 text-sm">{f.purpose}</p>}
                            </div>
                            <Button asChild size="lg">
                                <a href={f.open_url}>Review &amp; sign</a>
                            </Button>
                        </article>
                    ))}
                </section>
            )}
        </main>
    );
}

function DecisionCard({ item }: { item: Item }) {
    const [mode, setMode] = useState<null | 'return' | 'reject' | { link: number; label: string }>(null);
    const [comment, setComment] = useState('');
    const [busy, setBusy] = useState(false);

    const send = (action: 'approve' | 'return' | 'reject' | 'route', linkId?: number) => {
        setBusy(true);
        router.post(
            route('erp.decisions.decide', item.id),
            { action, comment: comment || null, link_id: linkId ?? null },
            { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => setMode(null) },
        );
    };
    const confirmLabel = mode === 'reject' ? 'Reject' : mode === 'return' ? 'Send back' : mode && typeof mode === 'object' ? mode.label : '';

    return (
        <article className="space-y-3 rounded-xl border p-4 shadow-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="text-muted-foreground text-xs tracking-wide uppercase">
                        {item.company} · {item.type}
                        {item.reference ? ` · ${item.reference}` : ''}
                    </p>
                    <p className="text-2xl font-semibold tabular-nums">{money(item.amount, item.currency)}</p>
                    <p className="text-muted-foreground text-sm">
                        Raised by {item.requester ?? 'someone'} · {ago(item.submitted_at)}
                        {item.office ? ` · waiting at ${item.office}` : ''}
                    </p>
                </div>
                <a href={item.open_url} className="text-primary flex items-center gap-1 text-sm underline">
                    Full details <ExternalLink className="h-3 w-3" />
                </a>
            </div>

            {item.summary && <p className="text-sm whitespace-pre-line">{item.summary}</p>}
            {item.lines.length > 0 && (
                <ul className="bg-muted/40 divide-y rounded-md text-sm">
                    {item.lines.map((line, i) => (
                        <li key={i} className="flex justify-between gap-3 px-3 py-1.5">
                            <span className="min-w-0 truncate">
                                {line.qty ? `${line.qty} × ` : ''}
                                {line.text}
                            </span>
                            {line.total && (
                                <span className="tabular-nums">{Number(line.total).toLocaleString(undefined, { minimumFractionDigits: 2 })}</span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {item.history.length > 0 && (
                <ol className="text-muted-foreground space-y-0.5 text-xs">
                    {item.history.map((h, i) => (
                        <li key={i}>
                            ✓ {h.who} {ACTION_WORD[h.action] ?? h.action}
                            {h.office ? ` at ${h.office}` : ''}
                            {h.comment ? `: “${h.comment}”` : ''}
                        </li>
                    ))}
                </ol>
            )}

            {mode === null ? (
                <div className="grid grid-cols-3 gap-2">
                    <Button size="lg" className="bg-emerald-600 text-white hover:bg-emerald-700" disabled={busy} onClick={() => send('approve')}>
                        <Check className="mr-1 h-5 w-5" /> Approve
                    </Button>
                    <Button size="lg" variant="outline" disabled={busy} onClick={() => setMode('return')}>
                        <CornerUpLeft className="mr-1 h-5 w-5" /> Send back
                    </Button>
                    <Button size="lg" variant="outline" className="text-destructive" disabled={busy} onClick={() => setMode('reject')}>
                        <X className="mr-1 h-5 w-5" /> Reject
                    </Button>
                    {item.routes.map((r) => (
                        <Button
                            key={r.id}
                            variant="ghost"
                            size="sm"
                            className="col-span-3 justify-start"
                            disabled={busy}
                            onClick={() => setMode({ link: r.id, label: r.label })}
                        >
                            {r.kind === 'forward' ? <Forward className="mr-1 h-4 w-4" /> : <CornerUpLeft className="mr-1 h-4 w-4" />} {r.label}
                        </Button>
                    ))}
                </div>
            ) : (
                <div className="space-y-2">
                    <textarea
                        autoFocus
                        value={comment}
                        onChange={(e) => setComment(e.target.value)}
                        placeholder={mode === 'reject' ? 'Why is it rejected?' : 'What needs fixing? (goes back with the document)'}
                        className="bg-background min-h-20 w-full rounded-md border px-3 py-2 text-sm"
                    />
                    <div className="flex gap-2">
                        <Button
                            variant={mode === 'reject' ? 'destructive' : 'default'}
                            disabled={busy || (mode !== null && typeof mode !== 'object' && comment.trim() === '')}
                            onClick={() => (typeof mode === 'object' ? send('route', mode.link) : send(mode))}
                        >
                            {confirmLabel}
                        </Button>
                        <Button variant="ghost" onClick={() => setMode(null)}>
                            Cancel
                        </Button>
                    </div>
                </div>
            )}
        </article>
    );
}
