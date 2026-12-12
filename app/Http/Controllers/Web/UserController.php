<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Web\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', '');
        $role = $request->input('role', '');

        return Inertia::render('users/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
                'role' => $role,
            ],
            'users' => Inertia::defer(fn () => $this->userService->paginateForIndex(
                search: $search !== '' ? $search : null,
                status: $status !== '' ? $status : null,
                role: $role !== '' ? $role : null,
            )),
        ]);
    }

    public function show(User $user): Response
    {
        $data = $this->userService->getShowPageData($user);

        return Inertia::render('users/show', [
            'user' => $data['user'],
            'event_registrations' => $data['event_registrations'],
            'certificates' => $data['certificates'],
            'badges' => $data['badges'],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255', 'unique:users,username,'.$user->id],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'phone_number' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'min:8'],
            'status' => ['nullable', 'in:active,inactive'],
            'gender' => ['nullable', 'in:male,female,other'],
            'date_of_birth' => ['nullable', 'date'],
            'country' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'daily_step_goal' => ['nullable', 'integer', 'min:0'],
            'target_weight' => ['nullable', 'numeric', 'min:0'],
            'points_balance' => ['nullable', 'integer', 'min:0'],
            'is_verified' => ['nullable'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
        ]);

        $this->userService->update($user, $validated);

        return back()->with('success', 'User updated successfully.');
    }

    public function softDelete(User $user): RedirectResponse
    {
        $this->userService->softDelete($user);

        return redirect()->route('users.index')->with('success', 'User has been deactivated.');
    }

    public function forceDelete(User $user): RedirectResponse
    {
        $this->userService->forceDelete($user);

        return redirect()->route('users.index')->with('success', 'User has been permanently deleted.');
    }
}
