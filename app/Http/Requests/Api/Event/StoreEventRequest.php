<?php

namespace App\Http\Requests\Api\Event;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreEventRequest extends FormRequest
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
            // Basic Event Info
            'event_title' => 'required|string|max:255',
            'event_type' => 'nullable|string|in:physical,online,hybrid',
            'event_category_id' => 'nullable|integer|exists:categories,id',
            'event_category_slug' => 'nullable|string|exists:categories,slug',
            'location' => 'nullable|string',
            'description' => 'nullable|string',
            'auto_assign_race_bib' => 'nullable|in:true,false',
            'event_visibility' => 'nullable|string|in:public,private',
            'is_free' => 'nullable|in:true,false',
            'ticket_accessibility_open' => 'nullable|in:true,false',
            'has_access_code' => 'nullable|in:true,false',
            'access_code' => 'nullable|required_if:has_access_code,true|string|min:4|max:255',

            // Several tickets at once (replaces the single ticket_* fields).
            'tickets' => 'nullable|array|min:1|max:10',
            'tickets.*.id' => 'nullable|integer',
            'tickets.*.name' => 'required_with:tickets|string|max:255',
            'tickets.*.is_free' => 'nullable|in:true,false,1,0',
            'tickets.*.price' => 'nullable|required_if:tickets.*.is_free,false,0|numeric|min:0',
            'tickets.*.quantity' => 'required_with:tickets|integer|min:1',
            'tickets.*.is_access_open' => 'nullable|in:true,false,1,0',
            'tickets.*.access_code_enabled' => 'nullable|in:true,false,1,0',
            'tickets.*.access_code' => 'nullable|required_if:tickets.*.access_code_enabled,true,1|string|min:4|max:255',
            'tickets.*.min_per_user' => 'nullable|integer|min:1',
            'tickets.*.max_per_user' => 'nullable|integer|min:1',

            // Ticket Details
            'ticket_name' => 'nullable|string|max:255',
            'ticket_price' => 'nullable|numeric|min:0',
            'ticket_total_quantity' => 'nullable|required_with:ticket_name,ticket_price,is_free|integer|min:1',
            'min_per_user' => 'nullable|integer|min:1',
            'max_per_user' => 'nullable|integer|gte:min_per_user',

            // Attendee Questions (True/False strings as per requirement)
            'question_first_name' => 'nullable|in:true,false',
            'question_last_name' => 'nullable|in:true,false',
            'question_email' => 'nullable|in:true,false',
            'question_phone_number' => 'nullable|in:true,false',
            'question_gender' => 'nullable|in:true,false',
            'question_age' => 'nullable|in:true,false',
            'question_date_of_birth' => 'nullable|in:true,false',

            // Custom Questions
            'question_custome' => 'nullable|array',
            'question_custome.*' => 'required_with:question_custome|string',

            // Sections
            'sections' => 'nullable|array',
            'sections.*.title' => 'required_with:sections|string|max:255',
            'sections.*.description' => 'nullable|string',
            'sections.*.image' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',

            // Event Schedule
            'event_start_date' => 'nullable|date',
            'event_end_date' => 'nullable|date|after_or_equal:event_start_date',
            'event_repeat_on' => 'nullable|string|in:daily,weekly,yearly',
            'event_repeat_day' => 'nullable|string|in:mon,tue,wed,thu,fri,sat,sun',

            // Time Slots Array
            'time_slot' => 'nullable|array',
            'time_slot.*.start_time' => 'required_with:time_slot|string',
            'time_slot.*.end_time' => 'required_with:time_slot|string',

            // Media & General
            'cover_photo' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
            'event_status' => 'nullable|string|in:publish,draft',
            'event_remainder' => 'nullable|numeric|min:0', // Remainder in hours
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'distance_meters' => 'nullable|integer|min:0',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'access_code.required_if' => 'Enter the access code participants will use to join.',
            'access_code.min' => 'The access code needs at least 4 characters.',
            'tickets.*.name.required_with' => 'Give every ticket a name.',
            'tickets.*.price.required_if' => 'Enter a price for each paid ticket.',
            'tickets.*.quantity.required_with' => 'Enter how many of each ticket are available.',
            'tickets.*.access_code.required_if' => 'Enter the access code for each ticket that needs one.',
            'tickets.*.access_code.min' => 'Access codes need at least 4 characters.',
            'ticket_total_quantity.required_with' => 'Enter how many tickets are available.',
        ];
    }
}
