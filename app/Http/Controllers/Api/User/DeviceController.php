<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\UserDevice;
use App\Services\Api\Auth\TokenService;
use Illuminate\Http\JsonResponse;

/**
 * The phones and browsers signed in to the current account.
 */
class DeviceController extends Controller
{
    public function __construct(private TokenService $tokenService) {}

    public function index(): JsonResponse
    {
        $user = auth('api')->user();
        $current = $this->currentDeviceId();

        $devices = $user->devices()->active()
            ->orderByDesc('last_active_at')
            ->get()
            ->map(fn (UserDevice $device): array => [
                'id' => $device->id,
                'name' => $device->device_name ?: 'Unknown device',
                'last_active_at' => $device->last_active_at?->toIso8601String(),
                'signed_in_at' => $device->created_at?->toIso8601String(),
                'is_current' => $device->id === $current,
            ])
            ->values();

        return $this->success(['devices' => $devices], 'Signed-in devices retrieved.');
    }

    public function destroy(int $device): JsonResponse
    {
        $record = auth('api')->user()->devices()->active()->whereKey($device)->first();

        if ($record === null) {
            return $this->error('Device not found.', 404);
        }

        $this->tokenService->revokeDevice($record);

        return $this->success([], 'Signed out on that device.');
    }

    public function destroyAll(): JsonResponse
    {
        $this->tokenService->revokeAllDevices(auth('api')->user());

        return $this->success([], 'Signed out on all devices.');
    }

    private function currentDeviceId(): ?int
    {
        $jti = auth('api')->payload()->get('jti');

        return $jti === null ? null : (int) $jti;
    }
}
