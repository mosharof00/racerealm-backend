<?php

namespace App\Http\Resources\Api\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'username' => $this->username,
            'first_name' => $this->first_name,
            // 'last_name' => $this->last_name,
            'email' => $this->email,
            'role' => $this->getRoleNames()->first(),
            'organization_name' => $this->organization?->name ?? null,
            'avatar' => $this->avatar ?? null,
            'phone_number' => $this->phone_number ?? null,
            'location' => $this->location ?? null,
            'gender' => $this->gender ?? null,
            'date_of_birth' => $this->date_of_birth ? $this->date_of_birth->format('Y-m-d') : null,
            'daily_step_goal' => $this->daily_step_goal ?? null,
            'target_weight' => $this->target_weight !== null ? round($this->target_weight, 2) : null,
            'email_notification' => (bool) $this->email_notification,
            'push_notification' => (bool) $this->push_notification,
            'created_at' => $this->created_at ? $this->created_at : null,
        ];
    }
}
