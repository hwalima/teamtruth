<?php

namespace App\Console\Commands;

use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Puts the mine's gold recovery programme on the shared calendar as repeating
 * income entries (no end date, so they carry on month after month):
 * free gold smelted every 2 days, and the two CIP elutions every 10 days,
 * B starting 5 days after A. Amounts are left blank to record on the day.
 * Entries that already exist (same title in the workspace) are skipped.
 */
class AddGoldIncomeProgramme extends Command
{
    protected $signature = 'calendar:add-gold-income
        {email : The person who will own the entries and record the amounts}
        {--from=2026-12-10 : First free gold smelt and first Elution A}
        {--currency= : Three-letter currency (defaults to the workspace currency)}
        {--dry-run : Show what would be added without saving}';

    protected $description = 'Add the free gold and CIP elution income dates to the shared calendar';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        $workspace = $user?->currentWorkspace;
        if (! $user || ! $workspace) {
            $this->error('No user with that email, or they have no current workspace.');

            return self::FAILURE;
        }

        $from = Carbon::parse($this->option('from'))->setTime(9, 0);
        $currency = strtoupper((string) ($this->option('currency') ?: getSetting('defaultCurrency', '', $workspace->owner_id, $workspace->id)));
        $currency = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';

        $entries = [
            ['Free gold smelt', 2, $from, 'Free gold from the concentrators, smelted every 2 days. Goes first to the weekly mining inputs and consumables, then to statutory payments.'],
            ['CIP Elution A (Tank 2)', 10, $from, 'Gold from Elution A on Tank 2. Runs every 10 days.'],
            ['CIP Elution B (Tanks 3, 4 & 5)', 10, $from->copy()->addDays(5), 'Gold from Elution B on Tanks 3, 4 and 5. Runs every 10 days, 5 days after Elution A.'],
        ];

        $rows = [];
        foreach ($entries as [$title, $every, $start, $notes]) {
            $exists = CalendarEvent::where('workspace_id', $workspace->id)->where('kind', CalendarEvent::KIND_INCOME)->where('title', $title)->exists();
            $rows[] = [$title, 'Every '.$every.' days', $start->format('D j M Y'), $exists ? 'already there, skipped' : ($this->option('dry-run') ? 'would add' : 'added')];
            if ($exists || $this->option('dry-run')) {
                continue;
            }
            CalendarEvent::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'kind' => CalendarEvent::KIND_INCOME,
                'title' => $title,
                'description' => $notes,
                'start_at' => $start,
                'end_at' => $start,
                'currency' => $currency,
                'color' => '#059669',
                'repeat' => 'daily',
                'repeat_interval' => $every,
            ]);
        }

        $this->info("Workspace: {$workspace->name} · owner of the entries: {$user->name} · currency: {$currency}");
        $this->table(['Income', 'Repeats', 'First date', 'Result'], $rows);

        return self::SUCCESS;
    }
}
