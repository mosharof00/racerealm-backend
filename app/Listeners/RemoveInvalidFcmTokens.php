<?php

namespace App\Listeners;

use App\Models\UserDevice;
use Illuminate\Notifications\Events\NotificationFailed;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\SendReport;
use NotificationChannels\Fcm\FcmChannel;

/**
 * Firebase reports a token as unknown or invalid once the app is uninstalled or
 * the token is replaced. Clearing it stops every later push from retrying it.
 */
class RemoveInvalidFcmTokens
{
    public function handle(NotificationFailed $event): void
    {
        $report = $event->data['report'] ?? null;

        if ($event->channel !== FcmChannel::class || ! $report instanceof SendReport) {
            return;
        }

        if (! $report->messageWasSentToUnknownToken() && ! $report->messageTargetWasInvalid()) {
            return;
        }

        if ($report->target()->type() !== MessageTarget::TOKEN) {
            return;
        }

        UserDevice::query()
            ->where('fcm_token', $report->target()->value())
            ->update(['fcm_token' => null]);
    }
}
