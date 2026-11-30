import { Card, Empty, Page, formatDate, humanize, primaryButton, secondaryButton } from '@/components/hrm/ui';
import { router } from '@inertiajs/react';
import { AlertTriangle, BookCheck, CheckCircle2, Coins, Hourglass, Scale, Search, Upload } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';
import { route } from 'ziggy-js';
import { money, quantity } from './Products/Index';

type Account = { code: string; name: string } | null;
type Row = {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    unit: string | null;
    costing_method: string;
    quantity: string;
    average_cost: string;
    value: string;
};
type Props = {
    company: { id: number; code: string; name: string; currency: string };
    products: Row[];
    total: string;
    ledger: {
        balance: string | null;
        difference: string | null;
        accounts: { inventory: Account; goods_received: Account; cost_of_sales: Account; adjustment: Account };
        journal: { code: string; name: string } | null;
    };
    counts: { posted: number; pending: number; none: number; before: number };
    pending: {
        id: number;
        document_number: string;
        operation: string;
        moved_at: string | null;
        product: string;
        quantity: string | null;
        value: string | null;
    }[];
    canPost: boolean;
};

const accountLabels: Record<keyof Props['ledger']['accounts'], { label: string; hint: string }> = {
    inventory: { label: 'Inventory', hint: 'an asset, e.g. 1300 Inventory' },
    goods_received: { label: 'Goods received not invoiced', hint: 'a liability, e.g. 2100 Goods received not invoiced' },
    cost_of_sales: { label: 'Cost of goods sold', hint: 'an expense, e.g. 5000 Cost of goods sold' },
    adjustment: { label: 'Stock adjustments', hint: 'an expense named "Stock adjustments" (cost of goods sold is used until then)' },
};

