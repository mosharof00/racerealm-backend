<?php

namespace Modules\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IntegrationSmtpSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'super-admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'mail_mailer' => ['sometimes', 'required', 'string', 'in:smtp,sendmail,mailgun,ses,log'],
            'mail_host' => ['sometimes', 'required', 'string', 'max:255'],
            'mail_port' => ['sometimes', 'required', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['sometimes', 'required', 'email', 'max:255'],
            'mail_from_name' => ['sometimes', 'required', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'string', 'in:tls,ssl'],
        ];
    }
}
