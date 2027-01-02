<?php

namespace App\Http\Requests\Api\V1\SavedRoute;

use App\Rules\RouteSegments;
use App\Services\SavedRouteService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSavedRouteRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
            'activity_type' => ['required', 'string', Rule::in(SavedRouteService::ACTIVITY_TYPES)],
            'geometry' => ['required', 'array', new RouteSegments],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required' => 'Give your route a name.'];
    }
}
