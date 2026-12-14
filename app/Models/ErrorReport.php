<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unexpected error from one place in the code, however often it happens.
 * Written by App\Services\Monitoring\ErrorRecorder.
 */
class ErrorReport extends Model
{
    protected $fillable = [
        'fingerprint', 'class', 'message', 'file', 'line', 'where', 'user_id', 'trace',
        'occurrences', 'first_seen_at', 'last_seen_at', 'notified_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'occurrences' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'notified_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function shortClass(): string
    {
        return class_basename($this->class);
    }

    public function place(): string
    {
        return $this->file ? $this->file.($this->line ? ':'.$this->line : '') : '';
    }
}
