import { StatusTabs, readableDate, thClass, theadClass } from '@/components/erp/list-tools';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Upload } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Payment = { column: string; label: string; date: string; amount: number; undated: boolean };
type Line = {
    key: string;
    department: string;
    row: number;
    name: string;
    payments: Payment[];
    total: number;
    sheetTotal: number | null;
    match: 'exact' | 'likely' | 'none';
    account_id: number | null;
    suggestion: string | null;
};
type Account = { id: number; code: string | null; name: string; employer: string | null };
type OwedPreview = {
    type: 'owed';
    file: string;
    sheet: string;
    months: string[];
    employers: { name: string; people: number; total: number }[];
    people: number;
};
type Previous = { account_id: number; department: string; date: string; amount: number };
type PaymentsPreview = {
    type: 'payments';
    file: string;
    undated: string[];
    lines: Line[];
    accounts: Account[];
    replaces: number;
    previous: Previous[];
};
type Change = { added: { date: string; amount: number }[]; removed: Previous[] };

/**
 * Compares what this file would save with what the last import saved, per person and sheet, by date
 * and amount. A payment whose date or amount was corrected shows as one removed and one added.
 * Previous payments for a person and sheet that no line now covers come back as "gone".
 */
export function compareWithPrevious(
    lines: { key: string; department: string; payments: { date: string; amount: number }[] }[],
    accountFor: (key: string) => number | null,
    previous: Previous[],
): { changes: Record<string, Change>; gone: Previous[] } {
    const left = new Map<string, Map<string, Previous[]>>();
    previous.forEach((entry) => {
        const group = `${entry.account_id}|${entry.department}`;
        const byPayment = left.get(group) ?? new Map<string, Previous[]>();
        const key = `${entry.date}|${entry.amount.toFixed(2)}`;
        byPayment.set(key, [...(byPayment.get(key) ?? []), entry]);
        left.set(group, byPayment);
    });

    const changes: Record<string, Change> = {};
    const firstLine = new Map<string, string>();
    lines.forEach((line) => {
        const account = accountFor(line.key);
        if (!account) return;
        const group = `${account}|${line.department}`;
        if (!firstLine.has(group)) firstLine.set(group, line.key);
        const byPayment = left.get(group);
        const change: Change = { added: [], removed: [] };
        line.payments.forEach((payment) => {
            const same = byPayment?.get(`${payment.date}|${payment.amount.toFixed(2)}`);
            if (same && same.length > 0) same.pop();
            else change.added.push(payment);
        });
        changes[line.key] = change;
    });

    const gone: Previous[] = [];
    left.forEach((byPayment, group) => {
        const rest = [...byPayment.values()].flat().sort((a, b) => a.date.localeCompare(b.date));
        const key = firstLine.get(group);
        if (key) changes[key].removed.push(...rest);
        else gone.push(...rest);
    });

    return { changes, gone };
}
type Props = {
    company: { id: number; code: string; name: string };
    preview: OwedPreview | PaymentsPreview | null;
    accountCount: number;
    year: number;
};

const money = (amount: number) => amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const primaryButton =
    'bg-primary text-primary-foreground inline-flex min-h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold disabled:opacity-60';
const outlineButton = 'border-border/70 hover:bg-primary/10 inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-sm font-medium';

export default function WagesImport({ company, preview, accountCount, year }: Props) {
    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header>
                <Link href={route('erp.hrm.wages.index')} className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline">
                    <ArrowLeft className="size-4" /> Salaries owed
                </Link>
                <h1 className="mt-2 text-2xl font-semibold">Import salary spreadsheets</h1>
                <p className="text-muted-foreground mt-1 text-sm">
                    {company.name}. First the amounts owed, then the payments. Nothing is saved until you check it and confirm. Everyone brought in is
                    also put on the staff list, in their department.
                </p>
            </header>
            {preview === null && <UploadForms accountCount={accountCount} year={year} />}
            {preview?.type === 'owed' && <OwedReview preview={preview} />}
            {preview?.type === 'payments' && <PaymentsReview preview={preview} />}
        </main>
    );
}

