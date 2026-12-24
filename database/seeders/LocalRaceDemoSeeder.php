<?php

namespace Database\Seeders;

use App\Models\Challenge;
use App\Models\Club;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\EventTicket;
use App\Models\Organization;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Role;

class LocalRaceDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('Race demo fixtures are restricted to local and test environments.');
        }

        $password = config('auth.demo_password');

        if (! is_string($password) || strlen($password) < 12) {
            throw new LogicException('Set RACE_REALM_DEMO_PASSWORD to at least 12 characters.');
        }

        $this->call([RoleSeeder::class, CategorySeeder::class]);

        DB::transaction(function () use ($password): void {
            $organizer = $this->createUser('organizer', 'organizer', 'api', $password);
            $this->createUser('admin', 'admin', 'web', $password);
            $this->createUser('superadmin', 'super-admin', 'web', $password);
            $runners = [];
            foreach (['participant', 'runner102', 'runner103', 'runner104', 'runner105', 'runner106', 'runner107'] as $name) {
                $runners[] = $this->createUser($name, 'participant', 'api', $password);
            }

            $organization = Organization::query()->firstOrCreate([
                'slug' => 'local-race-team',
            ], [
                'owner_id' => $organizer->id,
                'name' => 'Local Race Team',
                'email' => $organizer->email,
                'status' => 'active',
            ]);

            foreach (['local-android-5k' => 'Local Android 5K', 'local-ios-5k' => 'Local iOS 5K'] as $slug => $title) {
                $event = Event::query()->firstOrCreate(['slug' => $slug], [
                    'organization_id' => $organization->id,
                    'title' => $title,
                    'type' => 'physical',
                    'distance_meters' => 5000,
                    'start_date' => now()->addDay(),
                    'end_date' => now()->addDays(2),
                    'status' => 'publish',
                    'visibility' => 'public',
                ]);

                // Keep the demo races upcoming when the seeder is re-run.
                if ($event->end_date?->isPast()) {
                    $event->update(['start_date' => now()->addDay(), 'end_date' => now()->addDays(2)]);
                }

                $ticket = EventTicket::query()->firstOrCreate([
                    'event_id' => $event->id,
                    'name' => 'Local entry',
                ], [
                    'quantity' => 100,
                    'is_free' => true,
                    'is_access_open' => true,
                ]);

                foreach ($runners as $index => $runner) {
                    EventAttendee::query()->firstOrCreate([
                        'event_id' => $event->id,
                        'user_id' => $runner->id,
                    ], [
                        'event_ticket_id' => $ticket->id,
                        'bib_number' => (string) (101 + $index),
                        'registered_at' => now(),
                    ]);
                }
            }

            // A finished paid race, so the organizer wallet has money to withdraw.
            $paidEvent = Event::query()->firstOrCreate(['slug' => 'local-fall-10k'], [
                'organization_id' => $organization->id,
                'title' => 'Local Fall 10K',
                'type' => 'physical',
                'distance_meters' => 10000,
                'start_date' => now()->subMonth(),
                'end_date' => now()->subMonth(),
                'location_name' => 'Visalia, CA',
                'status' => 'publish',
                'visibility' => 'public',
            ]);

            $paidTicket = EventTicket::query()->firstOrCreate([
                'event_id' => $paidEvent->id,
                'name' => 'Standard entry',
            ], [
                'price' => '40.00',
                'quantity' => 100,
                'sold_count' => 3,
                'is_free' => false,
                'is_access_open' => false,
            ]);

            foreach (array_slice($runners, 0, 3) as $index => $runner) {
                EventAttendee::query()->firstOrCreate([
                    'event_id' => $paidEvent->id,
                    'user_id' => $runner->id,
                ], [
                    'event_ticket_id' => $paidTicket->id,
                    'bib_number' => (string) (201 + $index),
                    'race_status' => 'registered',
                    'registered_at' => now()->subMonths(2),
                    'attendee_data' => [
                        'payment_method' => 'stripe',
                        'payment_status' => 'paid',
                        'subtotal' => '40.00',
                        'discount_amount' => '0.00',
                        'total' => '40.00',
                        'paid_at' => now()->subMonths(2)->toIso8601String(),
                    ],
                ]);
            }

            $club = Club::query()->firstOrCreate(['slug' => 'local-run-club'], [
                'organization_id' => $organization->id,
                'name' => 'Local Run Club',
                'location' => 'Visalia, CA',
                'description' => 'Easy group runs every Saturday and a monthly distance challenge.',
            ]);

            Challenge::query()->firstOrCreate(['slug' => 'local-50k-month'], [
                'club_id' => $club->id,
                'title' => 'Local 50K Month',
                'goal_type' => 'distance',
                'goal_value' => 50000,
                'start_date' => now()->subDays(3),
                'end_date' => now()->addDays(27),
                'status' => 'active',
            ]);

            Post::query()->firstOrCreate(['slug' => 'local-run-club-welcome'], [
                'club_id' => $club->id,
                'author_id' => $organizer->id,
                'caption' => 'Welcome to Local Run Club! Saturday runs start at 7am.',
                'post_date' => now(),
                'status' => 'active',
                'pinned_at' => now(),
                'pinned_by' => $organizer->id,
            ]);
        });
    }

    private function createUser(string $name, string $role, string $guard, string $password): User
    {
        $user = User::query()->firstOrCreate(['email' => $name.'@racerealm.test'], [
            'first_name' => ucfirst($name),
            'last_name' => 'Local',
            'username' => $name.'local',
            'email_verified_at' => now(),
            'is_profile_selected' => true,
            'terms_accepted_at' => now(),
            'password' => $password,
            'status' => 'active',
        ]);

        if ($user->wasRecentlyCreated) {
            $user->assignRole(Role::findByName($role, $guard));
        }

        return $user;
    }
}
