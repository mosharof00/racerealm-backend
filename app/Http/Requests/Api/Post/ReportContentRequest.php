<?php

namespace App\Http\Requests\Api\Post;

use App\Models\PostReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportContentRequest extends FormRequest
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
            'reason' => ['required', 'string', Rule::in(array_keys(PostReport::REASONS))],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason,other'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Choose why you are reporting this.',
            'reason.in' => 'Choose one of the listed reasons.',
            'details.required_if' => 'Tell us what is wrong.',
        ];
    }
}
