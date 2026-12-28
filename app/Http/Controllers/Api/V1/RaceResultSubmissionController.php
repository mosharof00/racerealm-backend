<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Event\SubmitRaceResultRequest;
use App\Services\RaceResultSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RaceResultSubmissionController extends Controller
{
    public function __construct(private readonly RaceResultSubmissionService $submissions) {}

    /** The runner's own result for this race, and the activities they can send. */
    public function mine(Request $request, string $slug): JsonResponse
    {
        return $this->success($this->submissions->mine($request->user(), $slug), 'Result submission retrieved successfully.');
    }

    public function submit(SubmitRaceResultRequest $request, string $slug): JsonResponse
    {
        $result = $this->submissions->submit($request->user(), $slug, $request->validated(), $request->file('photo'));

        return $this->success($result, 'Result sent to the organizer.', 201);
    }

    /** Results sent to the organizer. */
    public function index(Request $request, string $slug): JsonResponse
    {
        $filters = $request->validate([
            'status' => 'nullable|in:pending,approved,rejected',
            'page' => 'nullable|integer|min:1',
        ]);

        return $this->success(
            $this->submissions->forOrganizer($request->user(), $slug, $filters['status'] ?? null),
            'Submitted results retrieved successfully.'
        );
    }

    public function review(Request $request, string $slug, int $id): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:approve,reject',
            'note' => 'nullable|required_if:action,reject|string|max:500',
        ], ['note.required_if' => 'Tell the runner why the result was rejected.']);

        return $this->success(
            $this->submissions->review($request->user(), $slug, $id, $data['action'] === 'approve', $data['note'] ?? null),
            $data['action'] === 'approve' ? 'Result approved.' : 'Result rejected.'
        );
    }
}
