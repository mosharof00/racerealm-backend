<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A recorded route: a list of segments (a pause starts a new one), each a
 * list of [latitude, longitude] pairs. Checked in one pass because wildcard
 * rules are slow on thousands of points.
 */
class RouteSegments implements ValidationRule
{
    public const MAX_POINTS = 5000;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $fail('The route must be a list of segments.');

            return;
        }

        $points = 0;
        foreach ($value as $segment) {
            if (! is_array($segment) || ! array_is_list($segment)) {
                $fail('Each route segment must be a list of points.');

                return;
            }
            $points += count($segment);
            if ($points > self::MAX_POINTS) {
                $fail('The route has too many points.');

                return;
            }
            foreach ($segment as $point) {
                if (! is_array($point) || ! array_is_list($point) || count($point) !== 2
                    || ! is_numeric($point[0]) || ! is_numeric($point[1])
                    || abs($point[0]) > 90 || abs($point[1]) > 180) {
                    $fail('Each route point must be a latitude and longitude.');

                    return;
                }
            }
        }
    }
}
