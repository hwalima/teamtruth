<?php

namespace App\Services\Calendar;

use App\Models\CalendarEvent;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Turns the income calendar into payment suggestions.
 *
 * Money on hand (per currency) is everything received on income entries less
 * everything marked paid on payment reminders, so whatever an income does not
 * pay for carries on to the next one. When an income comes in, the unpaid
 * payments that are overdue or fall due before the next expected income are
 * suggested in priority order (inputs & consumables, then statutory, then
 * other), earliest due first within a priority, for as long as the money lasts.
 */
class IncomeAllocator
{
    /** When no further income is expected, look this many days ahead. */
    public const DEFAULT_WINDOW_DAYS = 14;

    /** Overdue payments are looked for this far back. */
    public const LOOKBACK_DAYS = 365;

    public function __construct(private int $workspaceId, private string $defaultCurrency = 'USD') {}

    /**
     * Received, paid and on hand per currency.
     *
     * @return array<string, array{received: float, paid: float, on_hand: float}>
     */
    public function balances(): array
    {
        $balances = [];
        $add = function (string $currency, string $key, float $amount) use (&$balances) {
            $balances[$currency] ??= ['received' => 0.0, 'paid' => 0.0, 'on_hand' => 0.0];
            $balances[$currency][$key] += $amount;
        };

        foreach ($this->entries() as $event) {
            $currency = $this->currencyOf($event);
            if ($event->isIncome()) {
                $add($currency, 'received', array_sum(array_map('floatval', $event->received_amounts ?? [])));
            } elseif ($event->isPayment()) {
                $times = $event->repeats() ? count($event->paid_dates ?? []) : ($event->is_paid ? 1 : 0);
                $add($currency, 'paid', $times * (float) $event->amount);
            }
        }

        foreach ($balances as $currency => $balance) {
            $balances[$currency] = array_map(fn ($v) => round($v, 2), [...$balance, 'on_hand' => $balance['received'] - $balance['paid']]);
        }
        ksort($balances);

        return $balances;
    }

    /**
     * What to pay out of the money on hand once the income on $date is in.
     */
    public function suggest(CalendarEvent $income, string $date): array
    {
        $currency = $this->currencyOf($income);
        $day = Carbon::parse($date)->startOfDay();
        $onHand = $this->balances()[$currency]['on_hand'] ?? 0.0;

        $next = $this->nextIncomeAfter($day, $currency);
        $until = $next ? $next->copy()->subDay()->endOfDay() : $day->copy()->addDays(self::DEFAULT_WINDOW_DAYS - 1)->endOfDay();

        $due = $this->unpaidPayments($currency, $day, $until)
            ->sortBy([
                fn ($a, $b) => $a['priority'] <=> $b['priority'],
                fn ($a, $b) => $a['due'] <=> $b['due'],
            ])
            ->values();

        $left = $onHand;
        $suggested = [];
        $waiting = [];
        foreach ($due as $payment) {
            // Strictly in order: once one cannot be covered, the rest wait too,
            // so a lower priority is never paid before a higher one.
            if ($waiting === [] && $payment['amount'] <= $left + 0.004) {
                $left -= $payment['amount'];
                $suggested[] = $payment;
            } else {
                $waiting[] = $payment;
            }
        }

        return [
            'currency' => $currency,
            'date' => $day->toDateString(),
            'received' => $income->receivedOn($day),
            'expected' => $income->amount !== null ? (float) $income->amount : null,
            'on_hand' => round($onHand, 2),
            'until' => $until->toDateString(),
            'next_income' => $next?->toDateString(),
            'suggested' => $suggested,
            'suggested_total' => round(array_sum(array_column($suggested, 'amount')), 2),
            'left_after' => round($left, 2),
            'waiting' => $waiting,
            'waiting_total' => round(array_sum(array_column($waiting, 'amount')), 2),
            'other_currencies' => $this->unpaidPayments(null, $day, $until)
                ->reject(fn ($p) => $p['currency'] === $currency)
                ->count(),
        ];
    }

    /** @return Collection<int, CalendarEvent> */
    private function entries(): Collection
    {
        return $this->cache ??= CalendarEvent::query()
            ->where('workspace_id', $this->workspaceId)
            ->whereIn('kind', [CalendarEvent::KIND_INCOME, CalendarEvent::KIND_PAYMENT])
            ->get();
    }

    private ?Collection $cache = null;

    private function currencyOf(CalendarEvent $event): string
    {
        return strtoupper($event->currency ?: $this->defaultCurrency);
    }

    /** The next date income is expected in this currency, after $day. */
    private function nextIncomeAfter(Carbon $day, string $currency): ?Carbon
    {
        $from = $day->copy()->addDay()->startOfDay();
        $to = $day->copy()->addDays(self::LOOKBACK_DAYS)->endOfDay();

        return $this->entries()
            ->filter(fn (CalendarEvent $e) => $e->isIncome() && $this->currencyOf($e) === $currency)
            ->flatMap(fn (CalendarEvent $e) => $e->occurrenceStarts($from, $to))
            ->map(fn (Carbon $start) => $start->copy()->startOfDay())
            ->filter(fn (Carbon $start) => $start->gte($from))
            ->sortBy(fn (Carbon $start) => $start->timestamp)
            ->first();
    }

    /** Unpaid payment repeats due up to $to (overdue ones from up to a year before $day), in one currency (or all with null). */
    private function unpaidPayments(?string $currency, Carbon $day, Carbon $to): Collection
    {
        return $this->entries()
            ->filter(fn (CalendarEvent $e) => $e->isPayment() && ($currency === null || $this->currencyOf($e) === $currency))
            ->flatMap(fn (CalendarEvent $e) => $e->occurrencesBetween($day->copy()->subDays(self::LOOKBACK_DAYS), $to))
            ->reject(fn (CalendarEvent $e) => $e->is_paid)
            ->map(fn (CalendarEvent $e) => [
                'event_id' => $e->id,
                'title' => $e->title,
                'due' => $e->start_at->toDateString(),
                'amount' => round((float) $e->amount, 2),
                'currency' => $this->currencyOf($e),
                'priority' => $e->priority(),
                'priority_label' => CalendarEvent::PRIORITIES[$e->priority()],
                'overdue' => $e->start_at->copy()->startOfDay()->lt($day),
                'user_id' => $e->user_id,
            ])
            ->values();
    }
}
