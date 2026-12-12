<?php

namespace App\Services\Web;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserService
{
    public function paginateForIndex(?string $search = null, ?string $status = null, ?string $role = null): LengthAwarePaginator
    {
        return User::query()
            ->with(['roles:id,name'])
            ->withCount(['eventAttendees', 'certificates', 'badges'])
            ->whereDoesntHave('roles', function ($query): void {
                $query->whereIn('name', ['admin', 'super-admin']);
            })
            ->when($search, function ($query, string $searchTerm): void {
                $query->where(function ($q) use ($searchTerm): void {
                    $q->where('first_name', 'like', "%{$searchTerm}%")
                        ->orWhere('last_name', 'like', "%{$searchTerm}%")
                        ->orWhere('email', 'like', "%{$searchTerm}%")
                        ->orWhere('username', 'like', "%{$searchTerm}%");
                });
            })
            ->when($status, function ($query, string $statusFilter): void {
                $query->where('status', $statusFilter);
            })
            ->when($role, function ($query, string $roleFilter): void {
                $query->whereHas('roles', function ($q) use ($roleFilter): void {
                    $q->where('name', $roleFilter);
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function getShowPageData(User $user): array
    {
        $user->loadCount(['eventAttendees', 'certificates', 'badges']);
        $user->load(['roles:id,name']);

        $eventRegistrations = $user->eventAttendees()
            ->with([
                'event:id,title,slug,distance_meters,status,start_date,cover_url',
                'eventTicket:id,name,price',
            ])
            ->latest('id')
            ->paginate(10, ['*'], 'events_page')
            ->withQueryString();

        $certificates = $user->certificates()
            ->with('event:id,title,slug,distance_meters')
            ->latest('id')
            ->get();

        $badges = $user->badges()
            ->get();

        return [
            'user' => $user,
            'event_registrations' => $eventRegistrations,
            'certificates' => $certificates,
            'badges' => $badges,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        $updateData = [];

        $fields = [
            'first_name',
            'last_name',
            'email',
            'username',
            'phone_number',
            'gender',
            'date_of_birth',
            'country',
            'location',
            'daily_step_goal',
            'target_weight',
            'points_balance',
            'status',
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        if (isset($data['first_name']) && (! isset($data['last_name']) || $data['last_name'] === '')) {
            $rawName = trim((string) $data['first_name']);
            if (str_contains($rawName, ' ')) {
                $parts = explode(' ', $rawName, 2);
                $updateData['first_name'] = $parts[0];
                $updateData['last_name'] = $parts[1];
            }
        }

        if (! empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        // Handle verification toggle
        if (isset($data['is_verified'])) {
            $updateData['email_verified_at'] = (string) $data['is_verified'] === '1' || $data['is_verified'] === true
                ? ($user->email_verified_at ?? now())
                : null;
        }

        // Handle avatar upload
        if (isset($data['avatar']) && $data['avatar'] !== null) {
            if ($user->getRawOriginal('avatar_url')) {
                Storage::disk('public')->delete($user->getRawOriginal('avatar_url'));
            }

            $updateData['avatar_url'] = $data['avatar']->store('avatars', 'public');
        }

        if (isset($data['remove_avatar']) && $data['remove_avatar']) {
            if ($user->getRawOriginal('avatar_url')) {
                Storage::disk('public')->delete($user->getRawOriginal('avatar_url'));
            }

            $updateData['avatar_url'] = null;
        }

        $user->update($updateData);

        return $user->fresh();
    }

    /**
     * Soft delete (deactivate) user.
     */
    public function softDelete(User $user): void
    {
        $user->update(['status' => 'inactive']);
        $user->delete();
    }

    /**
     * Permanently delete user and their data.
     */
    public function forceDelete(User $user): void
    {
        if ($user->getRawOriginal('avatar_url')) {
            Storage::disk('public')->delete($user->getRawOriginal('avatar_url'));
        }

        $user->forceDelete();
    }
}
