<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Services\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ModerationController extends Controller
{
    public function __construct(private readonly ModerationService $moderation) {}

    public function index(Request $request): Response
    {
        $type = $request->query('type') === 'comments' ? 'comments' : 'posts';
        $status = $request->query('status') === 'closed' ? 'closed' : 'open';

        return Inertia::render('moderation/index', [
            'items' => $this->moderation->reportQueue($type, $status),
            'counts' => $this->moderation->openReportCounts(),
            'filters' => ['type' => $type, 'status' => $status],
        ]);
    }

    public function resolvePost(Request $request, int $post): RedirectResponse
    {
        $data = $this->validated($request);

        $this->moderation->resolvePost(
            Post::withTrashed()->findOrFail($post),
            $data['action'],
            (bool) ($data['suspend_author'] ?? false),
        );

        return back()->with('success', $data['action'] === 'remove' ? 'Post hidden from the app. Open reports are resolved.' : 'Post is visible. Open reports are dismissed.');
    }

    public function resolveComment(Request $request, int $comment): RedirectResponse
    {
        $data = $this->validated($request);

        $this->moderation->resolveComment(
            Comment::withTrashed()->findOrFail($comment),
            $data['action'],
            (bool) ($data['suspend_author'] ?? false),
        );

        return back()->with('success', $data['action'] === 'remove' ? 'Comment removed.' : 'Comment is visible. Open reports are dismissed.');
    }

    /**
     * @return array{action: string, suspend_author?: bool}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'action' => ['required', Rule::in(['remove', 'dismiss'])],
            'suspend_author' => ['sometimes', 'boolean'],
        ]);
    }
}
