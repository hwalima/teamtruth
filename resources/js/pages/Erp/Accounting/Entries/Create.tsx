import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type Option = { id: number; code: string; name: string };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    currencies: { code: string; name: string }[];
    accounts: (Option & { account_type: string })[];
    journals: Option[];
    hasOpenPeriod: boolean;
    projects: { id: number; title: string }[];
};
type LineInput = { account_id: string; description: string; debit: string; credit: string; project_id: string };

const emptyLine = (): LineInput => ({ account_id: '', description: '', debit: '0', credit: '0', project_id: '' });
const inputClass =
    'border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 min-h-10 w-full rounded-xl border px-3 text-sm shadow-sm transition outline-none focus:ring-4';

function todayLocal() {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

export default function JournalEntryCreate({ company, currencies, accounts, journals, hasOpenPeriod, projects }: Props) {
    const form = useForm({
        journal_id: journals[0]?.id.toString() ?? '',
        entry_date: todayLocal(),
        currency_code: company.default_currency,
        description: '',
        reference: '',
        lines: [emptyLine(), emptyLine()],
    });
    const errors = form.errors as Record<string, string>;
    const setLine = (index: number, key: keyof LineInput, value: string) =>
        form.setData(
            'lines',
            form.data.lines.map((line, i) => (i === index ? { ...line, [key]: value } : line)),
        );

    const debit = form.data.lines.reduce((sum, line) => sum + (Number(line.debit) || 0), 0);
    const credit = form.data.lines.reduce((sum, line) => sum + (Number(line.credit) || 0), 0);
    const balanced = Math.abs(debit - credit) < 0.00005 && debit > 0;
    const ready = journals.length > 0 && accounts.length > 0 && hasOpenPeriod;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.accounting.entries.store'));
    };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header>
                <Link
                    href={route('erp.accounting.entries.index')}
                    className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline"
                >
                    <ArrowLeft className="size-4" /> Journal entries
                </Link>
                <h1 className="mt-1 text-2xl font-semibold">New journal entry</h1>
                <p className="text-muted-foreground mt-1 text-sm">Posting is permanent. To correct an entry later, reverse it and post again.</p>
            </header>

            {!ready ? (
                <section className="bg-card/70 text-muted-foreground space-y-2 rounded-xl border p-6 text-sm">
                    <p>Before posting by hand you need:</p>
                    <ul className="list-disc space-y-1 pl-5">
                        {accounts.length === 0 && (
                            <li>
                                at least one active posting account —{' '}
                                <Link href={route('erp.accounting.accounts.create')} className="text-primary underline">
                                    add an account
                                </Link>
                            </li>
                        )}
                        {journals.length === 0 && (
                            <li>
                                an active journal —{' '}
                                <Link href={route('erp.accounting.journals.index')} className="text-primary underline">
                                    add a journal
                                </Link>
                            </li>
                        )}
                        {!hasOpenPeriod && (
                            <li>
                                an open fiscal period —{' '}
                                <Link href={route('erp.accounting.fiscal-years.index')} className="text-primary underline">
                                    set up a fiscal year
                                </Link>
                            </li>
                        )}
                    </ul>
                </section>
            ) : (
                <form onSubmit={submit} className="space-y-6">
                    <section className="bg-card/70 grid gap-4 rounded-xl border p-5 sm:grid-cols-2 lg:grid-cols-4">
                        <Field label="Journal" error={errors.journal_id}>
                            <select value={form.data.journal_id} onChange={(e) => form.setData('journal_id', e.target.value)} className={inputClass}>
                                {journals.map((journal) => (
                                    <option key={journal.id} value={journal.id}>
                                        {journal.code} — {journal.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Date" error={errors.entry_date}>
                            <input
                                type="date"
                                required
                                value={form.data.entry_date}
                                onChange={(e) => form.setData('entry_date', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <Field label="Currency" error={errors.currency_code}>
                            <select
                                value={form.data.currency_code}
                                onChange={(e) => form.setData('currency_code', e.target.value)}
                                className={inputClass}
                            >
                                {currencies.map((currency) => (
                                    <option key={currency.code} value={currency.code}>
                                        {currency.code} — {currency.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Reference (optional)" error={errors.reference}>
                            <input value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Description" error={errors.description} className="sm:col-span-2 lg:col-span-4">
                            <input
                                required
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                    </section>

                    <section className="bg-card/70 overflow-hidden rounded-xl border">
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] text-sm">
                                <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                                    <tr>
                                        <th className="px-3 py-3 font-medium">Account</th>
                                        <th className="px-3 py-3 font-medium">Memo</th>
                                        {projects.length > 0 && <th className="px-3 py-3 font-medium">Project</th>}
                                        <th className="w-36 px-3 py-3 text-right font-medium">Debit ({form.data.currency_code})</th>
                                        <th className="w-36 px-3 py-3 text-right font-medium">Credit ({form.data.currency_code})</th>
                                        <th className="w-12 px-3 py-3" />
                                    </tr>
                                </thead>
                                <tbody className="divide-y align-top">
                                    {form.data.lines.map((line, index) => (
                                        <tr key={index}>
                                            <td className="px-3 py-2">
                                                <select
                                                    value={line.account_id}
                                                    onChange={(e) => setLine(index, 'account_id', e.target.value)}
                                                    className={inputClass}
                                                    aria-label={`Line ${index + 1} account`}
                                                >
                                                    <option value="">Select account</option>
                                                    {accounts.map((account) => (
                                                        <option key={account.id} value={account.id}>
                                                            {account.code} — {account.name}
                                                        </option>
                                                    ))}
                                                </select>
                                                <LineError message={errors[`lines.${index}.account_id`]} />
                                            </td>
                                            <td className="px-3 py-2">
                                                <input
                                                    value={line.description}
                                                    onChange={(e) => setLine(index, 'description', e.target.value)}
                                                    className={inputClass}
                                                    aria-label={`Line ${index + 1} memo`}
                                                />
                                            </td>
                                            {projects.length > 0 && (
                                                <td className="px-3 py-2">
                                                    <select
                                                        value={line.project_id}
                                                        onChange={(e) => setLine(index, 'project_id', e.target.value)}
                                                        className={inputClass}
                                                        aria-label={`Line ${index + 1} project`}
                                                    >
                                                        <option value="">No project</option>
                                                        {projects.map((project) => (
                                                            <option key={project.id} value={project.id}>
                                                                {project.title}
                                                            </option>
                                                        ))}
                                                    </select>
                                                    <LineError message={errors[`lines.${index}.project_id`]} />
                                                </td>
                                            )}
                                            <td className="px-3 py-2">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    step="0.0001"
                                                    value={line.debit}
                                                    onChange={(e) => setLine(index, 'debit', e.target.value)}
                                                    className={`${inputClass} text-right tabular-nums`}
                                                    aria-label={`Line ${index + 1} debit`}
                                                />
                                                <LineError message={errors[`lines.${index}.debit`]} />
                                            </td>
                                            <td className="px-3 py-2">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    step="0.0001"
                                                    value={line.credit}
                                                    onChange={(e) => setLine(index, 'credit', e.target.value)}
                                                    className={`${inputClass} text-right tabular-nums`}
                                                    aria-label={`Line ${index + 1} credit`}
                                                />
                                                <LineError message={errors[`lines.${index}.credit`]} />
                                            </td>
                                            <td className="px-3 py-2">
                                                <button
                                                    type="button"
                                                    disabled={form.data.lines.length <= 2}
                                                    onClick={() =>
                                                        form.setData(
                                                            'lines',
                                                            form.data.lines.filter((_, i) => i !== index),
                                                        )
                                                    }
                                                    className="text-destructive hover:bg-destructive/10 inline-flex size-10 items-center justify-center rounded-xl disabled:opacity-30"
                                                    title="Remove line"
                                                    aria-label={`Remove line ${index + 1}`}
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                    <tr className="bg-muted/30 font-semibold">
                                        <td className="px-3 py-3" colSpan={projects.length > 0 ? 3 : 2}>
                                            <button
                                                type="button"
                                                disabled={form.data.lines.length >= 100}
                                                onClick={() => form.setData('lines', [...form.data.lines, emptyLine()])}
                                                className="text-primary inline-flex items-center gap-1 text-sm font-medium disabled:opacity-40"
                                            >
                                                <Plus className="size-4" /> Add line
                                            </button>
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">{debit.toFixed(2)}</td>
                                        <td className="px-3 py-3 text-right tabular-nums">{credit.toFixed(2)}</td>
                                        <td />
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    {errors.lines && <p className="text-destructive text-sm">{errors.lines}</p>}
                    {errors.entry && <p className="text-destructive text-sm">{errors.entry}</p>}

                    <div className="flex flex-wrap items-center gap-4">
                        <button
                            type="submit"
                            disabled={form.processing || !balanced}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center rounded-xl px-5 text-sm font-semibold shadow-sm transition hover:shadow-md disabled:opacity-50"
                        >
                            Post entry
                        </button>
                        <span className={`text-sm ${balanced ? 'text-emerald-700 dark:text-emerald-400' : 'text-muted-foreground'}`}>
                            {balanced
                                ? 'Debits equal credits.'
                                : debit === 0 && credit === 0
                                  ? 'Enter the amounts.'
                                  : `Out of balance by ${Math.abs(debit - credit).toFixed(2)}.`}
                        </span>
                    </div>
                </form>
            )}
        </main>
    );
}

function Field({ label, error, className = '', children }: { label: string; error?: string; className?: string; children: ReactNode }) {
    return (
        <label className={`grid gap-1.5 text-sm ${className}`}>
            <span className="font-medium">{label}</span>
            {children}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}

function LineError({ message }: { message?: string }) {
    return message ? <span className="text-destructive mt-1 block text-xs">{message}</span> : null;
}
