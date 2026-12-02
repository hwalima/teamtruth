<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalWorkflow extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'name',
        'approvable_type',
        'applies_to',
        'currency_code',
        'is_active',
        'is_map',
        'version',
        'group_key',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_map' => 'boolean', 'version' => 'integer'];
    }

    /** Lines between offices on an approval map, in the order they are tried. */
    public function links(): HasMany
    {
        return $this->hasMany(ApprovalWorkflowLink::class, 'workflow_id')->orderBy('sort')->orderBy('id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalWorkflowStep::class, 'workflow_id')->orderBy('step_order');
    }
}
