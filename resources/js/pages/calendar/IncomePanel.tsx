import { toast } from '@/components/custom-toast';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import axios from 'axios';
import { AlertTriangle, Check, Hourglass, Lightbulb, Loader2, TrendingUp, Wallet } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { route } from 'ziggy-js';

interface SuggestedPayment {
    event_id: number;
    title: string;
    due: string;
    amount: number;
    currency: string;
    priority: number;
    priority_label: string;
    overdue: boolean;
    can_mark: boolean;
}

interface Suggestions {
    currency: string;
    date: string;
    received: number | null;
    expected: number | null;
    on_hand: number;
    until: string;
    next_income: string | null;
    suggested: SuggestedPayment[];
    suggested_total: number;
    left_after: number;
    waiting: SuggestedPayment[];
    waiting_total: number;
    other_currencies: number;
}

interface IncomePanelProps {
    event: {
        event_id: number;
        occurrence_date: string;
        received?: number | null;
        amount?: string | null;
        currency?: string | null;
        can_edit?: boolean;
    };
}

const money = (amount: number | string | null | undefined, currency?: string | null) =>
    amount === null || amount === undefined || amount === ''
        ? '—'
        : [currency, Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })].filter(Boolean).join(' ');

const shortDate = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

/**
 * An income entry's day: record what came in, then see which payments that
 * money (plus anything carried over) should go to, in priority order.
 */
