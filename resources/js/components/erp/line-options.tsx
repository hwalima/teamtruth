import { inputClass } from '@/components/hrm/ui';

/** Selling options saved on a product (Inventory → Products → Selling options). */
export type SellingOptions = { sold_by_length: boolean; colours: string[] };

/** What the salesperson picks on a line: how many pieces, how long each one is, and the colour. */
export type LineExtras = { pieces: string; length: string; colour: string };

export const blankExtras = (): LineExtras => ({ pieces: '', length: '', colour: '' });

type WithMetadata = { metadata?: { sold_by_length?: boolean; colours?: string[] } | null } | null | undefined;

export function sellingOptions(product: WithMetadata): SellingOptions | null {
    const metadata = product?.metadata ?? null;
    const byLength = Boolean(metadata?.sold_by_length);
    const colours = Array.isArray(metadata?.colours) ? metadata.colours.filter((colour) => typeof colour === 'string' && colour !== '') : [];
    return byLength || colours.length > 0 ? { sold_by_length: byLength, colours } : null;
}

const positive = (value: string) => {
    const parsed = Number(value);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
};

/** Total metres for "pieces × length", or null until both numbers are filled in. */
export function lengthQuantity(extras: LineExtras): string | null {
    const pieces = positive(extras.pieces);
    const length = positive(extras.length);
    if (pieces === null || length === null) return null;
    return String(Math.round(pieces * length * 10000) / 10000);
}

/** The text kept on the line, e.g. "12 × 3.6 m · Charcoal Grey". */
export function extrasText(extras: LineExtras, options: SellingOptions | null): string {
    const parts: string[] = [];
    if (options?.sold_by_length && lengthQuantity(extras) !== null) {
        parts.push(`${Number(extras.pieces)} × ${Number(extras.length)} m`);
    }
    if (options && options.colours.length > 0 && extras.colour) {
        parts.push(extras.colour);
    }
    return parts.join(' · ');
}

/** Reads the pieces, length and colour back out of a saved line text. */
export function parseExtras(text: string | null | undefined, options: SellingOptions | null): LineExtras {
    const extras = blankExtras();
    if (!text || !options) return extras;
    for (const part of text.split(' · ').map((piece) => piece.trim())) {
        const match = part.match(/^(\d+(?:\.\d+)?)\s*[×x]\s*(\d+(?:\.\d+)?)\s*m$/i);
        if (match && options.sold_by_length) {
            extras.pieces = match[1];
            extras.length = match[2];
            continue;
        }
        const colour = options.colours.find((candidate) => candidate.toLowerCase() === part.toLowerCase());
        if (colour) extras.colour = colour;
    }
    return extras;
}

/**
 * Extra boxes under a line for products sold by length or in colours.
 * The salesperson types "12" pieces of "3.6" m and the quantity (43.2 m) fills itself in.
 */
export function LineOptions({
    options,
    extras,
    onChange,
    idPrefix,
}: {
    options: SellingOptions | null;
    extras: LineExtras;
    onChange: (extras: LineExtras) => void;
    idPrefix: string;
}) {
    if (!options) return null;
    const total = lengthQuantity(extras);
    const set = (patch: Partial<LineExtras>) => onChange({ ...extras, ...patch });

    return (
        <div className="bg-muted/40 mt-2 flex flex-wrap items-end gap-3 rounded-xl px-3 py-2">
            {options.sold_by_length && (
                <>
                    <label className="grid gap-1 text-xs" htmlFor={`${idPrefix}-pieces`}>
                        <span className="text-muted-foreground">Pieces</span>
                        <input
                            id={`${idPrefix}-pieces`}
                            type="number"
                            min="0"
                            step="any"
                            inputMode="decimal"
                            value={extras.pieces}
                            onChange={(e) => set({ pieces: e.target.value })}
                            className={`${inputClass} w-24 text-right`}
                            placeholder="12"
                        />
                    </label>
                    <span className="text-muted-foreground pb-2.5 text-sm">×</span>
                    <label className="grid gap-1 text-xs" htmlFor={`${idPrefix}-length`}>
                        <span className="text-muted-foreground">Length each (m)</span>
                        <input
                            id={`${idPrefix}-length`}
                            type="number"
                            min="0"
                            step="any"
                            inputMode="decimal"
                            value={extras.length}
                            onChange={(e) => set({ length: e.target.value })}
                            className={`${inputClass} w-28 text-right`}
                            placeholder="3.6"
                        />
                    </label>
                    <span className="pb-2.5 text-sm font-medium tabular-nums">{total !== null ? `= ${total} m` : 'Qty fills in'}</span>
                </>
            )}
            {options.colours.length > 0 && (
                <label className="grid gap-1 text-xs" htmlFor={`${idPrefix}-colour`}>
                    <span className="text-muted-foreground">Colour</span>
                    <select
                        id={`${idPrefix}-colour`}
                        value={extras.colour}
                        onChange={(e) => set({ colour: e.target.value })}
                        className={`${inputClass} w-44`}
                    >
                        <option value="">Choose colour</option>
                        {options.colours.map((colour) => (
                            <option key={colour} value={colour}>
                                {colour}
                            </option>
                        ))}
                    </select>
                </label>
            )}
        </div>
    );
}
