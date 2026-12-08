<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One month's depreciation for the company, posted as a single journal entry. */
class DepreciationRun extends Model
{
    use BelongsToCompany;

    protected $table = 'accounting_depreciation_runs';

    protected $fillable = ['company_id', 'period_end', 'total', 'journal_entry_id', 'created_by'];

    protected function casts(): array
    {
        return ['period_end' => 'date', 'total' => 'decimal:4'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class, 'run_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
