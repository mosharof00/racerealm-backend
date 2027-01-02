<?php

namespace App\Http\Controllers\Api\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\RegisterRequest;
use App\Http\Requests\Api\Auth\ResendOTPRequest;
use App\Http\Requests\Api\Auth\ResetPasswordRequest;
use App\Http\Requests\Api\Auth\SocialiteLoginRequest;
use App\Http\Requests\Api\Auth\VerifyOtpRequest;
use App\Http\Resources\Api\User\UserResource;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Api\Auth\ChangePasswordService;
use App\Services\Api\Auth\LoginService;
use App\Services\Api\Auth\OTPService;
use App\Services\Api\Auth\RegisterService;
use App\Services\Api\Auth\SocialiteService;
use App\Services\Api\Auth\TokenService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private RegisterService $registerService,
        private LoginService $loginService,
        private OTPService $otpService,
        private SocialiteService $socialiteService,
        private ChangePasswordService $changePasswordService,
        private TokenService $tokenService,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $data['device_id'] = $this->resolveDeviceId($request);
            $data['device_name'] = $this->resolveDeviceName($request);
            $otpVerification = (bool) config('auth.verification.enabled', true);

            $result = $this->registerService->register($data, $otpVerification);

            $returnData = [
                'user' => new UserResource($result['user']),
            ];

            if ($otpVerification) {
                $returnData['otp_token'] = $result['otp_token'];
            } else {
                $returnData['access_token'] = $result['access_token'];
                $returnData['refresh_token'] = $result['refresh_token'];
                $returnData['expires_in'] = $result['expires_in'];
            }

            return $this->success($returnData, 'A mail has been sent to your email address. Please verify your email.');
        } catch (Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    public function refresh(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'refresh_token' => 'required|string',
            ]);

            $result = $this->tokenService->refreshAccessToken($request->refresh_token);

            return $this->success($result, 'Access token refreshed successfully.');
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 401);
        }
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        try {
            $result = $this->otpService->verifyOtp(
                $request->email,
                $request->otp_token,
                $request->otp,
                $this->resolveDeviceId($request)
            );

            if ($result['type'] === 'registration') {
                $deviceId = $this->resolveDeviceId($request);
                $deviceName = $this->resolveDeviceName($request);
                $fcmToken = $result['fcm_token'] ?? null;
                $tokens = $this->tokenService->generateTokens($result['user'], $deviceId, $deviceName, $fcmToken);

                return $this->success([
                    'user' => new UserResource($result['user']),
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'expires_in' => $tokens['expires_in'],
                ], 'Email verified successfully.');
            }

            if ($result['type'] === 'password_reset') {
                return $this->success([
                    'reset_token' => $result['resetToken'],
                ], 'OTP verified successfully.');
            }

            return $this->error('Invalid verification type.', 400);
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function resendOtp(ResendOTPRequest $request): JsonResponse
    {
        try {
            $otpToken = $this->otpService->resendOtp($request->email, $this->resolveDeviceId($request));

            return $this->success(['otp_token' => $otpToken], 'OTP resent successfully.');
        } catch (Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $data['device_id'] = $this->resolveDeviceId($request);
            $data['device_name'] = $this->resolveDeviceName($request);

            $result = $this->loginService->login($data);

            return $this->success([
                'user' => new UserResource($result['user']),
                'is_profile_selected' => $result['is_profile_selected'],
                'access_token' => $result['access_token'],
                'refresh_token' => $result['refresh_token'],
                'expires_in' => $result['expires_in'],
            ], 'Login successful.');
        } catch (ApiException $e) {
            return $this->error($e->getMessage(), (int) $e->getStatusCode(), [], $e->getRedirectTo());
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 401);
        }
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $user = User::query()->where('email', $request->email)->firstOrFail();
            $otpToken = $this->otpService->createOtpForUser($user, 'password_reset');

            return $this->success(['otp_token' => $otpToken], 'OTP sent for password reset.');
        } catch (Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        try {
            $user = auth('api')->user();

            $this->changePasswordService->changePassword(
                $user,
                $request->validated()
            );
            $jti = auth('api')->payload()->get('jti');
            $this->tokenService->revokeAllDevices($user, $jti === null ? null : (int) $jti);

            return $this->success([], 'Password changed successfully.');
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        try {
            $user = User::query()->where('email', $request->email)->firstOrFail();
            $resetToken = cache()->get('password_reset_token_'.$user->id);

            if (! $resetToken || ! hash_equals($resetToken, $request->reset_token)) {
                throw new Exception('Invalid reset token.');
            }

            $user->password = bcrypt($request->password);
            $user->save();

            cache()->forget('password_reset_token_'.$user->id);
            $this->tokenService->revokeAllDevices($user);

            return $this->success([], 'Password reset successfully.');
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function logout(Request $request): JsonResponse
    {
        try {
            $user = auth('api')->user();

            if ($user) {
                $token = auth('api')->getPayload();
                $jti = $token->get('jti');

                if ($jti) {
                    $device = UserDevice::query()
                        ->where('user_id', $user->id)
                        ->where('id', $jti)
                        ->whereNull('revoked_at')
                        ->first();

                    if ($device) {
                        $this->tokenService->revokeDevice($device);
                    }
                }
            }

            return $this->success([], 'User logged out successfully.');
        } catch (Exception $e) {
            return $this->success([], 'User logged out successfully.');
        }
    }

    public function socialiteLogin(SocialiteLoginRequest $request): JsonResponse
    {
        try {
            $result = $this->socialiteService->signIn(
                $request->validated('provider'),
                $request->validated('token'),
                $request->validated('name'),
                $this->resolveDeviceId($request),
                $this->resolveDeviceName($request),
            );

            return $this->success([
                'user' => new UserResource($result['user']),
                'is_profile_selected' => $result['user']->is_profile_selected,
                'access_token' => $result['access_token'],
                'refresh_token' => $result['refresh_token'],
                'expires_in' => $result['expires_in'],
            ], $result['is_new'] ? 'Welcome to Race Realm!' : 'Login successful.');
        } catch (ApiException $e) {
            return $this->error($e->getMessage(), $e->getStatusCode(), [], $e->getRedirectTo());
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 401);
        }
    }

    private function resolveDeviceId(Request $request): string
    {
        $provided = (string) ($request->input('device_id') ?? $request->header('X-Device-Id') ?? '');
        $normalized = (string) preg_replace('/[^a-z0-9._:-]/i', '', strtolower(trim($provided)));

        if ($normalized !== '') {
            return Str::limit($normalized, 191, '');
        }

        return 'fp_'.hash('sha256', implode('|', [
            (string) $request->ip(),
            (string) ($request->userAgent() ?? ''),
            (string) ($request->header('Accept-Language') ?? ''),
        ]));
    }

    private function resolveDeviceName(Request $request): string
    {
        $provided = $request->input('device_name') ?? $request->header('X-Device-Name');

        if (is_string($provided) && trim($provided) !== '') {
            return Str::limit(trim($provided), 191, '');
        }

        $ua = (string) ($request->userAgent() ?? 'Unknown');

        return Str::limit($ua, 191, '');
    }
}
