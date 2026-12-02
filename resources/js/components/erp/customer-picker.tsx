import { inputClass } from '@/components/hrm/ui';
import { useId } from 'react';

export type PickerCustomer = { id: number; name: string; code: string };
export type CustomerValue = { customer_id: string; customer_name: string; customer_email: string; customer_phone: string };

export const blankCustomer: CustomerValue = { customer_id: '', customer_name: '', customer_email: '', customer_phone: '' };

const findByName = (customers: PickerCustomer[], text: string) => {
    const wanted = text.trim().replace(/\s+/g, ' ').toLowerCase();
    return wanted === '' ? undefined : customers.find((customer) => customer.name.toLowerCase() === wanted);
};

/**
 * Type a customer's name: an existing customer is picked from the suggestions,
 * and a new name is saved as a customer when the document is saved.
 */
export function CustomerPicker({
    customers,
    value,
    onChange,
    error,
    documentName = 'invoice',
}: {
    customers: PickerCustomer[];
    value: CustomerValue;
    onChange: (value: CustomerValue) => void;
    error?: string;
    documentName?: string;
}) {
    const listId = useId();
    const picked = customers.find((customer) => String(customer.id) === value.customer_id);
    const text = value.customer_name || picked?.name || '';
    const isNew = !picked && text.trim() !== '';

    const type = (next: string) => {
        const match = findByName(customers, next);
        onChange({ ...value, customer_id: match ? String(match.id) : '', customer_name: next });
    };

    return (
        <div className="space-y-2">
            <input
                type="text"
                list={listId}
                value={text}
                onChange={(e) => type(e.target.value)}
                placeholder="Start typing a customer name"
                autoComplete="off"
                aria-label="Customer"
                className={inputClass}
                required
            />
            <datalist id={listId}>
                {customers.map((customer) => (
                    <option key={customer.id} value={customer.name}>
                        {customer.code}
                    </option>
                ))}
            </datalist>
            {picked && <p className="text-muted-foreground text-xs">Existing customer · {picked.code}</p>}
            {isNew && (
                <div className="border-primary/30 bg-primary/5 space-y-2 rounded-xl border p-3">
                    <p className="text-sm">
                        <strong>New customer.</strong> “{text.trim()}” will be saved with this {documentName}, so you can pick them next time.
                    </p>
                    <div className="grid gap-2">
                        <input
                            type="email"
                            value={value.customer_email}
                            onChange={(e) => onChange({ ...value, customer_email: e.target.value })}
                            placeholder="Email (optional)"
                            aria-label="New customer email"
                            className={inputClass}
                        />
                        <input
                            type="tel"
                            value={value.customer_phone}
                            onChange={(e) => onChange({ ...value, customer_phone: e.target.value })}
                            placeholder="Phone (optional)"
                            aria-label="New customer phone"
                            className={inputClass}
                        />
                    </div>
                </div>
            )}
            {error && <p className="text-destructive text-sm">{error}</p>}
        </div>
    );
}
