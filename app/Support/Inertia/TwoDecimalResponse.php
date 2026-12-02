<?php

namespace App\Support\Inertia;

use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Amounts, quantities and rates are stored with four decimal places, but
 * people only ever see two. Every decimal string with three or four places
 * sent to a page ("100.0000", "2.5000") is rounded to two ("100.00", "2.50").
 * Exchange rates keep their longer precision.
 */
class TwoDecimalResponse extends Response
{
    public function resolveProperties(Request $request, array $props): array
    {
        return self::round(parent::resolveProperties($request, $props));
    }

    public static function round(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::round($item);
            }

            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+\.\d{3,4}$/', $value) === 1) {
            return number_format(round((float) $value, 2), 2, '.', '');
        }

        return $value;
    }
}
