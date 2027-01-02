<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Finds the way along roads and paths between two points, so a drawn route
 * has the distance people really cover. Asks Google from here to keep the map
 * key off the phones.
 */
class RoutePathFinder
{
    private const MAX_METERS = 30_000;

    /**
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     * @return list<array{0: float, 1: float}>
     */
    public function between(array $from, array $to, string $activityType): array
    {
        if (! config('services.google_maps.key')) {
            throw new ApiException("Following roads isn't available yet.", 503);
        }
        if (SavedRouteService::metersBetween($from, $to) > self::MAX_METERS) {
            throw new ApiException('Those points are too far apart. Add one in between.', 422);
        }

        $point = fn (array $p): string => sprintf('%.5F,%.5F', $p[0], $p[1]);
        $key = implode(':', ['route_path', $activityType === 'ride' ? 'ride' : 'walk', $point($from), $point($to)]);

        $path = Cache::get($key);
        if ($path === null) {
            // Google knows cycle routes in few countries.
            $path = ($activityType === 'ride' ? $this->ask($point($from), $point($to), 'bicycling') : [])
                ?: $this->ask($point($from), $point($to), 'walking');
            Cache::put($key, $path, now()->addDay());
        }

        return $path ?: throw new ApiException('There is no path between those points.', 422);
    }

    /**
     * @return list<array{0: float, 1: float}>
     */
    private function ask(string $from, string $to, string $mode): array
    {
        $limit = (int) config('services.google_maps.daily_limit');
        if (! RateLimiter::attempt('google_directions', $limit, fn (): bool => true, 86_400)) {
            throw new ApiException("Following roads isn't available right now.", 503);
        }

        try {
            $answer = Http::timeout(8)->get('https://maps.googleapis.com/maps/api/directions/json', [
                'origin' => $from, 'destination' => $to, 'mode' => $mode, 'key' => config('services.google_maps.key'),
            ])->throw()->json();
        } catch (Throwable $e) {
            // The message can contain the request, and with it the key.
            Log::error('Google Directions failed: '.$e::class);
            throw new ApiException("Following roads isn't available right now.", 503);
        }

        $status = $answer['status'] ?? 'NONE';
        if (in_array($status, ['ZERO_RESULTS', 'NOT_FOUND'], true)) {
            return [];
        }
        if ($status !== 'OK') {
            Log::error("Google Directions answered {$status}: ".($answer['error_message'] ?? ''));
            throw new ApiException("Following roads isn't available right now.", 503);
        }

        $path = [];
        foreach ($answer['routes'][0]['legs'][0]['steps'] ?? [] as $step) {
            foreach (self::decode($step['polyline']['points'] ?? '') as $p) {
                if ($path === [] || end($path) !== $p) {
                    $path[] = $p;
                }
            }
        }

        return count($path) > 1 ? $path : [];
    }

    /**
     * Google's packed line format.
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function decode(string $line): array
    {
        $points = [];
        $at = [0, 0];
        $i = 0;
        $length = strlen($line);
        while ($i < $length) {
            foreach ([0, 1] as $axis) {
                $value = $shift = 0;
                do {
                    $byte = $i < $length ? ord($line[$i++]) - 63 : 0;
                    $value |= ($byte & 0x1F) << $shift;
                    $shift += 5;
                } while ($byte >= 0x20);
                $at[$axis] += ($value & 1) ? ~($value >> 1) : ($value >> 1);
            }
            $points[] = [$at[0] / 1e5, $at[1] / 1e5];
        }

        return $points;
    }
}
