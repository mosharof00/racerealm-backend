<?php

namespace App\Http\Requests\Api\PromoCode;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePromoCodeRequest extends FormRequest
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
            'name' => 'nullable|string|max:191',
            'code' => 'nullable|string|max:50|unique:promo_codes,code,'.$this->route('slug').',slug',
            'discount_type' => 'nullable|string|in:percentage,fixed',
            'discount_value' => 'nullable|numeric|min:0',
            'max_uses' => 'nullable|integer|min:1',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'apply_to' => 'nullable|string|in:single,multiple,all',
            'event_slugs' => 'nullable|array',
            'event_slugs.*' => 'string|exists:events,slug',
            'status' => 'nullable|string|in:active,inactive,expired',
        ];
    }
}
