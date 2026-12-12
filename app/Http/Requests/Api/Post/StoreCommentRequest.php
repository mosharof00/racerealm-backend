<?php

namespace App\Http\Requests\Api\Post;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCommentRequest extends FormRequest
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
            'comment' => 'required_without:content|nullable|string',
            'content' => 'required_without:comment|nullable|string',
            'parent_id' => 'nullable|integer|exists:comments,id',
        ];
    }

    public function messages(): array
    {
        return [
            'comment.required_without' => 'Comment content is required.',
            'content.required_without' => 'Comment content is required.',
            'parent_id.exists' => 'Parent comment does not exist.',
        ];
    }
}
