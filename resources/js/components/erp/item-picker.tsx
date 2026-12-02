import { inputClass } from '@/components/hrm/ui';
import { useId } from 'react';

export type PickerProduct = { id: number; sku: string; name: string; sale_price?: string | null; unit?: { abbreviation: string } | null };

/**
 * One box for a line item: pick one of the company's products from the
 * suggestions (its unit and price fill in), or just type what was sold.
 */
export function ItemPicker({
    products,
    text,
    onChange,
    placeholder = 'Type an item, or pick a product',
    disabled = false,
}: {
    products: PickerProduct[];
    text: string;
    onChange: (text: string, product: PickerProduct | null) => void;
    placeholder?: string;
    disabled?: boolean;
}) {
    const listId = useId();
    const match = (value: string) => {
        const wanted = value.trim().toLowerCase();
        return wanted === ''
            ? null
            : (products.find((product) => product.name.toLowerCase() === wanted || product.sku.toLowerCase() === wanted) ?? null);
    };

    return (
        <>
            <input
                type="text"
                list={products.length > 0 ? listId : undefined}
                value={text}
                onChange={(e) => {
                    const product = match(e.target.value);
                    onChange(product ? product.name : e.target.value, product);
                }}
                placeholder={products.length > 0 ? placeholder : 'What was sold'}
                autoComplete="off"
                className={inputClass}
                disabled={disabled}
                required
            />
            {products.length > 0 && (
                <datalist id={listId}>
                    {products.map((product) => (
                        <option key={product.id} value={product.name}>
                            {product.sku}
                        </option>
                    ))}
                </datalist>
            )}
        </>
    );
}
