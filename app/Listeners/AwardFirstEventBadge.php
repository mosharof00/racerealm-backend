<?php

namespace App\Listeners;

use App\Events\EventJoined;
use App\Models\User;
use App\Services\BadgeService;

class AwardFirstEventBadge
{
    public function __construct(private readonly BadgeService $badgeService) {}

    public function handle(EventJoined $event): void
    {
        $attendee = $event->attendee;
        $user = $attendee->user ?? User::query()->find($attendee->user_id);

        if (! $user) {
            return;
        }

        $this->badgeService->checkAndAwardFirstEventBadge($user);
    }
}
