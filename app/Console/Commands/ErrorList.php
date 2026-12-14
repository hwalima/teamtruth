<?php

namespace App\Console\Commands;

use App\Models\ErrorReport;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ErrorList extends Command
{
    protected $signature = 'errors:list
        {--all : Include errors marked fixed}
        {--show= : Show one error in full, with its trace}
        {--resolve= : Mark an error fixed (an id, or "all")}';

    protected $description = 'List the errors the app has recorded, show one in full, or mark them fixed';

    public function handle(): int
    {
        if ($resolve = $this->option('resolve')) {
            $query = ErrorReport::query()->open();
            if ($resolve !== 'all') {
                $query->whereKey((int) $resolve);
            }
            $count = $query->update(['resolved_at' => now()]);
            $this->info("{$count} error(s) marked fixed. If one happens again you will be emailed.");

            return self::SUCCESS;
        }

        if ($id = $this->option('show')) {
            $report = ErrorReport::query()->with('user:id,name')->find((int) $id);
            if (! $report) {
                $this->error("No error #{$id}.");

                return self::FAILURE;
            }
            $this->line("<options=bold>#{$report->id} {$report->class}</>");
            $this->line($report->message);
            $this->newLine();
            $this->line('Where: '.($report->where ?: '-'));
            $this->line('Code:  '.($report->place() ?: '-'));
            $this->line("Seen:  {$report->occurrences} time(s), first {$report->first_seen_at->timezone('Africa/Harare')->format('j M Y H:i')}, last {$report->last_seen_at->timezone('Africa/Harare')->format('j M Y H:i')}");
            $this->line('User:  '.($report->user?->name ?? '-'));
            $this->line('State: '.($report->resolved_at ? 'fixed '.$report->resolved_at->timezone('Africa/Harare')->format('j M Y H:i') : 'open'));
            $this->newLine();
            $this->line((string) $report->trace);

            return self::SUCCESS;
        }

        $reports = ErrorReport::query()
            ->when(! $this->option('all'), fn ($query) => $query->open())
            ->orderByDesc('last_seen_at')->limit(100)->get();

        if ($reports->isEmpty()) {
            $this->info($this->option('all') ? 'No errors recorded.' : 'No open errors.');

            return self::SUCCESS;
        }

        $this->table(['#', 'Error', 'Message', 'Where', 'Times', 'Last seen (Harare)', 'State'], $reports->map(fn (ErrorReport $report) => [
            $report->id,
            $report->shortClass(),
            Str::limit(preg_replace('/\s+/', ' ', $report->message), 70),
            Str::limit((string) $report->where, 40),
            $report->occurrences,
            $report->last_seen_at->timezone('Africa/Harare')->format('j M H:i'),
            $report->resolved_at ? 'fixed' : 'open',
        ])->all());

        return self::SUCCESS;
    }
}
