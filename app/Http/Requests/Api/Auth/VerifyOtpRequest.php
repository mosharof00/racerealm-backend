<?php

namespace App\Http\Requests\Api\Auth;

use App\Http\Requests\BaseRequest;

class VerifyOtpRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => 'required|email',
            'otp_token' => 'required|string',
            'otp' => 'required|digits:'.config('auth.otp_length', 4),
            'device_id' => 'nullable|string|max:191',
        ];
    }

    public function messages(): array
    {
        return [
            'otp.required' => 'Please enter the OTP sent to your email.',
            'otp.digits' => 'OTP must be exactly '.config('auth.otp_length', 4).' digits.',
        ];
    }
}
