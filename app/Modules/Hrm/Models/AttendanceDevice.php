<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A biometric terminal (e.g. ZKTeco SpeedFace M4) registered to one company
 * by its serial number. Punches it pushes are filed under that company.
 */
class AttendanceDevice extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_attendance_devices';

    protected $fillable = [
        'company_id',
        'name',
        'serial_number',
        'location',
        'is_active',
        'last_seen_at',
        'last_ip',
        'last_punch_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_punch_at' => 'datetime',
        ];
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class, 'device_id');
    }

    public function commands(): HasMany
    {
        return $this->hasMany(AttendanceDeviceCommand::class, 'device_id');
    }
}
