<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Challenge\StoreChallengeRequest;
use App\Http\Requests\Api\Challenge\UpdateChallengeRequest;
use App\Models\Challenge;
use App\Services\ChallengeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChallengeController extends Controller
{
    public function __construct(private readonly ChallengeService $challengeService) {}

    public function list(Request $request, string $clubSlug): JsonResponse
    {
        $result = $this->challengeService->list($clubSlug, $request->all());

        return $this->success($result, 'Club challenges retrieved successfully.');
    }

    public function participantList(Request $request, string $clubSlug): JsonResponse
    {
        $result = $this->challengeService->participantList($clubSlug, $request->all());

        return $this->success($result, 'Club challenges retrieved successfully.');
    }

    public function store(StoreChallengeRequest $request, string $clubSlug): JsonResponse
    {
        $challenge = $this->challengeService->store($clubSlug, $request->validated());

        return $this->success($this->formatChallengeData($challenge), 'Challenge created successfully.', 201);
    }

    public function show(string $slug): JsonResponse
    {
        $result = $this->challengeService->show($slug);

        return $this->success($result, 'Challenge details retrieved successfully.');
    }

    public function update(UpdateChallengeRequest $request, string $slug): JsonResponse
    {
        $challenge = $this->challengeService->update($slug, $request->validated());

        return $this->success($this->formatChallengeData($challenge), 'Challenge updated successfully.');
    }

    public function delete(string $slug): JsonResponse
    {
        $this->challengeService->delete($slug);

        return $this->success([], 'Challenge deleted successfully.');
    }

    public function join(string $slug): JsonResponse
    {
        $result = $this->challengeService->join($slug);

        return $this->success($result, 'Joined challenge successfully.');
    }

    public function leave(string $slug): JsonResponse
    {
        $result = $this->challengeService->leave($slug);

        return $this->success($result, 'Left challenge successfully.');
    }

    public function leaderboard(Request $request, string $slug): JsonResponse
    {
        $result = $this->challengeService->leaderboard($slug, $request->all());

        return $this->success($result, 'Challenge leaderboard retrieved successfully.');
    }

    private function formatChallengeData(Challenge $challenge): array
    {
        $now = now();

        return [
            'slug' => $challenge->slug,
            'title' => $challenge->title,
            'description' => $challenge->description,
            'goal_type' => $challenge->goal_type,
            'goal_value' => (string) $challenge->goal_value,
            'thumbnail_url' => $challenge->thumbnail_url,
            'start_date' => $challenge->start_date ? $challenge->start_date->toIso8601String() : null,
            'end_date' => $challenge->end_date ? $challenge->end_date->toIso8601String() : null,
            // 'total_participants' => (int) ($challenge->total_participants ?? 0),
            'total_completed' => (int) ($challenge->total_completed ?? 0),
            // 'complete_parcentage' => 0,
            'is_active' => $challenge->start_date <= $now && $challenge->end_date >= $now,
            'share_link' => $challenge->generateShareLink('challenge'),
        ];
    }
}
