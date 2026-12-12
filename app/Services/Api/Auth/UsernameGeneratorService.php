<?php

namespace App\Services\Api\Auth;

use App\Models\User;
use Illuminate\Support\Str;

class UsernameGeneratorService
{
  public function generateFromNames(string $firstName, ?string $lastName = null): string
  {
    $candidate = $this->buildNameCandidate($firstName, $lastName);

    return $this->resolveUniqueUsername($candidate, $firstName, $lastName);
  }

  public function resolveUniqueUsername(
    ?string $requestedUsername,
    ?string $fallbackFirstName = null,
    ?string $fallbackLastName = null
  ): string {
    $baseUsername = $this->normalizeUsername($requestedUsername);

    if ($baseUsername === '' && $fallbackFirstName) {
      $baseUsername = $this->normalizeUsername($this->buildNameCandidate($fallbackFirstName, $fallbackLastName));
    }

    if ($baseUsername === '') {
      $baseUsername = 'user' . Str::lower(Str::random(6));
    }

    $candidate = Str::limit($baseUsername, 24, '');

    if (! User::query()->where('username', $candidate)->exists()) {
      return $candidate;
    }

    do {
      $suffix = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
      $candidate = Str::limit($baseUsername, 18, '') . $suffix;
    } while (User::query()->where('username', $candidate)->exists());

    return $candidate;
  }

  private function buildNameCandidate(string $firstName, ?string $lastName = null): string
  {
    $firstNamePart = Str::limit($this->normalizeUsername($firstName), 6, '');
    $lastNamePart = Str::limit($this->normalizeUsername((string) $lastName), 6, '');

    return $firstNamePart . $lastNamePart;
  }

  private function normalizeUsername(?string $username): string
  {
    $normalized = strtolower(trim((string) $username));

    return (string) preg_replace('/[^a-z0-9]+/i', '', $normalized);
  }
}
