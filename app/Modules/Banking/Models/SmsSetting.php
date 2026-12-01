<?php

namespace App\Modules\Banking\Models;

use Illuminate\Database\Eloquent\Model;

/** One setting for the banking SMS alerts (one Omniflex account for the whole group). */
class SmsSetting extends Model
{
    protected $table = 'banking_sms_settings';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
