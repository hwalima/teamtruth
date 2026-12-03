import { money } from '@/components/hrm/payroll';
import { Card, Checkbox, Empty, Field, Page, Select, TextInput, dangerButton, formatDate, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CircleAlert, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { route } from 'ziggy-js';

type Component = { id: number; name: string; kind: string; calculation: string; taxable: boolean; is_active: boolean; assignments_count: number };
type Band = { lower: string; upper: string | null; rate: string; deduct: string };
type TaxTable = { currency_code: string; effective_from: string; bands: Band[] };
type Rate = { id: number; code: string; currency_code: string; value: string; effective_from: string };
type Account = { id: number; code: string; name: string; account_type: string };

type Props = {
    company: { name: string };
    settings: Record<string, string | number | boolean | null>;
    accountFields: Record<string, string>;
    accounts: Account[];
    journals: { id: number; code: string; name: string }[];
    components: Component[];
    kinds: Record<string, string>;
    calculations: Record<string, string>;
    taxTables: TaxTable[];
    rates: Rate[];
    rateCodes: Record<string, { label: string; unit: 'percent' | 'amount'; required: boolean }>;
    currencies: string[];
    missing: Record<string, string[]>;
    canManage: boolean;
    canFinance: boolean;
};

const today = () => new Date().toISOString().slice(0, 10);

export default function PayrollSetup(props: Props) {
    const gaps = Object.entries(props.missing).filter(([, list]) => list.length > 0);
    return (
        <Page
            title="Payroll setup"
            subtitle={`Pay rules, allowances and deductions, tax tables and statutory rates for ${props.company.name}`}
            actions={
                <>
                    {props.canManage && (
                        <Link href={route('erp.hrm.payroll.staff')} className={secondaryButton}>
                            Staff pay
                        </Link>
                    )}
                    <Link href={route('erp.hrm.payroll.runs.index')} className={secondaryButton}>
                        Pay runs
                    </Link>
                </>
            }
        >
            <Head title="Payroll setup" />
            {gaps.length > 0 && (
                <div className="space-y-1 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                    <div className="flex items-center gap-2 font-medium">
                        <CircleAlert className="size-4" /> Pay runs cannot be approved until Finance enters:
                    </div>
                    {gaps.map(([currency, list]) => (
                        <div key={currency}>{list.join(' · ')}</div>
                    ))}
                </div>
            )}
            <Rules {...props} />
            <Components {...props} />
            <TaxTables {...props} />
            <Rates {...props} />
            <Accounts {...props} />
        </Page>
    );
}

function Rules({ settings, canManage }: Props) {
    const form = useForm({ overtime_multiplier: String(settings.overtime_multiplier ?? '1.5'), deduct_absences: Boolean(settings.deduct_absences) });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('erp.hrm.payroll.settings.update'), { preserveScroll: true });
    };
    return (
        <Card title="Pay rules">
            <p className="text-muted-foreground text-sm">
                These apply only to staff marked <strong>paid by attendance</strong>. Staff on a fixed salary are paid their full salary whatever the
                clock says.
            </p>
            <form onSubmit={submit} className="grid items-end gap-4 sm:grid-cols-3">
                <Field label="Overtime pay (× hourly rate)" error={form.errors.overtime_multiplier}>
                    <TextInput
                        type="number"
                        step="0.05"
                        min="1"
                        value={form.data.overtime_multiplier}
                        onChange={(v) => form.setData('overtime_multiplier', v)}
                        disabled={!canManage}
                    />
                </Field>
                <div className="pb-3">
                    <Checkbox
                        label="Deduct days marked absent (daily rate)"
                        checked={form.data.deduct_absences}
                        onChange={(v) => canManage && form.setData('deduct_absences', v)}
                    />
                </div>
                {canManage && (
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        Save rules
                    </button>
                )}
            </form>
            <p className="text-muted-foreground text-xs">
                Hourly rate = monthly salary × 12 ÷ 52 ÷ contract hours per week. Daily rate = monthly salary ÷ working days in the month on the
                person&apos;s shift. HR can change anyone&apos;s overtime hours or absent days on a pay run before it goes for approval.
            </p>
        </Card>
    );
}

