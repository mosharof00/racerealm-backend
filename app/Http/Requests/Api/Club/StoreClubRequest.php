<?php

namespace App\Http\Requests\Api\Club;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreClubRequest extends FormRequest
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
            'name' => 'required|string|max:191',
            // 'category_id' => 'nullable|integer|exists:categories,id',
            'topic_slug' => 'required|string|exists:categories,slug',
            'location' => 'required|string|max:191',
            'description' => 'nullable|string',
            'avatar_photo' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
            'cover_photo' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
            'social_links' => 'nullable|array',
            'social_links.website' => 'nullable|url|max:255',
            'social_links.facebook' => 'nullable|string|max:255',
            'social_links.instagram' => 'nullable|string|max:255',
            'social_links.tiktok' => 'nullable|string|max:255',
            'social_links.x' => 'nullable|string|max:255',
            'social_links.twitter' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'topic_slug.required' => 'Topic must be selected',
            'name.required' => 'Club name is required',
            'location.required' => 'Club location is required',
            'topic_slug.exists' => 'Selected topic is not valid',
        ];
    }
}
