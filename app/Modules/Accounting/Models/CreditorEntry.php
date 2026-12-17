<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An amount owed to a creditor, or a payment made to them. */
class CreditorEntry extends Model
{
    use BelongsToCompany;

    public const OWED = 'owed';

    public const PAID = 'paid';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_IMPORT = 'import';

    protected $table = 'accounting_creditor_entries';

    protected $fillable = ['company_id', 'creditor_id', 'kind', 'entry_date', 'amount', 'reference', 'notes', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function creditor(): BelongsTo
    {
        return $this->belongsTo(Creditor::class);
    }
}
