import { money, PayBasisBadge, PayRunBadge } from '@/components/hrm/payroll';
import { Card, dangerButton, Field, Page, primaryButton, secondaryButton, TextInput } from '@/components/hrm/ui';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BookCheck, ChevronDown, CircleAlert, FileDown, RefreshCw, Send, Trash2 } from 'lucide-react';
import { type FormEvent, Fragment, useState } from 'react';
import { route } from 'ziggy-js';

type Line = { kind: 'earning' | 'deduction' | 'employer'; code: string; label: string; amount: string };
type Slip = {
    id: number;
    employee_id: number;
    snapshot: { name?: string; employee_number?: string; department?: string | null };
    pay_basis: string;
    basic_salary: string;
    basic_paid: string;
    hourly_rate: string;
    daily_rate: string;
    days_employed: number;
    days_in_period: number;
    clocked_overtime_hours: string;
    clocked_absent_days: number;
    overtime_hours: string | null;
    absent_days: string | null;
    adjustment_note: string | null;
    gross: string;
    taxable: string;
    total_deductions: string;
    net: string;
    employer_cost: string;
    lines: Line[];
};

type Props = {
    run: {
        id: number;
        number: string;
        period: string;
        period_label: string;
        currency_code: string;
        status: string;
        staff_count: number;
        gross_total: string;
        deductions_total: string;
        net_total: string;
        employer_total: string;
        notes: string | null;
        preparer: string | null;
        calculated_at: string | null;
        submitted_at: string | null;
        approved_at: string | null;
        posted_at: string | null;
        journal_entry: string | null;
        approval_id: number | null;
    };
    payslips: Slip[];
    statuses: Record<string, string>;
    blockers: string[];
    settings: { overtime_multiplier: string; deduct_absences: boolean };
    readyToPost: boolean;
    canManage: boolean;
    canFinance: boolean;
};

const hoursText = (v: string | number | null) => Number(v ?? 0).toLocaleString(undefined, { maximumFractionDigits: 2 });

