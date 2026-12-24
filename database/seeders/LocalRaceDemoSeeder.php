<?php

namespace Database\Seeders;

use App\Models\Challenge;
use App\Models\Club;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\EventTicket;
use App\Models\Organization;
use App\Models\Post;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Ecommerce\Models\ShopCategory;
use Modules\Ecommerce\Models\ShopItem;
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

            $this->seedShop($runners[0]);
            $this->seedPromoCodes($organization);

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

    /**
     * An upcoming paid race with two codes: RUNFREE makes it free (so it can
     * be joined without Stripe keys) and LOCAL10 takes 10% off any of the
     * organizer's events. Each run reopens the race and resets the codes.
     */
    private function seedPromoCodes(Organization $organization): void
    {
        $event = Event::query()->updateOrCreate(['slug' => 'local-winter-half'], [
            'organization_id' => $organization->id,
            'title' => 'Local Winter Half',
            'type' => 'physical',
            'distance_meters' => 21097,
            'start_date' => now()->addWeeks(3),
            'end_date' => now()->addWeeks(3),
            'location_name' => 'Visalia, CA',
            'status' => 'publish',
            'visibility' => 'public',
        ]);

        $event->attendees()->delete();
        EventTicket::query()->updateOrCreate([
            'event_id' => $event->id,
            'name' => 'Half marathon entry',
        ], [
            'price' => '30.00',
            'quantity' => 100,
            'sold_count' => 0,
            'is_free' => false,
            'is_access_open' => true,
        ]);

        $free = PromoCode::withTrashed()->updateOrCreate(['code' => 'RUNFREE'], [
            'organization_id' => $organization->id,
            'name' => 'Club members',
            'slug' => 'runfree',
            'discount_type' => 'percentage',
            'discount_value' => '100',
            'max_uses' => 50,
            'used_count' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonths(2),
            'apply_to' => 'single',
            'status' => 'active',
            'deleted_at' => null,
        ]);
        $free->events()->sync([$event->id]);

        PromoCode::withTrashed()->updateOrCreate(['code' => 'LOCAL10'], [
            'organization_id' => $organization->id,
            'name' => 'Ten percent off',
            'slug' => 'local10',
            'discount_type' => 'percentage',
            'discount_value' => '10',
            'max_uses' => 100,
            'used_count' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonths(2),
            'apply_to' => 'all',
            'status' => 'active',
            'deleted_at' => null,
        ])->events()->detach();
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

    /**
     * Two demo products (one simple, one with size and colour choices) and
     * 1000 points for the demo participant, so the shop can be tried end to end.
     */
    private function seedShop(User $participant): void
    {
        $category = ShopCategory::query()->firstOrCreate(['slug' => 'local-gear'], [
            'name' => 'Race Gear',
            'status' => 'published',
        ]);

        ShopItem::query()->firstOrCreate(['slug' => 'local-race-cap'], [
            'category_id' => $category->id,
            'name' => 'Race Realm Cap',
            'type' => 'simple',
            'description' => 'Light running cap with a sweat band.',
            'status' => 'published',
            'regular_price' => '20.00',
            'points_price' => 200,
            'sku' => 'LOCAL-CAP',
            'manage_stock' => true,
            'stock_quantity' => 25,
            'stock_status' => 'in_stock',
            'published_at' => now(),
        ]);

        $tee = ShopItem::query()->firstOrCreate(['slug' => 'local-finisher-tee'], [
            'category_id' => $category->id,
            'name' => 'Finisher Tee',
            'type' => 'variable',
            'description' => 'Soft technical tee for race finishers.',
            'status' => 'published',
            'regular_price' => '30.00',
            'points_price' => 300,
            'sku' => 'LOCAL-TEE',
            'published_at' => now(),
        ]);

        if (! $tee->attributes()->exists()) {
            $tee->attributes()->createMany([
                ['name' => 'Size', 'values' => ['S', 'M', 'L'], 'is_visible' => true, 'used_for_variations' => true, 'sort_order' => 1],
                ['name' => 'Color', 'values' => ['Black', 'Blue'], 'is_visible' => true, 'used_for_variations' => true, 'sort_order' => 2],
            ]);

            foreach (['S', 'M', 'L'] as $size) {
                foreach (['Black', 'Blue'] as $color) {
                    // Large blue is sold out, to show how the app handles it.
                    $stock = $size === 'L' && $color === 'Blue' ? 0 : 5;
                    $tee->variations()->create([
                        'sku' => 'LOCAL-TEE-'.$size.'-'.strtoupper($color),
                        'regular_price' => $size === 'L' ? '32.00' : '30.00',
                        'points_price' => 300,
                        'manage_stock' => true,
                        'stock_quantity' => $stock,
                        'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock',
                        'attribute_values' => ['Size' => $size, 'Color' => $color],
                    ]);
                }
            }
        }

        // Re-running the seeder restocks the demo shop and refills the demo
        // participant's points, so shop tests can run again.
        ShopItem::query()->where('slug', 'local-race-cap')->update(['stock_quantity' => 25, 'stock_status' => 'in_stock']);
        foreach ($tee->variations()->get() as $variation) {
            $soldOut = $variation->sku === 'LOCAL-TEE-L-BLUE';
            $variation->update(['stock_quantity' => $soldOut ? 0 : 5, 'stock_status' => $soldOut ? 'out_of_stock' : 'in_stock']);
        }
        $participant->update(['points_balance' => 1000]);
    }
}
