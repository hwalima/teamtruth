import { CustomerPicker } from '@/components/erp/customer-picker';
import { ItemPicker, type PickerProduct } from '@/components/erp/item-picker';
import { blankExtras, extrasText, lengthQuantity, LineOptions, parseExtras, sellingOptions, type LineExtras } from '@/components/erp/line-options';
import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect } from 'react';
import { route } from 'ziggy-js';

type Customer = {
    id: number;
    code: string;
    name: string;
    currency_code: string;
    payment_term_id: number | null;
    payment_term: { id: number; name: string; net_days: number; discount_days: number | null; discount_percent: number | null } | null;
};
type PaymentTerm = { id: number; name: string; net_days: number; discount_days: number | null; discount_percent: number | null };
type Product = {
    id: number;
    sku: string;
    name: string;
    unit_id: number | null;
    unit: { abbreviation: string } | null;
    type: string;
    sale_price: string | null;
    metadata?: { sold_by_length?: boolean; colours?: string[] } | null;
};
type Account = { id: number; code: string; name: string };
type Journal = { id: number; code: string; name: string };
type Currency = { code: string; name: string };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    customers: Customer[];
    paymentTerms: PaymentTerm[];
    products: Product[];
    accounts: Account[];
    journals: Journal[];
    currencies: Currency[];
    projects: { id: number; title: string }[];
    customerId?: number | null;
};

type LineInput = {
    product_id: string | null;
    account_id: string | null;
    name: string;
    description: string;
    quantity: string;
    unit: string;
    unit_price: string;
    discount_percent: string;
    tax_rate: string;
    sort_order: number;
} & LineExtras;

const blankLine = (index: number): LineInput => ({
    product_id: null,
    account_id: null,
    name: '',
    description: '',
    quantity: '1',
    unit: '',
    unit_price: '0',
    discount_percent: '0',
    tax_rate: '0',
    sort_order: index + 1,
    ...blankExtras(),
});

