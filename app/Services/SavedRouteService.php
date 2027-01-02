<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\SavedRoute;
use App\Models\User;
use Illuminate\Support\Collection;

class SavedRouteService
{
    public const ACTIVITY_TYPES = ['walk', 'run', 'hike', 'ride'];

    private const MAX_ROUTES = 200;

    private const MIN_METERS = 10;

    private const MAX_METERS = 500_000;

    /**
     * All of them, newest first and without the line. There are never many, so
     * the app searches and sorts them itself.
     *
     * @return Collection<int, SavedRoute>
     */
    public function list(User $user): Collection
    {
        return SavedRoute::query()
            ->where('user_id', $user->id)
            ->select(['id', 'name', 'activity_type', 'distance_meters', 'start_latitude', 'start_longitude', 'created_at'])
            ->orderByDesc('id')
            ->get();
    }

    public function find(User $user, int $id): SavedRoute
    {
        return SavedRoute::query()->where('user_id', $user->id)->find($id)
            ?? throw new ApiException('This route no longer exists.', 404);
    }

    /**
     * @param  array{name: string, activity_type: string, geometry: list<list<array{0: float, 1: float}>>}  $data
     */
    public function create(User $user, array $data): SavedRoute
    {
        if (SavedRoute::query()->where('user_id', $user->id)->count() >= self::MAX_ROUTES) {
            throw new ApiException('You can keep up to '.self::MAX_ROUTES.' routes. Delete one to save another.', 422);
        }

        $segments = [];
        foreach ($data['geometry'] as $segment) {
            if (count($segment) > 1) {
                $segments[] = array_map(fn (array $p): array => [round((float) $p[0], 6), round((float) $p[1], 6)], $segment);
            }
        }
        // Measured here, so the distance always matches the line.
        $meters = self::length($segments);
        if ($meters < self::MIN_METERS) {
            throw new ApiException('This route is too short to save.', 422);
        }
        if ($meters > self::MAX_METERS) {
            throw new ApiException('Routes can be up to '.(self::MAX_METERS / 1000).' km long.', 422);
        }

        return SavedRoute::query()->create([
            'user_id' => $user->id,
            'name' => trim($data['name']),
            'activity_type' => $data['activity_type'],
            'distance_meters' => round($meters, 2),
            'geometry' => $segments,
            'start_latitude' => $segments[0][0][0],
            'start_longitude' => $segments[0][0][1],
        ]);
    }

    /**
     * @param  array{name?: string, activity_type?: string}  $data
     */
    public function update(User $user, int $id, array $data): SavedRoute
    {
        $route = $this->find($user, $id);
        $route->update($data);

        return $route;
    }

    public function delete(User $user, int $id): void
    {
        $this->find($user, $id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public static function format(SavedRoute $route): array
    {
        return [
            'id' => $route->id,
            'name' => $route->name,
            'activity_type' => $route->activity_type,
            'distance_meters' => $route->distance_meters,
            'start' => [$route->start_latitude, $route->start_longitude],
            'created_at' => $route->created_at?->toIso8601String(),
            ...($route->geometry === null ? [] : ['geometry' => $route->geometry]),
        ];
    }

    /**
     * @param  list<list<array{0: float, 1: float}>>  $segments
     */
    public static function length(array $segments): float
    {
        $total = 0.0;
        foreach ($segments as $segment) {
            for ($i = 1; $i < count($segment); $i++) {
                $total += self::metersBetween($segment[$i - 1], $segment[$i]);
            }
        }

        return $total;
    }

    /**
     * @param  array{0: float, 1: float}  $a
     * @param  array{0: float, 1: float}  $b
     */
    public static function metersBetween(array $a, array $b): float
    {
        $h = sin(deg2rad($b[0] - $a[0]) / 2) ** 2
            + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin(deg2rad($b[1] - $a[1]) / 2) ** 2;

        return 2 * 6_371_000 * asin(min(1, sqrt($h)));
    }
}
