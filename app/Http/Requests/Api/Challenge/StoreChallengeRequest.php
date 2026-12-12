<?php

namespace App\Http\Requests\Api\Challenge;

use App\Services\ChallengeService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:191',
            'description' => 'nullable|string',
            'goal_type' => ['required', 'string', Rule::in(ChallengeService::GOAL_TYPES)],
            'goal_value' => 'required|numeric|min:0',
            'thumbnail' => 'nullable|file|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ];
    }

    public function messages(): array
    {
        return [
            'goal_type.in' => 'Goal type must be one of: steps, distance, swimming.',
            'end_date.after_or_equal' => 'End date must be on or after the start date.',
        ];
    }
}
