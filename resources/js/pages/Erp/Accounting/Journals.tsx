import { ActionButton } from '@/components/erp/record-actions';
import { Link, router, useForm } from '@inertiajs/react';
import { Power, RotateCcw } from 'lucide-react';
import { type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Journal = { id: number; code: string; name: string; journal_type: string; is_active: boolean; entries_count: number };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    journals: Journal[];
    canManage: boolean;
};

const journalTypes = ['general', 'sales', 'purchase', 'bank', 'cash', 'stock', 'payroll'];
const label = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);
const inputClass =
    'border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 min-h-10 w-full rounded-xl border px-3 text-sm shadow-sm transition outline-none focus:ring-4';

export default function Journals({ company, journals, canManage }: Props) {
    const form = useForm({ code: '', name: '', journal_type: 'general' });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.accounting.journals.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const toggle = (journal: Journal) => {
        const message = journal.is_active
            ? `Deactivate ${journal.code}? Its entries stay; it is no longer offered for new entries.`
            : `Reactivate ${journal.code}?`;
        if (window.confirm(message)) router.post(route('erp.accounting.journals.toggle', journal.id), {}, { preserveScroll: true });
    };

    return (
        <main className="mx-auto max-w-5xl space-y-6 p-4 sm:p-6">
            <header>
                <p className="text-muted-foreground text-sm">
                    <Link href={route('erp.accounting.index')} className="hover:underline">
                        Accounting
                    </Link>{' '}
                    · {company.name}
                </p>
                <h1 className="text-2xl font-semibold">Journals</h1>
                <p className="text-muted-foreground mt-1 text-sm">Books that group entries by kind: sales, purchases, bank, cash and general.</p>
            </header>

            <section className="bg-card/70 overflow-hidden rounded-xl border shadow-[0_8px_32px_rgba(0,26,77,0.06)]">
                {journals.length === 0 ? (
                    <p className="text-muted-foreground px-4 py-12 text-center text-sm">No journals yet. Add one below before posting entries.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[560px] text-sm">
                            <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Journal</th>
                                    <th className="px-4 py-3 font-medium">Type</th>
                                    <th className="px-4 py-3 text-right font-medium">Entries</th>
                                    {canManage && <th className="px-4 py-3 text-right font-medium">Actions</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {journals.map((journal) => (
                                    <tr key={journal.id} className={journal.is_active ? '' : 'opacity-70'}>
                                        <td className="px-4 py-3">
                                            <Link
                                                href={route('erp.accounting.entries.index', { journal_id: journal.id })}
                                                className="font-medium hover:underline"
                                            >
                                                {journal.code} — {journal.name}
                                            </Link>
                                            {!journal.is_active && <span className="bg-muted ml-2 rounded px-1.5 py-0.5 text-xs">Inactive</span>}
                                        </td>
                                        <td className="px-4 py-3">{label(journal.journal_type)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{journal.entries_count.toLocaleString()}</td>
                                        {canManage && (
                                            <td className="px-4 py-3">
                                                <div className="flex justify-end">
                                                    <ActionButton
                                                        icon={journal.is_active ? Power : RotateCcw}
                                                        label={journal.is_active ? 'Deactivate' : 'Reactivate'}
                                                        tone={journal.is_active ? 'delete' : 'neutral'}
                                                        onClick={() => toggle(journal)}
                                                    />
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            {canManage && (
                <form onSubmit={submit} className="bg-card/70 space-y-4 rounded-xl border p-5">
                    <h2 className="font-semibold">Add a journal</h2>
                    <div className="grid gap-4 sm:grid-cols-[9rem_1fr_12rem_auto] sm:items-end">
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Code</span>
                            <input required value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} className={inputClass} />
                            {errors.code && <span className="text-destructive text-xs">{errors.code}</span>}
                        </label>
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Name</span>
                            <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={inputClass} />
                            {errors.name && <span className="text-destructive text-xs">{errors.name}</span>}
                        </label>
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Type</span>
                            <select
                                value={form.data.journal_type}
                                onChange={(e) => form.setData('journal_type', e.target.value)}
                                className={inputClass}
                            >
                                {journalTypes.map((type) => (
                                    <option key={type} value={type}>
                                        {label(type)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center justify-center rounded-xl px-4 text-sm font-semibold shadow-sm disabled:opacity-60"
                        >
                            Add journal
                        </button>
                    </div>
                </form>
            )}
        </main>
    );
}
