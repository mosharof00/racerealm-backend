<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Concerns\HasStorageUrl;
use App\Enums\NotificationType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Modules\Monetization\Models\Payment;
use Modules\Monetization\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasStorageUrl, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'username',
        'password',
        'avatar_url',
        'phone_number',
        'gender',
        'location',
        'country',
        'date_of_birth',
        'daily_step_goal',
        'target_weight',
        'latitude',
        'longitude',
        'terms_accepted_at',
        'is_profile_selected',
        'points_balance',
        'lifetime_points',
        'notification_prefs',
        'email_verified_at',
        'status',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'name',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'avatar_url' => 'string',
            'terms_accepted_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_profile_selected' => 'boolean',
            'date_of_birth' => 'date',
            'location' => 'string',
            'country' => 'string',
            'gender' => 'string',
            'daily_step_goal' => 'integer',
            'target_weight' => 'float',
            'latitude' => 'string',
            'longitude' => 'string',
            'points_balance' => 'integer',
            'lifetime_points' => 'integer',
            'notification_prefs' => 'array',
            'status' => 'string',
        ];
    }

    /**
     * Get the route key for the model.
     * This tells Laravel to use 'username' instead of 'id' for route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'username';
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function getJWTCustomClaims(): array
    {
        return [];
    }

    public function getNameAttribute(): string
    {
        $firstName = (string) ($this->first_name ?? '');
        $lastName = (string) ($this->last_name ?? '');

        $fullName = trim($firstName.' '.$lastName);

        if ($fullName !== '') {
            return $fullName;
        }

        return (string) ($this->username ?? $this->email ?? '');
    }

    public function getAvatarAttribute(mixed $value): string
    {
        $raw = $value ?? $this->attributes['avatar_url'] ?? null;

        if (blank($raw)) {
            $name = $this->name ?? ($this->username ?? 'NA');

            $initials = collect(explode(' ', $name))
                ->filter()
                ->map(fn ($word) => strtoupper(substr($word, 0, 1)))
                ->take(2)
                ->implode('');

            $colors = ['FF6B6B', '4ECDC4', '1A535C', 'FF9F1C', '2EC4B6'];

            $color = $colors[crc32($name) % count($colors)];

            return "https://ui-avatars.com/api/?name={$initials}&background={$color}&color=fff&size=256";
        }

        return $this->resolveStorageUrl($raw);
    }

    public function getEmailNotificationAttribute(): bool
    {
        return $this->hasChannelEnabledForAnyType('email');
    }

    public function getPushNotificationAttribute(): bool
    {
        return $this->hasChannelEnabledForAnyType('push');
    }

    /**
     * Channels a user can switch per notification type.
     *
     * @var list<string>
     */
    public const NOTIFICATION_CHANNELS = ['push', 'email', 'database'];

    /**
     * Every notification type mapped to its enabled channels. Types the user never
     * changed are fully enabled, and legacy true/false values become all or none.
     *
     * @return array<string, list<string>>
     */
    public function normalizedNotificationPrefs(): array
    {
        $stored = is_array($this->notification_prefs) ? $this->notification_prefs : [];
        $prefs = [];

        foreach (NotificationType::cases() as $type) {
            $value = $stored[$type->value] ?? null;
            $prefs[$type->value] = match (true) {
                is_array($value) => array_values(array_intersect(self::NOTIFICATION_CHANNELS, $value)),
                $value === false => [],
                default => self::NOTIFICATION_CHANNELS,
            };
        }

        return $prefs;
    }

    private function hasChannelEnabledForAnyType(string $channel): bool
    {
        foreach ($this->normalizedNotificationPrefs() as $channels) {
            if (in_array($channel, $channels, true)) {
                return true;
            }
        }

        return false;
    }

    public function scopeActive($query)
    {
        return $query->whereNull('deleted_at');
    }

    public function organization(): HasOne
    {
        return $this->hasOne(Organization::class, 'owner_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Suspending an account (any status other than active) ends every
     * session at once; TokenService refuses new ones.
     */
    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged('status') && $user->status !== 'active') {
                $user->devices()->whereNull('revoked_at')->update([
                    'revoked_at' => now(),
                    'refresh_token_hash' => null,
                ]);
            }
        });
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function oauthAccounts(): HasMany
    {
        return $this->hasMany(OauthAccount::class);
    }

    /**
     * Users who follow this user.
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'following_id', 'follower_id')
            ->withPivot('created_at');
    }

    /**
     * Users this user is following.
     */
    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'following_id')
            ->withPivot('created_at');
    }

    /**
     * Check if the user has enabled a specific channel for a notification type.
     */
    public function receivesNotificationChannel(string $type, string $channel): bool
    {
        $channels = $this->normalizedNotificationPrefs()[$type] ?? self::NOTIFICATION_CHANNELS;

        return in_array($channel, $channels, true);
    }

    /**
     * Route notifications for FCM channel.
     * Returns an array of FCM tokens from active device sessions.
     */
    public function routeNotificationForFcm(): array
    {
        return $this->devices()
            ->active()
            ->whereNotNull('fcm_token')
            ->pluck('fcm_token')
            ->all();
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function eventAttendees(): HasMany
    {
        return $this->hasMany(EventAttendee::class);
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'user_badges')
            ->withPivot(['status', 'progress', 'completed_at'])
            ->withTimestamps();
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return $this->where($field ?? (is_numeric($value) ? 'id' : 'username'), $value)->firstOrFail();
    }

    /**
     * Finds the account for a sign-in. Phone keyboards capitalise the email and
     * copied passwords pick up a space, so neither of those blocks a sign-in.
     */
    public static function findByCredentials(string $email, string $password): ?self
    {
        $email = trim($email);
        $user = self::query()->where('email', $email)->first()
            ?? self::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

        if (! $user?->password) {
            return null;
        }

        return Hash::check($password, $user->password) || Hash::check(trim($password), $user->password) ? $user : null;
    }
}
