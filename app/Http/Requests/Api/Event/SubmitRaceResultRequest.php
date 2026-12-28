<?php

namespace App\Http\Requests\Api\Event;

use App\Http\Requests\BaseRequest;
use App\Services\ActivityService;
use Illuminate\Validation\Rule;

class SubmitRaceResultRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Either a recorded activity, or the details typed in with a photo.
            'activity_id' => 'nullable|integer',
            'activity_type' => ['required_without:activity_id', 'string', Rule::in(ActivityService::ACTIVITY_TYPES)],
            'distance_meters' => 'required_without:activity_id|numeric|min:1|max:1000000',
            'duration_seconds' => 'required_without:activity_id|integer|min:10|max:604800',
            'performed_on' => 'required_without:activity_id|date_format:Y-m-d',
            'photo' => 'required_without:activity_id|image|mimes:jpg,jpeg,png,webp|max:8192',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'activity_type.required_without' => 'Choose the type of activity.',
            'distance_meters.required_without' => 'Enter the distance you covered.',
            'distance_meters.min' => 'Enter the distance you covered.',
            'duration_seconds.required_without' => 'Enter your finish time.',
            'duration_seconds.min' => 'Enter your finish time.',
            'performed_on.required_without' => 'Choose the date of your activity.',
            'photo.required_without' => 'Add a photo of your result, such as your watch or treadmill screen.',
            'photo.max' => 'The photo is too large. Choose one under 8 MB.',
        ];
    }
}
