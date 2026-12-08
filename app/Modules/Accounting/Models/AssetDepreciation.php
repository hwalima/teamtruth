<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The depreciation one run charged to one asset, possibly covering several months. */
class AssetDepreciation extends Model
{
    use BelongsToCompany;

    protected $table = 'accounting_asset_depreciations';

    protected $fillable = ['company_id', 'run_id', 'asset_id', 'from_month', 'to_month', 'months', 'amount'];

    protected function casts(): array
    {
        return ['from_month' => 'date', 'to_month' => 'date', 'months' => 'integer', 'amount' => 'decimal:4'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DepreciationRun::class, 'run_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'asset_id');
    }
}
