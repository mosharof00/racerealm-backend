<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Post\ReportContentRequest;
use App\Models\PostReport;
use App\Models\User;
use App\Services\ModerationService;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModerationController extends Controller
{
    public function __construct(
        private readonly ModerationService $moderation,
        private readonly PostService $posts,
    ) {}

    public function reasons(): JsonResponse
    {
        $reasons = collect(PostReport::REASONS)
            ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])
            ->values()
            ->all();

        return $this->success(['reasons' => $reasons], 'Report reasons retrieved successfully.');
    }

    public function reportPost(ReportContentRequest $request, string $slug): JsonResponse
    {
        $post = $this->posts->findVisiblePost($slug);

        $result = $this->moderation->reportPost(
            $this->user($request),
            $post,
            $request->validated('reason'),
            $request->validated('details'),
        );

        return $this->success($result, 'Thanks for telling us. We will review this post, and you will not see it again.');
    }

    public function reportComment(ReportContentRequest $request, int $commentId): JsonResponse
    {
        $comment = $this->posts->findVisibleComment($commentId);

        $this->moderation->reportComment(
            $this->user($request),
            $comment,
            $request->validated('reason'),
            $request->validated('details'),
        );

        return $this->success(['reported' => true], 'Thanks for telling us. We will review this comment.');
    }

    public function hidePost(Request $request, string $slug): JsonResponse
    {
        $this->moderation->hidePost($this->user($request), $this->posts->findVisiblePost($slug));

        return $this->success(['hidden' => true], 'Post hidden from your feed.');
    }

    public function unhidePost(Request $request, string $slug): JsonResponse
    {
        $this->moderation->unhidePost($this->user($request), $this->posts->findVisiblePost($slug));

        return $this->success(['hidden' => false], 'Post shown in your feed again.');
    }

    public function block(Request $request, string $username): JsonResponse
    {
        $target = $this->moderation->block($this->user($request), $username);

        return $this->success(
            ['username' => $target->username, 'is_blocked' => true],
            "You blocked {$target->name}. You will not see each other's posts or comments.",
        );
    }

    public function unblock(Request $request, string $username): JsonResponse
    {
        $target = $this->moderation->unblock($this->user($request), $username);

        return $this->success(['username' => $target->username, 'is_blocked' => false], "You unblocked {$target->name}.");
    }

    public function blockedUsers(Request $request): JsonResponse
    {
        return $this->success(
            ['users' => $this->moderation->blockedUsers($this->user($request))],
            'Blocked users retrieved successfully.',
        );
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
