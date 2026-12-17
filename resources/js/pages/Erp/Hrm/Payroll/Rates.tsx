import { money } from '@/components/hrm/payroll';
import { Card, Field, inputClass, Page, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import { route } from 'ziggy-js';

type Current = {
    grade: string | null;
    salary: number | null;
    frequency: string | null;
    currency: string | null;
    pay_basis: string;
    contract: boolean;
};
type Row = {
    row: number;
    name: string;
    grade: string;
    code: string;
    level: number;
    rate: number | null;
    match: 'exact' | 'likely' | 'several' | 'none' | 'clash';
    employee_id: number | null;
    current: Current | null;
};
type Employee = { id: number; name: string; number: string; current: Current };
type Props = {
    preview: { file: string; warnings: string[]; rows: Row[] } | null;
    employees: Employee[];
    currency: string;
    today: string;
};

const matchText: Record<Row['match'], [string, string]> = {
    exact: ['Matched', 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'],
    likely: ['Close spelling, check', 'bg-amber-500/10 text-amber-700 dark:text-amber-400'],
    several: ['Several people with this name, pick one', 'bg-rose-500/10 text-rose-700 dark:text-rose-400'],
    clash: ['Same person as another row, pick one', 'bg-rose-500/10 text-rose-700 dark:text-rose-400'],
    none: ['Not found, pick or leave out', 'bg-rose-500/10 text-rose-700 dark:text-rose-400'],
};

export default function PayrollRates({ preview, employees, currency, today }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const upload = useForm<{ file: File | null }>({ file: null });
    const [startsOn, setStartsOn] = useState(today);
    const [choices, setChoices] = useState<Record<number, string>>(() =>
        Object.fromEntries((preview?.rows ?? []).map((r) => [r.row, r.employee_id ? String(r.employee_id) : ''])),
    );
    const [busy, setBusy] = useState(false);
    const byId = useMemo(() => new Map(employees.map((e) => [String(e.id), e])), [employees]);

    const send = (event: FormEvent) => {
        event.preventDefault();
        upload.post(route('erp.hrm.payroll.pay-rates.upload'), { forceFormData: true });
    };

    if (!preview) {
        return (
            <Page
                title="Grades and pay rates"
                subtitle="Put people on their grade and a flat monthly salary from a spreadsheet."
                actions={
                    <Link href={route('erp.hrm.payroll.staff')} className={secondaryButton}>
                        Staff pay
                    </Link>
                }
            >
                <Head title="Grades and pay rates" />
                <Card>
                    <form onSubmit={send} className="flex flex-wrap items-end gap-4">
                        <Field label="Spreadsheet (.xlsx, .xls or .csv)" error={upload.errors.file ?? errors.file} className="flex-1">
                            <input
                                type="file"
                                accept=".xlsx,.xls,.csv"
                                required
                                onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                className={`${inputClass} py-2`}
                            />
                        </Field>
                        <button type="submit" disabled={upload.processing || !upload.data.file} className={primaryButton}>
                            Read the file
                        </button>
                    </form>
                    <ul className="text-muted-foreground list-disc space-y-1.5 pl-5 text-sm">
                        <li>
                            A block per grade: a row with <strong>Grade</strong> and the grade number, a row with <strong>Rate</strong> and the
                            monthly amount, then the names on that grade.
                        </li>
                        <li>
                            A one-word heading on its own (for example "Management" or "Students") starts a group where each person has their own
                            amount on their row, with their own grade name beside it if they have one (for example "Official").
                        </li>
                        <li>"Employee Name" header rows and "Total" rows are skipped. Nothing is saved until you confirm.</li>
                    </ul>
                </Card>
            </Page>
        );
    }

    const chosen = Object.values(choices).filter(Boolean);
    const duplicates = new Set(chosen.filter((id, i) => chosen.indexOf(id) !== i));
    const changed = preview.rows.filter((r) => {
        const e = choices[r.row] ? byId.get(choices[r.row]) : null;
        return (
            e && (e.current.grade !== r.grade || e.current.salary !== r.rate || e.current.frequency !== 'monthly' || e.current.pay_basis !== 'fixed')
        );
    }).length;
    const newContracts = preview.rows.filter((r) => choices[r.row] && !byId.get(choices[r.row])?.current.contract).length;
    const grades = Array.from(new Map(preview.rows.map((r) => [r.code, r])).values());

    const confirm = () =>
        router.post(
            route('erp.hrm.payroll.pay-rates.confirm'),
            { starts_on: startsOn, choices },
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <Page
            title="Grades and pay rates"
            subtitle={preview.file}
            actions={
                <button type="button" onClick={() => router.delete(route('erp.hrm.payroll.pay-rates.cancel'))} className={secondaryButton}>
                    Choose another file
                </button>
            }
        >
            <Head title="Grades and pay rates" />
            <Card>
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="text-sm">
                        <p className="text-lg font-semibold">
                            {chosen.length} of {preview.rows.length} people matched · {changed} will change
                        </p>
                        <p className="text-muted-foreground">
                            Each matched person is put on their grade, paid a fixed monthly salary in {currency}, and their active contract gets the
                            new amount.
                            {newContracts > 0 && ` ${newContracts} have no active contract; one is created for them.`}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-end gap-2">
                        {newContracts > 0 && (
                            <Field label="New contracts start on">
                                <input type="date" value={startsOn} onChange={(e) => setStartsOn(e.target.value)} className={inputClass} />
                            </Field>
                        )}
                        <button
                            type="button"
                            onClick={confirm}
                            disabled={busy || duplicates.size > 0 || chosen.length === 0}
                            className={primaryButton}
                        >
                            Apply to {chosen.length} people
                        </button>
                    </div>
                </div>
                {(errors.choices || duplicates.size > 0) && (
                    <p className="text-destructive text-sm">{errors.choices ?? 'The same person is picked for more than one row.'}</p>
                )}
                <div className="flex flex-wrap gap-2 text-xs">
                    {grades.map((g) => (
                        <span key={g.code} className="bg-muted rounded-full px-2.5 py-1">
                            {g.grade}
                            {g.code.startsWith('G') && g.rate !== null ? ` · ${money(g.rate)}` : ''}
                        </span>
                    ))}
                </div>
            </Card>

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
                <table className="w-full min-w-[960px] text-sm">
                    <thead className="bg-muted/40 text-muted-foreground text-left text-xs tracking-wide uppercase">
                        <tr>
                            <th className="px-4 py-3 font-medium">On the sheet</th>
                            <th className="px-4 py-3 font-medium">Grade</th>
                            <th className="px-4 py-3 text-right font-medium">New monthly</th>
                            <th className="px-4 py-3 font-medium">Person in the system</th>
                            <th className="px-4 py-3 font-medium">Now</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {preview.rows.map((r) => {
                            const picked = choices[r.row] ? byId.get(choices[r.row]) : undefined;
                            const [label, className]: [string, string] = !picked
                                ? r.employee_id
                                    ? ['Left out', 'bg-muted text-muted-foreground']
                                    : matchText[r.match]
                                : String(r.employee_id) === choices[r.row]
                                  ? matchText[r.match]
                                  : ['Picked by you', 'bg-sky-500/10 text-sky-700 dark:text-sky-400'];
                            const now = picked?.current;
                            return (
                                <tr key={r.row} className={duplicates.has(choices[r.row]) ? 'bg-rose-500/5' : ''}>
                                    <td className="px-4 py-2.5 font-medium">{r.name}</td>
                                    <td className="px-4 py-2.5">{r.grade}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums">{r.rate !== null ? money(r.rate) : '—'}</td>
                                    <td className="px-4 py-2.5">
                                        <select
                                            value={choices[r.row] ?? ''}
                                            onChange={(e) => setChoices({ ...choices, [r.row]: e.target.value })}
                                            className={`${inputClass} min-w-56`}
                                            aria-label={`Person for ${r.name}`}
                                        >
                                            <option value="">Leave out</option>
                                            {employees.map((e) => (
                                                <option key={e.id} value={e.id}>
                                                    {e.name} · {e.number}
                                                </option>
                                            ))}
                                        </select>
                                        <span className={`mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${className}`}>{label}</span>
                                    </td>
                                    <td className="text-muted-foreground px-4 py-2.5 text-xs">
                                        {now ? (
                                            <>
                                                {now.grade ?? 'No grade'} ·{' '}
                                                {now.contract
                                                    ? `${now.currency} ${money(now.salary ?? 0)} ${now.frequency ?? ''}`
                                                    : 'no active contract'}
                                                {now.pay_basis === 'attendance' && ' · paid by attendance'}
                                            </>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </Page>
    );
}
