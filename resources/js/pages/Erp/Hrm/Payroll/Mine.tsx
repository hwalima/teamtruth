import { money } from '@/components/hrm/payroll';
import { Card, Empty, Page } from '@/components/hrm/ui';
import { Head } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import { route } from 'ziggy-js';

type Props = {
    linked: boolean;
    payslips: { id: number; period_label: string; currency_code: string; gross: string; total_deductions: string; net: string }[];
};

export default function MyPayslips({ linked, payslips }: Props) {
    return (
        <Page title="My payslips" subtitle="Your payslips appear here once a pay run is approved.">
            <Head title="My payslips" />
            <Card>
                {!linked ? (
                    <Empty>Your login is not linked to an employee record yet. Ask HR to link it.</Empty>
                ) : payslips.length === 0 ? (
                    <Empty>No payslips yet.</Empty>
                ) : (
                    <ul className="divide-y">
                        {payslips.map((slip) => (
                            <li key={slip.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <div className="font-medium">{slip.period_label}</div>
                                    <div className="text-muted-foreground text-xs tabular-nums">
                                        Gross {slip.currency_code} {money(slip.gross)} · deductions {money(slip.total_deductions)}
                                    </div>
                                </div>
                                <div className="flex items-center gap-4">
                                    <span className="font-semibold tabular-nums">
                                        {slip.currency_code} {money(slip.net)}
                                    </span>
                                    <a
                                        href={route('erp.hrm.payroll.payslips.pdf', slip.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-primary inline-flex items-center gap-1 text-sm font-medium hover:underline"
                                    >
                                        <FileDown className="size-4" /> PDF
                                    </a>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </Page>
    );
}
