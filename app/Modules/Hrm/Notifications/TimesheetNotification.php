<?php

namespace App\Modules\Hrm\Notifications;

use App\Modules\Hrm\Models\Timesheet;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app notice about a timesheet: submitted (to the approver), approved or
 * sent back (to the employee).
 */
class TimesheetNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Timesheet $timesheet,
        public string $event,
        public string $actorName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $week = $this->timesheet->week_start->format('j M Y');
        $employee = $this->timesheet->employee?->full_name ?? 'An employee';
        $hours = rtrim(rtrim(number_format((float) $this->timesheet->total_hours, 2), '0'), '.');

        [$title, $content] = match ($this->event) {
            'submitted' => ['Timesheet to approve', "{$employee} submitted {$hours} hours for the week of {$week}."],
            'approved' => ['Timesheet approved', "{$this->actorName} approved your timesheet for the week of {$week}."],
            default => ['Timesheet sent back', "{$this->actorName} sent back your timesheet for the week of {$week}: {$this->timesheet->rejection_reason}"],
        };

        return [
            'type' => 'hrm_timesheet_'.$this->event,
            'title' => $title,
            'content' => $content,
            'link' => $this->event === 'submitted'
                ? route('erp.hrm.timesheets.show', $this->timesheet, false)
                : route('erp.hrm.timesheets.mine', ['week' => $this->timesheet->week_start->toDateString()], false),
            'sender_name' => $this->actorName,
            'company_id' => $this->timesheet->company_id,
        ];
    }
}
