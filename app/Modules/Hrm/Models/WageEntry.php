<?php

namespace App\Modules\Hrm\Models;

use App\Models\User;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on a wages-owed account: "owed" adds to what the company owes,
 * "paid" takes it off.
 */
class WageEntry extends Model
{
    use BelongsToCompany;

    public const OWED = 'owed';

    public const PAID = 'paid';

    /** Where an entry came from. Spreadsheet imports are replaced on re-import; manual ones stay. */
    public const SOURCE_OWED_IMPORT = 'owed_import';

    public const SOURCE_PAID_IMPORT = 'paid_import';

    public const SOURCE_MANUAL = 'manual';

    protected $table = 'hrm_wage_entries';

    protected $fillable = [
        'company_id', 'wage_account_id', 'kind', 'entry_date', 'period_label', 'amount',
        'department', 'source', 'reference', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(WageAccount::class, 'wage_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
