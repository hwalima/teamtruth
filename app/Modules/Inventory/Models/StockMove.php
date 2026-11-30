<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockMove extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'document_number',
        'operation',
        'status',
        'valuation_status',
        'journal_entry_id',
        'reference',
        'moved_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['moved_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounting\Models\JournalEntry::class, 'journal_entry_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockMoveLine::class, 'stock_move_id');
    }
}