function UploadForms({ accountCount, year }: { accountCount: number; year: number }) {
    const errors = usePage().props.errors as Record<string, string>;
    return (
        <>
            {errors.file && <p className="text-destructive rounded-xl border border-current/30 p-3 text-sm">{errors.file}</p>}
            <div className="grid gap-4 md:grid-cols-2">
                <UploadCard
                    type="owed"
                    step="1"
                    title="Amounts owed"
                    body="The salary workbook: one row per person with their ID, name and employer, and one column per month (such as Jun 2026). Importing again replaces the amounts from the last import."
                    year={year}
                />
                <UploadCard
                    type="payments"
                    step="2"
                    title="Payments made"
                    body="The payments workbook: one sheet per department, one row per person and one column per payment date. Names are matched to the people from step 1; you check the matches before saving. Importing again replaces the payments from the last import."
                    year={year}
                    disabled={accountCount === 0}
                />
            </div>
        </>
    );
}

function UploadCard({
    type,
    step,
    title,
    body,
    year,
    disabled,
}: {
    type: string;
    step: string;
    title: string;
    body: string;
    year: number;
    disabled?: boolean;
}) {
    const form = useForm<{ type: string; file: File | null; year: number }>({ type, file: null, year });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.hrm.wages.import.upload'), { forceFormData: true });
    };
    return (
        <form onSubmit={submit} className={`bg-card/70 space-y-3 rounded-xl border p-5 ${disabled ? 'opacity-60' : ''}`}>
            <p className="text-primary text-xs font-semibold tracking-wide uppercase">Step {step}</p>
            <h2 className="text-lg font-semibold">{title}</h2>
            <p className="text-muted-foreground text-sm">{body}</p>
            {disabled && <p className="text-sm font-medium">Import the amounts owed first.</p>}
            <input
                type="file"
                accept=".xlsx,.xls"
                required
                disabled={disabled}
                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                className="block w-full text-sm"
            />
            {type === 'payments' && (
                <label className="flex items-center gap-2 text-sm">
                    Year for headings with no year, like “13 - 24 Aug”
                    <input
                        type="number"
                        min={2000}
                        max={2100}
                        value={form.data.year}
                        onChange={(e) => form.setData('year', Number(e.target.value))}
                        className="border-input w-24 rounded-lg border px-2 py-1"
                    />
                </label>
            )}
            <button type="submit" disabled={disabled || form.processing || !form.data.file} className={primaryButton}>
                <Upload className="size-4" /> {form.processing ? 'Reading…' : 'Read the file'}
            </button>
        </form>
    );
}

function CancelButton() {
    return (
        <button type="button" onClick={() => router.post(route('erp.hrm.wages.import.cancel'))} className={outlineButton}>
            Cancel
        </button>
    );
}

