<?php

namespace Modules\Ecommerce\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePointsConfigRequest extends FormRequest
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
            'points_per_dollar' => ['required', 'numeric', 'min:0'],
            'points_redemption_enabled' => ['required', 'boolean'],
            'min_points_redeem' => ['required', 'integer', 'min:0'],
        ];
    }
}
