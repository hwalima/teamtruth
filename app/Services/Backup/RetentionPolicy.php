<?php

namespace App\Services\Backup;

use Carbon\CarbonInterface;

/**
 * Smart keep: every backup from the last `daily` days, then the newest backup
 * of each week for `weekly` weeks, then the newest of each month for
 * `monthly` months. The newest backup is always kept.
 */
class RetentionPolicy
{
    public function __construct(
        private readonly int $daily = 14,
        private readonly int $weekly = 8,
        private readonly int $monthly = 12,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('backup.keep.daily', 14),
            (int) config('backup.keep.weekly', 8),
            (int) config('backup.keep.monthly', 12),
        );
    }

    /**
     * @param  array<string, CarbonInterface>  $backups  path => when it was taken
     * @return array<int, string> the paths to delete
     */
    public function toDelete(array $backups, CarbonInterface $now): array
    {
        arsort($backups);
        $dailyFrom = $now->copy()->subDays($this->daily);
        $weeklyFrom = $dailyFrom->copy()->subWeeks($this->weekly);
        $monthlyFrom = $weeklyFrom->copy()->subMonths($this->monthly);

        $seen = [];
        $delete = [];
        $first = true;

        foreach ($backups as $path => $takenAt) {
            $bucket = match (true) {
                $first, $takenAt->gte($dailyFrom) => null,
                $takenAt->gte($weeklyFrom) => 'w'.$takenAt->format('o-W'),
                $takenAt->gte($monthlyFrom) => 'm'.$takenAt->format('Y-m'),
                default => false,
            };
            $first = false;

            if ($bucket === null) {
                continue;
            }
            if ($bucket === false || isset($seen[$bucket])) {
                $delete[] = $path;

                continue;
            }
            $seen[$bucket] = true;
        }

        return $delete;
    }
}
