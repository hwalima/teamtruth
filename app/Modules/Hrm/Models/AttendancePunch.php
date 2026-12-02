<?php

namespace App\Modules\Hrm\Models;

use App\Models\User;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One clock event. `punched_at` is the local wall-clock time (Africa/Harare)
 * as the terminal recorded it. Device punches are never edited; a wrong one is
 * voided with a reason, and a missed one is added by HR as a manual punch.
 */
class AttendancePunch extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_attendance_punches';

    public const SOURCE_DEVICE = 'device';

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'company_id',
        'employee_id',
        'device_id',
        'clock_id',
        'punched_at',
        'work_date',
        'state',
        'verify_mode',
        'source',
        'note',
        'created_by',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
            'work_date' => 'date',
            'voided_at' => 'datetime',
            'state' => 'integer',
            'verify_mode' => 'integer',
        ];
    }

    /** @param  Builder<AttendancePunch>  $query */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'device_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
