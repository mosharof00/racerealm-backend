<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubMember;
use App\Services\ClubService;
use App\Services\Web\ClubAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClubController extends Controller
{
    public function __construct(
        private readonly ClubAdminService $admin,
        private readonly ClubService $clubs,
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->string('search')),
            'status' => $request->query('status') === 'removed' ? 'removed' : 'active',
            'topic' => (string) $request->string('topic'),
        ];

        return Inertia::render('clubs/index', [
            'clubs' => $this->admin->paginateForIndex(...$filters),
            'counts' => $this->admin->counts(),
            'topics' => $this->admin->topics(),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, Club $club): Response
    {
        $tab = in_array($request->query('tab'), ClubAdminService::TABS, true) ? $request->query('tab') : 'members';

        return Inertia::render('clubs/show', [
            'club' => $this->admin->details($club),
            'topics' => $this->admin->topics(),
            'tab' => $tab,
            'rows' => $this->admin->tab($club, $tab),
        ]);
    }

    public function update(Request $request, Club $club): RedirectResponse
    {
        $this->admin->update($club, $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'topic' => ['required', 'string', Rule::exists('categories', 'slug')->where('type', 'club')],
            'location' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:5000'],
            'remove_avatar' => ['sometimes', 'boolean'],
            'remove_cover' => ['sometimes', 'boolean'],
            'remove_links' => ['sometimes', 'boolean'],
        ]));

        return back()->with('success', 'Club details saved.');
    }

    public function destroy(Request $request, Club $club): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->admin->remove($club, $data['reason']);

        return back()->with('success', 'Club removed. Its owner was told why.');
    }

    public function restore(Club $club): RedirectResponse
    {
        if ($club->trashed()) {
            $this->admin->restore($club);
        }

        return back()->with('success', 'Club restored.');
    }

    public function decideRequest(Request $request, Club $club, int $member): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        /** @var ClubMember|null $waiting */
        $waiting = $club->pendingMembers()->with('user')->find($member);
        if (! $waiting) {
            return back()->with('error', 'This request was already answered.');
        }
        $this->clubs->decideRequest($club, $waiting, (bool) $data['approve']);

        return back()->with('success', $data['approve'] ? 'Request approved.' : 'Request declined.');
    }

    public function removeMember(Club $club, int $member): RedirectResponse
    {
        $club->members()->whereKey($member)->delete();

        return back()->with('success', 'Member removed from the club.');
    }

    public function pinPost(Request $request, Club $club, int $post): RedirectResponse
    {
        $data = $request->validate(['pinned' => ['required', 'boolean']]);
        $this->admin->pin($club->posts()->findOrFail($post), (bool) $data['pinned'], $request->user());

        return back()->with('success', $data['pinned'] ? 'Post pinned to the top of the club.' : 'Post unpinned.');
    }
}
