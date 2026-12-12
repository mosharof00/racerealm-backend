<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\OrganizerEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizerEmailController extends Controller
{
    public function __construct(private readonly OrganizerEmailService $emailService) {}

    /**
     * List all sent broadcast emails (All mail).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $filters = $request->validate([
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $data = $this->emailService->getBroadcasts($user, $filters);

        return $this->success($data, 'Emails retrieved successfully.');
    }

    /**
     * Send email broadcast to participants.
     * Request body: audience ('all' or event slug), subject, message (string or json object)
     */
    public function send(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'audience' => 'required|string',
            'subject' => 'required|string|max:255',
            'message' => 'required|string',
        ]);

        $data = $this->emailService->send($user, $validated);

        return $this->success($data, 'Email broadcast sent successfully.');
    }

    /**
     * Show single sent broadcast details.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $data = $this->emailService->getBroadcast($user, $id);

        return $this->success($data, 'Email details retrieved successfully.');
    }
}
