<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ActivityService
{
    public const ACTIVITY_TYPES = ['walk', 'run', 'hike', 'ride', 'swim'];

    public const METERS_PER_KM = 1000.0;

    public const METERS_PER_MILE = 1609.344;

    /**
     * Get list of activities for a user with filters and weekly summary.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(User $user, array $filters = []): array
    {
        $query = ActivityLog::query()->where('user_id', $user->id);

        if (! empty($filters['type']) && $filters['type'] !== 'all') {
            $query->where('activity_type', $filters['type']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search): void {
                $q->whereLike('start_location', "%{$search}%")
                    ->orWhereLike('end_location', "%{$search}%")
                    ->orWhereLike('activity_type', "%{$search}%");
            });
        }

        $perPage = max(1, (int) ($filters['per_page'] ?? 15));
        $paginator = $query->orderByRaw('COALESCE(start_time, created_at) DESC')->paginate($perPage);

        // Days and weeks follow the runner's clock, not the server's.
        $offset = (int) ($filters['tz_offset'] ?? 0);
        $now = Carbon::now()->utcOffset($offset);
        $today = $now->copy()->startOfDay();
        $yesterday = $now->copy()->subDay()->startOfDay();
        $startOfWeek = $now->copy()->startOfWeek();

        $history = collect($paginator->items())->map(function (ActivityLog $log) use ($today, $yesterday, $startOfWeek, $offset) {
            $itemDate = ($log->start_time ?? $log->created_at)?->copy()->utcOffset($offset)->startOfDay();

            $dateGroup = 'Older';
            if ($itemDate) {
                if ($itemDate->equalTo($today)) {
                    $dateGroup = 'Today';
                } elseif ($itemDate->equalTo($yesterday)) {
                    $dateGroup = 'Yesterday';
                } elseif ($itemDate->greaterThanOrEqualTo($startOfWeek)) {
                    $dateGroup = 'This Week';
                } else {
                    $dateGroup = $itemDate->format('M d, Y');
                }
            }

            return ['date_group' => $dateGroup] + $this->formatActivityItem($log);
        })->values()->all();

        // Calculate Weekly Summary for the current calendar week (Mon - Sun)
        $weeklyLogs = ActivityLog::query()
            ->where('user_id', $user->id)
            ->whereBetween(
                DB::raw('COALESCE(start_time, created_at)'),
                [$startOfWeek->copy()->utc()->toDateTimeString(), $now->copy()->endOfWeek()->utc()->toDateTimeString()]
            )
            ->get();

        $weeklyDistanceMeters = (float) $weeklyLogs->sum(fn ($log) => (float) $log->distance_meters);
        $weeklyDurationSeconds = (int) $weeklyLogs->sum('duration_seconds');
        $weeklyCalories = (int) $weeklyLogs->sum('calories_burned');
        $weeklySteps = (int) $weeklyLogs->sum('steps');

        return [
            'history' => $history,
            'weekly_summary' => [
                'period' => [
                    'start' => $startOfWeek->format('Y-m-d'),
                    'end' => $now->copy()->endOfWeek()->format('Y-m-d'),
                ],
                'distance_meters' => round($weeklyDistanceMeters, 2),
                'distance_formatted' => number_format($weeklyDistanceMeters / self::METERS_PER_KM, 1).' Km',
                'duration_seconds' => $weeklyDurationSeconds,
                'duration_formatted' => $this->formatDurationShort($weeklyDurationSeconds),
                'calories' => $weeklyCalories,
                'calories_formatted' => $weeklyCalories.' Cal',
                'steps' => $weeklySteps,
                'total_activities' => $weeklyLogs->count(),
            ],
            'conversion' => [
                'meters_per_km' => (int) self::METERS_PER_KM,
                'km_per_meter' => 0.001,
                'meters_per_mile' => self::METERS_PER_MILE,
                'miles_per_meter' => 0.000621371,
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * Get live tracking / daily stats for a specific date (defaults to today).
     *
     * @return array<string, mixed>
     */
    public function currentTracking(User $user, ?string $date = null, int $offset = 0): array
    {
        // The day as the runner's clock shows it.
        $targetDate = Carbon::now()->utcOffset($offset);
        if ($date) {
            $targetDate->setDateFrom(Carbon::parse($date));
        }
        $targetDate->startOfDay();
        $dateEnd = $targetDate->copy()->endOfDay();

        $dailyLogs = ActivityLog::query()
            ->where('user_id', $user->id)
            ->whereBetween(
                DB::raw('COALESCE(start_time, created_at)'),
                [$targetDate->copy()->utc()->toDateTimeString(), $dateEnd->copy()->utc()->toDateTimeString()]
            )
            ->get();

        $totalSteps = (int) $dailyLogs->sum('steps');
        $totalCalories = (int) $dailyLogs->sum('calories_burned');
        $totalDurationSeconds = (int) $dailyLogs->sum('duration_seconds');
        $totalDistanceMeters = (float) $dailyLogs->sum(fn ($log) => (float) $log->distance_meters);

        $stepGoal = (int) ($user->daily_step_goal ?: 6000);
        $completionPercentage = $stepGoal > 0 ? min(100, round(($totalSteps / $stepGoal) * 100, 1)) : 0;

        return [
            'date' => $targetDate->format('M d, y'),
            'date_raw' => $targetDate->format('Y-m-d'),
            'step_count' => $totalSteps,
            'step_goal' => $stepGoal,
            'completion_percentage' => $completionPercentage,
            'completion_percentage_formatted' => $completionPercentage.'%',
            'calories' => $totalCalories,
            'calories_formatted' => (string) $totalCalories,
            'active_time_seconds' => $totalDurationSeconds,
            'active_time_formatted' => $this->formatDurationHms($totalDurationSeconds),
            'distance_meters' => (string) number_format($totalDistanceMeters, 2, '.', ''),
            'distance_km' => (string) number_format($totalDistanceMeters / self::METERS_PER_KM, 1, '.', ''),
            'distance_miles' => (string) number_format($totalDistanceMeters / self::METERS_PER_MILE, 1, '.', ''),
            'activities_count' => $dailyLogs->count(),
            'conversion' => [
                'meters_per_km' => (int) self::METERS_PER_KM,
                'km_per_meter' => 0.001,
                'meters_per_mile' => self::METERS_PER_MILE,
                'miles_per_meter' => 0.000621371,
            ],
        ];
    }

    /**
     * Store a completed activity session.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(User $user, array $data): ActivityLog
    {
        $data = $this->timesToUtc($data);
        $data['user_id'] = $user->id;

        if (empty($data['start_time'])) {
            $data['start_time'] = Carbon::now();
        }

        if (empty($data['location_name'])) {
            if (! empty($data['start_location']) && ! empty($data['end_location'])) {
                $data['location_name'] = "{$data['start_location']} -> {$data['end_location']}";
            } elseif (! empty($data['start_location'])) {
                $data['location_name'] = $data['start_location'];
            } elseif (! empty($data['end_location'])) {
                $data['location_name'] = $data['end_location'];
            }
        }

        // Sending the same recording again returns the saved one.
        $activity = empty($data['client_uuid'])
            ? ActivityLog::create($data)
            : ActivityLog::query()->createOrFirst(
                ['user_id' => $user->id, 'client_uuid' => $data['client_uuid']], $data
            );

        // Auto-sync challenge progress
        $this->syncChallenges($user->id);

        return $activity;
    }

    /**
     * Get single activity log details.
     *
     * @return array<string, mixed>
     */
    public function show(User $user, int $id): array
    {
        $activity = ActivityLog::query()
            ->where('user_id', $user->id)
            ->where('id', $id)
            ->first();

        if (! $activity) {
            throw new NotFoundHttpException('Activity not found.');
        }

        return $this->formatActivityItem($activity, true);
    }

    /**
     * Update an activity log.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, int $id, array $data): ActivityLog
    {
        $activity = ActivityLog::query()
            ->where('user_id', $user->id)
            ->where('id', $id)
            ->first();

        if (! $activity) {
            throw new NotFoundHttpException('Activity not found.');
        }

        if (empty($data['location_name'])) {
            $startLoc = $data['start_location'] ?? $activity->start_location;
            $endLoc = $data['end_location'] ?? $activity->end_location;

            if (! empty($startLoc) && ! empty($endLoc)) {
                $data['location_name'] = "{$startLoc} -> {$endLoc}";
            } elseif (! empty($startLoc)) {
                $data['location_name'] = $startLoc;
            } elseif (! empty($endLoc)) {
                $data['location_name'] = $endLoc;
            }
        }

        $activity->update($this->timesToUtc($data));

        // Auto-sync challenge progress
        $this->syncChallenges($user->id);

        return $activity;
    }

    /**
     * Delete an activity log.
     */
    public function delete(User $user, int $id): void
    {
        $activity = ActivityLog::query()
            ->where('user_id', $user->id)
            ->where('id', $id)
            ->first();

        if (! $activity) {
            throw new NotFoundHttpException('Activity not found.');
        }

        $activity->delete();

        // Auto-sync challenge progress
        $this->syncChallenges($user->id);
    }

    /**
     * Format an ActivityLog instance for API response.
     *
     * @return array<string, mixed>
     */
    public function formatActivityItem(ActivityLog $log, bool $includeGeometry = false): array
    {
        $meters = (float) $log->distance_meters;
        $km = $meters / self::METERS_PER_KM;

        $duration = (int) $log->duration_seconds;

        $startLocation = $log->start_location;
        $endLocation = $log->end_location;
        $locationName = $log->location_name;

        if (! $locationName) {
            if ($startLocation && $endLocation) {
                $locationName = "{$startLocation} -> {$endLocation}";
            } else {
                $locationName = $startLocation ?: $endLocation;
            }
        }

        $item = [
            'id' => $log->id,
            'activity_type' => $log->activity_type,
            'client_uuid' => $log->client_uuid,
            'distance_meters' => round($meters, 2),
            'distance_formatted' => number_format($km, 1).' km',
            'duration_seconds' => $duration,
            'duration_formatted' => $this->formatDurationShort($duration),
            'calories_burned' => (int) $log->calories_burned,
            'calories_formatted' => $log->calories_burned.' Cal',
            'steps' => (int) $log->steps,
            'start_location' => $startLocation,
            'end_location' => $endLocation,
            'start_time' => $log->start_time ? $log->start_time->toIso8601String() : null,
            'end_time' => $log->end_time ? $log->end_time->toIso8601String() : null,
        ];

        if ($includeGeometry) {
            $item['route_geometry'] = $log->route_geometry ?? [];
        }

        return $item;
    }

    /**
     * Format duration seconds to short string (e.g. 25 min or 1h 20m).
     */
    public function formatDurationShort(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = (int) floor($seconds / 60);
        $hours = (int) floor($minutes / 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0) {
            return $remainingMinutes > 0 ? "{$hours}h {$remainingMinutes}m" : "{$hours}h";
        }

        return "{$minutes} min";
    }

    /**
     * Format duration seconds to H:m:s string (e.g. 0h 0m 5s).
     */
    public function formatDurationHms(int $seconds): string
    {
        $hours = (int) floor($seconds / 3600);
        $minutes = (int) floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        return "{$hours}h {$minutes}m {$secs}s";
    }

    /**
     * The database keeps UTC and drops any offset the phone sent.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function timesToUtc(array $data): array
    {
        foreach (['start_time', 'end_time'] as $key) {
            if (! empty($data[$key])) {
                $data[$key] = Carbon::parse($data[$key])->utc();
            }
        }

        return $data;
    }

    /**
     * Trigger challenge progress sync for user.
     */
    private function syncChallenges(int $userId): void
    {
        if (class_exists(ChallengeService::class)) {
            app(ChallengeService::class)->syncProgressForUser($userId);
        }
    }
}
