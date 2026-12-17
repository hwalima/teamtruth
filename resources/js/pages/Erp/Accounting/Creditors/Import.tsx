import { inputClass, money } from '@/components/erp/creditors';
import { readableDate, thClass, theadClass } from '@/components/erp/list-tools';
import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, FileSpreadsheet } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type PreviewRow = {
    name: string;
    category: string;
    service: string | null;
    project: string | null;
    currency: string;
    owed: number;
    paid: number;
    balance: number;
    due: string | null;
    notes: string | null;
    payments: number;
    instalments: number;
    exists: boolean;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    preview: { file: string; warnings: string[]; creditors: PreviewRow[] } | null;
    today: string;
};

const card = 'bg-card/70 rounded-2xl border p-5';

export default function CreditorsImport({ company, preview, today }: Props) {
    const upload = useForm<{ file: File | null }>({ file: null });
    const [asAt, setAsAt] = useState(today);
    const [busy, setBusy] = useState(false);
    const send = (event: FormEvent) => {
        event.preventDefault();
        upload.post(route('erp.accounting.creditors.import.upload'), { forceFormData: true });
    };
    const confirm = () =>
        router.post(
            route('erp.accounting.creditors.import.confirm'),
            { as_at: asAt },
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );
    const cancel = () => router.delete(route('erp.accounting.creditors.import.cancel'));

    const groups = preview ? Array.from(new Set(preview.creditors.map((c) => c.category))) : [];
    const total = (rows: PreviewRow[], key: 'owed' | 'paid' | 'balance') =>
        rows.filter((r) => r.currency === company.default_currency).reduce((sum, r) => sum + r[key], 0);

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <Link
                href={route('erp.accounting.creditors.index')}
                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
            >
                <ArrowLeft className="size-4" /> Creditors
            </Link>
            <header>
                <h1 className="text-3xl font-bold tracking-tight">Import creditors</h1>
                <p className="text-muted-foreground mt-1 max-w-3xl text-sm">
                    Upload your creditors list as a spreadsheet. You will see what was read before anything is saved. Creditors are matched by name:
                    importing again replaces what the last import recorded for them, and payments typed in by hand stay.
                </p>
            </header>

            {!preview && (
                <>
                    <form onSubmit={send} className={`${card} flex flex-wrap items-end gap-4`}>
                        <label className="grid flex-1 gap-1 text-sm">
                            <span>Spreadsheet (.xlsx, .xls or .csv)</span>
                            <input
                                type="file"
                                accept=".xlsx,.xls,.csv"
                                required
                                onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                className={`${inputClass} py-2`}
                            />
                            {upload.errors.file && <span className="text-destructive text-xs">{upload.errors.file}</span>}
                        </label>
                        <button
                            type="submit"
                            disabled={upload.processing || !upload.data.file}
                            className="bg-primary text-primary-foreground min-h-10 rounded-xl px-5 text-sm font-semibold disabled:opacity-60"
                        >
                            Read the file
                        </button>
                    </form>
                    <section className={card}>
                        <h2 className="flex items-center gap-2 font-semibold">
                            <FileSpreadsheet className="text-primary size-4" /> What the file should look like
                        </h2>
                        <ul className="text-muted-foreground mt-3 list-disc space-y-1.5 pl-5 text-sm">
                            <li>
                                A header row with <strong>Creditor Name</strong> and <strong>Total Owed</strong>. Also read when present: Nature of
                                Service, Date(s) Service Provided, Project, Currency, Total Paid, Balance Owing (checked), Next Due Date, Notes and
                                Terms.
                            </li>
                            <li>
                                Groups: a <strong>Group</strong> column, or a heading row on its own (for example "Service Providers", "Loans") above
                                its creditors. Rows starting with "Total" or "Grand total" are skipped.
                            </li>
                            <li>
                                Instalment plans: <strong>Instalments</strong> and <strong>First Instalment Due</strong> columns make equal monthly
                                instalments of the Total Owed, or add an <strong>Instalments</strong> sheet (Creditor, No., Due Date, Amount).
                            </li>
                            <li>
                                Dated payments: a <strong>Payments</strong> sheet (Creditor, Date, Reference, Note, Amount). Without it, Total Paid is
                                recorded as one payment on the "as at" date.
                            </li>
                        </ul>
                    </section>
                </>
            )}

            {preview && (
                <>
                    <section className={`${card} flex flex-wrap items-end justify-between gap-4`}>
                        <div>
                            <p className="text-muted-foreground text-sm">{preview.file}</p>
                            <p className="text-lg font-semibold">
                                {preview.creditors.length} creditors · {company.default_currency} {money(total(preview.creditors, 'balance'))} owing
                            </p>
                            <p className="text-muted-foreground text-sm">
                                {preview.creditors.filter((c) => !c.exists).length} new, {preview.creditors.filter((c) => c.exists).length} already on
                                the list
                            </p>
                        </div>
                        <div className="flex flex-wrap items-end gap-2">
                            <label className="grid gap-1 text-sm">
                                <span>Amounts as at</span>
                                <input type="date" value={asAt} onChange={(e) => setAsAt(e.target.value)} className={inputClass} />
                            </label>
                            <button type="button" onClick={cancel} className="min-h-10 rounded-xl border px-4 text-sm">
                                Choose another file
                            </button>
                            <button
                                type="button"
                                onClick={confirm}
                                disabled={busy}
                                className="bg-primary text-primary-foreground min-h-10 rounded-xl px-5 text-sm font-semibold disabled:opacity-60"
                            >
                                Import {preview.creditors.length} creditors
                            </button>
                        </div>
                    </section>

                    {preview.warnings.length > 0 && (
                        <section className="rounded-2xl border border-amber-300/60 bg-amber-50 p-4 text-sm dark:border-amber-500/30 dark:bg-amber-500/10">
                            <p className="flex items-center gap-2 font-semibold text-amber-800 dark:text-amber-200">
                                <AlertTriangle className="size-4" /> Check these
                            </p>
                            <ul className="mt-2 list-disc space-y-1 pl-5">
                                {preview.warnings.map((w) => (
                                    <li key={w}>{w}</li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <div className="bg-card/70 overflow-x-auto rounded-2xl border">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead className={theadClass}>
                                <tr>
                                    <th className={thClass}>Creditor</th>
                                    <th className={thClass}>Nature of service</th>
                                    <th className={`${thClass} text-right`}>Total owed</th>
                                    <th className={`${thClass} text-right`}>Total paid</th>
                                    <th className={`${thClass} text-right`}>Balance</th>
                                    <th className={thClass}>Next due</th>
                                    <th className={thClass}>Plan / payments</th>
                                    <th className={thClass}>Notes</th>
                                </tr>
                            </thead>
                            {groups.map((group) => {
                                const rows = preview.creditors.filter((c) => c.category === group);
                                return (
                                    <tbody key={group} className="divide-y border-b">
                                        <tr className="bg-primary/5">
                                            <th colSpan={8} className="px-4 py-2 text-left font-semibold">
                                                {group}
                                            </th>
                                        </tr>
                                        {rows.map((c) => (
                                            <tr key={c.name}>
                                                <td className="px-4 py-2">
                                                    <span className="font-medium">{c.name}</span>
                                                    {!c.exists && (
                                                        <span className="bg-primary/10 text-primary ml-2 rounded-full px-1.5 py-0.5 text-[10px] font-medium">
                                                            New
                                                        </span>
                                                    )}
                                                    {c.project && <span className="text-muted-foreground block text-xs">{c.project}</span>}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-2">{c.service}</td>
                                                <td className="px-4 py-2 text-right tabular-nums">
                                                    {c.currency !== company.default_currency && `${c.currency} `}
                                                    {money(c.owed)}
                                                </td>
                                                <td className="px-4 py-2 text-right tabular-nums">{money(c.paid)}</td>
                                                <td className="px-4 py-2 text-right font-semibold tabular-nums">{money(c.balance)}</td>
                                                <td className="px-4 py-2 whitespace-nowrap">{c.due ? readableDate(c.due) : '—'}</td>
                                                <td className="text-muted-foreground px-4 py-2 text-xs">
                                                    {[c.instalments ? `${c.instalments} instalments` : '', c.payments ? `${c.payments} payments` : '']
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-2 text-xs">{c.notes}</td>
                                            </tr>
                                        ))}
                                        <tr className="bg-muted/30 font-semibold">
                                            <td className="px-4 py-2">Total</td>
                                            <td />
                                            <td className="px-4 py-2 text-right tabular-nums">{money(total(rows, 'owed'))}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{money(total(rows, 'paid'))}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{money(total(rows, 'balance'))}</td>
                                            <td colSpan={3} />
                                        </tr>
                                    </tbody>
                                );
                            })}
                        </table>
                    </div>
                </>
            )}
        </main>
    );
}