function Components({ components, kinds, calculations, canManage }: Props) {
    const blank = { name: '', kind: 'earning', calculation: 'fixed', taxable: true, is_active: true };
    const [editing, setEditing] = useState<number | null>(null);
    const form = useForm(blank);
    const done = () => {
        setEditing(null);
        form.setData(blank);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: done };
        if (editing) form.put(route('erp.hrm.payroll.components.update', editing), options);
        else form.post(route('erp.hrm.payroll.components.store'), options);
    };
    const remove = (component: Component) => {
        if (confirm(`Remove ${component.name}? It comes off everyone's pay from the next pay run worked out.`)) {
            router.delete(route('erp.hrm.payroll.components.destroy', component.id), { preserveScroll: true });
        }
    };

    return (
        <Card title="Allowances and deductions">
            {components.length === 0 ? (
                <Empty>No allowances or deductions yet. Add the ones you use, e.g. a housing allowance or a union subscription.</Empty>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-2 pr-3">Name</th>
                                <th className="py-2 pr-3">Type</th>
                                <th className="py-2 pr-3">Worked out as</th>
                                <th className="py-2 pr-3">Tax</th>
                                <th className="py-2 pr-3">Staff</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {components.map((c) => (
                                <tr key={c.id} className={c.is_active ? '' : 'opacity-60'}>
                                    <td className="py-2 pr-3 font-medium">
                                        {c.name}
                                        {!c.is_active && ' (off)'}
                                    </td>
                                    <td className="py-2 pr-3">{c.kind === 'earning' ? 'Allowance' : 'Deduction'}</td>
                                    <td className="py-2 pr-3">{calculations[c.calculation]}</td>
                                    <td className="py-2 pr-3">
                                        {c.kind === 'earning' ? (c.taxable ? 'Taxable' : 'Tax-free') : c.taxable ? 'After tax' : 'Before tax'}
                                    </td>
                                    <td className="py-2 pr-3">{c.assignments_count}</td>
                                    <td className="py-2 text-right whitespace-nowrap">
                                        {canManage && (
                                            <>
                                                <button
                                                    type="button"
                                                    className="text-muted-foreground hover:text-foreground p-1"
                                                    aria-label={`Edit ${c.name}`}
                                                    onClick={() => {
                                                        setEditing(c.id);
                                                        form.setData({
                                                            name: c.name,
                                                            kind: c.kind,
                                                            calculation: c.calculation,
                                                            taxable: c.taxable,
                                                            is_active: c.is_active,
                                                        });
                                                    }}
                                                >
                                                    <Pencil className="size-4" />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="text-destructive p-1"
                                                    aria-label={`Remove ${c.name}`}
                                                    onClick={() => remove(c)}
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {canManage && (
                <form onSubmit={submit} className="grid items-end gap-3 border-t pt-4 sm:grid-cols-6">
                    <h3 className="text-sm font-semibold sm:col-span-6">{editing ? 'Edit' : 'Add an allowance or deduction'}</h3>
                    <Field label="Name" error={form.errors.name} className="sm:col-span-2">
                        <TextInput value={form.data.name} onChange={(v) => form.setData('name', v)} placeholder="e.g. Housing allowance" required />
                    </Field>
                    <Field label="Type" error={form.errors.kind}>
                        <Select value={form.data.kind} onChange={(v) => form.setData('kind', v)} options={kinds} />
                    </Field>
                    <Field label="Worked out as" error={form.errors.calculation}>
                        <Select value={form.data.calculation} onChange={(v) => form.setData('calculation', v)} options={calculations} />
                    </Field>
                    <div className="space-y-2 pb-1 sm:col-span-2">
                        <Checkbox
                            label={form.data.kind === 'earning' ? 'Taxable' : 'Taken after tax (untick for pension-type deductions)'}
                            checked={form.data.taxable}
                            onChange={(v) => form.setData('taxable', v)}
                        />
                        <Checkbox label="In use" checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
                    </div>
                    <div className="flex gap-2 sm:col-span-6">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {editing ? 'Save' : 'Add'}
                        </button>
                        {editing && (
                            <button type="button" className={secondaryButton} onClick={done}>
                                Cancel
                            </button>
                        )}
                    </div>
                </form>
            )}
        </Card>
    );
}

function TaxTables({ taxTables, currencies, canFinance }: Props) {
    const blankBand: Band = { lower: '', upper: '', rate: '', deduct: '' };
    const form = useForm<{ currency_code: string; effective_from: string; bands: Band[] }>({
        currency_code: currencies[0] ?? 'USD',
        effective_from: today(),
        bands: [{ ...blankBand }],
    });
    const [open, setOpen] = useState(false);
    const setBand = (i: number, key: keyof Band, value: string) =>
        form.setData(
            'bands',
            form.data.bands.map((b, j) => (j === i ? { ...b, [key]: value } : b)),
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, bands: data.bands.map((b) => ({ ...b, upper: b.upper === '' ? null : b.upper })) }));
        form.post(route('erp.hrm.payroll.tax-tables.store'), { preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    const edit = (table: TaxTable) => {
        form.setData({
            currency_code: table.currency_code,
            effective_from: table.effective_from,
            bands: table.bands.map((b) => ({
                lower: String(b.lower),
                upper: b.upper === null ? '' : String(b.upper),
                rate: String(b.rate),
                deduct: String(b.deduct),
            })),
        });
        setOpen(true);
    };
    const remove = (table: TaxTable) => {
        if (confirm(`Remove the ${table.currency_code} PAYE table from ${formatDate(table.effective_from)}?`)) {
            router.delete(route('erp.hrm.payroll.tax-tables.destroy'), {
                data: { currency_code: table.currency_code, effective_from: table.effective_from },
                preserveScroll: true,
            });
        }
    };
    const errors = form.errors as Record<string, string>;

    return (
        <Card
            title="PAYE tax tables (monthly)"
            actions={
                canFinance &&
                !open && (
                    <button
                        type="button"
                        className={secondaryButton}
                        onClick={() => {
                            form.setData({ currency_code: currencies[0] ?? 'USD', effective_from: today(), bands: [{ ...blankBand }] });
                            setOpen(true);
                        }}
                    >
                        <Plus className="size-4" /> New table
                    </button>
                )
            }
        >
            <p className="text-muted-foreground text-sm">
                Enter each band as published: monthly income from / to, the rate, and the amount to deduct. PAYE = income × rate − deduct. A pay run
                uses the latest table that took effect on or before the month end. Nothing is filled in for you.
            </p>
            {taxTables.length === 0 && !open && <Empty>No PAYE table yet.</Empty>}
            <div className="grid gap-4 lg:grid-cols-2">
                {taxTables.map((table) => (
                    <div key={`${table.currency_code}${table.effective_from}`} className="bg-background/50 rounded-xl border p-4">
                        <div className="flex items-center justify-between gap-2">
                            <div className="font-medium">
                                {table.currency_code} · from {formatDate(table.effective_from)}
                            </div>
                            {canFinance && (
                                <div className="flex gap-1">
                                    <button type="button" className="text-muted-foreground p-1" aria-label="Edit table" onClick={() => edit(table)}>
                                        <Pencil className="size-4" />
                                    </button>
                                    <button type="button" className="text-destructive p-1" aria-label="Remove table" onClick={() => remove(table)}>
                                        <Trash2 className="size-4" />
                                    </button>
                                </div>
                            )}
                        </div>
                        <table className="mt-2 w-full text-sm tabular-nums">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="py-1">From</th>
                                    <th className="py-1">To</th>
                                    <th className="py-1 text-right">Rate</th>
                                    <th className="py-1 text-right">Deduct</th>
                                </tr>
                            </thead>
                            <tbody>
                                {table.bands.map((b, i) => (
                                    <tr key={i} className="border-t">
                                        <td className="py-1">{money(b.lower)}</td>
                                        <td className="py-1">{b.upper === null ? 'and above' : money(b.upper)}</td>
                                        <td className="py-1 text-right">{Number(b.rate)}%</td>
                                        <td className="py-1 text-right">{money(b.deduct)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ))}
            </div>
            {open && canFinance && (
                <form onSubmit={submit} className="space-y-3 border-t pt-4">
                    <div className="grid gap-3 sm:grid-cols-4">
                        <Field label="Currency" error={errors.currency_code}>
                            <Select
                                value={form.data.currency_code}
                                onChange={(v) => form.setData('currency_code', v)}
                                options={currencies.map((c) => ({ value: c, label: c }))}
                            />
                        </Field>
                        <Field label="Takes effect" error={errors.effective_from}>
                            <TextInput type="date" value={form.data.effective_from} onChange={(v) => form.setData('effective_from', v)} required />
                        </Field>
                    </div>
                    {form.data.bands.map((band, i) => (
                        <div key={i} className="grid items-end gap-2 sm:grid-cols-[1fr_1fr_1fr_1fr_auto]">
                            <Field label={i === 0 ? 'From' : ''} error={errors[`bands.${i}.lower`]}>
                                <TextInput type="number" step="0.01" min="0" value={band.lower} onChange={(v) => setBand(i, 'lower', v)} required />
                            </Field>
                            <Field label={i === 0 ? 'To (blank = and above)' : ''} error={errors[`bands.${i}.upper`]}>
                                <TextInput type="number" step="0.01" min="0" value={band.upper ?? ''} onChange={(v) => setBand(i, 'upper', v)} />
                            </Field>
                            <Field label={i === 0 ? 'Rate %' : ''} error={errors[`bands.${i}.rate`]}>
                                <TextInput
                                    type="number"
                                    step="0.0001"
                                    min="0"
                                    max="100"
                                    value={band.rate}
                                    onChange={(v) => setBand(i, 'rate', v)}
                                    required
                                />
                            </Field>
                            <Field label={i === 0 ? 'Deduct' : ''} error={errors[`bands.${i}.deduct`]}>
                                <TextInput type="number" step="0.01" min="0" value={band.deduct} onChange={(v) => setBand(i, 'deduct', v)} />
                            </Field>
                            <button
                                type="button"
                                className={dangerButton}
                                aria-label="Remove band"
                                onClick={() =>
                                    form.setData(
                                        'bands',
                                        form.data.bands.filter((_, j) => j !== i),
                                    )
                                }
                                disabled={form.data.bands.length === 1}
                            >
                                <Trash2 className="size-4" />
                            </button>
                        </div>
                    ))}
                    {errors.bands && <p className="text-destructive text-xs">{errors.bands}</p>}
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={secondaryButton}
                            onClick={() => form.setData('bands', [...form.data.bands, { ...blankBand }])}
                        >
                            <Plus className="size-4" /> Add band
                        </button>
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            Save table
                        </button>
                        <button type="button" className={secondaryButton} onClick={() => setOpen(false)}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}
        </Card>
    );
}

function Rates({ rates, rateCodes, currencies, canFinance }: Props) {
    const form = useForm({ code: Object.keys(rateCodes)[0], currency_code: currencies[0] ?? 'USD', effective_from: today(), value: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.hrm.payroll.rates.store'), { preserveScroll: true, onSuccess: () => form.setData('value', '') });
    };
    const unit = rateCodes[form.data.code]?.unit;

    return (
        <Card title="Statutory rates">
            <p className="text-muted-foreground text-sm">
                One line per rate, currency and start date; a new line takes over from its start date. Required before approval:{' '}
                {Object.values(rateCodes)
                    .filter((r) => r.required)
                    .map((r) => r.label.split(' (')[0])
                    .join(', ')}
                . Enter 0 if a rate does not apply to you.
            </p>
            {rates.length === 0 ? (
                <Empty>No statutory rates yet.</Empty>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm tabular-nums">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-2 pr-3">Rate</th>
                                <th className="py-2 pr-3">Currency</th>
                                <th className="py-2 pr-3">From</th>
                                <th className="py-2 pr-3 text-right">Value</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rates.map((r) => (
                                <tr key={r.id}>
                                    <td className="py-2 pr-3">{rateCodes[r.code]?.label ?? r.code}</td>
                                    <td className="py-2 pr-3">{r.currency_code}</td>
                                    <td className="py-2 pr-3">{formatDate(r.effective_from)}</td>
                                    <td className="py-2 pr-3 text-right">
                                        {rateCodes[r.code]?.unit === 'amount' ? money(r.value) : `${Number(r.value)}%`}
                                    </td>
                                    <td className="py-2 text-right">
                                        {canFinance && (
                                            <button
                                                type="button"
                                                className="text-destructive p-1"
                                                aria-label="Remove rate"
                                                onClick={() =>
                                                    confirm('Remove this rate?') &&
                                                    router.delete(route('erp.hrm.payroll.rates.destroy', r.id), { preserveScroll: true })
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {canFinance && (
                <form onSubmit={submit} className="grid items-end gap-3 border-t pt-4 sm:grid-cols-5">
                    <Field label="Rate" error={form.errors.code} className="sm:col-span-2">
                        <Select
                            value={form.data.code}
                            onChange={(v) => form.setData('code', v)}
                            options={Object.entries(rateCodes).map(([value, r]) => ({ value, label: r.label }))}
                        />
                    </Field>
                    <Field label="Currency" error={form.errors.currency_code}>
                        <Select
                            value={form.data.currency_code}
                            onChange={(v) => form.setData('currency_code', v)}
                            options={currencies.map((c) => ({ value: c, label: c }))}
                        />
                    </Field>
                    <Field label="From" error={form.errors.effective_from}>
                        <TextInput type="date" value={form.data.effective_from} onChange={(v) => form.setData('effective_from', v)} required />
                    </Field>
                    <Field label={unit === 'amount' ? 'Amount' : 'Rate %'} error={form.errors.value}>
                        <TextInput type="number" step="0.0001" min="0" value={form.data.value} onChange={(v) => form.setData('value', v)} required />
                    </Field>
                    <div className="sm:col-span-5">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            Save rate
                        </button>
                    </div>
                </form>
            )}
        </Card>
    );
}

function Accounts({ settings, accountFields, accounts, journals, canFinance }: Props) {
    const fields = Object.keys(accountFields);
    const form = useForm<Record<string, string>>(
        Object.fromEntries(['journal_id', ...fields].map((f) => [f, settings[f] ? String(settings[f]) : ''])),
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => Object.fromEntries(Object.entries(data).map(([k, v]) => [k, v === '' ? null : v])));
        form.put(route('erp.hrm.payroll.accounts.update'), { preserveScroll: true });
    };
    const options = accounts.map((a) => ({ value: a.id, label: `${a.code} · ${a.name}` }));

    return (
        <Card title="Posting to the books">
            <p className="text-muted-foreground text-sm">
                When a pay run is approved, Finance posts it as one journal entry dated the last day of the month: salaries and employer contributions
                as expenses; PAYE, NSSA, other deductions and net pay as amounts owed.
            </p>
            <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                <Field label="Journal" error={form.errors.journal_id}>
                    <Select
                        value={form.data.journal_id}
                        onChange={(v) => form.setData('journal_id', v)}
                        options={journals.map((j) => ({ value: j.id, label: `${j.code} · ${j.name}` }))}
                        placeholder="Choose…"
                        disabled={!canFinance}
                    />
                </Field>
                {fields.map((field) => (
                    <Field key={field} label={accountFields[field]} error={form.errors[field]}>
                        <Select
                            value={form.data[field]}
                            onChange={(v) => form.setData(field, v)}
                            options={options}
                            placeholder="Choose…"
                            disabled={!canFinance}
                        />
                    </Field>
                ))}
                {canFinance && (
                    <div className="sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            Save accounts
                        </button>
                    </div>
                )}
            </form>
        </Card>
    );
}