export default function PayRunShow({ run, payslips, statuses, blockers, readyToPost, canManage, canFinance }: Props) {
    const [open, setOpen] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const editable = ['draft', 'returned'].includes(run.status);
    const act = (name: string, confirmText?: string) => {
        if (confirmText && !confirm(confirmText)) return;
        router.post(route(name, run.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };
    const remove = () => {
        if (confirm(`Delete the ${run.period_label} ${run.currency_code} pay run?`)) router.delete(route('erp.hrm.payroll.runs.destroy', run.id));
    };
    const cur = run.currency_code;

    return (
        <Page
            title={`Pay run · ${run.period_label} · ${cur}`}
            subtitle={
                <span className="inline-flex flex-wrap items-center gap-2">
                    <PayRunBadge status={run.status} statuses={statuses} /> {run.number}
                    {run.preparer && ` · prepared by ${run.preparer}`}
                    {run.journal_entry && ` · posted as ${run.journal_entry}`}
                </span>
            }
            actions={
                <>
                    <Link href={route('erp.hrm.payroll.runs.index')} className={secondaryButton}>
                        All pay runs
                    </Link>
                    {run.approval_id && (
                        <Link href={route('erp.approvals.show', run.approval_id)} className={secondaryButton}>
                            Approval
                        </Link>
                    )}
                    {canManage && editable && (
                        <>
                            <button type="button" className={secondaryButton} disabled={busy} onClick={() => act('erp.hrm.payroll.runs.recalculate')}>
                                <RefreshCw className="size-4" /> Work out again
                            </button>
                            <button
                                type="button"
                                className={primaryButton}
                                disabled={busy || blockers.length > 0}
                                onClick={() => act('erp.hrm.payroll.runs.submit', 'Send this pay run for approval? It is worked out again first.')}
                            >
                                <Send className="mr-1.5 size-4" /> Send for approval
                            </button>
                        </>
                    )}
                    {canManage && ['draft', 'returned', 'rejected', 'cancelled'].includes(run.status) && (
                        <button type="button" className={dangerButton} onClick={remove} aria-label="Delete pay run">
                            <Trash2 className="size-4" />
                        </button>
                    )}
                    {canFinance && run.status === 'approved' && (
                        <button
                            type="button"
                            className={primaryButton}
                            disabled={busy || !readyToPost}
                            title={readyToPost ? undefined : 'Choose the payroll journal and accounts under Payroll setup first'}
                            onClick={() => act('erp.hrm.payroll.runs.post', 'Post this pay run to the books?')}
                        >
                            <BookCheck className="mr-1.5 size-4" /> Post to the books
                        </button>
                    )}
                </>
            }
        >
            <Head title={`Pay run ${run.period_label}`} />

            {errors.run && <div className="border-destructive/40 bg-destructive/10 text-destructive rounded-xl border p-4 text-sm">{errors.run}</div>}
            {editable && blockers.length > 0 && (
                <div className="space-y-1 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                    <div className="flex items-center gap-2 font-medium">
                        <CircleAlert className="size-4" /> This pay run cannot go for approval yet
                    </div>
                    <ul className="list-disc pl-5">
                        {blockers.map((b) => (
                            <li key={b}>{b}</li>
                        ))}
                    </ul>
                    <Link href={route('erp.hrm.payroll.setup')} className="inline-block pt-1 font-semibold underline">
                        Go to Payroll setup
                    </Link>
                </div>
            )}
            {canFinance && run.status === 'approved' && !readyToPost && (
                <div className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                    Choose the payroll journal and ledger accounts under Payroll setup before posting.
                </div>
            )}

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                {[
                    ['Staff', String(run.staff_count)],
                    ['Gross pay', `${cur} ${money(run.gross_total)}`],
                    ['Deductions', `${cur} ${money(run.deductions_total)}`],
                    ['Net pay', `${cur} ${money(run.net_total)}`],
                    ['Employer contributions', `${cur} ${money(run.employer_total)}`],
                ].map(([label, value]) => (
                    <div key={label} className="bg-card/70 rounded-2xl border p-4">
                        <div className="text-muted-foreground text-xs">{label}</div>
                        <div className="mt-1 text-lg font-semibold tabular-nums">{value}</div>
                    </div>
                ))}
            </div>
            {run.notes && <p className="text-muted-foreground text-sm">Note: {run.notes}</p>}

            <Card title="Payslips">
                <div className="overflow-x-auto">
                    <table className="w-full text-sm tabular-nums">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-2 pr-3">Person</th>
                                <th className="py-2 pr-3">Basis</th>
                                <th className="py-2 pr-3 text-right">Basic</th>
                                <th className="py-2 pr-3 text-right">Overtime h</th>
                                <th className="py-2 pr-3 text-right">Absent days</th>
                                <th className="py-2 pr-3 text-right">Gross</th>
                                <th className="py-2 pr-3 text-right">Deductions</th>
                                <th className="py-2 pr-3 text-right">Net</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {payslips.map((slip) => {
                                const byClock = slip.pay_basis === 'attendance';
                                const overtime = slip.overtime_hours ?? slip.clocked_overtime_hours;
                                const absent = slip.absent_days ?? slip.clocked_absent_days;
                                return (
                                    <Fragment key={slip.id}>
                                        <tr className="hover:bg-muted/30">
                                            <td className="py-2.5 pr-3">
                                                <button
                                                    type="button"
                                                    className="flex items-center gap-1.5 text-left font-medium"
                                                    onClick={() => setOpen(open === slip.id ? null : slip.id)}
                                                    aria-expanded={open === slip.id}
                                                >
                                                    <ChevronDown className={`size-4 transition ${open === slip.id ? '' : '-rotate-90'}`} />
                                                    {slip.snapshot.name}
                                                </button>
                                                <div className="text-muted-foreground ml-[22px] text-xs">{slip.snapshot.employee_number}</div>
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <PayBasisBadge basis={slip.pay_basis} />
                                            </td>
                                            <td className="py-2.5 pr-3 text-right">{money(slip.basic_paid)}</td>
                                            <td className="py-2.5 pr-3 text-right">
                                                {byClock ? hoursText(overtime) : '—'}
                                                {slip.overtime_hours !== null && <span className="text-primary ml-0.5">*</span>}
                                            </td>
                                            <td className="py-2.5 pr-3 text-right">
                                                {byClock ? hoursText(absent) : '—'}
                                                {slip.absent_days !== null && <span className="text-primary ml-0.5">*</span>}
                                            </td>
                                            <td className="py-2.5 pr-3 text-right">{money(slip.gross)}</td>
                                            <td className="py-2.5 pr-3 text-right">{money(slip.total_deductions)}</td>
                                            <td className={`py-2.5 pr-3 text-right font-semibold ${Number(slip.net) < 0 ? 'text-destructive' : ''}`}>
                                                {money(slip.net)}
                                            </td>
                                            <td className="py-2.5 text-right">
                                                <a
                                                    href={route('erp.hrm.payroll.payslips.pdf', slip.id)}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="text-muted-foreground hover:text-foreground inline-flex p-1"
                                                    aria-label={`Payslip PDF for ${slip.snapshot.name}`}
                                                >
                                                    <FileDown className="size-4" />
                                                </a>
                                            </td>
                                        </tr>
                                        {open === slip.id && (
                                            <tr>
                                                <td colSpan={9} className="bg-muted/20 p-4">
                                                    <SlipDetail slip={slip} cur={cur} canAdjust={canManage && editable && byClock} />
                                                </td>
                                            </tr>
                                        )}
                                    </Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
                {payslips.some((s) => s.overtime_hours !== null || s.absent_days !== null) && (
                    <p className="text-muted-foreground text-xs">* changed by HR from what the clock shows.</p>
                )}
            </Card>
        </Page>
    );
}

function SlipDetail({ slip, cur, canAdjust }: { slip: Slip; cur: string; canAdjust: boolean }) {
    const groups: [string, Line['kind']][] = [
        ['Earnings', 'earning'],
        ['Deductions', 'deduction'],
        ['Employer contributions', 'employer'],
    ];
    return (
        <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
            <div className="grid gap-4 sm:grid-cols-3">
                {groups.map(([title, kind]) => {
                    const lines = slip.lines.filter((l) => l.kind === kind);
                    return (
                        <div key={kind}>
                            <div className="text-muted-foreground mb-1 text-xs font-semibold uppercase">{title}</div>
                            {lines.length === 0 ? (
                                <div className="text-muted-foreground text-sm">None</div>
                            ) : (
                                <dl className="space-y-1 text-sm">
                                    {lines.map((l, i) => (
                                        <div key={i} className="flex justify-between gap-3">
                                            <dt>{l.label}</dt>
                                            <dd className="tabular-nums">{money(l.amount)}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </div>
                    );
                })}
                <div className="text-muted-foreground text-xs sm:col-span-3">
                    Contract salary {cur} {money(slip.basic_salary)} / month · hourly {money(slip.hourly_rate)} · daily {money(slip.daily_rate)} ·
                    taxable pay {money(slip.taxable)}
                    {slip.days_employed < slip.days_in_period && ` · employed ${slip.days_employed} of ${slip.days_in_period} days`}
                    {slip.adjustment_note && ` · HR note: ${slip.adjustment_note}`}
                </div>
            </div>
            {canAdjust ? (
                <Adjust slip={slip} />
            ) : (
                slip.pay_basis === 'fixed' && <p className="text-muted-foreground text-sm">Fixed salary: clock-ins do not change this pay.</p>
            )}
        </div>
    );
}

function Adjust({ slip }: { slip: Slip }) {
    const form = useForm({
        overtime_hours: slip.overtime_hours ?? '',
        absent_days: slip.absent_days ?? '',
        adjustment_note: slip.adjustment_note ?? '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((d) => ({
            overtime_hours: d.overtime_hours === '' ? null : d.overtime_hours,
            absent_days: d.absent_days === '' ? null : d.absent_days,
            adjustment_note: d.adjustment_note || null,
        }));
        form.put(route('erp.hrm.payroll.payslips.adjust', slip.id), { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="space-y-3 rounded-xl border p-3">
            <div className="text-sm font-medium">Change what the clock shows</div>
            <div className="grid grid-cols-2 gap-2">
                <Field label={`Overtime h (clock: ${hoursText(slip.clocked_overtime_hours)})`} error={form.errors.overtime_hours}>
                    <TextInput
                        type="number"
                        step="0.25"
                        min="0"
                        value={form.data.overtime_hours}
                        onChange={(v) => form.setData('overtime_hours', v)}
                    />
                </Field>
                <Field label={`Absent days (clock: ${slip.clocked_absent_days})`} error={form.errors.absent_days}>
                    <TextInput type="number" step="0.5" min="0" value={form.data.absent_days} onChange={(v) => form.setData('absent_days', v)} />
                </Field>
            </div>
            <Field label="Reason" error={form.errors.adjustment_note}>
                <TextInput
                    value={form.data.adjustment_note}
                    onChange={(v) => form.setData('adjustment_note', v)}
                    placeholder="e.g. Approved overtime sheet"
                />
            </Field>
            <p className="text-muted-foreground text-xs">Leave a box empty to use the clock.</p>
            <button type="submit" className={primaryButton} disabled={form.processing}>
                Save and work out again
            </button>
        </form>
    );
}
