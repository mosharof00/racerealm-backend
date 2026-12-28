<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\RaceResultEdit;
use App\Models\RaceSession;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Race categories ("17 & Under", "18 & Over") and the places inside them.
 * A category place is always per gender, for example 2nd in Female 18 & Over.
 */
class RaceCategoryService
{
    /** Runners outside these genders have no gender or category place. */
    private const array GENDERS = ['male', 'female', 'other'];

    /** @return array<string, mixed> */
    public function settings(Event $event): array
    {
        $runners = $event->attendees()->with('user')->where('race_status', '!=', 'pending_payment')
            ->timedByOrganizer()->get();

        return [
            'categories' => $event->race_categories ?? [],
            'exclude_top_overall' => (int) $event->category_exclude_top,
            'locked' => $event->raceSession()->whereNotNull('results_published_at')->exists(),
            'runners' => $runners->count(),
            'without_category' => $runners->filter(fn (EventAttendee $a): bool => self::categoryFor($a, $event) === null)->count(),
            'without_gender' => $runners->filter(fn (EventAttendee $a): bool => self::genderFor($a) === null)->count(),
        ];
    }

    /**
     * @param  list<array{name: string, min_age?: int|null, max_age?: int|null}>  $categories
     * @return array<string, mixed>
     */
    public function saveSettings(Event $event, array $categories, int $excludeTop): array
    {
        $categories = array_map(fn (array $category): array => [
            'name' => trim($category['name']),
            'min_age' => isset($category['min_age']) ? (int) $category['min_age'] : null,
            'max_age' => isset($category['max_age']) ? (int) $category['max_age'] : null,
        ], $categories);
        $this->assertCategoriesAreClear($categories);

        $this->changeUnpublished($event, function (Event $event) use ($categories, $excludeTop): void {
            $event->update(['race_categories' => $categories, 'category_exclude_top' => $excludeTop]);
            $event->attendees()->whereNotNull('race_category')
                ->whereNotIn('race_category', array_column($categories, 'name'))
                ->update(['race_category' => null]);
        });

        return $this->settings($event->refresh());
    }

    /**
     * Fix one runner's category or gender. A null category follows the runner's age again.
     *
     * @param  array{race_category?: string|null, gender?: string}  $data
     * @return array<string, mixed>
     */
    public function saveRunner(Event $event, int $attendeeId, array $data): array
    {
        $attendee = $event->attendees()->with('user')->whereKey($attendeeId)->first();
        if (! $attendee) {
            throw new ApiException('Participant not found for this event.', 404);
        }
        $category = $data['race_category'] ?? null;
        if ($category !== null && ! in_array($category, array_column($event->race_categories ?? [], 'name'), true)) {
            throw new ApiException('Choose one of this race’s categories.', 422);
        }

        $before = $this->runner($attendee, $event);
        $this->changeUnpublished($event, function (Event $event, ?RaceSession $session) use ($attendee, $data, $category, $before): void {
            if (array_key_exists('race_category', $data)) {
                $attendee->race_category = $category;
            }
            if (isset($data['gender'])) {
                $attendee->attendee_data = [...($attendee->attendee_data ?? []), 'gender' => $data['gender']];
            }
            $attendee->save();
            if ($session === null) {
                return;
            }
            RaceResultEdit::query()->create([
                'race_session_id' => $session->id,
                'actor_id' => Auth::id(),
                'operation_id' => (string) Str::uuid(),
                'action' => 'details',
                'reason' => null,
                'payload' => $data,
                'before' => $before,
                'after' => $this->runner($attendee, $event),
            ]);
        });

        return $this->runner($attendee, $event);
    }

    /** @return array<string, mixed> */
    public function runner(EventAttendee $attendee, Event $event): array
    {
        return [
            'id' => $attendee->id,
            'bib_number' => $attendee->bib_number,
            'name' => $attendee->resultName(),
            'gender' => self::genderFor($attendee),
            'category' => self::categoryFor($attendee, $event),
            'category_chosen' => $attendee->race_category !== null,
        ];
    }

    /**
     * Gender and category places of every finisher, for races without a published result list.
     *
     * @return array<int, array<string, mixed>> keyed by attendee ID
     */
    public function placesFor(Event $event): array
    {
        $rows = $event->attendees()->with('user')->where('race_status', 'finished')->get()
            ->filter(fn (EventAttendee $attendee): bool => $attendee->resultElapsedMs() !== null)
            ->sortBy(fn (EventAttendee $attendee): array => [$attendee->resultElapsedMs(), $attendee->id])
            ->map(fn (EventAttendee $attendee): array => [
                'id' => $attendee->id,
                'race_status' => 'finished',
                'recorded_time_ms' => $attendee->resultElapsedMs(),
                'gender' => self::genderFor($attendee),
                'category' => self::categoryFor($attendee, $event),
            ])->values()->all();

        return array_column(self::withPlaces($rows, (int) $event->category_exclude_top), null, 'id');
    }

