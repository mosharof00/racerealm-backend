<?php

namespace App\Http\Controllers\Api\User;

use App\Enums\NotificationType;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\User\ChangePasswordRequest;
use App\Http\Requests\Api\User\UpdateProfileRequest;
use App\Http\Resources\Api\User\UserResource;
use App\Models\User;
use App\Services\Api\User\UserService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    private UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * Get user info.
     */
    public function userInfo()
    {
        return $this->success([
            'user' => new UserResource(auth('api')->user()),
        ], 'User details fetched successfully.');
    }

    /**
     * Update the authenticated user's profile information.
     */
    public function updateProfile(UpdateProfileRequest $request)
    {
        try {
            $user = auth('api')->user();

            $updatedUser = $this->userService->updateProfile(
                $user,
                $request->validated(),
                $request->file('avatar'),
                $request->file('cover_photo')
            );

            $returnData = ['user' => new UserResource($updatedUser)];

            return $this->success($returnData, 'Profile updated successfully.');
        } catch (Exception $e) {
            Log::error('UserController::updateProfile: '.$e->getMessage());

            return $this->error('Failed to update profile.');
        }
    }

    /**
     * Update the authenticated user's password.
     */
    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $validatedData = $request->validated();
            $user = auth('api')->user();

            if (! Hash::check($validatedData['current_password'], $user->password)) {
                return $this->error('Current password is incorrect.', 422);
            }

            $user->update(['password' => bcrypt($validatedData['new_password'])]);

            return $this->success([], 'Password updated successfully.');
        } catch (Exception $e) {
            Log::error('UserController::changePassword: '.$e->getMessage());

            return $this->error('Failed to update password.', 500);
        }
    }

    /**
     * Delete the authenticated user's account.
     */
    public function deleteAccount()
    {
        try {
            $user = auth('api')->user();

            if (! empty($user->avatar)) {
                Helper::deleteFile($user->getRawOriginal('avatar'));
            }

            if (! empty($user->cover_photo)) {
                Helper::deleteFile($user->getRawOriginal('cover_photo'));
            }

            $user->delete();

            return $this->success([], 'Account deleted successfully.');
        } catch (Exception $e) {
            Log::error('UserController::deleteAccount: '.$e->getMessage());

            return $this->error('Failed to delete account.', 500);
        }
    }

    public function getNotificationPrefs(): JsonResponse
    {
        $user = auth('api')->user();
        $prefs = $user->normalizedNotificationPrefs();

        $settings = collect(NotificationType::cases())
            ->reject(fn (NotificationType $type) => $type === NotificationType::Participant)
            ->map(fn (NotificationType $type) => [
                'type' => $type->value,
                'label' => str_replace('_', ' ', ucwords($type->value, '_')),
                'enabled' => $prefs[$type->value] !== [],
            ])->values()->all();

        return $this->success(['notification_settings' => $settings], 'Notification preferences retrieved.');
    }

    /**
     * Get paginated notifications list for authenticated user.
     */
    public function notifications(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $perPage = min((int) $request->query('per_page', 15), 50);
        $filter = (string) $request->query('filter', 'all');

        $result = $this->userService->getUserNotifications($user, $perPage, $filter);

        return $this->success($result, 'Notifications retrieved successfully.');
    }

    /**
     * Mark a single notification as read.
     */
    public function markNotificationAsRead(string $id): JsonResponse
    {
        $user = auth('api')->user();
        $updated = $this->userService->markNotificationAsRead($user, $id);

        if (! $updated) {
            return $this->error('Notification not found.', 404);
        }

        return $this->success([], 'Notification marked as read.');
    }

    /**
     * Mark all unread notifications as read.
     */
    public function markAllNotificationsAsRead(): JsonResponse
    {
        $user = auth('api')->user();
        $this->userService->markAllNotificationsAsRead($user);

        return $this->success([], 'All notifications marked as read.');
    }

    /**
     * Delete a notification.
     */
    public function deleteNotification(string $id): JsonResponse
    {
        $user = auth('api')->user();
        $deleted = $this->userService->deleteNotification($user, $id);

        if (! $deleted) {
            return $this->error('Notification not found.', 404);
        }

        return $this->success([], 'Notification deleted successfully.');
    }

    public function toggleNotificationPref(Request $request): JsonResponse
    {
        $allowedTypes = collect(NotificationType::cases())
            ->reject(fn (NotificationType $type) => $type === NotificationType::Participant)
            ->pluck('value')
            ->toArray();

        $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', $allowedTypes)],
        ]);

        $user = auth('api')->user();
        $type = $request->input('type');
        $prefs = $user->normalizedNotificationPrefs();
        $enabled = $prefs[$type] === [];

        $prefs[$type] = $enabled ? User::NOTIFICATION_CHANNELS : [];

        $user->update(['notification_prefs' => $prefs]);

        return $this->success([
            'type' => $type,
            'enabled' => $enabled,
        ], $enabled ? 'Notification enabled.' : 'Notification disabled.');
    }

    /**
     * Get combined list of user orders (both Event registrations and Shop orders).
     */
    public function orders(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $type = $request->query('type', 'all');
        $perPage = min((int) $request->query('per_page', 15), 50);
        $page = max((int) $request->query('page', 1), 1);

        $orders = $this->userService->getUserOrders($user, $type, $perPage, $page);

        return $this->success($orders, 'Orders retrieved successfully.');
    }

    /**
     * Get detailed invoice data for an order by order number / token.
     */
    public function invoiceDetails(Request $request, string $orderNumber): JsonResponse
    {
        $user = auth('api')->user();
        $invoice = $this->userService->getInvoiceDetails($user, $orderNumber);

        if (! $invoice) {
            return $this->error('Invoice / Order not found.', 404);
        }

        return $this->success($invoice, 'Invoice details retrieved successfully.');
    }

    /**
     * Get statistics of the authenticated user.
     */
    public function statistics(): JsonResponse
    {
        $user = auth('api')->user();
        $stats = $this->userService->getStatistics($user);

        return $this->success($stats, 'User statistics retrieved successfully.');
    }

    /**
     * Get activity summary (daily, weekly, monthly) for the authenticated user.
     */
    public function activitySummary(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $summary = $this->userService->getActivitySummary($user, $request->all());

        return $this->success($summary, 'Activity summary retrieved successfully.');
    }
}
