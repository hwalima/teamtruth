import { Card, Detail, Empty, Page, formatDate, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { useForm } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { route } from 'ziggy-js';

type JobDescription = {
    id: number;
    version: number;
    purpose: string;
    key_duties: string[] | null;
    kpis: string[] | null;
    qualifications: string | null;
    experience_required: string | null;
    skills_required: string | null;
    reporting_line: string | null;
    published_at: string | null;
    position: {
        name: string;
        department: { name: string } | null;
        grade: { name: string } | null;
        reports_to: { name: string } | null;
    } | null;
};

type Props = {
    company: { name: string };
    hasEmployeeRecord: boolean;
    jobDescription: JobDescription | null;
    acknowledgedAt: string | null;
};

function List({ items }: { items: string[] | null }) {
    if (!items?.length) return <p className="text-muted-foreground text-sm">Not set.</p>;
    return (
        <ul className="list-disc space-y-1 pl-5 text-sm">
            {items.map((item, i) => (
                <li key={i}>{item}</li>
            ))}
        </ul>
    );
}

function Text({ value }: { value: string | null }) {
    return value ? <p className="text-sm whitespace-pre-line">{value}</p> : <p className="text-muted-foreground text-sm">Not set.</p>;
}

export default function MyJobDescription({ company, hasEmployeeRecord, jobDescription, acknowledgedAt }: Props) {
    const form = useForm({});
    const errors = form.errors as Record<string, string>;
    const jd = jobDescription;

    return (
        <Page
            title="My job description"
            subtitle={jd?.position ? `${jd.position.name} · version ${jd.version} · ${company.name}` : company.name}
            actions={
                <div className="flex flex-wrap gap-2">
                    {jd && (
                        <a href={route('erp.hrm.self-service.job-description.pdf')} target="_blank" rel="noopener" className={secondaryButton}>
                            PDF
                        </a>
                    )}
                    <a href={route('erp.hrm.self-service.index')} className={secondaryButton}>
                        Back
                    </a>
                </div>
            }
        >
            {!hasEmployeeRecord ? (
                <Empty>Your user is not linked to an employee record. Ask HR to link your employee file to your login.</Empty>
            ) : !jd ? (
                <Empty>There is no published job description for your position yet. HR will let you know when there is one.</Empty>
            ) : (
                <>
                    <Card>
                        <dl className="grid gap-4 sm:grid-cols-4">
                            <Detail label="Position" value={jd.position?.name} />
                            <Detail label="Department" value={jd.position?.department?.name} />
                            <Detail label="Grade" value={jd.position?.grade?.name} />
                            <Detail label="Reports to" value={jd.reporting_line || jd.position?.reports_to?.name} />
                        </dl>
                        <p className="text-muted-foreground text-xs">Published {formatDate(jd.published_at)}</p>
                    </Card>

                    <Card title="Purpose of the job">
                        <Text value={jd.purpose} />
                    </Card>
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Key duties">
                            <List items={jd.key_duties} />
                        </Card>
                        <Card title="How performance is measured">
                            <List items={jd.kpis} />
                        </Card>
                    </div>
                    <div className="grid gap-6 lg:grid-cols-3">
                        <Card title="Qualifications">
                            <Text value={jd.qualifications} />
                        </Card>
                        <Card title="Experience required">
                            <Text value={jd.experience_required} />
                        </Card>
                        <Card title="Skills required">
                            <Text value={jd.skills_required} />
                        </Card>
                    </div>

                    <Card title="Confirmation">
                        {acknowledgedAt ? (
                            <p className="inline-flex items-center gap-2 text-sm font-medium text-emerald-800 dark:text-emerald-300">
                                <CheckCircle2 className="size-4" aria-hidden />
                                You confirmed reading this job description on {formatDate(acknowledgedAt)}.
                            </p>
                        ) : (
                            <>
                                <p className="text-sm">
                                    By confirming, you tell HR that you have read this job description and understand what your position involves. If
                                    something is unclear or wrong, speak to your manager or HR before confirming.
                                </p>
                                <button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() =>
                                        form.post(route('erp.hrm.self-service.job-description.acknowledge', jd.id), { preserveScroll: true })
                                    }
                                    className={`${primaryButton} gap-1.5`}
                                >
                                    <CheckCircle2 className="size-4" aria-hidden /> I have read and understood it
                                </button>
                                {errors.record && <p className="text-destructive text-sm">{errors.record}</p>}
                            </>
                        )}
                    </Card>
                </>
            )}
        </Page>
    );
}
