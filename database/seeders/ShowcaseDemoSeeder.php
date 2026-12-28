<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Badge;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Comment;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Follow;
use App\Models\Like;
use App\Models\Organization;
use App\Models\Post;
use App\Models\PromoCode;
use App\Models\RaceResultSubmission;
use App\Models\RaceSession;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\Withdrawal;
use App\Services\ChallengeService;
use App\Services\RaceResultsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Modules\Ecommerce\Database\Seeders\RewardTierSeeder;
use Modules\Ecommerce\Database\Seeders\ShopCategorySeeder;
use Modules\Ecommerce\Models\ProductReview;
use Modules\Ecommerce\Models\ShopCategory;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Legal\Models\StaticPage;
use Spatie\Permission\Models\Role;

/**
 * A Trinidad and Tobago themed data set for client demos: races, results,
 * clubs, posts, challenges, a shop and three login accounts (config/demo.php).
 *
 * Every person here is fictional. Running it again only refreshes the login
 * accounts, so nothing a tester did is lost; use `migrate:fresh` to rebuild.
 */
class ShowcaseDemoSeeder extends Seeder
{
    private const RUNNERS = [
        ['Kareem', 'Mohammed', 'male', 1994], ['Anjali', 'Ramdeen', 'female', 1998],
        ['Tariq', 'Charles', 'male', 1987], ['Shania', 'Pierre', 'female', 2001],
        ['Dexter', 'Williams', 'male', 1979], ['Priya', 'Maharaj', 'female', 1992],
        ['Jabari', 'Thomas', 'male', 2003], ['Camille', 'Noel', 'female', 1985],
        ['Ravi', 'Persad', 'male', 1990], ['Nadia', 'Khan', 'female', 1996],
        ['Akeem', 'Alexander', 'male', 1999], ['Giselle', 'De Freitas', 'female', 1974],
        ['Curtis', 'Roberts', 'male', 1968], ['Melissa', 'Singh', 'female', 1989],
        ['Josiah', 'Phillip', 'male', 2010], ['Renee', 'Gomez', 'female', 1983],
        ['Sanjay', 'Boodoo', 'male', 1977], ['Aaliyah', 'George', 'female', 2009],
        ['Marlon', 'James', 'male', 1981], ['Tricia', 'Lewis', 'female', 1971],
        ['Kyle', 'Hosein', 'male', 1997], ['Danielle', 'Francis', 'female', 1993],
        ['Andre', 'Garcia', 'male', 1965], ['Simone', 'Clarke', 'female', 2000],
    ];

