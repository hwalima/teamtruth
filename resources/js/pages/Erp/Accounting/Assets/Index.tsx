import { AccountSelect, buttonClass, Field, ghostButtonClass, monthLabel, StatusBadge, type Account } from '@/components/accounting/fixed-assets';
import { card, inputClass, money, Stat } from '@/components/accounting/project-finance';
import { Link, router, useForm } from '@inertiajs/react';
import { Download, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Row = {
    id: number;
    code: string;
    name: string;
    category: string | null;
    acquiredOn: string;
    method: string;
    cost: string;
    depreciation: string;
    bookValue: string;
    depreciatedTo: string | null;
    status: string;
};
type Category = { id: number; name: string; method: string; useful_life_months: number | null; annual_rate: string | null; is_active: boolean };
type Filters = { status: string; category: number | null; search: string | null };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    filters: Filters;
    assets: Row[];
    totals: { cost: string; depreciation: string; bookValue: string };
    categories: Category[];
    creditAccounts: Account[];
    lastRun: string | null;
    canManage: boolean;
};

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default function FixedAssetsIndex({ company, filters, assets, totals, categories, creditAccounts, lastRun, canManage }: Props) {
    const [adding, setAdding] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const activeCategories = categories.filter((category) => category.is_active);

    const query = (changes: Partial<Filters>) => {
        const next = { ...filters, ...changes };
        router.get(
            route('erp.accounting.assets.index'),
            Object.fromEntries(Object.entries(next).filter(([, value]) => value !== null && value !== '')),
            { preserveState: true, preserveScroll: true },
        );
    };

    const form = useForm({
        category_id: '',
        name: '',
        serial_number: '',
        location: '',
        acquired_on: today(),
        cost: '',
        residual_value: '',
        method: 'straight_line',
        useful_life_months: '',
        annual_rate: '',
        depreciation_starts_on: '',
        opening_depreciation: '',
        credit_account_id: '',
        notes: '',
    });

    const chooseCategory = (id: string) => {
        const category = categories.find((c) => String(c.id) === id);
        form.setData((data) => ({
            ...data,
            category_id: id,
            ...(category
                ? {
                      method: category.method,
                      useful_life_months: category.useful_life_months ? String(category.useful_life_months) : '',
                      annual_rate: category.annual_rate ? String(Number(category.annual_rate)) : '',
                  }
                : {}),
        }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            residual_value: data.residual_value || '0',
            opening_depreciation: data.opening_depreciation || '0',
            depreciation_starts_on: data.depreciation_starts_on || null,
            credit_account_id: data.credit_account_id || null,
            useful_life_months: data.method === 'straight_line' ? data.useful_life_months : null,
            annual_rate: data.method === 'reducing_balance' ? data.annual_rate : null,
        }));
        form.post(route('erp.accounting.assets.store'));
    };

    const exportParams = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== null && value !== ''));

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">Accounting · {company.name}</p>
                    <h1 className="text-2xl font-semibold">Fixed assets</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        What the company owns, what it cost and what it is worth now, in {company.default_currency}.{' '}
                        {lastRun ? `Depreciation has been charged up to ${monthLabel(lastRun)}.` : 'No depreciation has been charged yet.'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link href={route('erp.accounting.depreciation.index')} className={ghostButtonClass}>
                        Depreciation
                    </Link>
                    <Link href={route('erp.accounting.asset-categories.index')} className={ghostButtonClass}>
                        Categories
                    </Link>
                    <a href={route('erp.accounting.assets.export', exportParams)} className={`${ghostButtonClass} inline-flex items-center gap-1.5`}>
                        <Download className="size-4" /> CSV
                    </a>
                    {canManage && (
                        <button
                            type="button"
                            onClick={() => setAdding((open) => !open)}
                            className={`${buttonClass} inline-flex items-center gap-1.5`}
                        >
                            <Plus className="size-4" /> Add asset
                        </button>
                    )}
                </div>
            </header>

            {adding && canManage && (
                <section className={`${card} p-5`}>
                    <h2 className="font-semibold">Add an asset</h2>
                    {categories.length === 0 ? (
                        <p className="text-muted-foreground mt-2 text-sm">
                            Set up an{' '}
                            <Link href={route('erp.accounting.asset-categories.index')} className="text-primary underline">
                                asset category
                            </Link>{' '}
                            first. It says which accounts the asset and its depreciation post to.
                        </p>
                    ) : (
                        <form onSubmit={submit} className="mt-4 grid gap-4">
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <Field label="Category" error={form.errors.category_id}>
                                    <select
                                        value={form.data.category_id}
                                        onChange={(e) => chooseCategory(e.target.value)}
                                        className={inputClass}
                                        required
                                    >
                                        <option value="">Choose a category</option>
                                        {activeCategories.map((category) => (
                                            <option key={category.id} value={category.id}>
                                                {category.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Name" error={form.errors.name}>
                                    <input
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field label="Serial or registration number (optional)" error={form.errors.serial_number}>
                                    <input
                                        value={form.data.serial_number}
                                        onChange={(e) => form.setData('serial_number', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Location (optional)" error={form.errors.location}>
                                    <input
                                        value={form.data.location}
                                        onChange={(e) => form.setData('location', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Date acquired" error={form.errors.acquired_on}>
                                    <input
                                        type="date"
                                        value={form.data.acquired_on}
                                        onChange={(e) => form.setData('acquired_on', e.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field label="Cost" error={form.errors.cost}>
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={form.data.cost}
                                        onChange={(e) => form.setData('cost', e.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field
                                    label="Residual value (optional)"
                                    hint="What it should still be worth at the end."
                                    error={form.errors.residual_value}
                                >
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={form.data.residual_value}
                                        onChange={(e) => form.setData('residual_value', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Method" error={form.errors.method}>
                                    <select value={form.data.method} onChange={(e) => form.setData('method', e.target.value)} className={inputClass}>
                                        <option value="straight_line">Straight line</option>
                                        <option value="reducing_balance">Reducing balance</option>
                                    </select>
                                </Field>
                                {form.data.method === 'straight_line' ? (
                                    <Field label="Useful life (months)" error={form.errors.useful_life_months}>
                                        <input
                                            type="number"
                                            min="1"
                                            step="1"
                                            value={form.data.useful_life_months}
                                            onChange={(e) => form.setData('useful_life_months', e.target.value)}
                                            className={inputClass}
                                            required
                                        />
                                    </Field>
                                ) : (
                                    <Field label="Rate per year (%)" error={form.errors.annual_rate}>
                                        <input
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            value={form.data.annual_rate}
                                            onChange={(e) => form.setData('annual_rate', e.target.value)}
                                            className={inputClass}
                                            required
                                        />
                                    </Field>
                                )}
                                <Field
                                    label="Depreciation starts (optional)"
                                    hint="Leave blank to start in the month acquired."
                                    error={form.errors.depreciation_starts_on}
                                >
                                    <input
                                        type="date"
                                        value={form.data.depreciation_starts_on}
                                        onChange={(e) => form.setData('depreciation_starts_on', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field
                                    label="Depreciation so far (optional)"
                                    hint="For an older asset whose depreciation is already in the books."
                                    error={form.errors.opening_depreciation}
                                >
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={form.data.opening_depreciation}
                                        onChange={(e) => form.setData('opening_depreciation', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field
                                    label="Paid from"
                                    hint="Leave blank if the cost is already in the books, for example from a vendor bill."
                                    error={form.errors.credit_account_id}
                                >
                                    <AccountSelect
                                        value={form.data.credit_account_id}
                                        onChange={(value) => form.setData('credit_account_id', value)}
                                        accounts={creditAccounts}
                                        placeholder="Already in the books"
                                    />
                                </Field>
                            </div>
                            <Field label="Notes (optional)" error={form.errors.notes}>
                                <textarea
                                    rows={2}
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <div className="flex gap-2">
                                <button type="submit" disabled={form.processing} className={buttonClass}>
                                    Add to register
                                </button>
                                <button type="button" onClick={() => setAdding(false)} className={ghostButtonClass}>
                                    Cancel
                                </button>
                            </div>
                        </form>
                    )}
                </section>
            )}

            <section className="grid gap-3 sm:grid-cols-3">
                <Stat label="Cost" value={money(totals.cost)} />
                <Stat label="Depreciation to date" value={money(totals.depreciation)} />
                <Stat label="Book value" value={money(totals.bookValue)} />
            </section>

            <section className={card}>
                <div className="flex flex-wrap items-end gap-3 border-b p-4">
                    <div className="flex gap-1 rounded-xl border p-1 text-sm">
                        {[
                            ['active', 'In use'],
                            ['disposed', 'Sold or written off'],
                            ['all', 'All'],
                        ].map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                onClick={() => query({ status: value })}
                                className={`rounded-lg px-3 py-1 ${filters.status === value ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'}`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                    <select
                        aria-label="Category"
                        value={filters.category ?? ''}
                        onChange={(e) => query({ category: e.target.value ? Number(e.target.value) : null })}
                        className={inputClass}
                    >
                        <option value="">All categories</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            query({ search: search || null });
                        }}
                    >
                        <input
                            type="search"
                            placeholder="Search code, name, serial, location"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className={`${inputClass} w-72`}
                        />
                    </form>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground bg-muted/40 text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-2 font-medium">Asset</th>
                                <th className="px-4 py-2 font-medium">Category</th>
                                <th className="px-4 py-2 font-medium">Acquired</th>
                                <th className="px-4 py-2 font-medium">Method</th>
                                <th className="px-4 py-2 text-right font-medium">Cost</th>
                                <th className="px-4 py-2 text-right font-medium">Depreciation</th>
                                <th className="px-4 py-2 text-right font-medium">Book value</th>
                                <th className="px-4 py-2 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {assets.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="text-muted-foreground px-4 py-8 text-center">
                                        No assets match.
                                    </td>
                                </tr>
                            )}
                            {assets.map((asset) => (
                                <tr key={asset.id} className="border-border/60 hover:bg-muted/30 border-t">
                                    <td className="px-4 py-2">
                                        <Link
                                            href={route('erp.accounting.assets.show', asset.id)}
                                            className="text-primary font-medium hover:underline"
                                        >
                                            {asset.name}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">{asset.code}</span>
                                    </td>
                                    <td className="px-4 py-2">{asset.category}</td>
                                    <td className="px-4 py-2 tabular-nums">{asset.acquiredOn}</td>
                                    <td className="text-muted-foreground px-4 py-2 text-xs">{asset.method}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(asset.cost)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(asset.depreciation)}</td>
                                    <td className="px-4 py-2 text-right font-medium tabular-nums">{money(asset.bookValue)}</td>
                                    <td className="px-4 py-2">
                                        <StatusBadge status={asset.status} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        {assets.length > 0 && (
                            <tfoot>
                                <tr className="border-t font-semibold">
                                    <td className="px-4 py-2" colSpan={4}>
                                        Total
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(totals.cost)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(totals.depreciation)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(totals.bookValue)}</td>
                                    <td />
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            </section>
        </main>
    );
}
