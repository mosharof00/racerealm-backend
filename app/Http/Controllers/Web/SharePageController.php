<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\Club;
use App\Models\Event;
use App\Models\Post;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The page a shared link opens: a short preview of the post, club,
 * challenge or event with a pointer to the app. Link previews in chat apps read its
 * Open Graph tags.
 */
class SharePageController extends Controller
{
    public function show(string $type, string $identifier): View
    {
        $preview = match ($type) {
            'post' => $this->post($identifier),
            'club' => $this->club($identifier),
            'challenge' => $this->challenge($identifier),
            'event' => $this->event($identifier),
            default => null,
        };

        return view('share', [
            'preview' => $preview,
            'appName' => 'Race Realm',
        ]);
    }

    /**
     * @return array{title: string, text: string, image: string|null}|null
     */
    private function post(string $slug): ?array
    {
        $post = Post::query()->outsideRemovedClubs()->with(['author', 'club'])->where('slug', $slug)->where('status', 'active')->first();
        if (! $post) {
            return null;
        }

        return [
            'title' => $post->club?->name ?? $post->author?->name ?? 'Race Realm post',
            'text' => Str::limit((string) $post->caption, 280),
            'image' => $post->images[0] ?? null,
        ];
    }

    /**
     * @return array{title: string, text: string, image: string|null}|null
     */
    private function club(string $slug): ?array
    {
        $club = Club::query()->where('slug', $slug)->first();

        return $club ? [
            'title' => $club->name,
            'text' => Str::limit((string) $club->description, 280),
            'image' => $club->cover_url ?? $club->avatar_url,
        ] : null;
    }

    /**
     * @return array{title: string, text: string, image: string|null}|null
     */
    private function challenge(string $slug): ?array
    {
        $challenge = Challenge::query()->outsideRemovedClubs()->where('slug', $slug)->first();

        return $challenge ? [
            'title' => $challenge->title,
            'text' => Str::limit((string) $challenge->description, 280),
            'image' => $challenge->thumbnail_url,
        ] : null;
    }

    /**
     * @return array{title: string, text: string, image: string|null}|null
     */
    private function event(string $slug): ?array
    {
        $event = Event::query()->where('slug', $slug)->where('status', '!=', 'draft')->first();
        if (! $event) {
            return null;
        }

        $when = $event->start_date?->format('j M Y');
        $where = $event->location_name;

        return [
            'title' => $event->title,
            'text' => Str::limit(implode(' · ', array_filter([$when, $where, strip_tags((string) $event->description)])), 280),
            'image' => $event->cover_url,
        ];
    }
}
