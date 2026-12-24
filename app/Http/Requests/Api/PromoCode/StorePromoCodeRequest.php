<?php

namespace App\Http\Requests\Api\PromoCode;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePromoCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:191',
            'code' => 'required|string|max:50|unique:promo_codes,code',
            'discount_type' => 'required|string|in:percentage,fixed',
            'discount_value' => 'required|numeric|min:0',
            'max_uses' => 'nullable|integer|min:1',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'apply_to' => 'required|string|in:single,multiple,all',
            'event_slugs' => 'required_unless:apply_to,all|array',
            'event_slugs.*' => 'string|exists:events,slug',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'This promo code already exists.',
            'discount_type.in' => 'Discount type must be percentage or fixed.',
            'apply_to.in' => 'Apply to must be single, multiple, or all.',
            'event_slugs.required_unless' => 'Select a event.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('apply_to') === 'single' && count((array) $this->input('event_slugs', [])) > 1) {
                    $validator->errors()->add('event_slugs', 'Select a event.');
                }
                if ($this->input('discount_type') === 'percentage' && (float) $this->input('discount_value') > 100) {
                    $validator->errors()->add('discount_value', 'A percentage discount cannot be more than 100%.');
                }
            },
        ];
    }
}
