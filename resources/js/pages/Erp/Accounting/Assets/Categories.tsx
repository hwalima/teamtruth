import { AccountSelect, buttonClass, Field, ghostButtonClass, type Account } from '@/components/accounting/fixed-assets';
import { card, inputClass } from '@/components/accounting/project-finance';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Category = {
    id: number;
    name: string;
    method: string;
    useful_life_months: number | null;
    annual_rate: string | null;
    is_active: boolean;
    asset_account_id: number;
    depreciation_account_id: number;
    expense_account_id: number;
    assetAccount: string;
    depreciationAccount: string;
    expenseAccount: string;
    assets: number;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    categories: Category[];
    assetAccounts: Account[];
    expenseAccounts: Account[];
    canManage: boolean;
};

const blank = {
    name: '',
    asset_account_id: '',
    depreciation_account_id: '',
    expense_account_id: '',
    method: 'straight_line',
    useful_life_months: '',
    annual_rate: '',
    is_active: true,
};

export default function AssetCategories({ company, categories, assetAccounts, expenseAccounts, canManage }: Props) {
    const [editing, setEditing] = useState<number | 'new' | null>(categories.length === 0 && canManage ? 'new' : null);
    const form = useForm(blank);

    const open = (category: Category | null) => {
        form.clearErrors();
        if (!category) {
            form.setData(blank);
            setEditing('new');
            return;
        }
        form.setData({
            name: category.name,
            asset_account_id: String(category.asset_account_id),
            depreciation_account_id: String(category.depreciation_account_id),
            expense_account_id: String(category.expense_account_id),
            method: category.method,
            useful_life_months: category.useful_life_months ? String(category.useful_life_months) : '',
            annual_rate: category.annual_rate ? String(Number(category.annual_rate)) : '',
            is_active: category.is_active,
        });
        setEditing(category.id);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            useful_life_months: data.method === 'straight_line' ? data.useful_life_months : null,
            annual_rate: data.method === 'reducing_balance' ? data.annual_rate : null,
        }));
        const options = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') {
            form.post(route('erp.accounting.asset-categories.store'), options);
        } else if (editing !== null) {
            form.put(route('erp.accounting.asset-categories.update', editing), options);
        }
    };

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-muted-foreground text-sm">
                        <Link href={route('erp.accounting.assets.index')} className="hover:underline">
                            Fixed assets
                        </Link>{' '}
                        · {company.name}
                    </p>
                    <h1 className="text-2xl font-semibold">Asset categories</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Each category says where its assets are held in the books, where depreciation builds up and which expense it is charged to,
                        with the usual method for new assets.
                    </p>
                </div>
                {canManage && editing === null && (
                    <button type="button" onClick={() => open(null)} className={buttonClass}>
                        Add category
                    </button>
                )}
            </header>

            {editing !== null && canManage && (
                <section className={`${card} p-5`}>
                    <h2 className="font-semibold">{editing === 'new' ? 'New category' : 'Edit category'}</h2>
                    <form onSubmit={submit} className="mt-4 grid gap-4">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Field label="Name" error={form.errors.name}>
                                <input
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    className={inputClass}
                                    required
                                />
                            </Field>
                            <Field label="Asset account" hint="Where the cost is held." error={form.errors.asset_account_id}>
                                <AccountSelect
                                    value={form.data.asset_account_id}
                                    onChange={(value) => form.setData('asset_account_id', value)}
                                    accounts={assetAccounts}
                                    placeholder="Choose an account"
                                    required
                                />
                            </Field>
                            <Field
                                label="Accumulated depreciation account"
                                hint="Where depreciation builds up."
                                error={form.errors.depreciation_account_id}
                            >
                                <AccountSelect
                                    value={form.data.depreciation_account_id}
                                    onChange={(value) => form.setData('depreciation_account_id', value)}
                                    accounts={assetAccounts}
                                    placeholder="Choose an account"
                                    required
                                />
                            </Field>
                            <Field label="Depreciation expense account" error={form.errors.expense_account_id}>
                                <AccountSelect
                                    value={form.data.expense_account_id}
                                    onChange={(value) => form.setData('expense_account_id', value)}
                                    accounts={expenseAccounts}
                                    placeholder="Choose an account"
                                    required
                                />
                            </Field>
                            <Field label="Usual method" error={form.errors.method}>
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
                            <label className="flex items-center gap-2 self-end pb-2 text-sm">
                                <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                                In use for new assets
                            </label>
                        </div>
                        <div className="flex gap-2">
                            <button type="submit" disabled={form.processing} className={buttonClass}>
                                Save category
                            </button>
                            <button type="button" onClick={() => setEditing(null)} className={ghostButtonClass}>
                                Cancel
                            </button>
                        </div>
                    </form>
                </section>
            )}

            <section className={card}>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground bg-muted/40 text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-2 font-medium">Category</th>
                                <th className="px-4 py-2 font-medium">Method</th>
                                <th className="px-4 py-2 font-medium">Asset account</th>
                                <th className="px-4 py-2 font-medium">Accumulated depreciation</th>
                                <th className="px-4 py-2 font-medium">Expense</th>
                                <th className="px-4 py-2 text-right font-medium">Assets</th>
                                {canManage && <th className="px-4 py-2" />}
                            </tr>
                        </thead>
                        <tbody>
                            {categories.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-muted-foreground px-4 py-8 text-center">
                                        No categories yet.
                                    </td>
                                </tr>
                            )}
                            {categories.map((category) => (
                                <tr key={category.id} className="border-border/60 border-t">
                                    <td className="px-4 py-2 font-medium">
                                        {category.name}
                                        {!category.is_active && <span className="text-muted-foreground block text-xs font-normal">Not in use</span>}
                                    </td>
                                    <td className="px-4 py-2">
                                        {category.method === 'straight_line'
                                            ? `Straight line, ${category.useful_life_months} months`
                                            : `Reducing balance, ${Number(category.annual_rate)}% a year`}
                                    </td>
                                    <td className="px-4 py-2">{category.assetAccount}</td>
                                    <td className="px-4 py-2">{category.depreciationAccount}</td>
                                    <td className="px-4 py-2">{category.expenseAccount}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{category.assets}</td>
                                    {canManage && (
                                        <td className="px-4 py-2 text-right">
                                            <button type="button" onClick={() => open(category)} className={ghostButtonClass}>
                                                Edit
                                            </button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    );
}
