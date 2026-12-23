<?php

use App\Enums\NotificationType;
use App\Events\EventJoined;
use App\Jobs\NotifyRaceResultsPublished;
use App\Listeners\RemoveInvalidFcmTokens;
use App\Models\Event;
use App\Models\RaceSession;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\SendNotification;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\SendReport;
use NotificationChannels\Fcm\FcmChannel;

beforeEach(function (): void {
    config([
        'auth.demo_password' => Str::random(24),
        'firebase.projects.app.credentials' => '/secure/firebase.json',
    ]);
    $this->seed(LocalRaceDemoSeeder::class);
    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->participant->update(['notification_prefs' => null]);
});

function registerPushDevice(User $user, string $token = 'device-token'): UserDevice
{
    return UserDevice::query()->create([
        'user_id' => $user->id,
        'device_id' => (string) Str::uuid(),
        'fcm_token' => $token,
        'expires_at' => now()->addDays(30),
    ]);
}

function channelsFor(User $user, NotificationType $type = NotificationType::Participant): array
{
    return (new SendNotification(type: $type, title: 'Title', body: 'Body'))->via($user->refresh());
}

test('a new user gets in-app and push notifications without changing any setting', function (): void {
    registerPushDevice($this->participant);

    expect(channelsFor($this->participant))->toBe(['database', FcmChannel::class])
        ->and(channelsFor($this->participant, NotificationType::EventCompletionUpdate))
        ->toBe(['database', FcmChannel::class]);
});

test('a user without a registered phone still gets in-app notifications', function (): void {
    expect(channelsFor($this->participant))->toBe(['database']);
});

test('push stops on every notification type when the user turns push off', function (): void {
    registerPushDevice($this->participant);
    $this->actingAs($this->participant, 'api');

    $this->postJson('/api/user/update-profile', ['push_notification' => 0])->assertOk()
        ->assertJsonPath('data.user.push_notification', false)
        ->assertJsonPath('data.user.email_notification', true);

    expect(channelsFor($this->participant))->toBe(['database'])
        ->and(channelsFor($this->participant, NotificationType::EventCompletionUpdate))->toBe(['database']);

    $this->postJson('/api/user/update-profile', ['push_notification' => 1])->assertOk()
        ->assertJsonPath('data.user.push_notification', true);

    expect(channelsFor($this->participant))->toBe(['database', FcmChannel::class]);
});

test('toggling a notification type turns it fully off and back on', function (): void {
    registerPushDevice($this->participant);
    $this->actingAs($this->participant, 'api');
    $type = NotificationType::EventCompletionUpdate;
    $toggle = fn () => $this->postJson('/api/user/notification-preferences/toggle', ['type' => $type->value]);

    $toggle()->assertOk()->assertJsonPath('data.enabled', false);
    expect(channelsFor($this->participant, $type))->toBe([])
        ->and(channelsFor($this->participant))->toBe(['database', FcmChannel::class]);
    $this->getJson('/api/user/notification-preferences')->assertOk()
        ->assertJsonFragment(['type' => $type->value, 'enabled' => false]);

    // Turning push back on for every type must not revive a type the user switched off.
    $this->postJson('/api/user/update-profile', ['push_notification' => 1])->assertOk();
    expect(channelsFor($this->participant, $type))->toBe([]);

    $toggle()->assertOk()->assertJsonPath('data.enabled', true);
    expect(channelsFor($this->participant, $type))->toBe(['database', FcmChannel::class]);
});

test('preferences saved by the old toggle as true or false are still honoured', function (): void {
    $this->participant->update(['notification_prefs' => [
        'participant' => true,
        'event_completion_update' => false,
    ]]);

    expect(channelsFor($this->participant))->toBe(['database'])
        ->and(channelsFor($this->participant, NotificationType::EventCompletionUpdate))->toBe([]);
});

test('joining an event notifies the participant and the organizer once each', function (): void {
    Notification::fake();
    $event = Event::query()->where('slug', 'local-android-5k')->firstOrFail();
    $attendee = $event->attendees()->where('user_id', $this->participant->id)->firstOrFail();
    $organizer = $event->organization->owner;

    EventJoined::dispatch($attendee);

    Notification::assertSentToTimes($this->participant, SendNotification::class, 1);
    Notification::assertSentToTimes($organizer, SendNotification::class, 1);
    Notification::assertSentTo(
        $organizer,
        SendNotification::class,
        fn (SendNotification $notification): bool => $notification->type === NotificationType::NewParticipantRegistrations,
    );
});

test('published race results notify each runner with their place', function (): void {
    Notification::fake();
    $event = Event::query()->where('slug', 'local-android-5k')->firstOrFail();
    $attendees = $event->attendees()->whereNotNull('user_id')->orderBy('bib_number')->get();
    $session = RaceSession::query()->create([
        'event_id' => $event->id,
        'started_by' => $event->organization->owner_id,
        'status' => 'completed',
        'started_at' => now()->subHour(),
        'results_published_at' => now(),
        'published_results' => [
            ['id' => $attendees[0]->id, 'rank' => 1],
            ['id' => $attendees[1]->id, 'rank' => null],
        ],
    ]);
    $event->attendees()->whereKey($attendees->take(2)->pluck('id'))->update(['race_session_id' => $session->id]);

    NotifyRaceResultsPublished::dispatchSync($session->id);

    Notification::assertSentTo($attendees[0]->user, SendNotification::class, fn (SendNotification $notification): bool => $notification->type === NotificationType::EventCompletionUpdate
        && str_contains($notification->body, 'You placed #1.'));
    Notification::assertSentTo($attendees[1]->user, SendNotification::class, fn (SendNotification $notification): bool => str_ends_with($notification->body, 'are now available.'));
    Notification::assertCount(2);
});

test('a phone token firebase no longer recognises is cleared', function (): void {
    $stale = registerPushDevice($this->participant, 'stale-token');
    $other = registerPushDevice($this->participant, 'live-token');
    $report = SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'stale-token'), new NotFound('Requested entity was not found.'));

    (new RemoveInvalidFcmTokens)->handle(new NotificationFailed(
        $this->participant,
        new SendNotification(title: 'Title', body: 'Body'),
        FcmChannel::class,
        ['report' => $report],
    ));

    expect($stale->refresh()->fcm_token)->toBeNull()
        ->and($other->refresh()->fcm_token)->toBe('live-token')
        ->and($this->participant->routeNotificationForFcm())->toBe(['live-token']);
});

test('a shared phone only receives push for the account signed in on it now', function (): void {
    $tokens = app(TokenService::class);
    $other = User::factory()->create();

    $tokens->generateTokens($this->participant, 'phone-a', fcmToken: 'shared-phone');
    expect($this->participant->routeNotificationForFcm())->toBe(['shared-phone']);

    // The first user's logout never reached the server; the next user signs in.
    $tokens->generateTokens($other, 'phone-a', fcmToken: 'shared-phone');

    expect($other->routeNotificationForFcm())->toBe(['shared-phone'])
        ->and($this->participant->routeNotificationForFcm())->toBe([]);

    // Signing in again without a token keeps the one already stored.
    $tokens->generateTokens($other, 'phone-a');
    expect($other->routeNotificationForFcm())->toBe(['shared-phone']);
});
