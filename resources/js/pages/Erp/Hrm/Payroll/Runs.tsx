import { money, PayRunBadge } from '@/components/hrm/payroll';
import { Card, Empty, Field, Page, primaryButton, secondaryButton, Select, TextInput } from '@/components/hrm/ui';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Run = {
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
    preparer: string | null;
};

type Props = {
    runs: Run[];
    statuses: Record<string, string>;
    currencies: string[];
    defaultMonth: string;
    canManage: boolean;
};

export default function PayRuns({ runs, statuses, currencies, defaultMonth, canManage }: Props) {
    const form = useForm({ period: defaultMonth, currency_code: currencies[0] ?? 'USD', notes: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.hrm.payroll.runs.store'));
    };

    return (
        <Page
            title="Pay runs"
            subtitle="One pay run per month for each currency staff are paid in."
            actions={
                <>
                    {canManage && (
                        <Link href={route('erp.hrm.payroll.staff')} className={secondaryButton}>
                            Staff pay
                        </Link>
                    )}
                    <Link href={route('erp.hrm.payroll.setup')} className={secondaryButton}>
                        Payroll setup
                    </Link>
                </>
            }
        >
            <Head title="Pay runs" />
            {canManage && (
                <Card title="Start a pay run">
                    <form onSubmit={submit} className="grid items-end gap-3 sm:grid-cols-4">
                        <Field label="Month" error={form.errors.period}>
                            <TextInput type="month" value={form.data.period} onChange={(v) => form.setData('period', v)} required />
                        </Field>
                        <Field label="Currency" error={form.errors.currency_code}>
                            <Select
                                value={form.data.currency_code}
                                onChange={(v) => form.setData('currency_code', v)}
                                options={currencies.map((c) => ({ value: c, label: c }))}
                            />
                        </Field>
                        <Field label="Note (optional)" error={form.errors.notes}>
                            <TextInput value={form.data.notes} onChange={(v) => form.setData('notes', v)} />
                        </Field>
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {form.processing ? 'Working it out…' : 'Work out pay'}
                        </button>
                    </form>
                    <p className="text-muted-foreground text-xs">
                        Everyone whose active contract is in this currency is included, from their contract, pay details and (for staff paid by
                        attendance) the month&apos;s clock-ins.
                    </p>
                </Card>
            )}
            <Card title="All pay runs">
                {runs.length === 0 ? (
                    <Empty>No pay runs yet.</Empty>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm tabular-nums">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="py-2 pr-3">Month</th>
                                    <th className="py-2 pr-3">Number</th>
                                    <th className="py-2 pr-3">Status</th>
                                    <th className="py-2 pr-3 text-right">Staff</th>
                                    <th className="py-2 pr-3 text-right">Gross</th>
                                    <th className="py-2 pr-3 text-right">Net pay</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {runs.map((run) => (
                                    <tr key={run.id} className="hover:bg-muted/30">
                                        <td className="py-2.5 pr-3">
                                            <Link
                                                href={route('erp.hrm.payroll.runs.show', run.id)}
                                                className="text-primary font-medium hover:underline"
                                            >
                                                {run.period_label} · {run.currency_code}
                                            </Link>
                                        </td>
                                        <td className="text-muted-foreground py-2.5 pr-3 text-xs">{run.number}</td>
                                        <td className="py-2.5 pr-3">
                                            <PayRunBadge status={run.status} statuses={statuses} />
                                        </td>
                                        <td className="py-2.5 pr-3 text-right">{run.staff_count}</td>
                                        <td className="py-2.5 pr-3 text-right">{money(run.gross_total)}</td>
                                        <td className="py-2.5 pr-3 text-right font-medium">{money(run.net_total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
        </Page>
    );
}
