<?php

use App\Enums\NotificationType;
use App\Notifications\SendNotification;
use NotificationChannels\Fcm\FcmChannel;

beforeEach(function (): void {
    config(['firebase.projects.app.credentials' => '/secure/firebase.json']);
});

it('sends an explicit push notification only through fcm', function () {
    $notifiable = new class
    {
        public function routeNotificationForFcm(): array
        {
            return ['token'];
        }
    };

    $notification = new SendNotification(
        title: 'Title',
        body: 'Body',
        customChannels: ['push'],
    );

    expect($notification->via($notifiable))
        ->toBe([FcmChannel::class])
        ->not->toContain('database');
});

it('sends an explicit email notification only through mail', function () {
    $notification = new SendNotification(
        title: 'Subject',
        body: 'Body',
        customChannels: ['email'],
    );

    expect($notification->via(new stdClass))->toBe(['mail']);
});

it('uses only the channels enabled for the notification type', function () {
    $notifiable = new class
    {
        public function receivesNotificationChannel(string $type, string $channel): bool
        {
            return $type === NotificationType::PaymentNotification->value
                && $channel === 'database';
        }

        public function routeNotificationForFcm(): array
        {
            return ['token'];
        }
    };

    $notification = new SendNotification(
        title: 'Payment',
        body: 'Received',
        type: NotificationType::PaymentNotification,
    );

    expect($notification->via($notifiable))->toBe(['database']);
});

it('rejects unknown explicit channels instead of silently ignoring them', function () {
    $notification = new SendNotification(
        title: 'Title',
        body: 'Body',
        customChannels: ['pushh'],
    );

    expect(fn () => $notification->via(new stdClass))
        ->toThrow(InvalidArgumentException::class);
});

it('puts the image in the fcm notification payload', function () {
    $notification = new SendNotification(
        title: 'Title',
        body: 'Body',
        data: ['event_id' => 12],
        image: 'https://example.com/image.png',
        customChannels: ['push'],
    );

    $message = $notification->toFcm(new stdClass);
    $payload = $message->toArray();

    expect($payload['notification'])->toMatchArray([
        'title' => 'Title',
        'body' => 'Body',
        'image' => 'https://example.com/image.png',
    ])->and($payload['data'])->toBe(['event_id' => '12']);
});

it('skips push until firebase credentials are configured', function () {
    config(['firebase.projects.app.credentials' => null]);
    $notifiable = new class
    {
        public function routeNotificationForFcm(): array
        {
            return ['token'];
        }
    };

    $notification = new SendNotification(title: 'Title', body: 'Body');

    expect($notification->via($notifiable))->toBe(['database']);
});
