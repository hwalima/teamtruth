<?php

namespace App\Modules\Banking\Models;

use App\Modules\Core\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone (the CEO, the finance manager…) who gets a text for banking activity. */
class SmsRecipient extends Model
{
    public const EVENTS = ['on_transactions', 'on_transfers', 'on_requests'];

    protected $table = 'banking_sms_recipients';

    protected $fillable = ['company_id', 'name', 'title', 'phone', 'active', 'on_transactions', 'on_transfers', 'on_requests', 'created_by'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'on_transactions' => 'boolean',
            'on_transfers' => 'boolean',
            'on_requests' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Active people who want this kind of alert for any of these companies (or for every company). */
    public function scopeFor(Builder $query, string $event, array $companyIds): Builder
    {
        return $query->where('active', true)->where($event, true)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companyIds));
    }

    public function firstName(): string
    {
        return (string) str($this->name)->trim()->before(' ');
    }

    /** Zimbabwe numbers in international form without the plus: 0771234567 → 263771234567. */
    public static function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0')) {
            $digits = '263'.substr($digits, 1);
        }
        if (strlen($digits) === 9 && str_starts_with($digits, '7')) {
            $digits = '263'.$digits;
        }

        return $digits;
    }
}
