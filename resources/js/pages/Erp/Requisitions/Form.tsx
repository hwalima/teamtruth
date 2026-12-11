import { money } from '@/components/erp/sales';
import { inputClass } from '@/components/hrm/ui';
import { useForm } from '@inertiajs/react';
import {
    Banknote,
    CalendarClock,
    Car,
    ClipboardList,
    Laptop,
    PackagePlus,
    Plane,
    Receipt,
    ShoppingCart,
    Trash2,
    Warehouse,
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
    estimated_unit_price: '',
    gl_account: '',
    budget_line: '',
});

const lineTotal = (line: Line) => (Number(line.quantity) || 0) * (Number(line.estimated_unit_price) || 0);

/**
 * One short page: what kind of request, what is needed (each item with its price),
 * then anything the approvers should know. Works the same on a phone, where the
 * total and the save button stay pinned to the bottom of the screen.
 */
export default function Form({ requisition, types, currency = 'USD', projects = [], budgets = [] }: Props) {
    const form = useForm({
        requisition_type: requisition?.requisition_type ?? ('purchase' in types ? 'purchase' : (Object.keys(types)[0] ?? '')),
        priority: requisition?.priority ?? 'normal',
        justification: requisition?.justification ?? '',
        project_id: requisition?.project_id ? String(requisition.project_id) : '',
        budget_id: requisition?.budget_id ? String(requisition.budget_id) : '',
        lines: requisition?.lines.length ? requisition.lines : [blankLine()],
    });
    const errors = form.errors as Record<string, string>;
    const total = form.data.lines.reduce((sum, line) => sum + lineTotal(line), 0);
    const lineCount = form.data.lines.length;
    const saveLabel = form.processing ? 'Saving…' : requisition ? 'Save changes' : 'Save draft';
    const cancelHref = requisition ? route('erp.requisitions.show', requisition.id) : route('erp.requisitions.index');

    const updateLine = (index: number, key: keyof Line, value: string) => {
        form.setData(
            'lines',
            form.data.lines.map((line, lineIndex) => (lineIndex === index ? { ...line, [key]: value } : line)),
        );
    };
    const addLine = () => form.setData('lines', [...form.data.lines, blankLine()]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            project_id: data.project_id || null,
            budget_id: data.budget_id || null,
            lines: data.lines.map((line) => ({ ...line, estimated_unit_price: line.estimated_unit_price || '0' })),
        }));
        if (requisition) {
            form.put(route('erp.requisitions.update', requisition.id));
        } else {
            form.post(route('erp.requisitions.store'));
        }
    };

    return (
        <main className="mx-auto max-w-5xl space-y-4 p-3 pb-28 sm:space-y-6 sm:p-6 lg:pb-6">
            <section className="erp-hero p-5 sm:p-8">
                <a href={cancelHref} className="text-sm text-white/70 transition hover:text-white">
                    ← {requisition ? requisition.document_number : 'Requisitions'}
                </a>
                <h1 className="mt-3 text-2xl font-bold tracking-tight text-white sm:text-4xl">
                    {requisition ? 'Edit requisition' : 'New requisition'}
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-white/70">
                    List what you need with estimated prices in {currency}. Save it as a draft, attach any quotes, then submit it for approval.
                </p>
            </section>

            <form onSubmit={submit} className="grid gap-4 sm:gap-6 lg:grid-cols-[minmax(0,1fr)_17rem]">
                <div className="min-w-0 space-y-4 sm:space-y-6">
                    <FormCard step={1} title="Type of request">
                        <div className="grid grid-cols-2 gap-2 xl:grid-cols-4">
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
                                        className="req-chip flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-medium"
                                    >
                                        <Icon className="text-primary h-4 w-4 shrink-0" />
                                        <span className="min-w-0 leading-tight">{label}</span>
                                    </button>
                                );
                            })}
                        </div>
                        {errors.requisition_type && <p className="text-destructive mt-2 text-sm">{errors.requisition_type}</p>}
                    </FormCard>

                    <FormCard step={2} title="What do you need?" hint="One line per item or service, with its estimated unit price.">
                        <div className="space-y-3">
                            {form.data.lines.map((line, index) => (
                                <div key={index} className="req-line-card bg-background/60 rounded-2xl border p-3 sm:p-4">
                                    <div className="mb-2 flex items-center justify-between gap-2">
                                        <span className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Item {index + 1}</span>
                                        <span className="flex items-center gap-1">
                                            <span className="text-sm font-semibold tabular-nums">{money(currency, lineTotal(line))}</span>
                                            {lineCount > 1 && (
                                                <button
                                                    type="button"
                                                    aria-label={`Remove item ${index + 1}`}
                                                    onClick={() =>
                                                        form.setData(
                                                            'lines',
                                                            form.data.lines.filter((_, lineIndex) => lineIndex !== index),
                                                        )
                                                    }
                                                    className="text-muted-foreground hover:text-destructive hover:bg-destructive/10 flex h-9 w-9 items-center justify-center rounded-lg transition"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            )}
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-12 sm:gap-3">
                                        <Label text="Item or service" error={errors[`lines.${index}.item`]} className="col-span-3 sm:col-span-6">
                                            <input
                                                required
                                                maxLength={255}
                                                value={line.item}
                                                onChange={(event) => updateLine(index, 'item', event.target.value)}
                                                placeholder="e.g. Laptop charger"
                                                className={inputClass}
                                            />
                                        </Label>
                                        <Label text="Qty" error={errors[`lines.${index}.quantity`]} className="sm:col-span-2">
                                            <input
                                                required
                                                type="number"
                                                inputMode="decimal"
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
                                        <Label text="Unit price" error={errors[`lines.${index}.estimated_unit_price`]} className="sm:col-span-2">
                                            <input
                                                type="number"
                                                inputMode="decimal"
                                                min="0"
                                                max="999999.99"
                                                step="0.01"
                                                value={line.estimated_unit_price}
                                                onChange={(event) => updateLine(index, 'estimated_unit_price', event.target.value)}
                                                placeholder="0.00"
                                                className={`${inputClass} tabular-nums`}
                                            />
                                        </Label>
                                    </div>
                                </div>
                            ))}
                            <button
                                type="button"
                                onClick={addLine}
                                disabled={lineCount >= 50}
                                className="text-muted-foreground hover:text-primary hover:border-primary/40 flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed text-sm font-medium transition disabled:opacity-50"
                            >
                                <PackagePlus className="h-4 w-4" /> Add another item
                            </button>
                            {errors.lines && <p className="text-destructive text-sm">{errors.lines}</p>}
                            {errors.requisition && <p className="text-destructive text-sm">{errors.requisition}</p>}
                        </div>
                    </FormCard>

                    <FormCard step={3} title="Anything else?" hint="Optional. Leave as is if the items speak for themselves.">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Label text="Priority" className="sm:col-span-2">
                                <div className="grid grid-cols-4 gap-2">
                                    {PRIORITIES.map((priority) => {
                                        const active = form.data.priority === priority.value;
                                        return (
                                            <button
                                                key={priority.value}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => form.setData('priority', priority.value)}
                                                className={`relative min-h-10 overflow-hidden rounded-xl border px-2 py-2 text-sm font-semibold transition ${active ? 'border-transparent text-white shadow-md' : 'hover:border-primary/30'}`}
                                            >
                                                {active && <span className={`absolute inset-0 bg-gradient-to-br ${priority.tone}`} />}
                                                <span className="relative">{priority.label}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </Label>
                            {projects.length > 0 && (
                                <Label text="Project" error={errors.project_id}>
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
                                <Label text="Budget" error={errors.budget_id}>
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
                            <Label text="Note for the approvers" error={errors.justification} className="sm:col-span-2">
                                <textarea
                                    maxLength={10000}
                                    rows={2}
                                    value={form.data.justification}
                                    onChange={(event) => form.setData('justification', event.target.value)}
                                    placeholder="Only if something is not obvious from the items, e.g. the old one broke."
                                    className={`${inputClass} resize-y`}
                                />
                            </Label>
                        </div>
                    </FormCard>
                </div>

                <aside className="hidden lg:sticky lg:top-20 lg:block lg:self-start">
                    <div className="req-card space-y-4 p-5">
                        <div>
                            <p className="text-muted-foreground text-xs tracking-wide uppercase">
                                {types[form.data.requisition_type] ?? 'Requisition'}
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">{money(currency, total)}</p>
                            <p className="text-muted-foreground text-xs">
                                {lineCount} {lineCount === 1 ? 'item' : 'items'}
                            </p>
                        </div>
                        <div className="grid gap-2">
                            <SaveButton label={saveLabel} disabled={form.processing} />
                            <a href={cancelHref} className="hover:bg-muted rounded-xl border px-4 py-2 text-center text-sm transition">
                                Cancel
                            </a>
                        </div>
                        <p className="text-muted-foreground text-xs leading-relaxed">
                            After saving you can attach documents and submit it for approval.
                        </p>
                    </div>
                </aside>

                <div className="bg-background/95 fixed inset-x-0 bottom-0 z-40 flex items-center gap-3 border-t px-4 py-3 shadow-[0_-8px_24px_rgba(0,0,0,0.08)] backdrop-blur lg:hidden">
                    <div className="min-w-0 flex-1">
                        <p className="text-muted-foreground text-xs">
                            {lineCount} {lineCount === 1 ? 'item' : 'items'}
                        </p>
                        <p className="truncate text-lg font-bold tabular-nums">{money(currency, total)}</p>
                    </div>
                    <SaveButton label={saveLabel} disabled={form.processing} />
                </div>
            </form>
        </main>
    );
}

function SaveButton({ label, disabled }: { label: string; disabled: boolean }) {
    return (
        <button
            type="submit"
            disabled={disabled}
            className="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-gradient-to-br from-[#f0c766] to-[#cf9c33] px-5 py-2 text-sm font-semibold text-[#001a4d] shadow-lg shadow-amber-500/25 transition hover:-translate-y-0.5 disabled:opacity-60"
        >
            {label}
        </button>
    );
}

function FormCard({ step, title, hint, children }: { step: number; title: string; hint?: string; children: ReactNode }) {
    return (
        <section aria-label={title} className="req-card p-4 sm:p-6">
            <div className="mb-4 flex items-start gap-3">
                <span className="req-step-badge flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-sm font-bold">{step}</span>
                <div className="min-w-0">
                    <h2 className="text-base font-semibold sm:text-lg">{title}</h2>
                    {hint && <p className="text-muted-foreground text-sm">{hint}</p>}
                </div>
            </div>
            {children}
        </section>
    );
}

function Label({ text, error, className = '', children }: { text: string; error?: string; className?: string; children: ReactNode }) {
    return (
        <label className={`grid min-w-0 content-start gap-1.5 text-sm ${className}`}>
            <span className="text-muted-foreground font-medium">{text}</span>
            {children}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}
