<?php

namespace App\Modules\Hrm\Models;

use App\Models\Project;
use App\Models\Task;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on a timesheet: a project (and optionally a task) or a non-project
 * activity such as training, with hours for each day of the week.
 */
class TimesheetRow extends Model
{
    use BelongsToCompany;

    public const ACTIVITIES = [
        'project' => 'Project work',
        'admin' => 'Administration',
        'meeting' => 'Meetings',
        'training' => 'Training',
        'travel' => 'Travel',
        'other' => 'Other',
    ];

    protected $table = 'hrm_timesheet_rows';

    protected $fillable = [
        'company_id',
        'timesheet_id',
        'activity',
        'project_id',
        'task_id',
        'description',
        'is_billable',
        'mon',
        'tue',
        'wed',
        'thu',
        'fri',
        'sat',
        'sun',
        'total_hours',
        'invoice_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_billable' => 'boolean',
            'mon' => 'float',
            'tue' => 'float',
            'wed' => 'float',
            'thu' => 'float',
            'fri' => 'float',
            'sat' => 'float',
            'sun' => 'float',
            'total_hours' => 'float',
        ];
    }

    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(Timesheet::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
