<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee's confirmation that they have read a published job description version. */
class JobDescriptionAcknowledgement extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_job_description_acknowledgements';

    protected $fillable = ['company_id', 'job_description_id', 'employee_id', 'user_id', 'acknowledged_at', 'ip_address'];

    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime'];
    }

    public function jobDescription(): BelongsTo
    {
        return $this->belongsTo(JobDescription::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
