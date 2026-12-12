<?php

namespace Modules\Ecommerce\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRewardTierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'min_points' => [
                'required', 'integer', 'min:0',
                Rule::unique('reward_tiers', 'min_points')->ignore($this->route('rewardTier')?->id),
            ],
            'color' => ['nullable', 'string', 'max:20'],
            'status' => ['required', 'in:active,inactive'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min_points.unique' => 'Another tier already uses this minimum points threshold. Each tier must have a unique value.',
        ];
    }
}
