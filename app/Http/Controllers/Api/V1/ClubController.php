<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Club\StoreClubRequest;
use App\Http\Requests\Api\Club\UpdateClubRequest;
use App\Models\Category;
use App\Services\ClubService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClubController extends Controller
{
    public function __construct(private readonly ClubService $clubService) {}

    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('type', 'club')
            ->select('slug', 'name')
            ->get();

        return $this->success($categories, 'Club topics retrieved successfully');
    }

    public function create(StoreClubRequest $request): JsonResponse
    {
        $club = $this->clubService->create($request->validated());

        $returnData = [
            'slug' => $club->slug,
            'name' => $club->name,
            'topic' => $club->category ? [
                'slug' => $club->category->slug,
                'name' => $club->category->name,
            ] : null,
            'location' => $club->location,
            'description' => $club->description,
            'avatar_url' => $club->avatar_url,
            'cover_url' => $club->cover_url,
            'social_links' => $club->social_links,
        ];

        return $this->success($returnData, 'Club created successfully');
    }

    public function list(Request $request): JsonResponse
    {
        $request->merge([
            'scope' => 'organizerself',
        ]);

        return $this->success($this->clubService->list($request->all()), 'Clubs retrieved successfully');
    }

    public function participantList(Request $request): JsonResponse
    {
        return $this->success($this->clubService->participantList($request->all()), 'Clubs retrieved successfully.');
    }

    public function participantShow(string $slug): JsonResponse
    {
        return $this->success($this->clubService->participantShow($slug), 'Club details retrieved successfully.');
    }

    public function show(string $slug): JsonResponse
    {
        $club = $this->clubService->show($slug);

        $returnData = [
            'slug' => $club->slug,
            'name' => $club->name,
            'topic' => $club->category ? [
                'slug' => $club->category->slug,
                'name' => $club->category->name,
            ] : null,
            'location' => $club->location,
            'description' => $club->description,
            'total_members' => $club->members->count(),
            'total_pending_members' => $club->pendingMembers()->count(),
            'total_challenges' => $club->challenges->count(),
            'total_posts' => $club->posts->count(),
            'avatar_url' => $club->avatar_url,
            'cover_url' => $club->cover_url,
            'social_links' => $club->social_links,
            'share_link' => $club->generateShareLink('club'),
        ];

        return $this->success($returnData, 'Club retrieved successfully');
    }

    public function update(UpdateClubRequest $request, string $slug): JsonResponse
    {
        $club = $this->clubService->update($slug, $request->validated());

        $returnData = [
            'slug' => $club->slug,
            'name' => $club->name,
            'category' => $club->category ? [
                'slug' => $club->category->slug,
                'name' => $club->category->name,
            ] : null,
            'location' => $club->location,
            'description' => $club->description,
            'avatar_url' => $club->avatar_url,
            'cover_url' => $club->cover_url,
            'social_links' => $club->social_links,
        ];

        return $this->success($returnData, 'Club updated successfully');
    }

    public function delete(string $slug): JsonResponse
    {
        $this->clubService->delete($slug);

        return $this->success([], 'Club deleted successfully');
    }

    public function join(string $slug): JsonResponse
    {
        $result = $this->clubService->join($slug);

        $returnData = [
            'club_slug' => $result['club_slug'],
            'is_joined' => $result['is_joined'],
            'is_pending' => $result['is_pending'] ?? false,
        ];

        return $this->success($returnData, $result['message'] ?? 'Joined club successfully');
    }

    public function members(Request $request, string $slug): JsonResponse
    {
        $scope = $request->query('scope', 'pending');
        $requests = $this->clubService->members($slug, $scope);

        return $this->success($requests, 'Members retrieved successfully');
    }

    public function acceptRequest(string $slug, string $username): JsonResponse
    {
        $result = $this->clubService->acceptRequest($slug, $username);

        return $this->success(null, $result['message'] ?? 'Member approved successfully');
    }

    public function rejectRequest(string $slug, string $username): JsonResponse
    {
        $result = $this->clubService->rejectRequest($slug, $username);

        return $this->success(null, $result['message'] ?? 'Request rejected successfully');
    }

    public function removeMember(string $slug, string $username): JsonResponse
    {
        $result = $this->clubService->removeMember($slug, $username);

        return $this->success(null, $result['message'] ?? 'Member removed successfully');
    }
}
