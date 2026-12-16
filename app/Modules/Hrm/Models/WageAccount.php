<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's wages-owed account: what they were due, less what has been paid. */
class WageAccount extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_wage_accounts';

    protected $fillable = ['company_id', 'code', 'name', 'employer', 'department', 'aliases', 'is_active'];

    protected function casts(): array
    {
        return ['aliases' => 'array', 'is_active' => 'boolean'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(WageEntry::class);
    }
}
