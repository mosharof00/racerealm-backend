<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\User;
use App\Notifications\SendNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CertificateService
{
    /**
     * Generate certificates for an event's finishers, using the published ranks when present.
     *
     * @param  list<array<string, mixed>>|null  $publishedResults
     */
    public function generateCertificatesForEvent(Event $event, ?array $publishedResults = null): int
    {
        $event->loadMissing(['organization.owner', 'category']);

        $attendees = EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('race_status', 'finished')
            ->with(['user'])
            ->when($publishedResults !== null, fn ($query) => $query->whereIn('id', array_column($publishedResults, 'id')))
            ->get();

        if ($attendees->isEmpty()) {
            return 0;
        }

        // Compute rankings for finished participants
        $finishedAttendees = $attendees->where('race_status', 'finished')
            ->sortBy([
                ['recorded_time', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $ranks = [];
        $categoryPlaces = [];
        foreach ($finishedAttendees as $index => $finishedAttendee) {
            $ranks[$finishedAttendee->id] = $index + 1;
        }

        if ($publishedResults !== null) {
            $ranks = array_column($publishedResults, 'rank', 'id');
            $categoryPlaces = array_map(RaceCategoryService::placeLabel(...), array_column($publishedResults, null, 'id'));
        }

        $generatedCount = 0;

        foreach ($attendees as $attendee) {
            if (! $attendee->user_id) {
                continue;
            }

            try {
                $rank = $ranks[$attendee->id] ?? null;
                $cert = $this->generateCertificateForAttendee($event, $attendee, $rank, $categoryPlaces[$attendee->id] ?? null);

                if ($cert) {
                    $generatedCount++;
                }
            } catch (\Throwable $e) {
                Log::error('Failed to generate certificate for attendee', [
                    'attendee_id' => $attendee->id,
                    'event_id' => $event->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $generatedCount;
    }

    /**
     * Generate and store a PDF certificate for a single attendee.
     */
    public function generateCertificateForAttendee(Event $event, EventAttendee $attendee, ?int $rank = null, ?string $categoryPlace = null): ?Certificate
    {
        $user = $attendee->user;
        if (! $user) {
            $user = User::query()->find($attendee->user_id);
        }

        if (! $user) {
            return null;
        }

        // Recipient display name
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
        if (empty($name)) {
            $name = $attendee->attendee_data['first_name'] ?? null;
            if ($name && ! empty($attendee->attendee_data['last_name'])) {
                $name = trim($name.' '.$attendee->attendee_data['last_name']);
            }
        }
        if (empty($name)) {
            $name = $user->username ?: 'Participant';
        }

        // Format distance
        $distance = 'Official Distance';
        if ($event->distance_meters) {
            $meters = (float) $event->distance_meters;
            if ($meters >= 1000) {
                $distance = round($meters / 1000, 2).' KM';
            } else {
                $distance = (int) $meters.' Meters';
            }
        }

        // Format recorded / finish time
        $finishTime = $this->formatDuration($attendee->recorded_time);

        // Organizer & Organization Name
        $org = $event->organization;
        $organizerName = $org?->owner?->name ?? 'Event Organizer';
        $organizationName = $org?->name;
        $appName = config('app.name', 'Race Realm');

        $now = Carbon::now();
        $issuedDate = $now->format('F d, Y');

        // Look for existing certificate or generate new code (e.g. CERT-5K-9834)
        $existingCert = Certificate::query()
            ->where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->first();

        $certCode = $existingCert?->certificate_code ?: $this->generateCertificateCode($event);

        $viewData = [
            'appName' => $appName,
            'organizationName' => $organizationName,
            'organizerName' => $organizerName,
            'recipientName' => $name,
            'eventTitle' => $event->title,
            'bibNumber' => $attendee->bib_number,
            'distance' => $distance,
            'finishTime' => $finishTime,
            'raceStatus' => $attendee->race_status,
            'rank' => $rank,
            'categoryPlace' => $categoryPlace,
            'issuedDate' => $issuedDate,
            'certificateId' => $certCode,
            'title' => "Certificate of Completion - {$event->title}",
        ];

        // Render PDF with DomPDF
        $pdf = Pdf::loadView('certificates.race_completion', $viewData)
            ->setPaper('a4', 'landscape')
            ->setOptions([
                'defaultFont' => 'sans-serif',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
            ]);

        $pdfOutput = $pdf->output();

        // Relative path for public storage
        $relativePath = "certificates/{$event->id}/cert_{$attendee->id}_{$user->id}.pdf";
        Storage::disk('public')->put($relativePath, $pdfOutput);

        // Create or update Certificate model
        $certificate = Certificate::updateOrCreate(
            [
                'user_id' => $user->id,
                'event_id' => $event->id,
                'event_attendee_id' => $attendee->id,
            ],
            [
                'certificate_code' => $certCode,
                'title' => "Certificate of Completion - {$event->title}",
                'file_url' => $relativePath,
                'issued_at' => $now,
            ]
        );

        // Send in-app and push notification to participant
        try {
            $user->notify(new SendNotification(
                type: NotificationType::CertificateGeneration,
                title: 'Certificate Issued!',
                body: "Your certificate for {$event->title} is now available in your achievements.",
                pushTitle: 'Certificate Issued!',
                pushBody: "Your certificate for {$event->title} is now ready to download.",
                data: [
                    'type' => 'certificate_issued',
                    'certificate_id' => $certCode,
                    'event_id' => (int) $event->id,
                    'event_slug' => (string) $event->slug,
                    'event_title' => (string) $event->title,
                    'file_url' => $certificate->file_url,
                ],
                customChannels: ['database', 'push'],
                bypassPrefs: true,
            ));
        } catch (\Throwable) {
            // Suppress notification delivery error
        }

        return $certificate;
    }

    /**
     * Get paginated list of user certificates.
     *
     * @return array<string, mixed>
     */
    public function getUserCertificates(User $user, int $perPage = 15): array
    {
        $paginator = Certificate::query()
            ->where('user_id', $user->id)
            ->with(['event', 'eventAttendee'])
            ->latest('issued_at')
            ->paginate($perPage);

        $items = collect($paginator->items())->map(function (Certificate $cert): array {
            $certCode = (string) ($cert->certificate_code ?: $this->getOrAssignCertificateCode($cert));

            return [
                'id' => $certCode,
                'title' => (string) $cert->title,
                'file_url' => $cert->file_url,
                'issued_at' => $cert->issued_at?->toIso8601String(),
                // 'event' => $cert->event ? [
                //     'id' => (int) $cert->event->id,
                //     'title' => (string) $cert->event->title,
                //     'slug' => (string) $cert->event->slug,
                //     'cover_url' => $cert->event->cover_url,
                //     'event_date' => $cert->event->start_date?->toIso8601String(),
                // ] : null,
                // 'attendee' => $cert->eventAttendee ? [
                //     'id' => (int) $cert->eventAttendee->id,
                //     'bib_number' => $cert->eventAttendee->bib_number,
                //     'race_status' => (string) $cert->eventAttendee->race_status,
                //     'recorded_time' => $cert->eventAttendee->recorded_time,
                // ] : null,
            ];
        })->values()->all();

        return [
            'certificates' => $items,
            'total' => $paginator->total(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * Get single certificate details for user.
     *
     * @return array<string, mixed>|null
     */
    public function getCertificate(User $user, string|int $id): ?array
    {
        $cert = Certificate::query()
            ->where('user_id', $user->id)
            ->where(function ($q) use ($id): void {
                $q->where('certificate_code', (string) $id)
                    ->orWhere('id', (string) $id);
            })
            ->with(['event', 'eventAttendee'])
            ->first();

        if (! $cert) {
            return null;
        }

        $certCode = (string) ($cert->certificate_code ?: $this->getOrAssignCertificateCode($cert));

        return [
            'id' => $certCode,
            'title' => (string) $cert->title,
            'file_url' => $cert->file_url,
            'issued_at' => $cert->issued_at?->toIso8601String(),
            'event' => $cert->event ? [
                'id' => (int) $cert->event->id,
                'title' => (string) $cert->event->title,
                'slug' => (string) $cert->event->slug,
                'cover_url' => $cert->event->cover_url,
                'event_date' => $cert->event->start_date?->toIso8601String(),
            ] : null,
            'attendee' => $cert->eventAttendee ? [
                'id' => (int) $cert->eventAttendee->id,
                'bib_number' => $cert->eventAttendee->bib_number,
                'race_status' => (string) $cert->eventAttendee->race_status,
                'recorded_time' => $cert->eventAttendee->recorded_time,
            ] : null,
        ];
    }

    /**
     * Generate unique certificate code like CERT-5K-9834.
     */
    public function generateCertificateCode(?Event $event = null): string
    {
        $tag = '5K';

        if ($event) {
            if (! empty($event->distance_meters)) {
                $meters = (float) $event->distance_meters;
                if ($meters >= 1000) {
                    $km = round($meters / 1000);
                    $tag = "{$km}K";
                } elseif ($meters > 0) {
                    $tag = ((int) $meters).'M';
                }
            } elseif (! empty($event->title)) {
                if (preg_match('/(\d+)\s*k/i', $event->title, $matches)) {
                    $tag = strtoupper($matches[1]).'K';
                } elseif (stripos($event->title, 'half') !== false) {
                    $tag = '21K';
                } elseif (stripos($event->title, 'marathon') !== false) {
                    $tag = '42K';
                }
            }
        }

        do {
            $number = mt_rand(1000, 9999);
            $code = "CERT-{$tag}-{$number}";
        } while (Certificate::query()->where('certificate_code', $code)->exists());

        return $code;
    }

    /**
     * Get or assign and persist a certificate code for an existing certificate.
     */
    public function getOrAssignCertificateCode(Certificate $cert): string
    {
        if (! empty($cert->certificate_code)) {
            return (string) $cert->certificate_code;
        }

        $code = $this->generateCertificateCode($cert->event);
        $cert->updateQuietly(['certificate_code' => $code]);

        return $code;
    }

    /**
     * Format duration in seconds to HH:MM:SS.
     */
    private function formatDuration(?int $seconds): ?string
    {
        if ($seconds === null || $seconds <= 0) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
