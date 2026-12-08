<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of fixed asset (vehicles, plant, computers) with its ledger accounts and depreciation defaults. */
class AssetCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'accounting_asset_categories';

    protected $fillable = [
        'company_id', 'name', 'asset_account_id', 'depreciation_account_id', 'expense_account_id',
        'method', 'useful_life_months', 'annual_rate', 'is_active',
    ];

    protected function casts(): array
    {
        return ['annual_rate' => 'decimal:4', 'useful_life_months' => 'integer', 'is_active' => 'boolean'];
    }

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'asset_account_id');
    }

    public function depreciationAccount(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'depreciation_account_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(AccountingAccount::class, 'expense_account_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(FixedAsset::class, 'category_id');
    }
}
