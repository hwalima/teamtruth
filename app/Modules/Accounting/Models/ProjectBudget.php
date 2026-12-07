<?php

namespace App\Modules\Accounting\Models;

use App\Models\Project;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What finance expects a workspace project to cost and earn, in the company currency. */
class ProjectBudget extends Model
{
    use BelongsToCompany;

    protected $table = 'accounting_project_budgets';

    protected $fillable = [
        'company_id',
        'project_id',
        'cost_budget',
        'income_budget',
        'notes',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'cost_budget' => 'decimal:4',
            'income_budget' => 'decimal:4',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