    private string $sharedHash;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new LogicException('Demo data is not allowed in production.');
        }

        $accounts = $this->accounts();
        $this->call([
            DatabaseSeeder::class,
            RewardTierSeeder::class,
            ShopCategorySeeder::class,
        ]);

        // Nobody signs in as the other runners, so they share one random password.
        $this->sharedHash = Hash::make(Str::random(40));

        DB::transaction(function () use ($accounts): void {
            $runner = $this->account($accounts['participant'], 'participant', 'api', [
                'first_name' => 'Kezia', 'last_name' => 'Baptiste', 'username' => 'kezia.runs',
                'gender' => 'female', 'date_of_birth' => '1995-04-18',
                'location' => 'Port of Spain', 'country' => 'Trinidad and Tobago',
                'daily_step_goal' => 9000, 'target_weight' => 140,
            ]);
            $organizer = $this->account($accounts['organizer'], 'organizer', 'api', [
                'first_name' => 'Marcus', 'last_name' => 'Joseph', 'username' => 'marcus.races',
                'gender' => 'male', 'date_of_birth' => '1984-09-02',
                'location' => 'Port of Spain', 'country' => 'Trinidad and Tobago',
            ]);
            $this->account($accounts['admin'], 'admin', 'web', [
                'first_name' => 'Race Realm', 'last_name' => 'Admin', 'username' => 'racerealm.admin',
            ]);

            if (Organization::query()->where('slug', 'trini-road-runners')->exists()) {
                $this->command?->info('Demo data is already there; only the login accounts were refreshed.');

                return;
            }

            $this->publishImages();
            $runners = $this->runners();
            $everyone = collect([$runner])->merge($runners);

            $partner = $this->person('Leah', 'Alleyne', 'female', 1988, 'organizer');
            $trini = $this->organization($organizer, 'Trini Road Runners', 'trini-road-runners', 'Road races and beginner-friendly runs around Port of Spain.');
            $tobago = $this->organization($partner, 'Tobago Trail and Coast', 'tobago-trail-and-coast', 'Trail, coast and hill races across both islands.');

            $events = $this->upcomingEvents($trini, $tobago, $runner, $runners);
            $this->finishedRace($trini, $organizer, $everyone, [
                'title' => 'Savannah Sunset 5K', 'distance' => 5000, 'days' => 34, 'price' => '15.00',
                'image' => 'runners-feet', 'location' => "Queen's Park Savannah, Port of Spain", 'lat' => 10.6716, 'lng' => -61.5139,
                'description' => 'Two flat laps under the trees as the sun goes down over the Savannah.', 'base_ms' => 1_062_000,
            ]);
            $this->finishedRace($trini, $organizer, $everyone->take(20), [
                'title' => 'Port of Spain Harbour 10K', 'distance' => 10000, 'days' => 13, 'price' => '25.00',
                'image' => 'street-race', 'location' => 'Wrightson Road, Port of Spain', 'lat' => 10.6500, 'lng' => -61.5170,
                'description' => 'A fast waterfront course from Wrightson Road out to the harbour and back.', 'base_ms' => 2_190_000,
            ]);
            $this->finishedRace($tobago, $partner, $everyone->take(16), [
                'title' => 'Northern Range Trail 15K', 'distance' => 15000, 'days' => 55, 'price' => '20.00',
                'image' => 'forest-trail', 'location' => 'Brasso Seco, Trinidad', 'lat' => 10.7480, 'lng' => -61.2790,
                'description' => 'Forest tracks, river crossings and one long climb.', 'base_ms' => 4_380_000,
            ]);

            $this->virtualRace($trini, $organizer, $runner, $runners);
            $this->withdrawals($organizer, $trini);
            $this->promoCodes($trini, $events['maracas']);
            $clubs = $this->clubs($trini, $tobago, $runner, $runners);
            $this->activities($runner, $runners);
            $this->challenges($clubs, $everyone);
            $this->posts($clubs, $runner, $organizer, $runners);
            $this->shop($runner, $runners);
            $this->badges($runner, $organizer);
            $this->legalPages();
        });
    }

    /** @return array<string, array{email: string, password: string}> */
    private function accounts(): array
    {
        $accounts = config('demo.accounts');

        foreach ($accounts as $name => $account) {
            if (! filter_var($account['email'], FILTER_VALIDATE_EMAIL)
                || ! is_string($account['password']) || strlen($account['password']) < 12) {
                $prefix = 'DEMO_'.strtoupper($name);
                throw new LogicException("Set {$prefix}_EMAIL and {$prefix}_PASSWORD (12 or more characters).");
            }
        }

        return $accounts;
    }

    /**
     * @param  array{email: string, password: string}  $login
     * @param  array<string, mixed>  $profile
     */
    private function account(array $login, string $role, string $guard, array $profile): User
    {
        $user = User::query()->where('email', $login['email'])->first();

        if ($user) {
            $user->update(['password' => $login['password'], 'status' => 'active']);

            return $user;
        }

        return $this->createUser([...$profile, ...$login], $role, $guard);
    }

    /** @param array<string, mixed> $attributes */
    private function createUser(array $attributes, string $role, string $guard = 'api'): User
    {
        $user = User::query()->create([
            'email_verified_at' => now(),
            'terms_accepted_at' => now(),
            'is_profile_selected' => true,
            'status' => 'active',
            ...$attributes,
        ]);
        $user->assignRole(Role::findByName($role, $guard));

        return $user;
    }

    private function person(string $first, string $last, string $gender, int $born, string $role = 'participant'): User
    {
        $username = Str::lower($first.'.'.Str::slug($last, ''));

        return $this->createUser([
            'first_name' => $first,
            'last_name' => $last,
            'username' => $username,
            'email' => $username.'@runners.test',
            'password' => $this->sharedHash,
            'gender' => $gender,
            'date_of_birth' => $born.'-06-15',
            'country' => 'Trinidad and Tobago',
        ], $role);
    }

    /** @return Collection<int, User> */
    private function runners(): Collection
    {
        return collect(self::RUNNERS)->map(fn (array $person): User => $this->person(...$person));
    }

    private function publishImages(): void
    {
        foreach (glob(database_path('seeders/demo/images/*.jpg')) ?: [] as $file) {
            Storage::disk('public')->put('demo/'.basename($file), file_get_contents($file));
        }
    }

    private function image(string $name): string
    {
        return "demo/{$name}.jpg";
    }

    private function organization(User $owner, string $name, string $slug, string $description): Organization
    {
        return Organization::query()->create([
            'owner_id' => $owner->id,
            'name' => $name,
            'slug' => $slug,
            'email' => $owner->email,
            'description' => $description,
            'status' => 'active',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function event(Organization $organization, array $data): Event
    {
        $start = $data['start'];

        $event = Event::query()->create([
            'organization_id' => $organization->id,
            'title' => $data['title'],
            'slug' => Str::slug($data['title']),
            'description' => $data['description'],
            'type' => $data['type'] ?? 'physical',
            'category_id' => Category::query()->where('slug', $data['category'] ?? 'running')->value('id'),
            'distance_meters' => $data['distance'],
            'start_date' => $start,
            'end_date' => $start->addHours(4),
            'location_name' => $data['location'],
            'latitude' => $data['lat'] ?? null,
            'longitude' => $data['lng'] ?? null,
            'cover_url' => $this->image($data['image']),
            'auto_assign_race_bib' => true,
            'status' => $data['status'] ?? 'publish',
            'visibility' => 'public',
            'is_featured' => $data['featured'] ?? false,
            'sections' => [
                ['title' => 'Race day', 'description' => 'Bib collection opens one hour before the start. Please arrive early to warm up.'],
                ['title' => 'On the course', 'description' => 'Water every 2.5 km, marshals at every turn and first aid at the finish.'],
            ],
        ]);

        $event->tickets()->create([
            'name' => $data['ticket'] ?? 'Standard entry',
            'price' => $data['price'],
            'quantity' => $data['quantity'] ?? 60,
            'is_free' => (float) $data['price'] === 0.0,
            'is_access_open' => true,
        ]);

        return $event;
    }

    /** @param Collection<int, User> $runners */
    private function register(Event $event, Collection $runners): void
    {
        $ticket = $event->tickets()->firstOrFail();

        foreach ($runners->values() as $index => $user) {
            $registered = $event->start_date->subDays(30 + $index % 10)->min(now()->subHours($index + 1));
            EventAttendee::query()->create([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'event_ticket_id' => $ticket->id,
                'bib_number' => (string) (101 + $index),
                'race_status' => 'registered',
                'registered_at' => $registered,
                'attendee_data' => $ticket->is_free ? null : [
                    'payment_method' => 'stripe',
                    'payment_status' => 'paid',
                    'subtotal' => $ticket->price,
                    'discount_amount' => '0.00',
                    'total' => $ticket->price,
                    'paid_at' => $registered->toIso8601String(),
                ],
            ]);
        }

        $ticket->update(['sold_count' => $runners->count()]);
    }

    /**
     * @param  Collection<int, User>  $runners
     * @return array<string, Event>
     */
    private function upcomingEvents(Organization $trini, Organization $tobago, User $runner, Collection $runners): array
    {
        // The app shows event times exactly as they are stored.
        $morning = fn (int $days) => now()->addDays($days)->setTime(5, 30);

        $timer = $this->event($trini, [
            'title' => 'Race Timer Practice 5K', 'distance' => 5000, 'price' => '0.00', 'start' => $morning(2),
            'image' => 'pack-of-runners', 'location' => "Queen's Park Savannah, Port of Spain", 'lat' => 10.6716, 'lng' => -61.5139,
            'description' => 'A practice race with a full roster, ready for trying the race timer: start, record finishes, review and publish.',
        ]);
        $this->register($timer, $runners->take(12));

        $savannah = $this->event($trini, [
            'title' => 'Savannah Sunrise 5K', 'distance' => 5000, 'price' => '0.00', 'start' => $morning(9), 'featured' => true,
            'image' => 'start-line', 'location' => "Queen's Park Savannah, Port of Spain", 'lat' => 10.6716, 'lng' => -61.5139,
            'description' => 'Free community 5K around the Savannah. Walkers, first-timers and strollers are all welcome.',
        ]);
        $this->register($savannah, $runners->take(21));

        $maracas = $this->event($trini, [
            'title' => 'Maracas Bay Beach Run', 'distance' => 8000, 'price' => '20.00', 'start' => $morning(17), 'featured' => true,
            'image' => 'maracas-bay', 'location' => 'Maracas Bay, Trinidad', 'lat' => 10.7566, 'lng' => -61.4360,
            'description' => 'Eight kilometres of sand and coast road, with breakfast on the beach at the finish.',
        ]);
        $this->register($maracas, $runners->slice(3, 14));

        $night = $this->event($trini, [
            'title' => 'Port of Spain Night Run 10K', 'distance' => 10000, 'price' => '25.00', 'start' => now()->addDays(37)->setTime(19, 0),
            'image' => 'city-night', 'location' => 'Ariapita Avenue, Port of Spain', 'lat' => 10.6630, 'lng' => -61.5290,
            'description' => 'City lights, music on every corner and a closed-road 10K. Bring a reflective vest.',
        ]);
        $this->register($night, collect([$runner])->merge($runners->slice(6, 10)));

        $trail = $this->event($tobago, [
            'title' => 'Brasso Seco Waterfall Trail 12K', 'distance' => 12000, 'price' => '18.00', 'start' => $morning(24),
            'category' => 'hiking', 'image' => 'waterfall', 'location' => 'Brasso Seco, Trinidad', 'lat' => 10.7480, 'lng' => -61.2790,
            'description' => 'Rainforest singletrack to the waterfall and back. Trail shoes strongly recommended.', 'quantity' => 40,
        ]);
        $this->register($trail, $runners->slice(10, 8));

        $half = $this->event($tobago, [
            'title' => 'Tobago Coastal Half Marathon', 'distance' => 21097, 'price' => '35.00', 'start' => $morning(45), 'featured' => true,
            'image' => 'tobago-bay', 'location' => 'Castara, Tobago', 'lat' => 11.2790, 'lng' => -60.6970,
            'description' => 'Rolling hills and sea views along the leeward coast of Tobago.', 'quantity' => 120,
        ]);
        $this->register($half, $runners->take(18));

        $online = $this->event($tobago, [
            'title' => 'New Year Virtual 21K', 'distance' => 21000, 'price' => '0.00', 'start' => $morning(12), 'type' => 'online',
            'image' => 'lone-runner', 'location' => 'Anywhere', 'quantity' => 500,
            'description' => 'Run 21 kilometres wherever you are and share how it went.',
        ]);
        $this->register($online, $runners->slice(15, 9));

        $this->event($trini, [
            'title' => 'Carnival Friday Fun Run', 'distance' => 3000, 'price' => '10.00', 'start' => $morning(60), 'status' => 'draft',
            'image' => 'port-of-spain', 'location' => 'Port of Spain', 'lat' => 10.6549, 'lng' => -61.5019,
            'description' => 'Costumes encouraged. Route still being confirmed.',
        ]);

        return ['maracas' => $maracas];
    }

    /**
     * A virtual race that is open now: some results approved, some waiting for
     * the organizer, and a recorded run the demo runner can still send in.
     *
     * @param  Collection<int, User>  $runners
     */
    public function virtualRace(Organization $organization, User $owner, User $runner, Collection $runners): Event
    {
        $event = $this->event($organization, [
            'title' => 'Holiday Virtual 5K', 'distance' => 5000, 'price' => '0.00', 'start' => now()->subDays(6)->setTime(5, 30), 'type' => 'online',
            'image' => 'lone-runner', 'location' => 'Anywhere', 'quantity' => 500,
            'description' => 'Run or walk 5 kilometres wherever you are, on any day of the race, then send in your result.',
        ]);
        $event->update(['end_date' => now()->addDays(30)->setTime(20, 0), 'sections' => [
            ['title' => 'How it works', 'description' => 'Record your run in the app, or type in your time and add a photo of your watch or treadmill.'],
        ]]);
        $this->register($event, collect([$runner])->merge($runners->slice(4, 9)));

        foreach ($event->attendees()->where('user_id', '!=', $runner->id)->orderBy('id')->limit(6)->get() as $index => $attendee) {
            $approved = $index < 4;
            $seconds = 1435 + $index * 118;
            RaceResultSubmission::query()->create([
                'event_id' => $event->id,
                'event_attendee_id' => $attendee->id,
                'source' => $index % 2 === 0 ? 'activity' : 'manual',
                'activity_type' => 'run',
                'distance_meters' => 5000 + $index * 23,
                'duration_seconds' => $seconds,
                'performed_at' => now()->subDays(5 - $index % 4),
                'photo_path' => $index % 2 === 0 ? null : $this->image('runners-feet'),
                'status' => $approved ? 'approved' : 'pending',
                'reviewed_by' => $approved ? $owner->id : null,
                'reviewed_at' => $approved ? now()->subDay() : null,
            ]);
            if ($approved) {
                $attendee->update(['race_status' => 'finished', 'recorded_time' => $seconds, 'recorded_time_ms' => $seconds * 1000]);
            }
        }

        $start = now()->subDays(2)->setTime(10, 5);
        ActivityLog::query()->create([
            'user_id' => $runner->id, 'activity_type' => 'run', 'distance_meters' => 5120, 'duration_seconds' => 1688,
            'calories_burned' => 340, 'steps' => 6350, 'start_time' => $start, 'end_time' => $start->addSeconds(1688),
            'start_location' => "Queen's Park Savannah",
        ]);

        return $event;
    }

    /**
     * A race that was timed and published through the same service the app uses.
     *
     * @param  Collection<int, User>  $runners
     * @param  array<string, mixed>  $data
     */
    private function finishedRace(Organization $organization, User $owner, Collection $runners, array $data): void
    {
        $start = now()->subDays($data['days'])->setTime(5, 30);
        $event = $this->event($organization, [...$data, 'start' => $start]);
        $this->register($event, $runners);

        $session = RaceSession::query()->create([
            'event_id' => $event->id,
            'run_key' => (string) Str::uuid(),
            'started_by' => $owner->id,
            'status' => 'completed',
            'started_at' => $start,
            'ended_at' => $start->addMilliseconds($data['base_ms'] * 2),
            'results_revision' => 0,
        ]);

        $attendees = $event->attendees()->orderBy('id')->get();
        foreach ($attendees as $index => $attendee) {
            // A fixed shuffle, so the winner is not simply the first bib.
            $place = ($index * 7 + 3) % $attendees->count();
            $status = match ($place) {
                $attendees->count() - 1 => 'dns',
                $attendees->count() - 2 => 'dnf',
                default => 'finished',
            };
            $time = $status === 'finished'
                ? (int) ($data['base_ms'] * (1 + $place * 0.028)) + ($index * 137) % 1000
                : null;
            $attendee->update([
                'race_session_id' => $session->id,
                'race_status' => $status,
                'recorded_time_ms' => $time,
                'recorded_time' => $time === null ? null : intdiv($time, 1000),
            ]);
        }

        $event->update(['status' => 'completed']);
        app(RaceResultsService::class)->apply($event, $owner->id, [
            'action' => 'publish',
            'run_key' => $session->run_key,
            'operation_id' => (string) Str::uuid(),
            'revision' => 0,
        ]);
        $session->refresh()->update(['results_published_at' => $start->addHours(6)]);
    }

    private function withdrawals(User $organizer, Organization $organization): void
    {
        $bank = ['account_holder_name' => 'Trini Road Runners', 'bank_name' => 'Demo Bank', 'account_number' => '000123456789', 'routing_number' => '000000000'];

        foreach ([['200.00', 'completed', 21], ['75.00', 'pending', 1]] as [$amount, $status, $days]) {
            $withdrawal = Withdrawal::query()->create([
                'user_id' => $organizer->id,
                'organization_id' => $organization->id,
                'amount' => $amount,
                'currency' => 'USD',
                'payout_method' => 'Bank_Transfer',
                'status' => $status,
                'payout_details' => $bank,
                'processed_at' => $status === 'completed' ? now()->subDays($days - 2) : null,
            ]);
            $withdrawal->forceFill(['created_at' => now()->subDays($days)])->save();
        }
    }

    private function promoCodes(Organization $organization, Event $event): void
    {
        $shared = [
            'organization_id' => $organization->id,
            'discount_type' => 'percentage',
            'used_count' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonths(3),
            'status' => 'active',
        ];

        // Makes the beach run free, so joining a paid race works without card payments.
        PromoCode::query()->create([
            ...$shared, 'name' => 'Beach run guest', 'code' => 'TRINIFREE', 'slug' => 'trinifree',
            'discount_value' => '100', 'max_uses' => 50, 'apply_to' => 'single',
        ])->events()->sync([$event->id]);

        PromoCode::query()->create([
            ...$shared, 'name' => 'Early bird', 'code' => 'EARLY10', 'slug' => 'early10',
            'discount_value' => '10', 'max_uses' => 200, 'apply_to' => 'all',
        ]);
    }

    /**
     * @param  Collection<int, User>  $runners
     * @return array<string, Club>
     */
    private function clubs(Organization $trini, Organization $tobago, User $runner, Collection $runners): array
    {
        $clubs = [];
        foreach ([
            ['striders', $trini, 'Savannah Striders', 'run-club', 'Port of Spain', 'savannah-view', 'club-striders', 'Easy group runs around the Savannah every Tuesday and Saturday. All paces welcome.', 0, 18],
            ['harbour', $trini, 'Harbour Night Runners', 'community', 'Port of Spain', 'city-night', 'club-harbour', 'After-work runs along the waterfront. We always finish together.', 6, 11],
            ['trail', $tobago, 'Island Trail Crew', 'trail-hiking', 'Brasso Seco', 'trail-runner', 'club-trail', 'Weekend trail runs and hikes in the Northern Range and Tobago.', 4, 15],
            ['coast', $tobago, 'Coastline Walkers', 'community', 'Castara, Tobago', 'fishing-boat', 'club-ride', 'Relaxed morning walks by the sea, with coffee afterwards.', 12, 9],
        ] as [$key, $organization, $name, $category, $location, $cover, $logo, $description, $offset, $size]) {
            $club = Club::query()->create([
                'organization_id' => $organization->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'category_id' => Category::query()->where('slug', $category)->value('id'),
                'location' => $location,
                'description' => $description,
                'avatar_url' => $this->image($logo),
                'cover_url' => $this->image($cover),
            ]);
            $members = $runners->slice($offset, $size);
            if ($key === 'striders') {
                $members = $members->push($runner);
            }
            foreach ($members as $member) {
                ClubMember::query()->create(['club_id' => $club->id, 'user_id' => $member->id, 'status' => 'approved']);
            }
            $clubs[$key] = $club;
        }

        // Join requests waiting for the demo organizer.
        foreach ($runners->slice(20, 3) as $waiting) {
            ClubMember::query()->create(['club_id' => $clubs['striders']->id, 'user_id' => $waiting->id, 'status' => 'pending']);
        }

        return $clubs;
    }

    /** @param Collection<int, User> $runners */
    private function activities(User $runner, Collection $runners): void
    {
        foreach (collect([$runner])->merge($runners->take(14))->values() as $person => $user) {
            foreach (range(0, $person === 0 ? 9 : 4) as $n) {
                $meters = 3000 + (($n * 1700 + $person * 900) % 7000);
                $seconds = (int) ($meters * (0.33 + ($person % 5) * 0.02));
                $start = now()->subDays(1 + $n * 2)->setTime(6, 5 + $n);
                ActivityLog::query()->create([
                    'user_id' => $user->id,
                    'activity_type' => $n % 4 === 3 ? 'walk' : 'run',
                    'distance_meters' => $meters,
                    'duration_seconds' => $seconds,
                    'calories_burned' => (int) ($meters * 0.065),
                    'steps' => (int) ($meters * 1.3),
                    'start_time' => $start,
                    'end_time' => $start->addSeconds($seconds),
                    'start_location' => "Queen's Park Savannah",
                    'end_location' => $n % 2 === 0 ? 'Port of Spain waterfront' : "Queen's Park Savannah",
                ]);
            }
        }
    }

    /**
     * Progress comes from the activities above, the same way it does in the app.
     *
     * @param  array<string, Club>  $clubs
     * @param  Collection<int, User>  $everyone
     */
    private function challenges(array $clubs, Collection $everyone): void
    {
        foreach ([
            ['striders', '50 km in 30 Days', 'distance', 50000, 'runners-feet', 'Run or walk 50 kilometres before the month is out.', 16],
            ['striders', '100,000 Step Challenge', 'steps', 100000, 'savannah-view', 'Every step counts, on the road or at the market.', 0],
            ['trail', 'Trail 40', 'distance', 40000, 'forest-trail', 'Forty kilometres off the road.', 10],
            ['harbour', 'Harbour 30 km', 'distance', 30000, 'port-of-spain', 'Thirty kilometres by the water.', 0],
        ] as [$club, $title, $type, $goal, $image, $description, $joined]) {
            $challenge = Challenge::query()->create([
                'club_id' => $clubs[$club]->id,
                'slug' => Str::slug($title),
                'title' => $title,
                'description' => $description,
                'goal_type' => $type,
                'goal_value' => $goal,
                'thumbnail_url' => $this->image($image),
                'start_date' => now()->subDays(20),
                'end_date' => now()->addDays(20),
            ]);
            $members = $club === 'striders' ? $everyone : $everyone->skip(5);
            foreach ($members->take($joined) as $user) {
                ChallengeParticipant::query()->create(['challenge_id' => $challenge->id, 'user_id' => $user->id, 'progress_value' => 0]);
            }
        }

        foreach ($everyone as $user) {
            app(ChallengeService::class)->syncProgressForUser($user->id);
        }
    }

    /**
     * @param  array<string, Club>  $clubs
     * @param  Collection<int, User>  $runners
     */
    private function posts(array $clubs, User $runner, User $organizer, Collection $runners): void
    {
        foreach ($runners->take(6) as $followed) {
            Follow::query()->create(['follower_id' => $runner->id, 'following_id' => $followed->id]);
        }
        foreach ($runners->slice(2, 9) as $follower) {
            Follow::query()->create(['follower_id' => $follower->id, 'following_id' => $runner->id]);
        }

        $posts = [
            [$runners[4], null, 'Hill repeats at Lady Chancellor this morning. Legs are gone, smile is not.', ['savannah-view'], ['That hill never gets easier!', 'See you there Thursday?']],
            [$organizer, $clubs['harbour'], 'Night run this Wednesday, 6:30 pm by the waterfront. Bring a light and a friend.', ['city-night'], ['I will be there.', 'What distance this week?', 'About 6 km, easy pace.']],
            [$runners[2], null, 'Long run done before the sun came up. Coconut water never tasted so good.', ['lone-runner'], ['Respect!']],
            [$runner, null, 'New 10K best at the Harbour race. Months of early mornings finally paid off!', ['street-race'], ['Congrats Kezia!', 'So well deserved.', 'Half marathon next?']],
            [$runners[7], $clubs['trail'], 'The waterfall at the turnaround is worth every climb.', ['waterfall', 'trail-runner'], ['Adding this to my list.']],
            [$runners[1], null, 'Rest day view. Castara, you are unreal.', ['tobago-bay'], ['Take me with you!', 'Is the half marathon route near here?']],
            [$runner, null, 'Who is joining the beach run at Maracas? Looking for a pacing buddy.', ['maracas-bay'], ['I am in!', 'What pace are you thinking?']],
            [$runners[0], null, 'First race medal ever. Definitely not the last.', ['pack-of-runners'], ['Welcome to the club!', 'Well run!']],
            [$organizer, $clubs['striders'], 'Welcome to Savannah Striders! Group runs are Tuesday 5:30 pm and Saturday 5:30 am. Say hello below.', ['start-line'], ['Hello from Arima!', 'First run with you all this Saturday.', 'Do you have a beginner group?', 'Yes, we do. Come along!']],
        ];

        foreach ($posts as $index => [$author, $club, $caption, $images, $comments]) {
            $time = now()->subHours((count($posts) - $index) * 9);
            $likers = $runners->reject(fn (User $user): bool => $user->is($author))->slice($index, 5 + ($index * 3) % 9);
            $pinned = $club !== null && $club->is($clubs['striders']);

            $post = Post::query()->create([
                'slug' => Str::slug(Str::words($caption, 5, '')).'-'.($index + 1),
                'club_id' => $club?->id,
                'author_id' => $author->id,
                'caption' => $caption,
                'images' => array_map($this->image(...), $images),
                'post_date' => $time,
                'status' => 'active',
                'pinned_at' => $pinned ? $time : null,
                'pinned_by' => $pinned ? $organizer->id : null,
                'likes_count' => $likers->count(),
                'comments_count' => count($comments),
            ]);
            $post->forceFill(['created_at' => $time])->save();

            foreach ($likers as $user) {
                Like::query()->create(['user_id' => $user->id, 'likeable_id' => $post->id, 'likeable_type' => 'post']);
            }
            foreach ($comments as $n => $content) {
                $comment = Comment::query()->create([
                    'post_id' => $post->id,
                    'user_id' => $runners[($index * 2 + $n * 5 + 8) % $runners->count()]->id,
                    'content' => $content,
                ]);
                $comment->forceFill(['created_at' => $time->addMinutes(20 * ($n + 1))])->save();
            }
        }
    }

    /** @param Collection<int, User> $runners */
    private function shop(User $runner, Collection $runners): void
    {
        $category = fn (string $slug): int => ShopCategory::query()->where('slug', $slug)->value('id');
        $items = [
            ['Race Realm Cap', 'accessories', 'product-cap', '20.00', null, 200, 'RR-CAP', true, 'Light running cap with a sweat band and a curved peak.'],
            ['Insulated Bottle 600 ml', 'accessories', 'product-bottle', '18.00', '14.50', 145, 'RR-BOTTLE', true, 'Keeps water cold through a long run and fits most cup holders.'],
            ['Cushioned Running Socks', 'apparel', 'product-socks', '12.00', null, 120, 'RR-SOCKS', false, 'Breathable, blister-free and ready for race day. One pair.'],
            ['Energy Gel Pack (3)', 'nutrition', 'product-gels', '9.00', null, 90, 'RR-GELS', true, 'Three quick energy gels: citrus, coconut and mango.'],
            ['Running Belt', 'accessories', 'product-belt', '24.00', null, 240, 'RR-BELT', false, 'Holds your phone, keys and two gels without bouncing.'],
            ['Finisher Medal Hanger Set', 'accessories', 'product-medal', '28.00', '22.00', 220, 'RR-MEDAL', false, 'Show off your finishes at home. Medal not included.'],
        ];

        foreach ($items as $index => [$name, $slug, $image, $price, $sale, $points, $sku, $featured, $description]) {
            $item = ShopItem::query()->create([
                'category_id' => $category($slug), 'name' => $name, 'slug' => Str::slug($name), 'type' => 'simple',
                'short_description' => $description, 'description' => $description,
                'featured_image' => $this->image($image), 'images' => [$this->image($image)],
                'status' => 'published', 'is_featured' => $featured,
                'regular_price' => $price, 'sale_price' => $sale, 'points_price' => $points, 'sku' => $sku,
                'manage_stock' => true, 'stock_quantity' => 40, 'stock_status' => 'in_stock', 'published_at' => now(),
            ]);
            $this->reviews($item, $runners->slice($index * 3, 3));
        }

        $tee = ShopItem::query()->create([
            'category_id' => $category('apparel'), 'name' => 'Race Realm Tech Tee', 'slug' => 'race-realm-tech-tee', 'type' => 'variable',
            'short_description' => 'Soft, quick-drying race tee.', 'description' => 'Soft, quick-drying race tee in two colours. True to size.',
            'featured_image' => $this->image('product-tee-navy'), 'images' => [$this->image('product-tee-navy'), $this->image('product-tee-teal')],
            'status' => 'published', 'is_featured' => true, 'regular_price' => '30.00', 'points_price' => 300, 'sku' => 'RR-TEE', 'published_at' => now(),
        ]);
        $tee->attributes()->createMany([
            ['name' => 'Size', 'values' => ['S', 'M', 'L'], 'is_visible' => true, 'used_for_variations' => true, 'sort_order' => 1],
            ['name' => 'Color', 'values' => ['Navy', 'Teal'], 'is_visible' => true, 'used_for_variations' => true, 'sort_order' => 2],
        ]);
        foreach (['S', 'M', 'L'] as $size) {
            foreach (['Navy', 'Teal'] as $color) {
                // Large teal is sold out, to show how the app handles it.
                $stock = $size === 'L' && $color === 'Teal' ? 0 : 15;
                $tee->variations()->create([
                    'sku' => 'RR-TEE-'.$size.'-'.strtoupper($color), 'regular_price' => '30.00', 'points_price' => 300,
                    'manage_stock' => true, 'stock_quantity' => $stock, 'stock_status' => $stock > 0 ? 'in_stock' : 'out_of_stock',
                    'attribute_values' => ['Size' => $size, 'Color' => $color],
                ]);
            }
        }
        $this->reviews($tee, $runners->slice(5, 4));

        $runner->update(['points_balance' => 2500, 'lifetime_points' => 6200]);
    }

    /** @param Collection<int, User> $reviewers */
    private function reviews(ShopItem $item, Collection $reviewers): void
    {
        $texts = [[5, 'Exactly what I needed for race day.'], [4, 'Good quality, comfortable on long runs.'], [5, 'Bought a second one for my training partner.'], [4, 'Nice fit and fast delivery.']];
        foreach ($reviewers->values() as $n => $user) {
            ProductReview::query()->create([
                'shop_item_id' => $item->id, 'user_id' => $user->id, 'rating' => $texts[$n][0],
                'body' => $texts[$n][1], 'status' => 'approved',
            ]);
        }
        $item->update(['ratings_avg' => round($reviewers->values()->keys()->avg(fn (int $n) => $texts[$n][0]), 2), 'ratings_count' => $reviewers->count()]);
    }

    private function badges(User $runner, User $organizer): void
    {
        foreach ([[$runner, 'first_event', 55], [$runner, 'early_bird', 12], [$organizer, '5plus_events', 30]] as [$user, $rule, $days]) {
            UserBadge::query()->create([
                'user_id' => $user->id,
                'badge_id' => Badge::query()->where('trigger_rule', $rule)->value('id'),
                'status' => 'completed',
                'progress' => 100,
                'completed_at' => now()->subDays($days),
            ]);
        }
    }

    /** Placeholder text only; the owner supplies the real documents before launch. */
    private function legalPages(): void
    {
        foreach ([
            'privacy-policy' => ['Privacy Policy', 'Placeholder text for the test version. The final privacy policy will appear here before launch.'],
            'terms-and-conditions' => ['Terms and Conditions', 'Placeholder text for the test version. The final terms and conditions will appear here before launch.'],
            'help-and-support' => ['Help & Support', 'Placeholder text for the test version. Support contact details and common questions will appear here before launch.'],
        ] as $slug => [$title, $text]) {
            StaticPage::forSlug($slug)->update(['title' => $title, 'status' => 'published', 'content' => ['body' => "<p>{$text}</p>"]]);
        }
    }
}
