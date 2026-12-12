<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\FollowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function __construct(private readonly FollowService $followService) {}

    public function toggle(string $username): JsonResponse
    {
        $result = $this->followService->toggleFollow($username);

        $message = $result['is_following'] ? 'User followed successfully.' : 'User unfollowed successfully.';

        return $this->success($result, $message);
    }

    public function status(string $username): JsonResponse
    {
        $result = $this->followService->checkFollowStatus($username);

        return $this->success($result, 'Follow status retrieved successfully.');
    }

    public function followers(Request $request, string $username): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 20);

        $result = $this->followService->getFollowers($username, $perPage);

        return $this->success($result, 'Followers retrieved successfully.');
    }

    public function following(Request $request, string $username): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 20);

        $result = $this->followService->getFollowing($username, $perPage);

        return $this->success($result, 'Following list retrieved successfully.');
    }
}
