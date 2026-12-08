import { ActionButton } from '@/components/erp/record-actions';
import CrudList from '@/components/hrm/crud-list';
import { Card, Select, StatusBadge, formatDate, type Options, type Paginated } from '@/components/hrm/ui';
import { router } from '@inertiajs/react';
import { Archive, CheckCircle2, CopyPlus, FileText } from 'lucide-react';
import { route } from 'ziggy-js';

type JobDescription = {
    id: number;
    version: number;
    status: 'draft' | 'published' | 'archived';
    purpose: string;
    key_duties: string[] | null;
    kpis: string[] | null;
    qualifications: string | null;
    experience_required: string | null;
    skills_required: string | null;
    reporting_line: string | null;
    published_at: string | null;
    updated_at: string;
    position: { id: number; code: string | null; name: string; department: { name: string } | null } | null;
    creator: { name: string } | null;
    acknowledgement: { staff: number; confirmed: number; waiting: string[] } | null;
};

type Props = {
    company: { name: string };
    descriptions: Paginated<JobDescription>;
    filters: { search: string; status: string };
    statusOptions: Options;
    positionOptions: { value: number; label: string }[];
    counts: { positions: number; covered: number; drafts: number };
    canManage: boolean;
};

const statusTone: Record<JobDescription['status'], string> = { draft: 'draft', published: 'active', archived: 'cancelled' };

