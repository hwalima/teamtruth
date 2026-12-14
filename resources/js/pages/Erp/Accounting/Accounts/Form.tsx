import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';
import { route } from 'ziggy-js';

type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'expense';
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    account: {
        id: number;
        code: string;
        name: string;
        account_type: AccountType;
        parent_id: number | null;
        is_group: boolean;
        allow_reconciliation: boolean;
        is_active: boolean;
    } | null;
    defaultType: AccountType;
    groups: { id: number; code: string; name: string; account_type: AccountType }[];
    locked: { type: boolean; group: boolean };
};

const types: AccountType[] = ['asset', 'liability', 'equity', 'income', 'expense'];
const inputClass =
    'border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 min-h-10 w-full rounded-xl border px-3 text-sm shadow-sm transition outline-none focus:ring-4 disabled:opacity-60';

export default function AccountForm({ account, defaultType, groups, locked }: Props) {
    const form = useForm({
        code: account?.code ?? '',
        name: account?.name ?? '',
        account_type: account?.account_type ?? defaultType,
        parent_id: account?.parent_id?.toString() ?? '',
        is_group: account?.is_group ?? false,
        allow_reconciliation: account?.allow_reconciliation ?? false,
        is_active: account?.is_active ?? true,
    });
    const errors = form.errors as Record<string, string>;
    const parents = groups.filter((group) => group.account_type === form.data.account_type);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, parent_id: data.parent_id || null }));
        if (account) {
            form.put(route('erp.accounting.accounts.update', account.id));
        } else {
            form.post(route('erp.accounting.accounts.store'));
        }
    };

    return (
        <main className="mx-auto max-w-3xl space-y-6 p-4 sm:p-6">
            <header>
                <Link
                    href={account ? route('erp.accounting.accounts.show', account.id) : route('erp.accounting.accounts.index')}
                    className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline"
                >
                    <ArrowLeft className="size-4" /> {account ? `${account.code} — ${account.name}` : 'Chart of accounts'}
                </Link>
                <h1 className="mt-1 text-2xl font-semibold">{account ? 'Edit account' : 'Add account'}</h1>
            </header>

            <form onSubmit={submit} className="bg-card/70 space-y-5 rounded-xl border p-5 sm:p-6">
                <div className="grid gap-4 sm:grid-cols-[10rem_1fr]">
                    <Field label="Code" error={errors.code}>
                        <input required value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} className={inputClass} />
                    </Field>
                    <Field label="Name" error={errors.name}>
                        <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={inputClass} />
                    </Field>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Type"
                        error={errors.account_type}
                        hint={locked.type ? 'Fixed: the account already has postings or sub-accounts.' : undefined}
                    >
                        <select
                            value={form.data.account_type}
                            disabled={locked.type}
                            onChange={(e) => {
                                form.setData((data) => ({ ...data, account_type: e.target.value as AccountType, parent_id: '' }));
                            }}
                            className={inputClass}
                        >
                            {types.map((type) => (
                                <option key={type} value={type}>
                                    {type.charAt(0).toUpperCase() + type.slice(1)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Parent group (optional)" error={errors.parent_id}>
                        <select value={form.data.parent_id} onChange={(e) => form.setData('parent_id', e.target.value)} className={inputClass}>
                            <option value="">No parent</option>
                            {parents.map((group) => (
                                <option key={group.id} value={group.id}>
                                    {group.code} — {group.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
                <div className="space-y-2.5">
                    <Check
                        label="Group account: holds sub-accounts, nothing is posted to it directly"
                        checked={form.data.is_group}
                        disabled={locked.group}
                        onChange={(value) =>
                            form.setData((data) => ({ ...data, is_group: value, allow_reconciliation: value ? false : data.allow_reconciliation }))
                        }
                    />
                    <Check
                        label="Allow reconciliation (bank and control accounts)"
                        checked={form.data.allow_reconciliation}
                        disabled={form.data.is_group}
                        onChange={(value) => form.setData('allow_reconciliation', value)}
                    />
                    {errors.allow_reconciliation && <p className="text-destructive text-xs">{errors.allow_reconciliation}</p>}
                    {account && (
                        <Check
                            label="Active: can be posted to"
                            checked={form.data.is_active}
                            onChange={(value) => form.setData('is_active', value)}
                        />
                    )}
                </div>
                <div className="flex flex-wrap gap-3 pt-2">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-primary text-primary-foreground inline-flex min-h-10 items-center rounded-xl px-5 text-sm font-semibold shadow-sm disabled:opacity-60"
                    >
                        {account ? 'Save account' : 'Add account'}
                    </button>
                    <Link
                        href={account ? route('erp.accounting.accounts.show', account.id) : route('erp.accounting.accounts.index')}
                        className="border-border/70 hover:bg-primary/10 inline-flex min-h-10 items-center rounded-xl border px-4 text-sm font-medium"
                    >
                        Cancel
                    </Link>
                </div>
            </form>
        </main>
    );
}

function Field({ label, error, hint, children }: { label: string; error?: string; hint?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1.5 text-sm">
            <span className="font-medium">{label}</span>
            {children}
            {hint && <span className="text-muted-foreground text-xs">{hint}</span>}
            {error && <span className="text-destructive text-xs">{error}</span>}
        </label>
    );
}

function Check({
    label,
    checked,
    disabled = false,
    onChange,
}: {
    label: string;
    checked: boolean;
    disabled?: boolean;
    onChange: (value: boolean) => void;
}) {
    return (
        <label className={`flex items-center gap-2.5 text-sm ${disabled ? 'opacity-60' : ''}`}>
            <input
                type="checkbox"
                checked={checked}
                disabled={disabled}
                onChange={(e) => onChange(e.target.checked)}
                className="border-input accent-primary h-4 w-4 rounded"
            />
            {label}
        </label>
    );
}
