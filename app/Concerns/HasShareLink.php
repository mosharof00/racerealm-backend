<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Auth;

trait HasShareLink
{
    public function generateShareLink(string $type = 'post'): string
    {
        $baseUrl = config('app.url', 'http://localhost');
        $identifier = $this->slug ?? $this->id ?? $this->getKey();
        $refUser = Auth::id() ? '?ref='.Auth::id() : '';

        return "{$baseUrl}/app/{$type}/share/{$identifier}{$refUser}";
    }

    public function getShareLinkAttribute(): string
    {
        return $this->generateShareLink();
    }
}