export default function JobDescriptionsIndex(props: Props) {
    const act = (name: 'publish' | 'revise' | 'archive', record: JobDescription) =>
        router.post(route(`erp.hrm.organization.job-descriptions.${name}`, record.id), {}, { preserveScroll: true });
    const filterStatus = (status: string | number | boolean | null) =>
        router.get(
            route('erp.hrm.organization.job-descriptions.index'),
            { ...(props.filters.search ? { search: props.filters.search } : {}), ...(status ? { status } : {}) },
            { preserveState: true, replace: true },
        );
    const missing = Math.max(0, props.counts.positions - props.counts.covered);

    return (
        <CrudList
            title="Job descriptions"
            subtitle={`What each position does, in versions · ${props.company.name}`}
            noun="job description"
            records={props.descriptions}
            canManage={props.canManage}
            search={{ value: props.filters.search, url: route('erp.hrm.organization.job-descriptions.index') }}
            routes={{
                store: route('erp.hrm.organization.job-descriptions.store'),
                update: (id) => route('erp.hrm.organization.job-descriptions.update', id),
                destroy: (id) => route('erp.hrm.organization.job-descriptions.destroy', id),
            }}
            recordLabel={(d) => `the draft for ${d.position?.name ?? 'this position'}`}
            editable={(d) => d.status === 'draft'}
            defaults={{
                position_id: '',
                purpose: '',
                key_duties: '',
                kpis: '',
                qualifications: '',
                experience_required: '',
                skills_required: '',
                reporting_line: '',
            }}
            toForm={(d) => ({
                position_id: d.position?.id ?? '',
                purpose: d.purpose,
                key_duties: (d.key_duties ?? []).join('\n'),
                kpis: (d.kpis ?? []).join('\n'),
                qualifications: d.qualifications ?? '',
                experience_required: d.experience_required ?? '',
                skills_required: d.skills_required ?? '',
                reporting_line: d.reporting_line ?? '',
            })}
            fields={[
                { name: 'position_id', label: 'Position *', type: 'select', options: props.positionOptions, wide: true, createOnly: true, placeholder: '— Choose a position —' },
                { name: 'purpose', label: 'Purpose of the job *', type: 'textarea' },
                { name: 'key_duties', label: 'Key duties', type: 'textarea', hint: 'One duty per line.' },
                { name: 'kpis', label: 'How performance is measured', type: 'textarea', hint: 'One measure per line.' },
                { name: 'qualifications', label: 'Qualifications', type: 'textarea' },
                { name: 'experience_required', label: 'Experience required', type: 'textarea' },
                { name: 'skills_required', label: 'Skills required', type: 'textarea' },
                { name: 'reporting_line', label: 'Reports to', placeholder: 'Leave blank to use the position it reports to', wide: true },
            ]}
            headerActions={
                <div className="w-44">
                    <Select value={props.filters.status} onChange={filterStatus} options={props.statusOptions} placeholder="All versions" />
                </div>
            }
            columns={[
                {
                    label: 'Position',
                    render: (d) => (
                        <div>
                            <div className="font-medium">{d.position?.name ?? '—'}</div>
                            <div className="text-muted-foreground text-xs">
                                {[d.position?.code, d.position?.department?.name].filter(Boolean).join(' · ') || 'No department'}
                            </div>
                        </div>
                    ),
                },
                { label: 'Version', render: (d) => `v${d.version}` },
                { label: 'Status', render: (d) => <StatusBadge value={statusTone[d.status]} label={props.statusOptions[d.status] ?? d.status} /> },
                { label: 'Duties', render: (d) => (d.key_duties?.length ? `${d.key_duties.length}` : '—') },
                {
                    label: 'Read by staff',
                    render: (d) =>
                        d.acknowledgement ? (
                            d.acknowledgement.staff === 0 ? (
                                <span className="text-muted-foreground">Nobody in this position</span>
                            ) : (
                                <span title={d.acknowledgement.waiting.length ? `Not yet confirmed: ${d.acknowledgement.waiting.join(', ')}` : 'Everyone has confirmed'}>
                                    {d.acknowledgement.confirmed} of {d.acknowledgement.staff}
                                    {d.acknowledgement.waiting.length > 0 && (
                                        <span className="text-muted-foreground block max-w-56 truncate text-xs">Waiting: {d.acknowledgement.waiting.join(', ')}</span>
                                    )}
                                </span>
                            )
                        ) : (
                            <span className="text-muted-foreground">—</span>
                        ),
                },
                {
                    label: 'Published',
                    render: (d) => (d.published_at ? formatDate(d.published_at) : <span className="text-muted-foreground">Not yet</span>),
                },
            ]}
            extraActions={(d) => (
                <>
                    <ActionButton icon={FileText} label="PDF" tone="view" href={route('erp.hrm.organization.job-descriptions.pdf', d.id)} newTab />
                    {props.canManage && d.status === 'draft' && (
                        <ActionButton icon={CheckCircle2} label="Publish" tone="view" showLabel onClick={() => act('publish', d)} />
                    )}
                    {props.canManage && d.status !== 'draft' && (
                        <ActionButton icon={CopyPlus} label="New version" tone="neutral" onClick={() => act('revise', d)} />
                    )}
                    {props.canManage && d.status === 'published' && (
                        <ActionButton icon={Archive} label="Archive" tone="neutral" onClick={() => act('archive', d)} />
                    )}
                </>
            )}
        >
            <Card>
                <div className="grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <div className="text-muted-foreground text-xs tracking-wide uppercase">Positions with a description</div>
                        <div className="mt-1 text-2xl font-semibold">
                            {props.counts.covered} <span className="text-muted-foreground text-base font-normal">of {props.counts.positions}</span>
                        </div>
                    </div>
                    <div>
                        <div className="text-muted-foreground text-xs tracking-wide uppercase">Positions without one</div>
                        <div className="mt-1 text-2xl font-semibold">{missing}</div>
                    </div>
                    <div>
                        <div className="text-muted-foreground text-xs tracking-wide uppercase">Drafts in progress</div>
                        <div className="mt-1 text-2xl font-semibold">{props.counts.drafts}</div>
                    </div>
                </div>
                <p className="text-muted-foreground text-xs">
                    Write a draft, then publish it to make it the position's job description. To change a published one, start a new version: the
                    old one is archived when the new one is published. Staff in the position read and confirm the published description under Self
                    Service; each new version needs a new confirmation.
                </p>
            </Card>
        </CrudList>
    );
}
