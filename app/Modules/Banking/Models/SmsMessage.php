<?php

namespace App\Modules\Banking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One banking alert text and what the SMS gateway said about it. */
class SmsMessage extends Model
{
    protected $table = 'banking_sms_messages';

    protected $fillable = ['recipient_id', 'company_id', 'event', 'phone', 'body', 'status', 'wording', 'response', 'subject_type', 'subject_id'];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(SmsRecipient::class, 'recipient_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
