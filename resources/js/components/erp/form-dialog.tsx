import { secondaryButton } from '@/components/hrm/ui';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Check, History, LoaderCircle, type LucideIcon } from 'lucide-react';
import type { CSSProperties, FormEvent, ReactNode } from 'react';

export type Tone = 'emerald' | 'rose' | 'amber' | 'sky';

const sizes = { md: 'sm:max-w-lg', lg: 'sm:max-w-xl', xl: 'sm:max-w-2xl' } as const;

/** Tailwind classes per tone, written out in full so the build keeps them. */
export const tones: Record<Tone, { band: string; icon: string; ring: string; text: string; button: string; focus: string; pill: string }> = {
    emerald: {
        band: 'from-emerald-500/20 via-emerald-500/5',
        icon: 'bg-emerald-500 shadow-emerald-500/40',
        ring: 'bg-emerald-400/40',
        text: 'text-emerald-700 dark:text-emerald-300',
        button: 'bg-emerald-600! hover:bg-emerald-500! shadow-emerald-600/30',
        focus: 'focus-within:border-emerald-500/60 focus-within:ring-emerald-500/15',
        pill: 'bg-emerald-500',
    },
    rose: {
        band: 'from-rose-500/20 via-rose-500/5',
        icon: 'bg-rose-500 shadow-rose-500/40',
        ring: 'bg-rose-400/40',
        text: 'text-rose-700 dark:text-rose-300',
        button: 'bg-rose-600! hover:bg-rose-500! shadow-rose-600/30',
        focus: 'focus-within:border-rose-500/60 focus-within:ring-rose-500/15',
        pill: 'bg-rose-500',
    },
    amber: {
        band: 'from-amber-500/25 via-amber-500/5',
        icon: 'bg-amber-500 shadow-amber-500/40',
        ring: 'bg-amber-400/40',
        text: 'text-amber-700 dark:text-amber-300',
        button: 'bg-amber-600! hover:bg-amber-500! shadow-amber-600/30',
        focus: 'focus-within:border-amber-500/60 focus-within:ring-amber-500/15',
        pill: 'bg-amber-500',
    },
    sky: {
        band: 'from-sky-500/20 via-sky-500/5',
        icon: 'bg-sky-500 shadow-sky-500/40',
        ring: 'bg-sky-400/40',
        text: 'text-sky-700 dark:text-sky-300',
        button: 'bg-sky-600! hover:bg-sky-500! shadow-sky-600/30',
        focus: 'focus-within:border-sky-500/60 focus-within:ring-sky-500/15',
        pill: 'bg-sky-500',
    },
};

/** Fades and lifts each block in, one after another. */
export const rise = (step: number): CSSProperties => ({
    animation: 'fadeInUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) both',
    animationDelay: `${80 + step * 60}ms`,
});

/** The input look used inside these dialogs; pl-10 is added when a field has an icon. */
export const fancyInput =
    'border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 min-h-11 w-full rounded-xl border px-3.5 py-2.5 text-sm shadow-sm transition outline-none! focus:ring-4 disabled:opacity-60';

/**
 * A dialog that fits any screen: the coloured header and the buttons stay in
 * view, and only the fields in between scroll when the window is short.
 */
