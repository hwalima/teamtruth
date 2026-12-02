<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company's working pattern, e.g. Monday to Friday 08:00 to 17:00 with a
 * one-hour break and ten minutes' grace. Lateness, early departures and
 * overtime are measured against it.
 */
class WorkSchedule extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_work_schedules';

    /** ISO day numbers, Monday = 1. */
    public const DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    protected $fillable = [
        'company_id',
        'name',
        'start_time',
        'end_time',
        'break_minutes',
        'grace_minutes',
        'work_days',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'work_days' => 'array',
            'is_default' => 'boolean',
            'break_minutes' => 'integer',
            'grace_minutes' => 'integer',
        ];
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'work_schedule_id');
    }

    public function worksOn(int $isoDay): bool
    {
        return in_array($isoDay, array_map('intval', $this->work_days ?? []), true);
    }

    /** Minutes from midnight for "HH:MM[:SS]". */
    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [0, 0]);

        return $h * 60 + $m;
    }

    public function startMinutes(): int
    {
        return self::minutes((string) $this->start_time);
    }

    public function endMinutes(): int
    {
        return self::minutes((string) $this->end_time);
    }

    /** Paid minutes in a normal day: the span less the break. */
    public function scheduledMinutes(): int
    {
        return max(0, $this->endMinutes() - $this->startMinutes() - $this->break_minutes);
    }

    public function label(): string
    {
        $days = collect($this->work_days ?? [])->map(fn ($d) => self::DAY_NAMES[(int) $d] ?? '')->filter()->implode(', ');

        return sprintf('%s · %s–%s · %s', $this->name, substr((string) $this->start_time, 0, 5), substr((string) $this->end_time, 0, 5), $days);
    }
}
