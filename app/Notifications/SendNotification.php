<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class SendNotification extends Notification implements ShouldQueue
{
    use Queueable;

    private const CHANNEL_DATABASE = 'database';

    private const CHANNEL_PUSH = 'push';

    private const CHANNEL_EMAIL = 'email';

    private const CHANNEL_SMS = 'sms';

    /** @var list<string> */
    private const CHANNELS = [
        self::CHANNEL_DATABASE,
        self::CHANNEL_PUSH,
        self::CHANNEL_EMAIL,
        self::CHANNEL_SMS,
    ];

    /** @var list<string> */
    private const DEFAULT_CHANNELS = [
        self::CHANNEL_DATABASE,
        self::CHANNEL_PUSH,
    ];

    /**
     * @param  array<string, mixed>|null  $data
     * @param  list<string>|null  $customChannels  Explicit channels. Null means use user preferences.
     */
    public function __construct(
        public NotificationType $type = NotificationType::Participant,
        public ?string $title = null,
        public ?string $body = null,
        public ?string $pushTitle = null,
        public ?string $pushBody = null,
        public ?string $notificationIcon = null,
        public ?string $smsBody = null,
        public ?array $data = null,
        public ?array $customChannels = null,
        public ?string $mailSubject = null,
        public ?string $mailView = null,
        public ?string $image = null,
        public bool $bypassPrefs = false,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string|class-string>
     */
    public function via(mixed $notifiable): array
    {
        $baseChannels = $this->customChannels ?? self::DEFAULT_CHANNELS;

        if ($this->bypassPrefs) {
            $channels = $baseChannels;
        } else {
            $channels = [];
            if (method_exists($notifiable, 'receivesNotificationChannel')) {
                foreach ($baseChannels as $channel) {
                    if ($notifiable->receivesNotificationChannel($this->type->value, $channel)) {
                        $channels[] = $channel;
                    }
                }
            } else {
                $channels = $baseChannels;
            }
        }

        return array_values(array_unique(array_filter(array_map(
            fn (string $channel): ?string => $this->resolveChannel($channel, $notifiable),
            $channels,
        ))));
    }

    private function resolveChannel(string $channel, mixed $notifiable): ?string
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            throw new InvalidArgumentException("Unsupported notification channel [{$channel}].");
        }

        return match ($channel) {
            self::CHANNEL_DATABASE => self::CHANNEL_DATABASE,
            self::CHANNEL_PUSH => $this->resolvePushChannel($notifiable),
            self::CHANNEL_EMAIL => 'mail',
            self::CHANNEL_SMS => SmsChannel::class,
        };
    }

    private function resolvePushChannel(mixed $notifiable): ?string
    {
        if (! self::pushIsConfigured()) {
            return null;
        }

        if (! method_exists($notifiable, 'routeNotificationForFcm') || empty($notifiable->routeNotificationForFcm())) {
            return null;
        }

        return FcmChannel::class;
    }

    /**
     * Push needs a Firebase service account. Without one, sending would fail on
     * every notification, so push is skipped until FIREBASE_CREDENTIALS is set.
     */
    public static function pushIsConfigured(): bool
    {
        $project = config('firebase.default');

        return filled(config("firebase.projects.{$project}.credentials"));
    }

    /** @return array<string, mixed> */
    public function toArray(mixed $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'notificationIcon' => $this->notificationIcon,
            'type' => $this->type->value,
            'data' => $this->data ?? [],
        ];
    }

    public function toFcm(mixed $notifiable): FcmMessage
    {
        $payload = [];
        foreach ($this->data ?? [] as $key => $value) {
            $payload[(string) $key] = $this->stringifyDataValue($value);
        }

        return FcmMessage::create()
            ->notification(FcmNotification::create()
                ->title($this->pushTitle ?? $this->title)
                ->body($this->pushBody ?? $this->body)
                ->image($this->image)
            )
            ->data($payload);
    }

    private function stringifyDataValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->mailSubject ?? $this->title);

        if ($this->mailView) {
            $mail->view($this->mailView, ['data' => $this->data ?? [], 'body' => $this->body]);
        } else {
            $mail->line($this->body);
        }

        return $mail;
    }

    public function toSms(mixed $notifiable): ?string
    {
        return $this->smsBody ?? $this->body;
    }
}
