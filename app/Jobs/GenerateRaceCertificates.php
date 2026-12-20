<?php

namespace App\Jobs;

use App\Models\RaceSession;
use App\Services\CertificateService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateRaceCertificates implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $sessionId) {}

    public function handle(CertificateService $certificates): void
    {
        $session = RaceSession::query()->with('event')->find($this->sessionId);
        if ($session?->results_published_at !== null) {
            $certificates->generateCertificatesForEvent($session->event, $session->published_results);
        }
    }
}