function OwedReview({ preview }: { preview: OwedPreview }) {
    const form = useForm<{ employers: string[] }>({ employers: preview.employers.map((employer) => employer.name) });
    const toggle = (name: string) =>
        form.setData(
            'employers',
            form.data.employers.includes(name) ? form.data.employers.filter((n) => n !== name) : [...form.data.employers, name],
        );
    const chosen = preview.employers.filter((employer) => form.data.employers.includes(employer.name));

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(route('erp.hrm.wages.import.commit'));
            }}
            className="space-y-4"
        >
            <section className="bg-card/70 rounded-xl border p-5">
                <h2 className="text-lg font-semibold">Amounts owed in {preview.file}</h2>
                <p className="text-muted-foreground mt-1 text-sm">
                    Sheet “{preview.sheet}”: {preview.people} people, months {preview.months.join(', ')}. Tick the employers to bring in.
                </p>
                <div className="mt-4 divide-y rounded-xl border">
                    {preview.employers.map((employer) => (
                        <label key={employer.name} className="flex cursor-pointer items-center gap-3 px-4 py-3 text-sm">
                            <input type="checkbox" checked={form.data.employers.includes(employer.name)} onChange={() => toggle(employer.name)} />
                            <span className="flex-1 font-medium">{employer.name}</span>
                            <span className="text-muted-foreground">{employer.people} people</span>
                            <span className="w-32 text-right tabular-nums">{money(employer.total)}</span>
                        </label>
                    ))}
                </div>
                {form.errors.employers && <p className="text-destructive mt-2 text-sm">{form.errors.employers}</p>}
                <p className="mt-3 text-sm">
                    Bringing in <strong>{chosen.reduce((sum, e) => sum + e.people, 0)}</strong> people owed{' '}
                    <strong>{money(chosen.reduce((sum, e) => sum + e.total, 0))}</strong>. Check this against the sheet's total column.
                </p>
            </section>
            <div className="flex gap-2">
                <button type="submit" disabled={form.processing || form.data.employers.length === 0} className={primaryButton}>
                    Save amounts owed
                </button>
                <CancelButton />
            </div>
        </form>
    );
}

type Filter = 'changes' | 'check' | 'skipped' | 'all';

