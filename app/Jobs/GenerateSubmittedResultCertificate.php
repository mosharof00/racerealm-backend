<?php

namespace App\Jobs;

use App\Models\EventAttendee;
use App\Services\CertificateService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateSubmittedResultCertificate implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $attendeeId) {}

    public function handle(CertificateService $certificates): void
    {
        $attendee = EventAttendee::query()->with(['event.organization.owner', 'event.category', 'user'])->find($this->attendeeId);

        // No place on it: places in a virtual race move as more results arrive.
        if ($attendee?->race_status === 'finished' && $attendee->event !== null) {
            $certificates->generateCertificateForAttendee($attendee->event, $attendee);
        }
    }
}
