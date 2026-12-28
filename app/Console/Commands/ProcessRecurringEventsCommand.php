<?php

namespace App\Console\Commands;

use App\Helpers\Helper;
use App\Models\Event;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessRecurringEventsCommand extends Command
{
    protected $signature = 'events:recreate-recurring';

    protected $description = 'Re-create next occurrences for completed or past recurring events';

    public function handle(): int
    {
        $now = now();

        $recurringEvents = Event::query()
            ->where('has_recurrence', true)
            ->where(function ($q) use ($now): void {
                $q->where('end_date', '<=', $now)
                    ->orWhere('status', 'completed');
            })
            ->with(['tickets', 'category'])
            ->get();

        $recreatedCount = 0;

        foreach ($recurringEvents as $oldEvent) {
            DB::transaction(function () use ($oldEvent, &$recreatedCount): void {
                // Calculate next interval: difference between start and end date (or 7 days if same day)
                $durationDays = $oldEvent->start_date->diffInDays($oldEvent->end_date);
                if ($durationDays < 1) {
                    $durationDays = 7;
                }

                $newStartDate = $oldEvent->start_date->addDays($durationDays);
                if ($newStartDate->isPast()) {
                    $newStartDate = now()->addDays(1)->startOfDay();
                }
                $newEndDate = $newStartDate->copy()->addDays($durationDays);

                $newEvent = Event::create([
                    'organization_id' => $oldEvent->organization_id,
                    'title' => $oldEvent->title,
                    'slug' => Helper::makeSlug($oldEvent->title, 'events'),
                    'type' => $oldEvent->type,
                    'category_id' => $oldEvent->category_id,
                    'distance_meters' => $oldEvent->distance_meters,
                    'start_date' => $newStartDate,
                    'end_date' => $newEndDate,
                    'location_name' => $oldEvent->location_name,
                    'latitude' => $oldEvent->latitude,
                    'longitude' => $oldEvent->longitude,
                    'cover_url' => $oldEvent->getRawOriginal('cover_url'),
                    'auto_assign_race_bib' => $oldEvent->auto_assign_race_bib,
                    'status' => 'publish',
                    'visibility' => $oldEvent->visibility,
                    'required_attendee_info' => $oldEvent->required_attendee_info,
                    'reminder' => $oldEvent->reminder,
                    'has_recurrence' => true,
                    'sections' => $oldEvent->sections,
                    'race_categories' => $oldEvent->race_categories,
                    'category_exclude_top' => $oldEvent->category_exclude_top,
                    'is_featured' => false,
                ]);

                // Copy tickets
                foreach ($oldEvent->tickets as $ticket) {
                    $newEvent->tickets()->create([
                        'name' => $ticket->name,
                        'price' => $ticket->price,
                        'quantity' => $ticket->quantity,
                        'is_free' => $ticket->is_free,
                        'is_access_open' => $ticket->is_access_open,
                        'access_code_enabled' => $ticket->access_code_enabled,
                        'access_code' => $ticket->access_code,
                        'min_per_user' => $ticket->min_per_user,
                        'max_per_user' => $ticket->max_per_user,
                        'sold_count' => 0,
                    ]);
                }

                // Turn off recurrence on old event so it doesn't duplicate again
                $oldEvent->update(['has_recurrence' => false]);
                $recreatedCount++;
            });
        }

        $this->info("Recreated {$recreatedCount} recurring events.");

        return Command::SUCCESS;
    }
}
