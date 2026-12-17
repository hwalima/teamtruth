<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use App\Modules\Purchase\Models\PurchaseVendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone the company owes: what was agreed, what has been paid, and any instalment plan. */
class Creditor extends Model
{
    use BelongsToCompany;

    /** Suggested groups, in the order the list shows them. Any other name can be used too. */
    public const CATEGORIES = ['Service providers', 'Statutes / compliance', 'Projects', 'Loans'];

    protected $table = 'accounting_creditors';

    protected $fillable = [
        'company_id', 'name', 'category', 'service', 'project', 'service_dates', 'vendor_id',
        'currency_code', 'due_date', 'notes', 'terms', 'created_by',
    ];

    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CreditorEntry::class);
    }

    public function instalments(): HasMany
    {
        return $this->hasMany(CreditorInstalment::class)->orderBy('number');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(PurchaseVendor::class, 'vendor_id');
    }
}
