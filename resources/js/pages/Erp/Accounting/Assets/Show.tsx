import { AccountSelect, buttonClass, Field, monthLabel, monthRange, StatusBadge, type Account } from '@/components/accounting/fixed-assets';
import { card, inputClass, money, Stat } from '@/components/accounting/project-finance';
import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { route } from 'ziggy-js';

type Asset = {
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
    serialNumber: string | null;
    location: string | null;
    notes: string | null;
    residualValue: string;
    openingDepreciation: string;
    startsOn: string;
    accounts: { asset: string | null; depreciation: string | null; expense: string | null };
    acquisitionEntry: string | null;
    disposedOn: string | null;
    proceeds: string | null;
    gain: string | null;
    disposalEntry: string | null;
};
type Props = {
    company: { id: number; code: string; name: string; default_currency: string };
    asset: Asset;
    history: { id: number; from: string; to: string; months: number; amount: string; entry: string | null }[];
    forecast: { month: string; amount: string; bookValue: string }[];
    canManage: boolean;
    proceedsAccounts: Account[];
    gainLossAccounts: Account[];
};

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default function FixedAssetShow({ company, asset, history, forecast, canManage, proceedsAccounts, gainLossAccounts }: Props) {
    const active = asset.status === 'active';

    const details = useForm({ name: asset.name, serial_number: asset.serialNumber ?? '', location: asset.location ?? '', notes: asset.notes ?? '' });
    const saveDetails = (event: FormEvent) => {
        event.preventDefault();
        details.put(route('erp.accounting.assets.update', asset.id), { preserveScroll: true });
    };

    const disposal = useForm({ disposed_on: today(), proceeds: '', proceeds_account_id: '', gain_loss_account_id: '', notes: '' });
    const proceeds = Number(disposal.data.proceeds) || 0;
    const gain = proceeds - Number(asset.bookValue);
    const dispose = (event: FormEvent) => {
        event.preventDefault();
        disposal.transform((data) => ({
            ...data,
            proceeds: data.proceeds || '0',
            proceeds_account_id: data.proceeds_account_id || null,
            gain_loss_account_id: data.gain_loss_account_id || null,
        }));
        disposal.post(route('erp.accounting.assets.dispose', asset.id), { preserveScroll: true });
    };

    return (
        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
            <header>
                <p className="text-muted-foreground text-sm">
                    <Link href={route('erp.accounting.assets.index')} className="hover:underline">
                        Fixed assets
                    </Link>{' '}
                    · {company.name}
                </p>
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold">{asset.name}</h1>
                    <StatusBadge status={asset.status} />
                </div>
                <p className="text-muted-foreground mt-1 text-sm">
                    {asset.code} · {asset.category} · {asset.method}
                </p>
            </header>

            <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Stat label="Cost" value={money(asset.cost)} />
                <Stat label="Depreciation to date" value={money(asset.depreciation)} />
                <Stat label="Book value" value={money(asset.bookValue)} />
                <Stat label="Depreciated up to" value={asset.depreciatedTo ? monthLabel(asset.depreciatedTo) : 'Not yet'} />
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
                <section className={`${card} p-5`}>
                    <h2 className="font-semibold">Details</h2>
                    <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt className="text-muted-foreground">Acquired</dt>
                        <dd className="tabular-nums">{asset.acquiredOn}</dd>
                        <dt className="text-muted-foreground">Depreciation starts</dt>
                        <dd className="tabular-nums">{asset.startsOn}</dd>
                        <dt className="text-muted-foreground">Residual value</dt>
                        <dd className="tabular-nums">{money(asset.residualValue)}</dd>
                        {Number(asset.openingDepreciation) > 0 && (
                            <>
                                <dt className="text-muted-foreground">Depreciation brought in</dt>
                                <dd className="tabular-nums">{money(asset.openingDepreciation)}</dd>
                            </>
                        )}
                        <dt className="text-muted-foreground">Asset account</dt>
                        <dd>{asset.accounts.asset}</dd>
                        <dt className="text-muted-foreground">Accumulated depreciation</dt>
                        <dd>{asset.accounts.depreciation}</dd>
                        <dt className="text-muted-foreground">Depreciation expense</dt>
                        <dd>{asset.accounts.expense}</dd>
                        <dt className="text-muted-foreground">Purchase posted</dt>
                        <dd>{asset.acquisitionEntry ?? 'No, already in the books'}</dd>
                        {asset.disposedOn && (
                            <>
                                <dt className="text-muted-foreground">{asset.status === 'sold' ? 'Sold on' : 'Written off on'}</dt>
                                <dd className="tabular-nums">{asset.disposedOn}</dd>
                                <dt className="text-muted-foreground">Received</dt>
                                <dd className="tabular-nums">{money(asset.proceeds ?? 0)}</dd>
                                <dt className="text-muted-foreground">{Number(asset.gain) >= 0 ? 'Gain' : 'Loss'}</dt>
                                <dd className="tabular-nums">{money(Math.abs(Number(asset.gain)))}</dd>
                                <dt className="text-muted-foreground">Disposal entry</dt>
                                <dd>{asset.disposalEntry}</dd>
                            </>
                        )}
                    </dl>

                    {canManage ? (
                        <form onSubmit={saveDetails} className="mt-5 grid gap-3 border-t pt-4">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <Field label="Name" error={details.errors.name}>
                                    <input
                                        value={details.data.name}
                                        onChange={(e) => details.setData('name', e.target.value)}
                                        className={inputClass}
                                        required
                                    />
                                </Field>
                                <Field label="Serial or registration number" error={details.errors.serial_number}>
                                    <input
                                        value={details.data.serial_number}
                                        onChange={(e) => details.setData('serial_number', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Location" error={details.errors.location}>
                                    <input
                                        value={details.data.location}
                                        onChange={(e) => details.setData('location', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                            </div>
                            <Field label="Notes" error={details.errors.notes}>
                                <textarea
                                    rows={2}
                                    value={details.data.notes}
                                    onChange={(e) => details.setData('notes', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <div>
                                <button type="submit" disabled={details.processing || !details.isDirty} className={buttonClass}>
                                    Save details
                                </button>
                            </div>
                        </form>
                    ) : (
                        (asset.serialNumber || asset.location || asset.notes) && (
                            <dl className="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 border-t pt-4 text-sm">
                                {asset.serialNumber && (
                                    <>
                                        <dt className="text-muted-foreground">Serial number</dt>
                                        <dd>{asset.serialNumber}</dd>
                                    </>
                                )}
                                {asset.location && (
                                    <>
                                        <dt className="text-muted-foreground">Location</dt>
                                        <dd>{asset.location}</dd>
                                    </>
                                )}
                                {asset.notes && <dd className="text-muted-foreground col-span-2 whitespace-pre-line">{asset.notes}</dd>}
                            </dl>
                        )
                    )}
                </section>

                <section className={`${card} p-5`}>
                    <h2 className="font-semibold">Depreciation</h2>
                    <h3 className="text-muted-foreground mt-3 text-xs font-medium tracking-wide uppercase">Charged</h3>
                    {history.length === 0 ? (
                        <p className="text-muted-foreground mt-1 text-sm">Nothing charged yet.</p>
                    ) : (
                        <table className="mt-1 w-full text-sm">
                            <tbody>
                                {history.map((line) => (
                                    <tr key={line.id} className="border-border/60 border-t">
                                        <td className="py-1.5">{monthRange(line.from, line.to)}</td>
                                        <td className="text-muted-foreground py-1.5 text-xs">{line.entry}</td>
                                        <td className="py-1.5 text-right tabular-nums">{money(line.amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    {active && (
                        <>
                            <h3 className="text-muted-foreground mt-5 text-xs font-medium tracking-wide uppercase">Coming months</h3>
                            {forecast.length === 0 ? (
                                <p className="text-muted-foreground mt-1 text-sm">Fully depreciated; nothing more to charge.</p>
                            ) : (
                                <table className="mt-1 w-full text-sm">
                                    <thead className="text-muted-foreground text-left text-xs">
                                        <tr>
                                            <th className="py-1 font-medium">Month</th>
                                            <th className="py-1 text-right font-medium">Charge</th>
                                            <th className="py-1 text-right font-medium">Book value after</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {forecast.map((row) => (
                                            <tr key={row.month} className="border-border/60 border-t">
                                                <td className="py-1.5">{monthLabel(row.month)}</td>
                                                <td className="py-1.5 text-right tabular-nums">{money(row.amount)}</td>
                                                <td className="py-1.5 text-right tabular-nums">{money(row.bookValue)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </>
                    )}
                </section>
            </div>

            {active && canManage && (
                <section className={`${card} p-5`}>
                    <h2 className="font-semibold">Sell or write off</h2>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Run depreciation up to the month before first. No depreciation is charged in the month of disposal. The cost and depreciation
                        come off the books, and the difference between what you receive and the book value is a gain or a loss.
                    </p>
                    <form onSubmit={dispose} className="mt-4 grid gap-4">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Field label="Date" error={disposal.errors.disposed_on}>
                                <input
                                    type="date"
                                    value={disposal.data.disposed_on}
                                    onChange={(e) => disposal.setData('disposed_on', e.target.value)}
                                    className={inputClass}
                                    required
                                />
                            </Field>
                            <Field label="Amount received" hint="Leave blank to write it off." error={disposal.errors.proceeds}>
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={disposal.data.proceeds}
                                    onChange={(e) => disposal.setData('proceeds', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            {proceeds > 0 && (
                                <Field label="Received into" error={disposal.errors.proceeds_account_id}>
                                    <AccountSelect
                                        value={disposal.data.proceeds_account_id}
                                        onChange={(value) => disposal.setData('proceeds_account_id', value)}
                                        accounts={proceedsAccounts}
                                        placeholder="Choose an account"
                                        required
                                    />
                                </Field>
                            )}
                            {Math.abs(gain) >= 0.005 && (
                                <Field
                                    label={gain > 0 ? `Gain of ${money(gain)} to` : `Loss of ${money(-gain)} to`}
                                    error={disposal.errors.gain_loss_account_id}
                                >
                                    <AccountSelect
                                        value={disposal.data.gain_loss_account_id}
                                        onChange={(value) => disposal.setData('gain_loss_account_id', value)}
                                        accounts={gainLossAccounts}
                                        placeholder="Choose an account"
                                        required
                                    />
                                </Field>
                            )}
                        </div>
                        <Field label="Notes (optional)" error={disposal.errors.notes}>
                            <textarea
                                rows={2}
                                value={disposal.data.notes}
                                onChange={(e) => disposal.setData('notes', e.target.value)}
                                className={inputClass}
                            />
                        </Field>
                        <div>
                            <button
                                type="submit"
                                disabled={disposal.processing}
                                onClick={(e) => {
                                    if (
                                        !confirm(
                                            proceeds > 0 ? `Sell ${asset.name} and post the entry?` : `Write off ${asset.name} and post the entry?`,
                                        )
                                    ) {
                                        e.preventDefault();
                                    }
                                }}
                                className="rounded-xl bg-rose-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                            >
                                {proceeds > 0 ? 'Sell asset' : 'Write off asset'}
                            </button>
                        </div>
                    </form>
                </section>
            )}
        </main>
    );
}
