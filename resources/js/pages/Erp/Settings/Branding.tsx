import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type Props = {
    company: {
        name: string;
        legal_name: string | null;
        registration_no: string | null;
        tax_no: string | null;
        vat_no: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        website: string | null;
        default_currency: string;
        workspace_id: number | null;
    };
    workspaces: Array<{ id: number; name: string }>;
    branding: {
        logo_url: string | null;
        primary_color: string | null;
        secondary_color: string | null;
        accent_color: string | null;
        letterhead_footer_text: string | null;
    };
    currencies: Array<{ code: string; name: string }>;
};

export default function Branding({ company, branding, currencies, workspaces }: Props) {
    const form = useForm({
        ...company,
        workspace_id: company.workspace_id ? String(company.workspace_id) : '',
        primary_color: branding.primary_color ?? '#1e293b',
        secondary_color: branding.secondary_color ?? '#475569',
        accent_color: branding.accent_color ?? '#2563eb',
        letterhead_footer_text: branding.letterhead_footer_text ?? '',
        logo: null as File | null,
        _method: 'PATCH',
    });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(route('erp.settings.branding.update'), { forceFormData: true });
    };

    return (
        <main className="mx-auto max-w-3xl space-y-8 p-6">
            <section>
                <h1 className="text-2xl font-semibold">Company details and branding</h1>
                <p className="text-muted-foreground mt-2 text-sm">
                    These details, the logo and colors form the header of every PDF produced for this company.
                </p>
            </section>

            <form onSubmit={submit} className="space-y-6">
                <section className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
                    <h2 className="text-lg font-medium sm:col-span-2">Company details</h2>
                    <Field
                        label="Trading name"
                        name="name"
                        value={form.data.name}
                        onChange={(value) => form.setData('name', value)}
                        error={errors.name}
                        required
                    />
                    <Field
                        label="Legal name"
                        name="legal_name"
                        value={form.data.legal_name ?? ''}
                        onChange={(value) => form.setData('legal_name', value)}
                        error={errors.legal_name}
                    />
                    <Field
                        label="Registration number"
                        name="registration_no"
                        value={form.data.registration_no ?? ''}
                        onChange={(value) => form.setData('registration_no', value)}
                        error={errors.registration_no}
                    />
                    <Field
                        label="Tax number"
                        name="tax_no"
                        value={form.data.tax_no ?? ''}
                        onChange={(value) => form.setData('tax_no', value)}
                        error={errors.tax_no}
                    />
                    <Field
                        label="VAT number"
                        name="vat_no"
                        value={form.data.vat_no ?? ''}
                        onChange={(value) => form.setData('vat_no', value)}
                        error={errors.vat_no}
                    />
                    <Field
                        label="Phone"
                        name="phone"
                        value={form.data.phone ?? ''}
                        onChange={(value) => form.setData('phone', value)}
                        error={errors.phone}
                    />
                    <Field
                        label="Email"
                        name="email"
                        type="email"
                        value={form.data.email ?? ''}
                        onChange={(value) => form.setData('email', value)}
                        error={errors.email}
                    />
                    <Field
                        label="Website"
                        name="website"
                        type="url"
                        value={form.data.website ?? ''}
                        onChange={(value) => form.setData('website', value)}
                        error={errors.website}
                    />
                    <label className="grid gap-1 text-sm">
                        Default currency
                        <select
                            value={form.data.default_currency}
                            onChange={(event) => form.setData('default_currency', event.target.value)}
                            className="bg-background rounded-md border px-3 py-2"
                        >
                            {currencies.map((currency) => (
                                <option key={currency.code} value={currency.code}>
                                    {currency.code} - {currency.name}
                                </option>
                            ))}
                        </select>
                        {errors.default_currency && <span className="text-destructive">{errors.default_currency}</span>}
                    </label>
                    <label className="grid gap-1 text-sm">
                        Project workspace
                        <select
                            value={form.data.workspace_id}
                            onChange={(event) => form.setData('workspace_id', event.target.value)}
                            className="bg-background rounded-md border px-3 py-2"
                        >
                            <option value="">Not linked</option>
                            {workspaces.map((workspace) => (
                                <option key={workspace.id} value={String(workspace.id)}>
                                    {workspace.name}
                                </option>
                            ))}
                        </select>
                        <span className="text-muted-foreground text-xs">Its projects appear on timesheets and requisitions.</span>
                        {errors.workspace_id && <span className="text-destructive">{errors.workspace_id}</span>}
                    </label>
                    <label className="grid gap-1 text-sm sm:col-span-2">
                        Address
                        <textarea
                            value={form.data.address ?? ''}
                            onChange={(event) => form.setData('address', event.target.value)}
                            className="bg-background min-h-20 rounded-md border px-3 py-2"
                        />
                        {errors.address && <span className="text-destructive">{errors.address}</span>}
                    </label>
                </section>

                <section className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
                    <h2 className="text-lg font-medium sm:col-span-2">Document branding</h2>
                    {branding.logo_url && (
                        <div className="sm:col-span-2">
                            <img src={branding.logo_url} alt={`${company.name} logo`} className="max-h-20 max-w-48 object-contain" />
                        </div>
                    )}
                    <label className="grid gap-1 text-sm sm:col-span-2">
                        Logo (PNG, JPEG, or GIF; up to 2 MB)
                        <input
                            type="file"
                            accept="image/png,image/jpeg,image/gif"
                            onChange={(event) => form.setData('logo', event.target.files?.[0] ?? null)}
                            className="bg-background rounded-md border px-3 py-2"
                        />
                        {errors.logo && <span className="text-destructive">{errors.logo}</span>}
                    </label>
                    <ColorField
                        label="Primary color"
                        value={form.data.primary_color}
                        onChange={(value) => form.setData('primary_color', value)}
                        error={errors.primary_color}
                    />
                    <ColorField
                        label="Secondary color"
                        value={form.data.secondary_color}
                        onChange={(value) => form.setData('secondary_color', value)}
                        error={errors.secondary_color}
                    />
                    <ColorField
                        label="Accent color"
                        value={form.data.accent_color}
                        onChange={(value) => form.setData('accent_color', value)}
                        error={errors.accent_color}
                    />
                    <label className="grid gap-1 text-sm sm:col-span-2">
                        Document footer (printed at the bottom of every PDF)
                        <textarea
                            value={form.data.letterhead_footer_text}
                            onChange={(event) => form.setData('letterhead_footer_text', event.target.value)}
                            className="bg-background min-h-20 rounded-md border px-3 py-2"
                        />
                        {errors.letterhead_footer_text && <span className="text-destructive">{errors.letterhead_footer_text}</span>}
                    </label>
                </section>

                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-primary text-primary-foreground rounded-md px-4 py-2 text-sm font-medium disabled:opacity-60"
                >
                    {form.processing ? 'Saving…' : 'Save company settings'}
                </button>
            </form>
        </main>
    );
}

function Field({
    label,
    name,
    value,
    onChange,
    error,
    type = 'text',
    required = false,
}: {
    label: string;
    name: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    required?: boolean;
}) {
    return (
        <label className="grid gap-1 text-sm">
            {label}
            <input
                name={name}
                type={type}
                required={required}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="bg-background rounded-md border px-3 py-2"
            />
            {error && <span className="text-destructive">{error}</span>}
        </label>
    );
}

function ColorField({ label, value, onChange, error }: { label: string; value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <label className="grid gap-1 text-sm">
            {label}
            <div className="flex gap-2">
                <input type="color" value={value} onChange={(event) => onChange(event.target.value)} className="h-10 w-14 rounded border" />
                <input
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    className="bg-background min-w-0 flex-1 rounded-md border px-3 py-2"
                />
            </div>
            {error && <span className="text-destructive">{error}</span>}
        </label>
    );
}
