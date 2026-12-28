<?php

namespace App\Services\Web;

use App\Models\Category;
use App\Models\Challenge;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Post;
use App\Models\User;
use App\Services\ClubService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Clubs as the admin panel sees them, including removed ones. */
class ClubAdminService
{
    public const array TABS = ['members', 'requests', 'posts', 'challenges'];

    public function __construct(private readonly ClubService $clubs) {}

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateForIndex(string $search, string $status, string $topic): LengthAwarePaginator
    {
        return $this->withDetails($status === 'removed' ? Club::onlyTrashed() : Club::query())
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $q) use ($search): void {
                $term = '%'.$search.'%';
                $q->whereLike('name', $term)
                    ->orWhereLike('location', $term)
                    ->orWhereHas('organization', fn (Builder $org) => $org
                        ->whereLike('name', $term)
                        ->orWhereHas('owner', fn (Builder $owner) => $owner->whereLike('email', $term)));
            }))
            ->when($topic !== '', fn (Builder $query) => $query->whereHas('category', fn (Builder $q) => $q->where('slug', $topic)))
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Club $club): array => $this->summary($club));
    }

    /** @return array{active: int, removed: int} */
    public function counts(): array
    {
        return ['active' => Club::query()->count(), 'removed' => Club::onlyTrashed()->count()];
    }

    /** @return list<array{slug: string, name: string}> */
    public function topics(): array
    {
        return Category::query()->where('type', 'club')->orderBy('sort_order')->get(['slug', 'name'])
            ->map(fn (Category $topic): array => ['slug' => $topic->slug, 'name' => $topic->name])->all();
    }

    /** @return array<string, mixed> */
    public function details(Club $club): array
    {
        /** @var Club $club */
        $club = $this->withDetails(Club::withTrashed())->findOrFail($club->id);

        return [
            ...$this->summary($club),
            'description' => $club->description,
            'cover_url' => $club->cover_url,
            'social_links' => array_map(
                fn (array $link): array => ['platform' => $link['platform'], 'url' => $link['url']],
                $club->social_links,
            ),
        ];
    }

    /**
     * The rows of the open tab.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function tab(Club $club, string $tab): LengthAwarePaginator
    {
        $rows = match ($tab) {
            'posts' => $club->posts()
                ->with('author')
                ->withCount(['reports as open_reports' => fn (Builder $q) => $q->where('status', 'open')])
                ->orderByRaw('pinned_at IS NULL')->orderByDesc('pinned_at')->latest('id'),
            'challenges' => $club->challenges()->withCount('participants')->latest('id'),
            default => $club->allMembers()
                ->with('user')
                ->where('status', $tab === 'requests' ? 'pending' : 'approved')
                ->latest('id'),
        };

        return $rows->paginate(20)->withQueryString()->through(fn (ClubMember|Post|Challenge $row): array => match (true) {
            $row instanceof Post => [
                'id' => $row->id,
                'text' => $row->caption,
                'image' => $row->images[0] ?? null,
                'hidden' => $row->status !== 'active',
                'pinned' => $row->pinned_at !== null,
                'open_reports' => (int) $row->open_reports,
                'author' => $this->person($row->author),
                'created_at' => $row->created_at?->toIso8601String(),
            ],
            $row instanceof Challenge => [
                'id' => $row->id,
                'title' => $row->title,
                'goal_type' => $row->goal_type,
                'goal_value' => $row->goal_value === null ? null : (float) $row->goal_value,
                'participants' => (int) $row->participants_count,
                'start_date' => $row->start_date?->toIso8601String(),
                'end_date' => $row->end_date?->toIso8601String(),
            ],
            default => [
                'id' => $row->id,
                'user' => $this->person($row->user),
                'since' => ($tab === 'requests' ? $row->created_at : $row->updated_at)?->toIso8601String(),
            ],
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Club $club, array $data): void
    {
        $club->update([
            'name' => $data['name'],
            'category_id' => Category::query()->where('slug', $data['topic'])->value('id'),
            'location' => $data['location'],
            'description' => $data['description'] ?? null,
            ...(($data['remove_avatar'] ?? false) ? ['avatar_url' => null] : []),
            ...(($data['remove_cover'] ?? false) ? ['cover_url' => null] : []),
            ...(($data['remove_links'] ?? false) ? ['social_links' => null] : []),
        ]);
    }

    public function remove(Club $club, string $reason): void
    {
        DB::transaction(function () use ($club, $reason): void {
            $club->delete();
            $this->tellOwner($club, 'Club removed', "{$club->name} was removed by Race Realm. Reason: {$reason}", 'club_removed');
        });
    }

    public function restore(Club $club): void
    {
        DB::transaction(function () use ($club): void {
            $club->restore();
            $this->tellOwner($club, 'Club restored', "{$club->name} is visible in Race Realm again.", 'club_restored');
        });
    }

    public function pin(Post $post, bool $pinned, User $admin): void
    {
        $post->update(['pinned_at' => $pinned ? now() : null, 'pinned_by' => $pinned ? $admin->id : null]);
    }

    private function tellOwner(Club $club, string $title, string $body, string $kind): void
    {
        $owner = $club->organization?->owner;
        if ($owner) {
            $this->clubs->notifyMember($owner, $club, $title, $body, $kind);
        }
    }

    /**
     * @param  Builder<Club>  $query
     * @return Builder<Club>
     */
    private function withDetails(Builder $query): Builder
    {
        return $query->with(['category', 'organization.owner'])
            ->withCount(['members', 'pendingMembers', 'posts', 'challenges']);
    }

    /** @return array<string, mixed> */
    private function summary(Club $club): array
    {
        return [
            'id' => $club->id,
            'name' => $club->name,
            'location' => $club->location,
            'avatar_url' => $club->avatar_url,
            'topic' => $club->category ? ['slug' => $club->category->slug, 'name' => $club->category->name] : null,
            'organization' => $club->organization?->name,
            'owner' => $this->person($club->organization?->owner),
            'members' => (int) $club->members_count,
            'requests' => (int) $club->pending_members_count,
            'posts' => (int) $club->posts_count,
            'challenges' => (int) $club->challenges_count,
            'created_at' => $club->created_at?->toIso8601String(),
            'removed_at' => $club->deleted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function person(?User $user): ?array
    {
        return $user ? [
            'key' => $user->username ?: (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $user->avatar,
            'active' => $user->status === 'active',
        ] : null;
    }
}
