import { money } from '@/components/erp/sales';
import { inputClass } from '@/components/hrm/ui';
import { useForm } from '@inertiajs/react';
import {
    Banknote,
    Briefcase,
    CalendarClock,
    Car,
    ClipboardList,
    Laptop,
    PackagePlus,
    Plane,
    Plus,
    Receipt,
    ShoppingCart,
    Sparkles,
    Trash2,
    Warehouse,
    Wrench,
    type LucideIcon,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { route } from 'ziggy-js';

type Line = {
    item: string;
    description: string;
    quantity: string;
    unit: string;
    estimated_unit_price: string;
    gl_account: string;
    budget_line: string;
};

type Requisition = {
    id: number;
    document_number: string;
    requisition_type: string;
    department: string | null;
    required_by: string | null;
    priority: string;
    justification: string;
    project_id: number | null;
    budget_id: number | null;
    lines: Line[];
};

type Props = {
    requisition: Requisition | null;
    types: Record<string, string>;
    currency?: string;
    projects?: Array<{ id: number; title: string }>;
    budgets?: Array<{ id: number; name: string; code: string | null }>;
};

const TYPE_ICONS: Record<string, LucideIcon> = {
    purchase: ShoppingCart,
    store_issue: Warehouse,
    petty_cash: Banknote,
    travel: Plane,
    leave: CalendarClock,
    maintenance: Car,
    it_service: Laptop,
    payment: Receipt,
};

const PRIORITIES: Array<{ value: string; label: string; tone: string }> = [
    { value: 'low', label: 'Low', tone: 'from-slate-400 to-slate-500' },
    { value: 'normal', label: 'Normal', tone: 'from-sky-400 to-blue-600' },
    { value: 'high', label: 'High', tone: 'from-amber-400 to-orange-500' },
    { value: 'urgent', label: 'Urgent', tone: 'from-rose-500 to-red-600' },
];

const blankLine = (): Line => ({
    item: '',
    description: '',
    quantity: '1',
    unit: 'each',
    estimated_unit_price: '0',
    gl_account: '',
    budget_line: '',
});

const lineTotal = (line: Line) => (Number(line.quantity) || 0) * (Number(line.estimated_unit_price) || 0);

export default function Form({ requisition, types, currency = 'USD', projects = [], budgets = [] }: Props) {
    const form = useForm({
        requisition_type: requisition?.requisition_type ?? ('purchase' in types ? 'purchase' : (Object.keys(types)[0] ?? '')),
        department: requisition?.department ?? '',
        required_by: requisition?.required_by ?? '',
        priority: requisition?.priority ?? 'normal',
        justification: requisition?.justification ?? '',
        project_id: requisition?.project_id ? String(requisition.project_id) : '',
        budget_id: requisition?.budget_id ? String(requisition.budget_id) : '',
        lines: requisition?.lines.length ? requisition.lines : [blankLine()],
    });
    const errors = form.errors as Record<string, string>;
    const total = form.data.lines.reduce((sum, line) => sum + lineTotal(line), 0);
    const filled = form.data.lines.filter((line) => line.item.trim() !== '').length;
    const readiness = [form.data.requisition_type, form.data.justification.trim(), filled > 0 ? 'yes' : '', total > 0 ? 'yes' : ''].filter(
        Boolean,
    ).length;

    const updateLine = (index: number, key: keyof Line, value: string) => {
        form.setData(
            'lines',
            form.data.lines.map((line, lineIndex) => (lineIndex === index ? { ...line, [key]: value } : line)),
        );
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            project_id: data.project_id || null,
            budget_id: data.budget_id || null,
        }));
        if (requisition) {
            form.put(route('erp.requisitions.update', requisition.id));
        } else {
            form.post(route('erp.requisitions.store'));
        }
    };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-6">
            <section className="erp-hero p-6 sm:p-8">
                <a href={route('erp.requisitions.index')} className="text-sm text-white/70 transition hover:text-white">
                    ← Requisitions
                </a>
                <div className="mt-4 flex flex-wrap items-end justify-between gap-6">
                    <div className="max-w-2xl">
                        <div className="erp-hero-chip mb-4 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs text-white/85">
                            <Sparkles className="h-3.5 w-3.5 text-[#E3B448]" />
                            {requisition ? 'Editing a draft' : 'New request'}
                        </div>
                        <h1 className="text-3xl font-bold tracking-tight text-white sm:text-4xl">
                            {requisition ? requisition.document_number : 'What do you'}{' '}
                            <span className="erp-hero-shimmer">{requisition ? 'draft' : 'need?'}</span>
                        </h1>
                        <p className="mt-3 text-sm leading-relaxed text-white/70 sm:text-base">
                            Describe the request and list each item. Save it as a draft, attach quotes or documents, then send it for approval.
                            Amounts are in {currency}.
                        </p>
                    </div>
                    <div className="erp-hero-stat rounded-2xl px-5 py-4 text-right">
                        <p className="text-xs text-white/60">Estimated total</p>
                        <p key={total.toFixed(2)} className="req-line-card text-3xl font-bold text-white tabular-nums">
                            {money(currency, total)}
                        </p>
                        <p className="mt-1 text-xs text-white/60">
                            {form.data.lines.length} {form.data.lines.length === 1 ? 'line' : 'lines'}
                        </p>
                    </div>
                </div>
            </section>

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <div className="min-w-0 space-y-6">
                    <FormCard step={1} title="Type of request" hint="Choose what you are asking for.">
                        <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                            {Object.entries(types).map(([value, label]) => {
                                const Icon = TYPE_ICONS[value] ?? ClipboardList;
                                const active = form.data.requisition_type === value;
                                return (
                                    <button
                                        key={value}
                                        type="button"
                                        data-active={active}
                                        aria-pressed={active}
                                        onClick={() => form.setData('requisition_type', value)}
                                        className="req-chip flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-left text-sm font-medium"
                                    >
                                        <Icon className="text-primary h-4 w-4 shrink-0" />
                                        <span className="min-w-0 leading-tight">{label}</span>
                                    </button>
                                );
                            })}
                        </div>
                        {errors.requisition_type && <p className="text-destructive mt-2 text-sm">{errors.requisition_type}</p>}
                    </FormCard>

                    <FormCard step={2} title="Details" hint="Who it is for, when it is needed and why.">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Label text="Priority" className="sm:col-span-2">
                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {PRIORITIES.map((priority) => {
                                        const active = form.data.priority === priority.value;
                                        return (
                                            <button
                                                key={priority.value}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => form.setData('priority', priority.value)}
                                                className={`relative overflow-hidden rounded-xl border px-3 py-2 text-sm font-semibold transition ${active ? 'border-transparent text-white shadow-md' : 'hover:border-primary/30'}`}
                                            >
                                                {active && <span className={`absolute inset-0 -z-0 bg-gradient-to-br ${priority.tone}`} />}
                                                <span className="relative">{priority.label}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </Label>
                            <Label text="Department">
                                <input
                                    maxLength={120}
                                    value={form.data.department}
                                    onChange={(event) => form.setData('department', event.target.value)}
                                    placeholder="e.g. Operations"
                                    className={inputClass}
                                />
                            </Label>
                            <Label text="Required by" error={errors.required_by}>
                                <input
                                    type="date"
                                    value={form.data.required_by}
                                    onChange={(event) => form.setData('required_by', event.target.value)}
                                    className={inputClass}
                                />
                            </Label>
                            {projects.length > 0 && (
                                <Label text="Project (optional)" error={errors.project_id}>
                                    <select
                                        value={form.data.project_id}
                                        onChange={(event) => form.setData('project_id', event.target.value)}
                                        className={inputClass}
                                    >
                                        <option value="">No project</option>
                                        {projects.map((project) => (
                                            <option key={project.id} value={project.id}>
                                                {project.title}
                                            </option>
                                        ))}
                                    </select>
                                </Label>
                            )}
                            {budgets.length > 0 && (
                                <Label text="Budget (optional)" error={errors.budget_id}>
                                    <select
                                        value={form.data.budget_id}
                                        onChange={(event) => form.setData('budget_id', event.target.value)}
                                        className={inputClass}
                                    >
                                        <option value="">No budget</option>
                                        {budgets.map((budget) => (
                                            <option key={budget.id} value={budget.id}>
                                                {budget.name}
                                                {budget.code ? ` (${budget.code})` : ''}
                                            </option>
                                        ))}
                                    </select>
                                </Label>
                            )}
                            <Label text="Justification" error={errors.justification} className="sm:col-span-2">
                                <textarea
                                    required
                                    maxLength={10000}
                                    rows={4}
                                    value={form.data.justification}
                                    onChange={(event) => form.setData('justification', event.target.value)}
                                    placeholder="Why is this needed, and what happens if it is not approved?"
                                    className={`${inputClass} resize-y`}
                                />
                                <span className="text-muted-foreground text-right text-xs tabular-nums">
                                    {form.data.justification.length.toLocaleString()} / 10,000
                                </span>
                            </Label>
                        </div>
                    </FormCard>

                    <FormCard
                        step={3}
                        title="Items"
                        hint="Each line is one item or service, with its estimated price."
                        action={
                            <button
                                type="button"
                                onClick={() => form.setData('lines', [...form.data.lines, blankLine()])}
                                disabled={form.data.lines.length >= 50}
                                className="bg-primary/10 text-primary hover:bg-primary/15 inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition disabled:opacity-50"
                            >
                                <Plus className="h-4 w-4" /> Add item
                            </button>
                        }
                    >
                        <div className="space-y-3">
                            {form.data.lines.map((line, index) => (
                                <div
                                    key={index}
                                    className="req-line-card bg-background/60 hover:border-primary/25 grid gap-3 rounded-2xl border p-4 transition sm:grid-cols-12"
                                >
                                    <div className="flex items-center justify-between gap-2 sm:col-span-12">
                                        <span className="text-muted-foreground inline-flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
                                            <span className="req-step-badge flex h-6 w-6 items-center justify-center rounded-md text-[11px]">
                                                {index + 1}
                                            </span>
                                            Item
                                        </span>
                                        <span className="flex items-center gap-3">
                                            <span className="text-sm font-semibold tabular-nums">{money(currency, lineTotal(line))}</span>
                                            {form.data.lines.length > 1 && (
                                                <button
                                                    type="button"
                                                    aria-label={`Remove item ${index + 1}`}
                                                    onClick={() =>
                                                        form.setData(
                                                            'lines',
                                                            form.data.lines.filter((_, lineIndex) => lineIndex !== index),
                                                        )
                                                    }
                                                    className="text-muted-foreground hover:text-destructive hover:bg-destructive/10 rounded-lg p-1.5 transition"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            )}
                                        </span>
                                    </div>
                                    <Label text="Item / service" error={errors[`lines.${index}.item`]} className="sm:col-span-6">
                                        <input
                                            required
                                            maxLength={255}
                                            value={line.item}
                                            onChange={(event) => updateLine(index, 'item', event.target.value)}
                                            placeholder="e.g. Laptop charger"
                                            className={inputClass}
                                        />
                                    </Label>
                                    <Label text="Quantity" error={errors[`lines.${index}.quantity`]} className="sm:col-span-2">
                                        <input
                                            required
                                            type="number"
                                            min="0.01"
                                            max="999999.99"
                                            step="0.01"
                                            value={line.quantity}
                                            onChange={(event) => updateLine(index, 'quantity', event.target.value)}
                                            className={`${inputClass} tabular-nums`}
                                        />
                                    </Label>
                                    <Label text="Unit" error={errors[`lines.${index}.unit`]} className="sm:col-span-2">
                                        <input
                                            required
                                            maxLength={40}
                                            value={line.unit}
                                            onChange={(event) => updateLine(index, 'unit', event.target.value)}
                                            className={inputClass}
                                        />
                                    </Label>
                                    <Label
                                        text={`Unit price (${currency})`}
                                        error={errors[`lines.${index}.estimated_unit_price`]}
                                        className="sm:col-span-2"
                                    >
                                        <input
                                            required
                                            type="number"
                                            min="0"
                                            max="999999.99"
                                            step="0.01"
                                            value={line.estimated_unit_price}
                                            onChange={(event) => updateLine(index, 'estimated_unit_price', event.target.value)}
                                            className={`${inputClass} tabular-nums`}
                                        />
                                    </Label>
                                </div>
                            ))}
                            <button
                                type="button"
                                onClick={() => form.setData('lines', [...form.data.lines, blankLine()])}
                                disabled={form.data.lines.length >= 50}
                                className="text-muted-foreground hover:text-primary hover:border-primary/40 flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed py-4 text-sm font-medium transition disabled:opacity-50"
                            >
                                <PackagePlus className="h-4 w-4" /> Add another item
                            </button>
                            {errors.lines && <p className="text-destructive text-sm">{errors.lines}</p>}
                            {errors.requisition && <p className="text-destructive text-sm">{errors.requisition}</p>}
                        </div>
                    </FormCard>
                </div>

                <aside className="lg:sticky lg:top-20 lg:self-start">
                    <div className="req-card space-y-5 p-5">
                        <div>
                            <p className="text-muted-foreground text-xs tracking-wide uppercase">Summary</p>
                            <p className="mt-1 flex items-center gap-2 font-semibold">
                                <Briefcase className="text-primary h-4 w-4" />
                                {types[form.data.requisition_type] ?? 'Requisition'}
                            </p>
                        </div>
                        <ul className="space-y-1.5 text-sm">
                            {form.data.lines.map((line, index) => (
                                <li key={index} className="flex justify-between gap-3">
                                    <span className="text-muted-foreground min-w-0 truncate">{line.item || `Item ${index + 1}`}</span>
                                    <span className="tabular-nums">{money(currency, lineTotal(line))}</span>
                                </li>
                            ))}
                        </ul>
                        <div className="border-t pt-4">
                            <p className="text-muted-foreground text-xs">Estimated total</p>
                            <p className="text-2xl font-bold tabular-nums">{money(currency, total)}</p>
                        </div>
                        <div>
                            <div className="text-muted-foreground mb-1.5 flex justify-between text-xs">
                                <span>Ready to save</span>
                                <span>{readiness} / 4</span>
                            </div>
                            <div className="bg-muted h-2 overflow-hidden rounded-full">
                                <div className="req-share h-full rounded-full" style={{ width: `${(readiness / 4) * 100}%` }} />
                            </div>
                        </div>
                        <div className="grid gap-2">
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-gradient-to-br from-[#f0c766] to-[#cf9c33] px-4 py-2 text-sm font-semibold text-[#001a4d] shadow-lg shadow-amber-500/25 transition hover:-translate-y-0.5 disabled:opacity-60"
                            >
                                {form.processing ? 'Saving…' : requisition ? 'Save changes' : 'Save draft'}
                            </button>
                            <a
                                href={requisition ? route('erp.requisitions.show', requisition.id) : route('erp.requisitions.index')}
                                className="hover:bg-muted rounded-xl border px-4 py-2 text-center text-sm transition"
                            >
                                Cancel
                            </a>
                        </div>
                        <p className="text-muted-foreground flex gap-2 text-xs leading-relaxed">
                            <Wrench className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            After saving you can attach documents and submit it for approval.
                        </p>
                    </div>
                </aside>
            </form>
        </main>
    );
}

function FormCard({ step, title, hint, action, children }: { step: number; title: string; hint: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section aria-label={title} className="req-card p-5 sm:p-6">
            <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <span className="req-step-badge flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-sm font-bold">{step}</span>
                    <div>
                        <h2 className="text-lg font-semibold">{title}</h2>
                        <p className="text-muted-foreground text-sm">{hint}</p>
                    </div>
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

function Label({ text, error, className = '', children }: { text: string; error?: string; className?: string; children: ReactNode }) {
    return (
        <label className={`grid content-start gap-1.5 text-sm ${className}`}>
            <span className="text-muted-foreground font-medium">{text}</span>
            {children}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}
