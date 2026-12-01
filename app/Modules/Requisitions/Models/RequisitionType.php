<?php

namespace App\Modules\Requisitions\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class RequisitionType extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'key', 'name', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }
}