    /**
     * Add overall, gender and category places. Rows must already be in finishing order;
     * equal times share a place and the next place is skipped.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function withPlaces(array $rows, int $excludeTop): array
    {
        $counters = [];
        $place = function (string $group, int $time) use (&$counters): int {
            $counter = $counters[$group] ?? ['count' => 0, 'place' => 0, 'time' => null];
            $counter['count']++;
            if ($counter['time'] !== $time) {
                $counter['place'] = $counter['count'];
                $counter['time'] = $time;
            }
            $counters[$group] = $counter;

            return $counter['place'];
        };

        foreach ($rows as &$row) {
            $row += ['rank' => null, 'gender_rank' => null, 'category_rank' => null, 'category_excluded' => false];
            $time = $row['recorded_time_ms'];
            if ($row['race_status'] !== 'finished' || $time === null) {
                continue;
            }
            $row['rank'] = $place('overall', $time);
            if ($row['gender'] === null) {
                continue;
            }
            $row['gender_rank'] = $place($row['gender'], $time);
            if ($row['category'] === null) {
                continue;
            }
            // Top finishers take the overall prizes, so the category prizes go to others.
            $row['category_excluded'] = $row['gender_rank'] <= $excludeTop;
            if (! $row['category_excluded']) {
                $row['category_rank'] = $place($row['gender'].'|'.$row['category'], $time);
            }
        }
        unset($row);

        return $rows;
    }

    /** "2nd in Female 18 & Over", or null without a category place. */
    public static function placeLabel(array $row): ?string
    {
        if (! isset($row['category_rank'], $row['category'], $row['gender'])) {
            return null;
        }

        return self::ordinal($row['category_rank']).' in '.ucfirst($row['gender']).' '.$row['category'];
    }

    public static function genderFor(EventAttendee $attendee): ?string
    {
        $gender = mb_strtolower(trim((string) ($attendee->attendee_data['gender'] ?? $attendee->user?->gender ?? '')));
        $gender = ['m' => 'male', 'f' => 'female'][$gender] ?? $gender;

        return in_array($gender, self::GENDERS, true) ? $gender : null;
    }

    public static function categoryFor(EventAttendee $attendee, Event $event): ?string
    {
        $categories = $event->race_categories ?? [];
        if ($categories === []) {
            return null;
        }
        if ($attendee->race_category !== null && in_array($attendee->race_category, array_column($categories, 'name'), true)) {
            return $attendee->race_category;
        }

        $age = self::ageOnRaceDay($attendee, $event);
        foreach ($age === null ? [] : $categories as $category) {
            $hasLimit = $category['min_age'] !== null || $category['max_age'] !== null;
            if ($hasLimit && $age >= ($category['min_age'] ?? 0) && $age <= ($category['max_age'] ?? PHP_INT_MAX)) {
                return $category['name'];
            }
        }

        return null;
    }

    private static function ageOnRaceDay(EventAttendee $attendee, Event $event): ?int
    {
        $data = $attendee->attendee_data ?? [];
        $born = $data['date_of_birth'] ?? $attendee->user?->date_of_birth;
        if ($born) {
            try {
                $age = (int) Date::parse($born)->diffInYears($event->start_date ?? now());

                return $age >= 0 ? $age : null;
            } catch (\InvalidArgumentException) {
                // Fall back to the age the runner typed when joining.
            }
        }

        return is_numeric($data['age'] ?? null) ? (int) $data['age'] : null;
    }

    /** @param Closure(Event, RaceSession|null): void $change receives the session once results are in review */
    private function changeUnpublished(Event $event, Closure $change): void
    {
        DB::transaction(function () use ($event, $change): void {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $session = $event->raceSession()->first();
            if ($session?->results_published_at !== null) {
                throw new ApiException('These results are published and can no longer change.', 409);
            }
            $inReview = $session?->results_revision !== null && $session->status === 'completed' ? $session : null;
            $change($event, $inReview);
            // A phone still showing the old places has to reload before it can publish them.
            $inReview?->increment('results_revision');
        });
    }

    /** @param list<array{name: string, min_age: int|null, max_age: int|null}> $categories */
    private function assertCategoriesAreClear(array $categories): void
    {
        $names = array_map(fn (array $category): string => mb_strtolower($category['name']), $categories);
        if (count(array_unique($names)) !== count($names)) {
            throw new ApiException('Each category needs a different name.', 422);
        }

        $limited = array_values(array_filter($categories, fn (array $c): bool => $c['min_age'] !== null || $c['max_age'] !== null));
        foreach ($limited as $index => $category) {
            $from = $category['min_age'] ?? 0;
            $to = $category['max_age'] ?? PHP_INT_MAX;
            if ($from > $to) {
                throw new ApiException("The youngest age in “{$category['name']}” is above its oldest age.", 422);
            }
            foreach (array_slice($limited, $index + 1) as $other) {
                if ($from <= ($other['max_age'] ?? PHP_INT_MAX) && $to >= ($other['min_age'] ?? 0)) {
                    throw new ApiException("“{$category['name']}” and “{$other['name']}” include some of the same ages.", 422);
                }
            }
        }
    }

    private static function ordinal(int $number): string
    {
        $suffix = in_array($number % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$number % 10] ?? 'th');

        return $number.$suffix;
    }
}
