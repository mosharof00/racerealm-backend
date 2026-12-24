<?php

namespace App\Http\Requests\Api\User;

use App\Http\Requests\BaseRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = Auth::id();

        return [
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'avatar' => 'nullable|image|max:10240',

            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],

            'username' => [
                'nullable',
                'string',
                'max:12',
                Rule::unique('users', 'username')->ignore($userId),
            ],

            'phone_number' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('users', 'phone_number')->ignore($userId),
            ],

            'fcm_token' => 'nullable|string|max:500',
            'role' => 'nullable|string|in:participant,organizer',
            'location' => 'nullable|string|max:255',
            'gender' => 'nullable|string|in:male,female,other',
            'date_of_birth' => 'nullable|date',
            'target_weight' => 'nullable|numeric|min:20|max:999',
            'daily_step_goal' => 'nullable|integer|min:100|max:100000',
            'email_notification' => 'nullable|boolean',
            'push_notification' => 'nullable|boolean',
            'organization_name' => 'nullable|string|max:191',
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'Your profile name cannot be empty.',
            'avatar.image' => 'Avatar must be a valid image file.',
            'avatar.max' => 'Avatar size cannot exceed 10MB.',
            'phone_number.unique' => 'This phone number is already taken by another user.',
            'fcm_token.string' => 'FCM Token must be a string.',
            'fcm_token.max' => 'FCM Token cannot exceed 500 characters.',
            'role.in' => 'The selected role is invalid.',
            'location.string' => 'Location must be a string.',
            'location.max' => 'Location cannot exceed 255 characters.',
            'gender.in' => 'The selected gender is invalid.',
            'date_of_birth.date' => 'Date of birth must be a valid date.',
            'target_weight.numeric' => 'Target weight must be a number.',
            'target_weight.min' => 'Target weight must be at least 20.',
            'target_weight.max' => 'Target weight cannot be more than 999.',
            'daily_step_goal.integer' => 'Daily step goal must be a whole number.',
            'daily_step_goal.min' => 'Daily step goal must be at least 100 steps.',
            'daily_step_goal.max' => 'Daily step goal cannot be more than 100,000 steps.',
            'email_notification.boolean' => 'Email notification setting must be a boolean.',
            'push_notification.boolean' => 'Push notification setting must be a boolean.',
        ];
    }
}