export default function InvoicingCreate(props: Props) {
    const chosen = props.customers.find((customer) => customer.id === props.customerId);
    const form = useForm({
        customer_id: chosen ? String(chosen.id) : '',
        customer_name: '',
        customer_email: '',
        customer_phone: '',
        type: 'invoice',
        invoice_date: new Date().toISOString().slice(0, 10),
        due_date: '',
        currency_code: chosen?.currency_code || props.company.default_currency,
        journal_id: '',
        project_id: '',
        notes: '',
        terms: '',
        footer_notes: '',
        lines: [blankLine(0), blankLine(1)],
    });
    const errors = form.errors as Record<string, string>;

    const selectedCustomer = props.customers.find((c) => c.id.toString() === form.data.customer_id);
    const paymentTerm = selectedCustomer?.payment_term;

    // Auto-calculate due date when customer or invoice date changes
    const calculateDueDate = () => {
        if (paymentTerm && form.data.invoice_date) {
            const date = new Date(form.data.invoice_date);
            date.setDate(date.getDate() + paymentTerm.net_days);
            form.setData('due_date', date.toISOString().slice(0, 10));
        }
    };

    // The customer's payment terms set the due date.
    useEffect(calculateDueDate, [form.data.customer_id, form.data.invoice_date]); // eslint-disable-line react-hooks/exhaustive-deps

    const lineOptions = (line: LineInput) => sellingOptions(props.products.find((product) => product.id.toString() === line.product_id));

    // Pieces × length fills the quantity in; the choices go on the line description, e.g. "12 × 3.6 m · Blue".
    const setLineExtras = (index: number, extras: LineExtras) => {
        form.setData(
            'lines',
            form.data.lines.map((line, i) => {
                if (i !== index) return line;
                const options = lineOptions(line);
                const metres = options?.sold_by_length ? lengthQuantity(extras) : null;
                return { ...line, ...extras, description: extrasText(extras, options), ...(metres !== null ? { quantity: metres } : {}) };
            }),
        );
    };

    // A line is either one of the company's products (unit and price fill in) or typed freely.
    const setLineItem = (index: number, text: string, product: PickerProduct | null) => {
        form.setData(
            'lines',
            form.data.lines.map((line, i) => {
                if (i !== index) return line;
                if (!product) return { ...line, name: text, product_id: null };
                return {
                    ...line,
                    name: product.name,
                    ...(line.product_id !== product.id.toString() ? { ...blankExtras(), description: '' } : {}),
                    product_id: product.id.toString(),
                    unit: product.unit?.abbreviation ?? line.unit,
                    unit_price: product.sale_price && Number(product.sale_price) > 0 ? String(Number(product.sale_price)) : line.unit_price,
                };
            }),
        );
    };

    return (
        <main className="mx-auto max-w-5xl space-y-6 p-6">
            <header>
                <p className="text-muted-foreground text-sm">{props.company.code}</p>
                <h1 className="text-2xl font-semibold">Create Invoice</h1>
                <p className="text-muted-foreground mt-2 text-sm">Create a new customer invoice or proforma invoice.</p>
            </header>

            <form
                onSubmit={(event: FormEvent<HTMLFormElement>) => {
                    event.preventDefault();
                    form.post(route('erp.invoicing.store'));
                }}
                className="space-y-6"
            >
                {/* Header Section */}
                <section className="bg-card/70 space-y-4 rounded-xl border p-5 shadow-[0_8px_32px_rgba(0,26,77,0.06)] backdrop-blur-xl">
                    <h2 className="text-lg font-medium">Invoice Details</h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Type</span>
                                <select
                                    value={form.data.type}
                                    onChange={(e) => form.setData('type', e.target.value)}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                >
                                    <option value="invoice">Invoice</option>
                                    <option value="proforma">Proforma</option>
                                </select>
                                {errors.type && <span className="text-destructive text-sm">{errors.type}</span>}
                            </label>
                        </div>
                        <div>
                            <div className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Customer</span>
                                <CustomerPicker
                                    customers={props.customers}
                                    value={{
                                        customer_id: form.data.customer_id,
                                        customer_name: form.data.customer_name,
                                        customer_email: form.data.customer_email,
                                        customer_phone: form.data.customer_phone,
                                    }}
                                    onChange={(customer) => form.setData((data) => ({ ...data, ...customer }))}
                                    error={errors.customer_id || errors.customer_name || errors.customer_email}
                                />
                            </div>
                        </div>
                        <div>
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Invoice Date</span>
                                <input
                                    type="date"
                                    value={form.data.invoice_date}
                                    onChange={(e) => form.setData('invoice_date', e.target.value)}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                    required
                                />
                                {errors.invoice_date && <span className="text-destructive text-sm">{errors.invoice_date}</span>}
                            </label>
                        </div>
                        <div>
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Due Date</span>
                                <input
                                    type="date"
                                    value={form.data.due_date}
                                    onChange={(e) => form.setData('due_date', e.target.value)}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                    required
                                />
                                {errors.due_date && <span className="text-destructive text-sm">{errors.due_date}</span>}
                            </label>
                        </div>
                        <div>
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Sales Journal</span>
                                <select
                                    value={form.data.journal_id}
                                    onChange={(e) => form.setData('journal_id', e.target.value)}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                >
                                    <option value="">Select journal</option>
                                    {props.journals.map((journal) => (
                                        <option key={journal.id} value={journal.id.toString()}>
                                            {journal.code} — {journal.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.journal_id && <span className="text-destructive text-sm">{errors.journal_id}</span>}
                            </label>
                        </div>
                        {props.projects.length > 0 && (
                            <div>
                                <label className="grid gap-1.5 text-sm">
                                    <span className="text-foreground/85 font-medium">Project (optional)</span>
                                    <select
                                        value={form.data.project_id}
                                        onChange={(e) => form.setData('project_id', e.target.value)}
                                        className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                    >
                                        <option value="">No project</option>
                                        {props.projects.map((project) => (
                                            <option key={project.id} value={project.id.toString()}>
                                                {project.title}
                                            </option>
                                        ))}
                                    </select>
                                    <span className="text-muted-foreground text-xs">The revenue counts towards this project's profitability.</span>
                                    {errors.project_id && <span className="text-destructive text-sm">{errors.project_id}</span>}
                                </label>
                            </div>
                        )}
                        <div className="sm:col-span-2">
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Notes (internal)</span>
                                <textarea
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                    rows={3}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full resize-none rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                    placeholder="Internal notes not shown on PDF"
                                />
                                {errors.notes && <span className="text-destructive text-sm">{errors.notes}</span>}
                            </label>
                        </div>
                        <div className="sm:col-span-2">
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Terms & Conditions</span>
                                <textarea
                                    value={form.data.terms}
                                    onChange={(e) => form.setData('terms', e.target.value)}
                                    rows={3}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full resize-none rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                    placeholder="Terms shown on PDF"
                                />
                                {errors.terms && <span className="text-destructive text-sm">{errors.terms}</span>}
                            </label>
                        </div>
                        <div className="sm:col-span-2">
                            <label className="grid gap-1.5 text-sm">
                                <span className="text-foreground/85 font-medium">Footer Notes</span>
                                <textarea
                                    value={form.data.footer_notes}
                                    onChange={(e) => form.setData('footer_notes', e.target.value)}
                                    rows={2}
                                    className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full resize-none rounded-xl border px-3 py-2.5 shadow-sm transition outline-none focus:ring-4"
                                    placeholder="Footer notes shown on PDF"
                                />
                                {errors.footer_notes && <span className="text-destructive text-sm">{errors.footer_notes}</span>}
                            </label>
                        </div>
                    </div>
                </section>

                {/* Lines Section */}
                <section className="bg-card/70 space-y-4 rounded-xl border p-5 shadow-[0_8px_32px_rgba(0,26,77,0.06)] backdrop-blur-xl">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-lg font-medium">Invoice Lines</h2>
                        <button
                            type="button"
                            disabled={form.data.lines.length >= 50}
                            onClick={() => form.setData('lines', [...form.data.lines, blankLine(form.data.lines.length)])}
                            className="text-primary text-sm underline disabled:opacity-50"
                        >
                            Add Line
                        </button>
                    </div>

                    <div className="space-y-3">
                        {form.data.lines.map((line, index) => (
                            <div
                                key={index}
                                className="border-border/70 bg-background/35 grid gap-3 rounded-xl border p-3 sm:grid-cols-[1fr_1fr_1fr_1fr_1fr_auto]"
                            >
                                <div className="space-y-1">
                                    <label className="text-foreground/85 text-xs font-medium">Item</label>
                                    <ItemPicker
                                        products={props.products}
                                        text={line.name}
                                        onChange={(text, product) => setLineItem(index, text, product)}
                                    />
                                    {line.product_id && <span className="text-muted-foreground text-xs">From your products</span>}
                                    {(errors[`lines.${index}.name`] || errors[`lines.${index}.product_id`]) && (
                                        <span className="text-destructive text-xs">
                                            {errors[`lines.${index}.name`] || errors[`lines.${index}.product_id`]}
                                        </span>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label className="text-foreground/85 text-xs font-medium">Qty</label>
                                    <input
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        value={line.quantity}
                                        onChange={(e) =>
                                            form.setData(
                                                'lines',
                                                form.data.lines.map((l, i) => (i === index ? { ...l, quantity: e.target.value } : l)),
                                            )
                                        }
                                        className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2 shadow-sm transition outline-none focus:ring-4"
                                        required
                                    />
                                    {errors[`lines.${index}.quantity`] && (
                                        <span className="text-destructive text-xs">{errors[`lines.${index}.quantity`]}</span>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label className="text-foreground/85 text-xs font-medium">Unit</label>
                                    <input
                                        type="text"
                                        value={line.unit}
                                        onChange={(e) =>
                                            form.setData(
                                                'lines',
                                                form.data.lines.map((l, i) => (i === index ? { ...l, unit: e.target.value } : l)),
                                            )
                                        }
                                        className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2 shadow-sm transition outline-none focus:ring-4"
                                    />
                                </div>

                                <div className="space-y-1">
                                    <label className="text-foreground/85 text-xs font-medium">Unit Price</label>
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.0001"
                                        value={line.unit_price}
                                        onChange={(e) =>
                                            form.setData(
                                                'lines',
                                                form.data.lines.map((l, i) => (i === index ? { ...l, unit_price: e.target.value } : l)),
                                            )
                                        }
                                        className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2 shadow-sm transition outline-none focus:ring-4"
                                        required
                                    />
                                    {errors[`lines.${index}.unit_price`] && (
                                        <span className="text-destructive text-xs">{errors[`lines.${index}.unit_price`]}</span>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label className="text-foreground/85 text-xs font-medium">Discount %</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        value={line.discount_percent}
                                        onChange={(e) =>
                                            form.setData(
                                                'lines',
                                                form.data.lines.map((l, i) => (i === index ? { ...l, discount_percent: e.target.value } : l)),
                                            )
                                        }
                                        className="border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 w-full rounded-xl border px-3 py-2 shadow-sm transition outline-none focus:ring-4"
                                    />
                                </div>

                                <button
                                    type="button"
                                    disabled={form.data.lines.length <= 1}
                                    onClick={() =>
                                        form.setData(
                                            'lines',
                                            form.data.lines.filter((_, i) => i !== index),
                                        )
                                    }
                                    className="text-destructive self-end pb-2 text-sm underline disabled:opacity-40"
                                >
                                    Remove
                                </button>
                                <div className="sm:col-span-full">
                                    <LineOptions
                                        options={lineOptions(line)}
                                        extras={{ pieces: line.pieces, length: line.length, colour: line.colour }}
                                        onChange={(extras) => setLineExtras(index, extras)}
                                        idPrefix={`line-${index}`}
                                    />
                                </div>
                            </div>
                        ))}
                        {errors.lines && <span className="text-destructive text-sm">{errors.lines}</span>}
                    </div>
                </section>

                {/* Totals Preview */}
                <section className="bg-card/70 rounded-xl border p-5 shadow-[0_8px_32px_rgba(0,26,77,0.06)] backdrop-blur-xl">
                    <h2 className="mb-4 text-lg font-medium">Totals Preview</h2>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="sm:col-span-2" />
                        <div className="space-y-2 text-right">
                            <div className="flex justify-between text-sm">
                                <span className="text-muted-foreground">Subtotal</span>
                                <span className="font-medium">
                                    {form.data.currency_code}{' '}
                                    {Number(
                                        form.data.lines.reduce((sum, line) => {
                                            const qty = Number(line.quantity) || 0;
                                            const price = Number(line.unit_price) || 0;
                                            const discount = Number(line.discount_percent) || 0;
                                            return sum + qty * price * (1 - discount / 100);
                                        }, 0),
                                    ).toFixed(2)}
                                </span>
                            </div>
                            <div className="flex justify-between text-sm">
                                <span className="text-muted-foreground">Tax (estimated)</span>
                                <span className="font-medium">
                                    {form.data.currency_code}{' '}
                                    {Number(
                                        form.data.lines.reduce((sum, line) => {
                                            const qty = Number(line.quantity) || 0;
                                            const price = Number(line.unit_price) || 0;
                                            const discount = Number(line.discount_percent) || 0;
                                            const tax = Number(line.tax_rate) || 0;
                                            const lineNet = qty * price * (1 - discount / 100);
                                            return sum + (lineNet * tax) / 100;
                                        }, 0),
                                    ).toFixed(2)}
                                </span>
                            </div>
                            <div className="flex justify-between border-t pt-2 text-lg font-semibold">
                                <span>Total</span>
                                <span>
                                    {form.data.currency_code}{' '}
                                    {Number(
                                        form.data.lines.reduce((sum, line) => {
                                            const qty = Number(line.quantity) || 0;
                                            const price = Number(line.unit_price) || 0;
                                            const discount = Number(line.discount_percent) || 0;
                                            const tax = Number(line.tax_rate) || 0;
                                            const lineNet = qty * price * (1 - discount / 100);
                                            return sum + lineNet + (lineNet * tax) / 100;
                                        }, 0),
                                    ).toFixed(2)}
                                </span>
                            </div>
                        </div>
                    </div>
                </section>

                {/* Actions */}
                <div className="flex flex-wrap justify-end gap-3">
                    <a
                        href={route('erp.invoicing.index')}
                        className="border-border/70 bg-background/40 hover:bg-primary/10 hover:border-primary/30 inline-flex min-h-10 items-center justify-center rounded-xl border px-4 py-2 text-sm font-medium transition-colors"
                    >
                        Cancel
                    </a>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-primary text-primary-foreground inline-flex min-h-10 items-center justify-center rounded-xl px-4 py-2 text-sm font-semibold shadow-sm transition hover:-translate-y-0.5 hover:shadow-md active:translate-y-0 disabled:pointer-events-none disabled:opacity-50"
                    >
                        {form.processing ? 'Creating...' : 'Create Invoice'}
                    </button>
                </div>
            </form>
        </main>
    );
}