export function FormDialog({
    open = true,
    onClose,
    busy = false,
    tone,
    icon: Icon,
    iconKey,
    title,
    description,
    header,
    onSubmit,
    footer,
    size = 'md',
    children,
}: {
    open?: boolean;
    onClose: () => void;
    busy?: boolean;
    tone: Tone;
    icon: LucideIcon;
    /** Changing it replays the icon's entrance, e.g. when the tone flips. */
    iconKey?: string;
    title: ReactNode;
    description?: ReactNode;
    /** Extra content in the coloured band, such as a switch. */
    header?: ReactNode;
    onSubmit: (event: FormEvent) => void;
    footer: ReactNode;
    size?: 'md' | 'lg' | 'xl';
    children: ReactNode;
}) {
    const t = tones[tone];

    return (
        <Dialog open={open} onOpenChange={(value) => !value && !busy && onClose()}>
            <DialogContent
                className={`flex max-h-[calc(100dvh-1.5rem)] w-[calc(100vw-1.5rem)] flex-col gap-0 overflow-hidden rounded-2xl p-0 ${sizes[size]}`}
            >
                <form onSubmit={onSubmit} className="flex min-h-0 flex-1 flex-col">
                    <div
                        className={`relative shrink-0 bg-gradient-to-br ${t.band} to-transparent px-5 pt-5 pb-4 transition-colors duration-500 sm:px-6`}
                    >
                        <div className="flex items-center gap-3 pr-6 sm:gap-4">
                            <div className="relative grid size-11 shrink-0 place-items-center sm:size-12">
                                <span className={`absolute inset-0 animate-ping rounded-2xl ${t.ring} [animation-duration:2.4s]`} />
                                <span
                                    key={iconKey ?? tone}
                                    className={`relative grid size-11 place-items-center rounded-2xl text-white shadow-lg transition-colors duration-500 sm:size-12 ${t.icon}`}
                                    style={{ animation: 'fadeInUp 0.35s ease both' }}
                                >
                                    <Icon className="size-5 sm:size-6" strokeWidth={2.5} />
                                </span>
                            </div>
                            <DialogHeader className="min-w-0 space-y-0.5 border-b-0 pb-0 text-left">
                                <DialogTitle className="text-lg leading-tight sm:text-xl">{title}</DialogTitle>
                                {description && <DialogDescription className="text-xs sm:text-sm">{description}</DialogDescription>}
                            </DialogHeader>
                        </div>
                        {header}
                    </div>

                    <div className="form-dialog-body min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 sm:px-6 sm:py-5">
                        {children}
                    </div>

                    <div className="bg-muted/30 flex shrink-0 flex-col-reverse gap-2 border-t px-5 py-3 sm:flex-row sm:justify-end sm:px-6 sm:py-4">
                        {footer}
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** A two-way switch with a sliding pill, for the coloured band. */
export function SegmentedSwitch<T extends string>({
    value,
    onChange,
    options,
    label,
}: {
    value: T;
    onChange: (value: T) => void;
    options: readonly { value: T; label: string; icon: LucideIcon; tone: Tone }[];
    label: string;
}) {
    const index = Math.max(
        0,
        options.findIndex((o) => o.value === value),
    );
    const width = 100 / options.length;

    return (
        <div className="bg-background/70 relative mt-4 flex rounded-2xl border p-1 shadow-inner backdrop-blur" role="radiogroup" aria-label={label}>
            <span
                aria-hidden
                className={`absolute inset-y-1 rounded-xl shadow-md transition-all duration-300 ease-out ${tones[options[index].tone].pill}`}
                style={{ left: `calc(${index * width}% + 0.25rem)`, width: `calc(${width}% - 0.5rem)` }}
            />
            {options.map(({ value: optionValue, label: optionLabel, icon: ItemIcon }) => {
                const active = optionValue === value;
                return (
                    <button
                        key={optionValue}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        onClick={() => onChange(optionValue)}
                        className={`relative z-10 flex min-h-9 flex-1 items-center justify-center gap-2 rounded-xl bg-transparent! text-sm font-semibold transition-colors duration-300 ${active ? 'text-white' : 'text-muted-foreground hover:text-foreground'}`}
                    >
                        <ItemIcon className="size-4" /> {optionLabel}
                    </button>
                );
            })}
        </div>
    );
}

export function FieldError({ message }: { message?: string }) {
    return message ? <p className="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{message}</p> : null;
}

/** A labelled field, with an optional icon shown inside the input. */
export function FancyField({
    label,
    icon: Icon,
    error,
    className = '',
    style,
    children,
}: {
    label: string;
    icon?: LucideIcon;
    error?: string;
    className?: string;
    style?: CSSProperties;
    children: ReactNode;
}) {
    return (
        <label className={`block ${className}`} style={style}>
            <span className="text-muted-foreground mb-1.5 block text-xs font-medium tracking-wide uppercase">{label}</span>
            <span className="relative block">
                {Icon && <Icon className="text-muted-foreground pointer-events-none absolute top-3.5 left-3.5 z-10 size-4" />}
                {children}
            </span>
            <FieldError message={error} />
        </label>
    );
}

/** A large amount entry with the currency beside it. */
export function AmountInput({
    value,
    onChange,
    currency,
    tone,
    invalid = false,
    autoFocus = false,
}: {
    value: string;
    onChange: (value: string) => void;
    currency?: string | null;
    tone: Tone;
    invalid?: boolean;
    autoFocus?: boolean;
}) {
    return (
        <label
            className={`bg-background/70 flex items-baseline gap-3 rounded-2xl border px-4 py-2.5 shadow-sm transition focus-within:ring-4 sm:py-3 ${tones[tone].focus} ${invalid ? 'border-rose-400' : ''}`}
        >
            {currency && <span className="text-muted-foreground text-sm font-semibold tracking-wide">{currency}</span>}
            <input
                type="number"
                inputMode="decimal"
                step="0.01"
                min="0.01"
                required
                autoFocus={autoFocus}
                placeholder="0.00"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                className="placeholder:text-muted-foreground/40 w-full min-w-0 [appearance:textfield] bg-transparent text-2xl font-bold tabular-nums outline-none! sm:text-3xl [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                aria-label="Amount"
            />
        </label>
    );
}

/** The amber box asking why a record is being changed or removed. */
export function ReasonBox({
    value,
    onChange,
    error,
    label = 'Reason for the change, kept on the history with your name',
    required = true,
    style,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    label?: string;
    required?: boolean;
    style?: CSSProperties;
}) {
    return (
        <div className="rounded-2xl border border-amber-300/60 bg-amber-50/70 p-3 dark:border-amber-500/30 dark:bg-amber-500/5" style={style}>
            <label className="block">
                <span className="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-amber-800 dark:text-amber-300">
                    <History className="size-3.5 shrink-0" /> {label}
                </span>
                <textarea rows={2} required={required} value={value} onChange={(e) => onChange(e.target.value)} className={fancyInput} />
            </label>
            <FieldError message={error} />
        </div>
    );
}

export function CancelButton({ onClick, disabled }: { onClick: () => void; disabled?: boolean }) {
    return (
        <button type="button" className={secondaryButton} onClick={onClick} disabled={disabled}>
            Cancel
        </button>
    );
}

export function SubmitButton({
    tone,
    busy = false,
    disabled = false,
    icon: Icon = Check,
    children,
}: {
    tone: Tone;
    busy?: boolean;
    disabled?: boolean;
    icon?: LucideIcon;
    children: ReactNode;
}) {
    return (
        <button
            type="submit"
            disabled={busy || disabled}
            className={`inline-flex min-h-10 items-center justify-center gap-2 rounded-xl px-5 py-2 text-sm font-semibold text-white shadow-lg transition-all duration-300 hover:-translate-y-0.5 disabled:translate-y-0 disabled:opacity-50 disabled:shadow-none ${tones[tone].button}`}
        >
            {busy ? <LoaderCircle className="size-4 animate-spin" /> : <Icon className="size-4" />}
            {children}
        </button>
    );
}

/** A yes / no question in the same look, e.g. before deleting or cancelling. */
export function ConfirmDialog({
    open,
    onClose,
    onConfirm,
    busy = false,
    tone = 'rose',
    icon,
    title,
    description,
    confirmLabel,
    cancelLabel = 'Cancel',
    children,
}: {
    open: boolean;
    onClose: () => void;
    onConfirm: () => void;
    busy?: boolean;
    tone?: Tone;
    icon: LucideIcon;
    title: ReactNode;
    description?: ReactNode;
    confirmLabel: ReactNode;
    cancelLabel?: string;
    children?: ReactNode;
}) {
    return (
        <FormDialog
            open={open}
            onClose={onClose}
            busy={busy}
            tone={tone}
            icon={icon}
            title={title}
            onSubmit={(event) => {
                event.preventDefault();
                onConfirm();
            }}
            footer={
                <>
                    <button type="button" className={secondaryButton} onClick={onClose} disabled={busy}>
                        {cancelLabel}
                    </button>
                    <SubmitButton tone={tone} busy={busy} icon={icon}>
                        {confirmLabel}
                    </SubmitButton>
                </>
            }
        >
            {description && <p className="text-muted-foreground text-sm leading-relaxed">{description}</p>}
            {children}
        </FormDialog>
    );
}