export default function Valuation({ company, products, total, ledger, counts, pending, canPost }: Props) {
    const [search, setSearch] = useState('');
    const [posting, setPosting] = useState(false);
    const shown = useMemo(() => {
        const term = search.trim().toLowerCase();
        return term ? products.filter((row) => `${row.sku} ${row.name} ${row.category ?? ''}`.toLowerCase().includes(term)) : products;
    }, [products, search]);
    const cur = company.currency;
    const ready = Object.values(ledger.accounts).every(Boolean) && ledger.journal !== null;
    const off = ledger.difference !== null && Math.abs(Number(ledger.difference)) >= 0.005;
    const fifo = products.some((row) => row.costing_method === 'fifo');

    const postPending = () =>
        router.post(
            route('erp.inventory.valuation.post'),
            {},
            { preserveScroll: true, onStart: () => setPosting(true), onFinish: () => setPosting(false) },
        );

    return (
        <Page
            title="Stock valuation"
            subtitle={`${company.name} · stock on hand at average cost, in ${cur}`}
            actions={
                <a href={route('erp.inventory.stock.index')} className={secondaryButton}>
                    Stock on hand & movements
                </a>
            }
        >
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile icon={<Coins className="size-4" />} label="Stock value" value={`${cur} ${money(total)}`} />
                <Tile
                    icon={<BookCheck className="size-4" />}
                    label="Inventory account"
                    value={ledger.balance === null ? 'Not set up' : `${cur} ${money(ledger.balance)}`}
                />
                <Tile
                    icon={<Scale className="size-4" />}
                    label="Difference"
                    value={ledger.difference === null ? '—' : `${cur} ${money(ledger.difference)}`}
                    tone={off ? 'warn' : 'ok'}
                />
                <Tile
                    icon={<Hourglass className="size-4" />}
                    label="Waiting to post"
                    value={String(counts.pending)}
                    tone={counts.pending > 0 ? 'warn' : 'ok'}
                />
            </div>

            {off && (
                <p className="flex items-start gap-2 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                    <span>
                        The books and the stock differ. Stock moved before valuation began ({counts.before} {counts.before === 1 ? 'move' : 'moves'})
                        has no journal, and moves waiting to post are not in the books yet. Post the waiting moves, then put any difference that is
                        left through a journal entry against the Inventory account.
                    </span>
                </p>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <Card title="Accounts used">
                    <ul className="space-y-3 text-sm">
                        {(Object.keys(accountLabels) as (keyof typeof accountLabels)[]).map((key) => {
                            const account = ledger.accounts[key];
                            return (
                                <li key={key} className="flex items-start gap-3">
                                    {account ? (
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                    ) : (
                                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                    )}
                                    <div className="min-w-0">
                                        <div className="font-medium">{accountLabels[key].label}</div>
                                        <div className="text-muted-foreground text-xs">
                                            {account ? `${account.code} ${account.name}` : `Missing. Add ${accountLabels[key].hint}.`}
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                        <li className="flex items-start gap-3">
                            {ledger.journal ? (
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                            ) : (
                                <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" />
                            )}
                            <div>
                                <div className="font-medium">Journal</div>
                                <div className="text-muted-foreground text-xs">
                                    {ledger.journal ? `${ledger.journal.code} ${ledger.journal.name}` : 'Missing. Add a general journal.'}
                                </div>
                            </div>
                        </li>
                    </ul>
                    <p className="text-muted-foreground border-t pt-4 text-xs">
                        Receipts: Dr Inventory, Cr Goods received. Deliveries: Dr Cost of goods sold, Cr Inventory. Department issues, scrap and
                        counts go to the adjustment or consumption account. The supplier bill then clears Goods received.
                        {fifo && ' Products set to FIFO are valued at average cost for now.'}
                    </p>
                </Card>

                <Card
                    title="Waiting to post"
                    actions={
                        canPost && counts.pending > 0 ? (
                            <button type="button" onClick={postPending} disabled={posting || !ready} className={primaryButton}>
                                <Upload className="size-4" /> {posting ? 'Posting…' : 'Post to books'}
                            </button>
                        ) : null
                    }
                >
                    {pending.length === 0 ? (
                        <Empty>Every stock move is in the books.</Empty>
                    ) : (
                        <>
                            {!ready && (
                                <p className="text-muted-foreground text-xs">
                                    Set up the missing accounts first; each move also needs its accounting period open.
                                </p>
                            )}
                            <div className="-mx-4 overflow-x-auto sm:-mx-6">
                                <table className="w-full min-w-[520px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left text-xs uppercase">
                                            <th className="px-4 py-2 sm:px-6">Date</th>
                                            <th className="px-3 py-2">Move</th>
                                            <th className="px-3 py-2">Product</th>
                                            <th className="px-4 py-2 text-right sm:px-6">Value</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {pending.map((move) => (
                                            <tr key={move.id}>
                                                <td className="px-4 py-2 sm:px-6">{formatDate(move.moved_at)}</td>
                                                <td className="px-3 py-2">
                                                    <div>{move.document_number}</div>
                                                    <div className="text-muted-foreground text-xs">{humanize(move.operation)}</div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    {move.product}
                                                    <div className="text-muted-foreground text-xs">{quantity(move.quantity)}</div>
                                                </td>
                                                <td className="px-4 py-2 text-right tabular-nums sm:px-6">{money(move.value)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {counts.pending > pending.length && (
                                <p className="text-muted-foreground text-xs">
                                    Showing the latest {pending.length} of {counts.pending}.
                                </p>
                            )}
                        </>
                    )}
                </Card>
            </div>

            <Card
                title="Stock by product"
                actions={
                    <label className="relative block w-full sm:w-64">
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search products"
                            className="border-input bg-background w-full rounded-lg border py-2 pr-3 pl-9 text-sm"
                        />
                    </label>
                }
            >
                {shown.length === 0 ? (
                    <Empty>{products.length === 0 ? 'No stock on hand.' : 'No product matches.'}</Empty>
                ) : (
                    <div className="-mx-4 overflow-x-auto sm:-mx-6">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr className="text-muted-foreground border-b text-left text-xs uppercase">
                                    <th className="px-4 py-2 sm:px-6">Product</th>
                                    <th className="px-3 py-2">Category</th>
                                    <th className="px-3 py-2 text-right">On hand</th>
                                    <th className="px-3 py-2 text-right">Average cost</th>
                                    <th className="px-4 py-2 text-right sm:px-6">Value</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {shown.map((row) => (
                                    <tr key={row.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-2 sm:px-6">
                                            <a href={route('erp.inventory.products.show', row.id)} className="font-medium hover:underline">
                                                {row.name}
                                            </a>
                                            <div className="text-muted-foreground text-xs">{row.sku}</div>
                                        </td>
                                        <td className="text-muted-foreground px-3 py-2">{row.category ?? '—'}</td>
                                        <td className={`px-3 py-2 text-right tabular-nums ${Number(row.quantity) < 0 ? 'text-rose-600' : ''}`}>
                                            {quantity(row.quantity)} {row.unit}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">{money(row.average_cost)}</td>
                                        <td className="px-4 py-2 text-right font-medium tabular-nums sm:px-6">{money(row.value)}</td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t font-semibold">
                                    <td className="px-4 py-2 sm:px-6" colSpan={4}>
                                        Total{search && shown.length !== products.length ? ` (${shown.length} shown)` : ''}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums sm:px-6">
                                        {cur} {money(shown.reduce((sum, row) => sum + Number(row.value), 0).toFixed(4))}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                )}
            </Card>
        </Page>
    );
}

function Tile({ icon, label, value, tone }: { icon: ReactNode; label: string; value: string; tone?: 'ok' | 'warn' }) {
    const accent = tone === 'warn' ? 'text-amber-600' : tone === 'ok' ? 'text-emerald-600' : 'text-primary';
    return (
        <div className="bg-card/70 rounded-2xl border p-4">
            <div className="text-muted-foreground flex items-center gap-2 text-xs tracking-wide uppercase">
                <span className={accent}>{icon}</span>
                {label}
            </div>
            <div className="mt-2 text-lg font-semibold tabular-nums sm:text-xl">{value}</div>
        </div>
    );
}