function PaymentsReview({ preview }: { preview: PaymentsPreview }) {
    const initial = useMemo(
        () => Object.fromEntries(preview.lines.map((line) => [line.key, line.account_id ? String(line.account_id) : ''])),
        [preview.lines],
    );
    const [choices, setChoices] = useState<Record<string, string>>(initial);
    const [skipColumns, setSkipColumns] = useState<string[]>([]);
    const firstImport = preview.previous.length === 0;
    const [filter, setFilter] = useState<Filter>(firstImport ? 'check' : 'changes');
    const [saving, setSaving] = useState(false);

    const mismatch = (line: Line) => line.sheetTotal !== null && Math.abs(line.sheetTotal - line.total) > 0.01;
    // The same person chosen twice on one sheet is worth a second look.
    const repeated = useMemo(() => {
        const seen = new Map<string, number>();
        preview.lines.forEach((line) => {
            const id = choices[line.key];
            if (id) seen.set(`${line.department}|${id}`, (seen.get(`${line.department}|${id}`) ?? 0) + 1);
        });
        return seen;
    }, [choices, preview.lines]);
    const isRepeated = (line: Line) => !!choices[line.key] && (repeated.get(`${line.department}|${choices[line.key]}`) ?? 0) > 1;
    const needsLook = (line: Line) => line.match !== 'exact' || mismatch(line) || isRepeated(line) || line.payments.some((p) => p.undated);

    const countedPayments = (line: Line) => line.payments.filter((p) => !skipColumns.includes(`${line.department} column ${p.column}`));
    const counted = (line: Line) => countedPayments(line).reduce((sum, p) => sum + p.amount, 0);
    const { changes, gone } = useMemo(
        () =>
            compareWithPrevious(
                preview.lines.map((line) => ({ ...line, payments: countedPayments(line) })),
                (key) => (choices[key] ? Number(choices[key]) : null),
                preview.previous,
            ),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [preview.lines, preview.previous, choices, skipColumns],
    );
    const changed = (line: Line) =>
        !firstImport && !!changes[line.key] && (changes[line.key].added.length > 0 || changes[line.key].removed.length > 0);
    const allAdded = Object.values(changes).flatMap((change) => change.added);
    const allRemoved = [...Object.values(changes).flatMap((change) => change.removed), ...gone];
    const goneByPerson = gone.reduce<Record<string, Previous[]>>((groups, entry) => {
        const key = `${entry.account_id}|${entry.department}`;
        return { ...groups, [key]: [...(groups[key] ?? []), entry] };
    }, {});
    const kept = preview.lines.filter((line) => choices[line.key]);
    const skipped = preview.lines.filter((line) => !choices[line.key]);
    const shown = preview.lines.filter((line) =>
        filter === 'all' ? true : filter === 'skipped' ? !choices[line.key] : filter === 'changes' ? changed(line) : needsLook(line),
    );
    const accountLabel = (id: number) => preview.accounts.find((account) => account.id === id)?.name ?? `Person ${id}`;
    const accountName = (id: string) => preview.accounts.find((account) => String(account.id) === id);

    const save = () => {
        setSaving(true);
        router.post(
            route('erp.hrm.wages.import.commit'),
            { choices: Object.fromEntries(Object.entries(choices).map(([key, id]) => [key, id ? Number(id) : null])), skip_columns: skipColumns },
            { onFinish: () => setSaving(false) },
        );
    };

    return (
        <div className="space-y-4">
            <section className="bg-card/70 space-y-3 rounded-xl border p-5">
                <h2 className="text-lg font-semibold">Payments in {preview.file}</h2>
                <div className="grid gap-3 text-sm sm:grid-cols-3">
                    <p>
                        <strong>{kept.length}</strong> names matched, paid{' '}
                        <strong>{money(kept.reduce((sum, line) => sum + counted(line), 0))}</strong>
                    </p>
                    <p>
                        <strong>{skipped.length}</strong> left out, paid {money(skipped.reduce((sum, line) => sum + counted(line), 0))}
                    </p>
                    <p className="text-muted-foreground">
                        {preview.replaces > 0 ? `Replaces the ${preview.replaces} payments from the last import.` : 'First payments import.'} Payments
                        recorded by hand stay.
                    </p>
                </div>
                {!firstImport && (
                    <div className="border-primary/30 bg-primary/5 rounded-xl border p-3 text-sm">
                        <p className="font-medium">Since the last import</p>
                        <p className="mt-1">
                            <strong>{allAdded.length}</strong> new payments, <strong>{money(allAdded.reduce((sum, p) => sum + p.amount, 0))}</strong>
                            {allAdded.length > 0 && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    (dated{' '}
                                    {[...new Set(allAdded.map((p) => p.date))]
                                        .sort()
                                        .map((date) => readableDate(date))
                                        .join(', ')}
                                    )
                                </span>
                            )}
                            .{' '}
                            {allRemoved.length > 0 ? (
                                <>
                                    <strong>{allRemoved.length}</strong> earlier payments, {money(allRemoved.reduce((sum, p) => sum + p.amount, 0))},
                                    are no longer on the sheet as they were: changed, moved or removed.
                                </>
                            ) : (
                                'Every earlier payment is still on the sheet.'
                            )}
                        </p>
                        {gone.length > 0 && (
                            <ul className="text-muted-foreground mt-2 list-disc space-y-0.5 pl-5 text-xs">
                                {Object.entries(goneByPerson).map(([key, entries]) => (
                                    <li key={key}>
                                        {accountLabel(entries[0].account_id)}, {entries[0].department || 'no sheet'}: no line on this file now;{' '}
                                        {entries.map((p) => `${readableDate(p.date)} ${money(p.amount)}`).join(', ')} would be removed
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
                {preview.undated.length > 0 && (
                    <div className="rounded-xl border border-amber-500/40 bg-amber-500/5 p-3 text-sm">
                        <p className="flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4 text-amber-600" /> Columns with amounts but no date heading
                        </p>
                        <p className="text-muted-foreground mt-1">They are dated with the column before. Untick any that are not payments.</p>
                        <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1">
                            {preview.undated.map((column) => (
                                <label key={column} className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={!skipColumns.includes(column)}
                                        onChange={() => setSkipColumns((s) => (s.includes(column) ? s.filter((c) => c !== column) : [...s, column]))}
                                    />
                                    {column}
                                </label>
                            ))}
                        </div>
                    </div>
                )}
            </section>

            <StatusTabs<Filter>
                tabs={[
                    ...(firstImport ? [] : [{ key: 'changes' as Filter, label: 'New or changed', count: preview.lines.filter(changed).length }]),
                    { key: 'check', label: 'Needs a look', count: preview.lines.filter(needsLook).length },
                    { key: 'skipped', label: 'Left out', count: skipped.length },
                    { key: 'all', label: 'All names', count: preview.lines.length },
                ]}
                active={filter}
                onChange={setFilter}
            />

            <section className="bg-card/70 overflow-x-auto rounded-xl border">
                <table className="w-full min-w-[880px] text-sm">
                    <thead className={theadClass}>
                        <tr>
                            <th className={thClass}>On the sheet</th>
                            <th className={thClass}>Person it is paid to</th>
                            <th className={`${thClass} text-right`}>Paid</th>
                            <th className={thClass}>Notes</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {shown.length === 0 && (
                            <tr>
                                <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                    Nothing here.
                                </td>
                            </tr>
                        )}
                        {shown.map((line) => {
                            const chosen = choices[line.key] ? accountName(choices[line.key]) : undefined;
                            return (
                                <tr key={line.key} className={choices[line.key] ? '' : 'bg-muted/30'}>
                                    <td className="px-4 py-2.5">
                                        <div className="font-medium">{line.name}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {line.department}, row {line.row} · {line.payments.length} payments
                                        </div>
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <select
                                            aria-label={`Person for ${line.name}`}
                                            value={choices[line.key]}
                                            onChange={(e) => setChoices((c) => ({ ...c, [line.key]: e.target.value }))}
                                            className="border-input bg-background/70 w-full max-w-xs rounded-lg border px-2 py-1.5"
                                        >
                                            <option value="">— Leave out —</option>
                                            {preview.accounts.map((account) => (
                                                <option key={account.id} value={account.id}>
                                                    {account.name}
                                                    {account.code ? ` (${account.code})` : ''}
                                                </option>
                                            ))}
                                        </select>
                                        {chosen?.employer && <div className="text-muted-foreground mt-0.5 text-xs">{chosen.employer}</div>}
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums">{money(counted(line))}</td>
                                    <td className="space-y-0.5 px-4 py-2.5 text-xs">
                                        {changed(line) && changes[line.key].added.length > 0 && (
                                            <p className="font-medium text-emerald-700 dark:text-emerald-400">
                                                New: {changes[line.key].added.map((p) => `${readableDate(p.date)} ${money(p.amount)}`).join(', ')}
                                            </p>
                                        )}
                                        {changed(line) && changes[line.key].removed.length > 0 && (
                                            <p className="text-amber-700 dark:text-amber-400">
                                                No longer on the sheet:{' '}
                                                {changes[line.key].removed.map((p) => `${readableDate(p.date)} ${money(p.amount)}`).join(', ')}
                                            </p>
                                        )}
                                        {line.match === 'likely' && (
                                            <p className="text-amber-700 dark:text-amber-400">Close spelling: {line.suggestion}</p>
                                        )}
                                        {line.match === 'none' && <p className="text-muted-foreground">No one with this name</p>}
                                        {mismatch(line) && (
                                            <p className="text-amber-700 dark:text-amber-400">
                                                The sheet's total says {money(line.sheetTotal ?? 0)}; the cells add up to {money(line.total)}
                                            </p>
                                        )}
                                        {isRepeated(line) && (
                                            <p className="text-amber-700 dark:text-amber-400">Same person chosen twice on this sheet</p>
                                        )}
                                        {line.payments.some((p) => p.undated) && (
                                            <p className="text-muted-foreground">Has a payment under a blank heading</p>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </section>

            <div className="flex gap-2">
                <button type="button" onClick={save} disabled={saving} className={primaryButton}>
                    {saving ? 'Saving…' : `Save ${kept.length} people's payments`}
                </button>
                <CancelButton />
            </div>
        </div>
    );
}
