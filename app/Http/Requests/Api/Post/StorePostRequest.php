<?php

namespace App\Http\Requests\Api\Post;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'club_slug' => 'nullable|string|exists:clubs,slug',
            'caption' => 'nullable|string|max:5000|required_without_all:images,videos,image,video',
            'external_link' => 'nullable|url|max:512',
            'images' => 'nullable|array',
            'images.*' => 'nullable|file|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'videos' => 'nullable|array',
            'videos.*' => 'nullable|file|mimes:mp4,mov,avi,mkv,webm|max:512000', // max 500mb
        ];
    }

    public function messages(): array
    {
        return [
            'club_slug.exists' => 'Selected club does not exist.',
            'caption.required_without_all' => 'Write something or add a photo or video.',
            'caption.max' => 'Posts can be up to 5000 characters.',
            'external_link.url' => 'External link must be a valid URL.',
        ];
    }
}
