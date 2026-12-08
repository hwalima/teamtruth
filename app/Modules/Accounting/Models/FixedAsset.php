<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAsset extends Model
{
    use BelongsToCompany;

    protected $table = 'accounting_fixed_assets';

    protected $fillable = [
        'company_id', 'category_id', 'code', 'name', 'serial_number', 'location', 'acquired_on', 'cost',
        'residual_value', 'method', 'useful_life_months', 'annual_rate', 'depreciation_starts_on',
        'opening_depreciation', 'accumulated_depreciation', 'depreciated_to', 'status', 'acquisition_entry_id',
        'disposed_on', 'disposal_proceeds', 'disposal_gain', 'disposal_entry_id', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'date',
            'depreciation_starts_on' => 'date',
            'depreciated_to' => 'date',
            'disposed_on' => 'date',
            'cost' => 'decimal:4',
            'residual_value' => 'decimal:4',
            'annual_rate' => 'decimal:4',
            'opening_depreciation' => 'decimal:4',
            'accumulated_depreciation' => 'decimal:4',
            'disposal_proceeds' => 'decimal:4',
            'disposal_gain' => 'decimal:4',
            'useful_life_months' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class, 'asset_id');
    }

    public function acquisitionEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'acquisition_entry_id');
    }

    public function disposalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'disposal_entry_id');
    }

    /** Cost less all depreciation so far. */
    public function bookValue(): string
    {
        return bcsub((string) $this->cost, (string) $this->accumulated_depreciation, 4);
    }
}
