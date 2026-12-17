<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment due under a creditor's instalment plan. */
class CreditorInstalment extends Model
{
    use BelongsToCompany;

    protected $table = 'accounting_creditor_instalments';

    protected $fillable = ['company_id', 'creditor_id', 'number', 'due_date', 'amount'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function creditor(): BelongsTo
    {
        return $this->belongsTo(Creditor::class);
    }
}
