<?php

namespace Modules\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IntegrationFirebaseSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'super-admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'firebase_credentials_file' => ['required', 'file', 'mimes:json'],
        ];
    }
}