export default function IncomePanel({ event }: IncomePanelProps) {
    const { t } = useTranslation();
    const date = event.occurrence_date;
    const [received, setReceived] = useState<number | null>(event.received ?? null);
    const [amount, setAmount] = useState(event.received !== null && event.received !== undefined ? String(event.received) : '');
    const [saving, setSaving] = useState(false);
    const [marking, setMarking] = useState<string | null>(null);
    const [data, setData] = useState<Suggestions | null>(null);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const load = useCallback(() => {
        setLoading(true);
        setFailed(false);
        axios
            .get(route('task-calendar.events.suggestions', event.event_id), { params: { date } })
            .then((response) => setData(response.data))
            .catch(() => setFailed(true))
            .finally(() => setLoading(false));
    }, [event.event_id, date]);

    useEffect(load, [load]);

    const save = (value: string) => {
        setSaving(true);
        router.post(
            route('task-calendar.events.received', event.event_id),
            { date, amount: value === '' ? null : value },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setReceived(value === '' ? null : Number(value));
                    toast.success(value === '' ? t('Received amount cleared') : t('Income recorded'));
                    load();
                },
                onError: (errors) => toast.error(Object.values(errors)[0] || t('Could not save the amount')),
                onFinish: () => setSaving(false),
            },
        );
    };

    const markPaid = (payment: SuggestedPayment) => {
        const key = `${payment.event_id}-${payment.due}`;
        setMarking(key);
        router.post(
            route('task-calendar.events.paid', payment.event_id),
            { date: payment.due, is_paid: true },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success(t('"{{title}}" marked paid', { title: payment.title }));
                    load();
                },
                onError: (errors) => toast.error(Object.values(errors)[0] || t('Could not mark it paid')),
                onFinish: () => setMarking(null),
            },
        );
    };

    const currency = data?.currency ?? event.currency ?? '';

    const row = (payment: SuggestedPayment, suggested: boolean) => {
        const key = `${payment.event_id}-${payment.due}`;
        return (
            <li key={key} className="flex items-center gap-2.5 py-2">
                <span
                    className={`flex size-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold ${
                        suggested
                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                            : 'bg-gray-100 text-gray-500 dark:bg-white/10'
                    }`}
                    title={t(payment.priority_label)}
                >
                    {payment.priority}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{payment.title}</span>
                    <span className="block truncate text-xs text-gray-500">
                        {t(payment.priority_label)} ·{' '}
                        {payment.overdue ? (
                            <span className="font-medium text-red-600 dark:text-red-400">
                                {t('overdue since {{date}}', { date: shortDate(payment.due) })}
                            </span>
                        ) : (
                            t('due {{date}}', { date: shortDate(payment.due) })
                        )}
                    </span>
                </span>
                <span className="shrink-0 text-sm font-semibold text-gray-900 tabular-nums dark:text-gray-100">
                    {money(payment.amount, payment.currency)}
                </span>
                {suggested && payment.can_mark && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="h-7 shrink-0 gap-1 px-2 text-xs"
                        disabled={marking !== null}
                        onClick={() => markPaid(payment)}
                    >
                        {marking === key ? <Loader2 className="size-3 animate-spin" /> : <Check className="size-3" />}
                        {t('Paid')}
                    </Button>
                )}
            </li>
        );
    };

    return (
        <div className="space-y-3">
            <div className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                <p className="flex items-center gap-1.5 text-[10px] font-medium tracking-wider text-emerald-700 uppercase dark:text-emerald-300">
                    <TrendingUp className="size-3.5" />
                    {t('Received on {{date}}', { date: shortDate(date) })}
                </p>
                {event.can_edit ? (
                    <form
                        className="mt-2 flex items-center gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            save(amount);
                        }}
                    >
                        <span className="text-sm font-medium text-gray-500">{currency}</span>
                        <Input
                            type="number"
                            min="0"
                            step="0.01"
                            inputMode="decimal"
                            value={amount}
                            onChange={(e) => setAmount(e.target.value)}
                            placeholder={event.amount ? t('Expected {{amount}}', { amount: money(event.amount) }) : t('Amount received')}
                            className="h-9 bg-white dark:bg-gray-900"
                            aria-label={t('Amount received')}
                        />
                        <Button
                            type="submit"
                            size="sm"
                            disabled={saving || amount === (received === null ? '' : String(received))}
                            className="shrink-0"
                        >
                            {saving ? <Loader2 className="size-3.5 animate-spin" /> : t('Save')}
                        </Button>
                    </form>
                ) : (
                    <p className="mt-1 text-lg font-bold text-gray-900 tabular-nums dark:text-white">
                        {received === null ? t('Not recorded yet') : money(received, currency)}
                    </p>
                )}
            </div>

            <div className="rounded-xl bg-gray-50 p-3 dark:bg-gray-900">
                <p className="flex items-center gap-1.5 text-[10px] font-medium tracking-wider text-gray-500 uppercase">
                    <Lightbulb className="size-3.5" />
                    {t('What to pay')}
                </p>

                {loading && !data ? (
                    <p className="flex items-center gap-2 py-3 text-sm text-gray-500">
                        <Loader2 className="size-4 animate-spin" />
                        {t('Working it out...')}
                    </p>
                ) : failed || !data ? (
                    <p className="py-3 text-sm text-red-600">
                        {t('Could not load the suggestions.')}{' '}
                        <button type="button" className="underline" onClick={load}>
                            {t('Try again')}
                        </button>
                    </p>
                ) : (
                    <div className={loading ? 'opacity-60 transition-opacity' : 'transition-opacity'}>
                        <div className="mt-2 grid grid-cols-3 gap-2 text-center">
                            <div className="rounded-lg bg-white p-2 dark:bg-gray-950">
                                <p className="text-[10px] text-gray-500 uppercase">{t('On hand')}</p>
                                <p
                                    className={`text-sm font-bold tabular-nums ${data.on_hand < 0 ? 'text-red-600' : 'text-gray-900 dark:text-white'}`}
                                >
                                    {money(data.on_hand, data.currency)}
                                </p>
                            </div>
                            <div className="rounded-lg bg-white p-2 dark:bg-gray-950">
                                <p className="text-[10px] text-gray-500 uppercase">{t('Pay now')}</p>
                                <p className="text-sm font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                                    {money(data.suggested_total, data.currency)}
                                </p>
                            </div>
                            <div className="rounded-lg bg-white p-2 dark:bg-gray-950">
                                <p className="text-[10px] text-gray-500 uppercase">{t('Carried over')}</p>
                                <p className="text-sm font-bold text-gray-900 tabular-nums dark:text-white">
                                    {money(data.left_after, data.currency)}
                                </p>
                            </div>
                        </div>

                        <p className="mt-2 text-xs text-gray-500">
                            {data.next_income
                                ? t('Covers payments due up to {{date}}, the day before the next income.', { date: shortDate(data.until) })
                                : t('No further income is on the calendar, so this covers payments due up to {{date}}.', {
                                      date: shortDate(data.until),
                                  })}
                        </p>

                        {data.suggested.length === 0 && data.waiting.length === 0 ? (
                            <p className="flex items-center gap-1.5 py-3 text-sm text-gray-500">
                                <Wallet className="size-4" />
                                {t('Nothing is due in this period.')}
                            </p>
                        ) : (
                            <>
                                {data.suggested.length > 0 && (
                                    <ul className="mt-1 divide-y divide-gray-200/70 dark:divide-white/10">
                                        {data.suggested.map((payment) => row(payment, true))}
                                    </ul>
                                )}
                                {data.waiting.length > 0 && (
                                    <div className="mt-2 rounded-lg border border-amber-200 bg-amber-50/70 p-2.5 dark:border-amber-500/30 dark:bg-amber-500/10">
                                        <p className="flex items-center gap-1.5 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                            <Hourglass className="size-3.5" />
                                            {t('Not enough yet: {{amount}} waits for the next income', {
                                                amount: money(data.waiting_total, data.currency),
                                            })}
                                        </p>
                                        <ul className="divide-y divide-amber-200/60 dark:divide-amber-500/20">
                                            {data.waiting.map((payment) => row(payment, false))}
                                        </ul>
                                    </div>
                                )}
                            </>
                        )}

                        {data.other_currencies > 0 && (
                            <p className="mt-2 flex items-center gap-1.5 text-xs text-gray-500">
                                <AlertTriangle className="size-3.5" />
                                {t('{{count}} payment(s) in other currencies are not included.', { count: data.other_currencies })}
                            </p>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
