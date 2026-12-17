import { money, PayBasisBadge } from '@/components/hrm/payroll';
import {
    Card,
    dangerButton,
    Empty,
    Field,
    inputClass,
    Page,
    personName,
    primaryButton,
    secondaryButton,
    Select,
    TextInput,
} from '@/components/hrm/ui';
import { useLiveSearch } from '@/hooks/use-live-search';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { route } from 'ziggy-js';

type PayComponent = { id: number; name: string; kind: string; calculation: string };
type Person = {
    id: number;
    employee_number: string;
    first_name: string;
    last_name: string;
    department: string | null;
    pay_basis: string;
    contract: { basic_salary: string; currency_code: string; pay_frequency: string | null; monthly: number } | null;
    components: { pay_component_id: number; amount: string }[];
};

type Props = {
    staff: Person[];
    components: PayComponent[];
    payBases: Record<string, string>;
    filters: { search?: string };
};

export default function PayrollStaff({ staff, components, payBases, filters }: Props) {
    const [query, setQuery] = useState(filters.search ?? '');
    const [open, setOpen] = useState<number | null>(null);
    useLiveSearch(query, () =>
        router.get(route('erp.hrm.payroll.staff'), query ? { search: query } : {}, { preserveState: true, preserveScroll: true }),
    );
    const byAttendance = staff.filter((s) => s.pay_basis === 'attendance').length;
    const noContract = staff.filter((s) => !s.contract).length;

    return (
        <Page
            title="Staff pay"
            subtitle="How each person is paid, and their allowances and deductions. Salaries come from their active contract."
            actions={
                <>
                    <Link href={route('erp.hrm.payroll.pay-rates')} className={secondaryButton}>
                        Grades and rates from a spreadsheet
                    </Link>
                    <Link href={route('erp.hrm.payroll.setup')} className={secondaryButton}>
                        Payroll setup
                    </Link>
                    <Link href={route('erp.hrm.payroll.runs.index')} className={secondaryButton}>
                        Pay runs
                    </Link>
                </>
            }
        >
            <Head title="Staff pay" />
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <input
                        type="search"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Search by name or number"
                        className={`${inputClass} max-w-sm`}
                        aria-label="Search staff"
                    />
                    <div className="text-muted-foreground text-sm">
                        {staff.length} staff · {byAttendance} paid by attendance · {staff.length - byAttendance} on a fixed salary
                        {noContract > 0 && ` · ${noContract} without an active contract (not paid)`}
                    </div>
                </div>
                {staff.length === 0 ? (
                    <Empty>No staff found.</Empty>
                ) : (
                    <ul className="divide-y">
                        {staff.map((person) => (
                            <li key={person.id} className="py-3">
                                <button
                                    type="button"
                                    onClick={() => setOpen(open === person.id ? null : person.id)}
                                    className="flex w-full flex-wrap items-center justify-between gap-3 text-left"
                                    aria-expanded={open === person.id}
                                >
                                    <span className="min-w-0">
                                        <span className="font-medium">{personName(person)}</span>
                                        <span className="text-muted-foreground ml-2 text-xs">
                                            {person.employee_number}
                                            {person.department && ` · ${person.department}`}
                                        </span>
                                    </span>
                                    <span className="flex flex-wrap items-center gap-3 text-sm">
                                        {person.contract ? (
                                            <span className="tabular-nums">
                                                {person.contract.currency_code} {money(person.contract.monthly)} / month
                                            </span>
                                        ) : (
                                            <span className="text-destructive text-xs">No active contract</span>
                                        )}
                                        <PayBasisBadge basis={person.pay_basis} />
                                        {person.components.length > 0 && (
                                            <span className="text-muted-foreground text-xs">
                                                {person.components.length} allowance{person.components.length === 1 ? '' : 's'}/deduction
                                                {person.components.length === 1 ? '' : 's'}
                                            </span>
                                        )}
                                    </span>
                                </button>
                                {open === person.id && (
                                    <Editor person={person} components={components} payBases={payBases} onDone={() => setOpen(null)} />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </Page>
    );
}

function Editor({
    person,
    components,
    payBases,
    onDone,
}: {
    person: Person;
    components: PayComponent[];
    payBases: Record<string, string>;
    onDone: () => void;
}) {
    const form = useForm({
        pay_basis: person.pay_basis,
        components: person.components.map((c) => ({ pay_component_id: String(c.pay_component_id), amount: String(Number(c.amount)) })),
    });
    const errors = form.errors as Record<string, string>;
    const unused = components.filter((c) => !form.data.components.some((row) => row.pay_component_id === String(c.id)));
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.hrm.payroll.staff.update', person.id), { preserveScroll: true, onSuccess: onDone });
    };
    const setRow = (i: number, key: 'pay_component_id' | 'amount', value: string) =>
        form.setData(
            'components',
            form.data.components.map((row, j) => (j === i ? { ...row, [key]: value } : row)),
        );

    return (
        <form onSubmit={submit} className="bg-muted/20 mt-3 space-y-4 rounded-xl border p-4">
            <Field label="Pay basis" error={errors.pay_basis} className="max-w-sm">
                <Select value={form.data.pay_basis} onChange={(v) => form.setData('pay_basis', v)} options={payBases} />
            </Field>
            <p className="text-muted-foreground -mt-2 text-xs">
                {form.data.pay_basis === 'attendance'
                    ? 'Overtime from the clock is paid and days marked absent are deducted.'
                    : 'Paid the full salary every month; clock-ins never change their pay.'}
            </p>

            <div className="space-y-2">
                <div className="text-sm font-medium">Allowances and deductions</div>
                {form.data.components.length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                {form.data.components.map((row, i) => {
                    const component = components.find((c) => String(c.id) === row.pay_component_id);
                    return (
                        <div key={i} className="grid items-end gap-2 sm:grid-cols-[2fr_1fr_auto]">
                            <Field label={i === 0 ? 'Item' : ''} error={errors[`components.${i}.pay_component_id`]}>
                                <Select
                                    value={row.pay_component_id}
                                    onChange={(v) => setRow(i, 'pay_component_id', v)}
                                    options={components
                                        .filter((c) => c === component || unused.includes(c))
                                        .map((c) => ({
                                            value: String(c.id),
                                            label: `${c.name} (${c.kind === 'earning' ? 'allowance' : 'deduction'})`,
                                        }))}
                                />
                            </Field>
                            <Field label={i === 0 ? 'Amount' : ''} error={errors[`components.${i}.amount`]}>
                                <TextInput
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={row.amount}
                                    onChange={(v) => setRow(i, 'amount', v)}
                                    placeholder={component?.calculation === 'percent' ? '% of basic' : 'per month'}
                                    required
                                />
                            </Field>
                            <button
                                type="button"
                                className={dangerButton}
                                aria-label="Remove"
                                onClick={() =>
                                    form.setData(
                                        'components',
                                        form.data.components.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </button>
                        </div>
                    );
                })}
                {unused.length > 0 ? (
                    <button
                        type="button"
                        className={secondaryButton}
                        onClick={() => form.setData('components', [...form.data.components, { pay_component_id: String(unused[0].id), amount: '' }])}
                    >
                        <Plus className="size-4" /> Add
                    </button>
                ) : (
                    components.length === 0 && (
                        <p className="text-muted-foreground text-xs">
                            Set up allowances and deductions under{' '}
                            <Link href={route('erp.hrm.payroll.setup')} className="underline">
                                Payroll setup
                            </Link>{' '}
                            first.
                        </p>
                    )
                )}
            </div>

            <div className="flex gap-2">
                <button type="submit" className={primaryButton} disabled={form.processing}>
                    Save
                </button>
                <button type="button" className={secondaryButton} onClick={onDone}>
                    Cancel
                </button>
            </div>
        </form>
    );
}
