import { Card, Empty, Page, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Copy, Merge } from 'lucide-react';
import { useState } from 'react';
import { route } from 'ziggy-js';

type CleanupRecord = {
    id: number;
    code: string;
    name: string;
    email: string | null;
    phone: string | null;
    tax_no: string | null;
    is_active: boolean;
    created_at: string | null;
    used?: number;
    issues?: string[];
};

type Group = { reasons: string[]; records: CleanupRecord[] };

type Props = {
    company: { name: string };
    types: { value: string; label: string }[];
    type: string;
    view: 'duplicates' | 'odd';
    groups: Group[];
    odd: CleanupRecord[];
    counts: { duplicates: number; odd: number };
    showRoute: string;
};

export default function Cleanup({ company, types, type, view, groups, odd, counts, showRoute }: Props) {
    const go = (next: { type?: string; view?: string }) =>
        router.get(route('erp.data-import.cleanup'), { type: next.type ?? type, view: next.view ?? view }, { preserveScroll: true });
    const noun = type === 'vendor' ? 'vendor' : 'customer';

    return (
        <Page
            title="Clean up records"
            subtitle={`Merge ${noun}s entered twice in ${company.name}, and check records that look wrong. Imports are the usual cause.`}
            actions={
                <a href={route('erp.data-import.index')} className={secondaryButton}>
                    Data import
                </a>
            }
        >
            <div className="flex flex-wrap items-center gap-3">
                {types.length > 1 && (
                    <div className="bg-muted inline-flex rounded-lg p-1">
                        {types.map((t) => (
                            <button
                                key={t.value}
                                type="button"
                                onClick={() => go({ type: t.value })}
                                className={`rounded-md px-3 py-1.5 text-sm font-medium ${t.value === type ? 'bg-background shadow-sm' : 'text-muted-foreground'}`}
                            >
                                {t.label}
                            </button>
                        ))}
                    </div>
                )}
                <div className="flex gap-1 border-b">
                    {(
                        [
                            ['duplicates', 'Possible duplicates', counts.duplicates],
                            ['odd', 'To check', counts.odd],
                        ] as const
                    ).map(([key, label, count]) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => go({ view: key })}
                            className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${view === key ? 'border-primary text-foreground' : 'text-muted-foreground border-transparent'}`}
                        >
                            {label}
                            <span className="bg-muted ml-2 rounded-full px-2 py-0.5 text-xs">{count}</span>
                        </button>
                    ))}
                </div>
            </div>

            {view === 'duplicates' ? (
                groups.length === 0 ? (
                    <Card>
                        <Empty>
                            <CheckCircle2 className="mx-auto mb-2 size-8 text-emerald-600" />
                            No {noun}s look like duplicates.
                        </Empty>
                    </Card>
                ) : (
                    <>
                        <p className="text-muted-foreground text-sm">
                            Each card is {noun}s with the same name (ignoring Ltd, (Pvt) and punctuation), tax number or email. Pick the one to keep
                            and tick the ones that are the same {noun}. Their orders, bills, invoices and payments move to the one kept, its empty
                            details are filled in from them, and they are deleted. This cannot be undone.
                        </p>
                        {groups.map((group) => (
                            <GroupCard key={group.records.map((r) => r.id).join('-')} group={group} type={type} noun={noun} showRoute={showRoute} />
                        ))}
                    </>
                )
            ) : odd.length === 0 ? (
                <Card>
                    <Empty>
                        <CheckCircle2 className="mx-auto mb-2 size-8 text-emerald-600" />
                        Nothing to check.
                    </Empty>
                </Card>
            ) : (
                <Card>
                    <div className="-mx-4 overflow-x-auto sm:-mx-6">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead>
                                <tr className="text-muted-foreground border-b text-left text-xs font-medium tracking-wide uppercase">
                                    <th className="px-4 py-3 sm:px-6">{noun === 'vendor' ? 'Vendor' : 'Customer'}</th>
                                    <th className="px-3 py-3">Email</th>
                                    <th className="px-3 py-3">What looks wrong</th>
                                    <th className="px-4 py-3 text-right sm:px-6">Open</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {odd.map((record) => (
                                    <tr key={record.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-3 sm:px-6">
                                            <div className="font-medium whitespace-pre">{record.name || '(no name)'}</div>
                                            <div className="text-muted-foreground text-xs">{record.code}</div>
                                        </td>
                                        <td className="text-muted-foreground px-3 py-3">{record.email ?? '—'}</td>
                                        <td className="px-3 py-3">
                                            <ul className="space-y-0.5">
                                                {record.issues?.map((issue) => (
                                                    <li key={issue} className="flex items-start gap-1.5 text-amber-800 dark:text-amber-300">
                                                        <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                                                        {issue}
                                                    </li>
                                                ))}
                                            </ul>
                                        </td>
                                        <td className="px-4 py-3 text-right sm:px-6">
                                            <a href={route(showRoute, record.id)} className="text-primary text-sm font-medium hover:underline">
                                                Open
                                            </a>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}
        </Page>
    );
}

function GroupCard({ group, type, noun, showRoute }: { group: Group; type: string; noun: string; showRoute: string }) {
    const [keep, setKeep] = useState(group.records[0].id);
    const [merge, setMerge] = useState<number[]>(group.records.slice(1).map((r) => r.id));
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const kept = group.records.find((r) => r.id === keep);
    const chosen = merge.filter((id) => id !== keep);

    const submit = () => {
        if (chosen.length === 0 || !kept) return;
        const names = group.records
            .filter((r) => chosen.includes(r.id))
            .map((r) => `${r.name} (${r.code})`)
            .join(', ');
        if (!window.confirm(`Merge ${names} into ${kept.name} (${kept.code})? The merged ${noun}s are deleted. This cannot be undone.`)) return;
        router.post(
            route('erp.data-import.cleanup.merge'),
            { type, keep_id: keep, merge_ids: chosen },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );
    };

    return (
        <Card
            title={
                <span className="flex items-center gap-2">
                    <Copy className="size-4" />
                    {group.records[0].name}
                </span>
            }
            actions={
                <div className="flex flex-wrap gap-1.5">
                    {group.reasons.map((reason) => (
                        <span key={reason} className="bg-muted rounded-full px-2 py-0.5 text-xs font-medium">
                            {reason}
                        </span>
                    ))}
                </div>
            }
        >
            <div className="-mx-4 overflow-x-auto sm:-mx-6">
                <table className="w-full min-w-[760px] text-sm">
                    <thead>
                        <tr className="text-muted-foreground border-b text-left text-xs font-medium tracking-wide uppercase">
                            <th className="px-4 py-2 sm:px-6">Keep</th>
                            <th className="px-3 py-2">Same {noun}</th>
                            <th className="px-3 py-2">Name</th>
                            <th className="px-3 py-2">Email / phone</th>
                            <th className="px-3 py-2">Tax number</th>
                            <th className="px-3 py-2 text-right">Documents</th>
                            <th className="px-4 py-2 sm:px-6">Added</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {group.records.map((record) => (
                            <tr key={record.id} className={record.id === keep ? 'bg-emerald-50/60 dark:bg-emerald-950/20' : ''}>
                                <td className="px-4 py-2 sm:px-6">
                                    <input
                                        type="radio"
                                        name={`keep-${group.records[0].id}`}
                                        checked={record.id === keep}
                                        onChange={() => setKeep(record.id)}
                                        aria-label={`Keep ${record.name}`}
                                    />
                                </td>
                                <td className="px-3 py-2">
                                    <input
                                        type="checkbox"
                                        disabled={record.id === keep}
                                        checked={record.id !== keep && merge.includes(record.id)}
                                        onChange={(e) => setMerge(e.target.checked ? [...merge, record.id] : merge.filter((id) => id !== record.id))}
                                        aria-label={`Merge ${record.name}`}
                                    />
                                </td>
                                <td className="px-3 py-2">
                                    <a href={route(showRoute, record.id)} target="_blank" rel="noreferrer" className="font-medium hover:underline">
                                        {record.name}
                                    </a>
                                    <div className="text-muted-foreground text-xs">
                                        {record.code}
                                        {!record.is_active && ' · inactive'}
                                    </div>
                                </td>
                                <td className="text-muted-foreground px-3 py-2">
                                    <div>{record.email ?? '—'}</div>
                                    {record.phone && <div className="text-xs">{record.phone}</div>}
                                </td>
                                <td className="text-muted-foreground px-3 py-2">{record.tax_no ?? '—'}</td>
                                <td className="px-3 py-2 text-right tabular-nums">{record.used ?? 0}</td>
                                <td className="text-muted-foreground px-4 py-2 whitespace-nowrap sm:px-6">
                                    {record.created_at
                                        ? new Date(record.created_at).toLocaleDateString(undefined, {
                                              day: 'numeric',
                                              month: 'short',
                                              year: 'numeric',
                                          })
                                        : '—'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <button type="button" className={primaryButton} disabled={busy || chosen.length === 0} onClick={submit}>
                    <Merge className="mr-2 size-4" />
                    Merge {chosen.length} into {kept?.code}
                </button>
                {chosen.length === 0 && <span className="text-muted-foreground text-sm">Not the same {noun}? Leave them unticked.</span>}
                {errors?.merge && <span className="text-destructive text-sm">{errors.merge}</span>}
            </div>
        </Card>
    );
}
