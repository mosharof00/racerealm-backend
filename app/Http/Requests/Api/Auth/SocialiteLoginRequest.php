<?php

namespace App\Http\Requests\Api\Auth;

use App\Http\Requests\BaseRequest;

class SocialiteLoginRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider' => 'required|string|in:google,apple',
            'token' => 'required|string|max:5000',
            'name' => 'nullable|string|max:191',
            'device_id' => 'nullable|string|max:255',
            'device_name' => 'nullable|string|max:191',
        ];
    }

    public function messages(): array
    {
        return [
            'provider.required' => 'The provider field is required.',
            'provider.in' => 'The provider must be google or apple.',
            'token.required' => 'The token field is required.',
        ];
    }
}
