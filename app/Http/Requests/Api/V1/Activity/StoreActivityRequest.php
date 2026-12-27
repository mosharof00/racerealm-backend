<?php

namespace App\Http\Requests\Api\V1\Activity;

use App\Rules\RouteSegments;
use App\Services\ActivityService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FormRequest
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
            'client_uuid' => 'nullable|uuid',
            'activity_type' => ['required', 'string', Rule::in(ActivityService::ACTIVITY_TYPES)],
            'distance_meters' => 'nullable|numeric|min:0|max:1000000',
            'duration_seconds' => 'nullable|integer|min:0|max:604800',
            'calories_burned' => 'nullable|integer|min:0|max:100000',
            'steps' => 'nullable|integer|min:0|max:1000000',
            'start_time' => 'nullable|date',
            'end_time' => 'nullable|date|after_or_equal:start_time',
            'start_location' => 'nullable|string|max:255',
            'end_location' => 'nullable|string|max:255',
            'route_geometry' => ['nullable', 'array', new RouteSegments],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'activity_type.in' => 'Activity type must be one of: walk, run, hike, ride, swim.',
            'end_time.after_or_equal' => 'End time must be on or after start time.',
        ];
    }
}
