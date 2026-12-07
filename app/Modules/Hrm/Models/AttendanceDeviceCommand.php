<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One command waiting for (or already run by) a clock terminal, such as
 * putting a person's name and clock ID on it.
 *
 * pending: not yet handed over; sent: handed over, no answer yet;
 * done: the terminal says it worked; failed: it said no, or never answered.
 */
class AttendanceDeviceCommand extends Model
{
    use BelongsToCompany;

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $table = 'hrm_attendance_device_commands';

    protected $fillable = [
        'company_id',
        'device_id',
        'employee_id',
        'command',
        'status',
        'attempts',
        'return_code',
        'sent_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'return_code' => 'integer',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'device_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
