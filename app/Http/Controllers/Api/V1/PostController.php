<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Post\StoreCommentRequest;
use App\Http\Requests\Api\Post\StorePostRequest;
use App\Http\Requests\Api\Post\UpdatePostRequest;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function __construct(private readonly PostService $postService) {}

    public function list(Request $request): JsonResponse
    {
        $result = $this->postService->list($request->all());

        return $this->success($result, 'Feed posts retrieved successfully.');
    }

    public function store(StorePostRequest $request): JsonResponse
    {
        $post = $this->postService->store($request->validated());

        return $this->success($this->formatPostData($post), 'Post created successfully.', 201);
    }

    public function show(string $slug): JsonResponse
    {
        $post = $this->postService->show($slug);

        return $this->success($this->formatPostData($post), 'Post details retrieved successfully.');
    }

    public function update(UpdatePostRequest $request, string $slug): JsonResponse
    {
        $post = $this->postService->update($slug, $request->validated());

        return $this->success($this->formatPostData($post), 'Post updated successfully.');
    }

    public function delete(string $slug): JsonResponse
    {
        $this->postService->delete($slug);

        return $this->success([], 'Post deleted successfully.');
    }

    public function toggleLike(string $slug): JsonResponse
    {
        $result = $this->postService->toggleLike($slug);

        $message = $result['is_liked'] ? 'Post liked successfully.' : 'Post unliked successfully.';

        return $this->success($result, $message);
    }

    public function storeComment(StoreCommentRequest $request, string $slug): JsonResponse
    {
        $result = $this->postService->storeComment($slug, $request->validated());

        return $this->success($result, 'Comment added successfully.', 201);
    }

    public function listComments(Request $request, string $slug): JsonResponse
    {
        $result = $this->postService->listComments($slug, $request->all());

        return $this->success($result, 'Post comments retrieved successfully.');
    }

    public function toggleCommentLike(int $commentId): JsonResponse
    {
        $result = $this->postService->toggleCommentLike($commentId);

        $message = $result['is_liked'] ? 'Comment liked successfully.' : 'Comment unliked successfully.';

        return $this->success($result, $message);
    }

    public function pin(string $slug): JsonResponse
    {
        return $this->success($this->postService->setPinned($slug, true), 'Post pinned.');
    }

    public function unpin(string $slug): JsonResponse
    {
        return $this->success($this->postService->setPinned($slug, false), 'Post unpinned.');
    }

    public function deleteComment(int $commentId): JsonResponse
    {
        return $this->success($this->postService->deleteComment($commentId), 'Comment deleted successfully.');
    }

    private function formatPostData(Post $post): array
    {
        return $this->postService->formatPostRecord($post);
    }
}
