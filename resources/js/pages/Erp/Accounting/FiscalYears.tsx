import { readableDate } from '@/components/erp/list-tools';
import { Link, router, useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type FormEvent } from 'react';
import { route } from 'ziggy-js';

type Period = { id: number; name: string; starts_on: string; ends_on: string; status: string };
type FiscalYear = { id: number; name: string; starts_on: string; ends_on: string; status: string; periods: Period[] };
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    fiscalYears: FiscalYear[];
    canManage: boolean;
};

const inputClass =
    'border-input bg-background/70 text-foreground focus:border-primary/60 focus:ring-primary/10 min-h-10 w-full rounded-xl border px-3 text-sm shadow-sm transition outline-none focus:ring-4';

export default function FiscalYears({ company, fiscalYears, canManage }: Props) {
    const year = new Date().getFullYear();
    const form = useForm({ name: `FY ${year}`, starts_on: `${year}-01-01`, ends_on: `${year}-12-31` });
    const errors = form.errors as Record<string, string>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('erp.accounting.fiscal-years.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    const lock = (period: Period) => {
        if (window.confirm(`Lock ${period.name}? No new entries can be posted into it, and this cannot be undone here.`)) {
            router.post(route('erp.accounting.periods.lock', period.id), {}, { preserveScroll: true });
        }
    };

    return (
        <main className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
            <header>
                <p className="text-muted-foreground text-sm">
                    <Link href={route('erp.accounting.index')} className="hover:underline">
                        Accounting
                    </Link>{' '}
                    · {company.name}
                </p>
                <h1 className="text-2xl font-semibold">Fiscal years</h1>
                <p className="text-muted-foreground mt-1 text-sm">
                    Each year is split into monthly periods. Lock a month once its books are closed so nothing more is posted into it.
                </p>
            </header>

            {fiscalYears.length === 0 && (
                <p className="bg-card/70 text-muted-foreground rounded-xl border px-4 py-12 text-center text-sm">
                    No fiscal years yet. Add one below.
                </p>
            )}

            {fiscalYears.map((fiscalYear) => {
                const open = fiscalYear.periods.filter((period) => period.status === 'open').length;
                return (
                    <section key={fiscalYear.id} className="bg-card/70 space-y-4 rounded-xl border p-5">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 className="text-lg font-semibold">{fiscalYear.name}</h2>
                            <p className="text-muted-foreground text-sm">
                                {readableDate(fiscalYear.starts_on)} to {readableDate(fiscalYear.ends_on)} · {open} of {fiscalYear.periods.length}{' '}
                                months open
                            </p>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                            {fiscalYear.periods.map((period) => (
                                <div
                                    key={period.id}
                                    className={`flex items-center justify-between gap-3 rounded-xl border p-3 text-sm ${period.status === 'open' ? '' : 'bg-muted/40'}`}
                                >
                                    <span>
                                        <span className="font-medium">{period.name}</span>
                                        <span className="text-muted-foreground block text-xs">
                                            {readableDate(period.starts_on)} – {readableDate(period.ends_on)}
                                        </span>
                                    </span>
                                    {period.status === 'open' ? (
                                        canManage ? (
                                            <button
                                                type="button"
                                                onClick={() => lock(period)}
                                                className="text-destructive hover:bg-destructive/10 inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium"
                                            >
                                                <Lock className="size-3.5" /> Lock
                                            </button>
                                        ) : (
                                            <span className="text-xs text-emerald-700 dark:text-emerald-400">Open</span>
                                        )
                                    ) : (
                                        <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                                            <Lock className="size-3.5" /> Locked
                                        </span>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                );
            })}

            {canManage && (
                <form onSubmit={submit} className="bg-card/70 space-y-4 rounded-xl border p-5">
                    <div>
                        <h2 className="font-semibold">Add a fiscal year</h2>
                        <p className="text-muted-foreground text-sm">Monthly periods are created for the whole date range.</p>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-[1fr_11rem_11rem_auto] sm:items-end">
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Name</span>
                            <input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={inputClass} />
                            {errors.name && <span className="text-destructive text-xs">{errors.name}</span>}
                        </label>
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Starts</span>
                            <input
                                type="date"
                                required
                                value={form.data.starts_on}
                                onChange={(e) => form.setData('starts_on', e.target.value)}
                                className={inputClass}
                            />
                            {errors.starts_on && <span className="text-destructive text-xs">{errors.starts_on}</span>}
                        </label>
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Ends</span>
                            <input
                                type="date"
                                required
                                value={form.data.ends_on}
                                onChange={(e) => form.setData('ends_on', e.target.value)}
                                className={inputClass}
                            />
                            {errors.ends_on && <span className="text-destructive text-xs">{errors.ends_on}</span>}
                        </label>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-primary text-primary-foreground inline-flex min-h-10 items-center justify-center rounded-xl px-4 text-sm font-semibold shadow-sm disabled:opacity-60"
                        >
                            Create periods
                        </button>
                    </div>
                </form>
            )}
        </main>
    );
}
