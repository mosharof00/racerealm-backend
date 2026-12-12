<?php

namespace Modules\Legal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Legal\Http\Requests\LegalPageUpdateRequest;
use Modules\Legal\Models\StaticPage;

class LegalPageController extends Controller
{
    public function edit(string $slug): Response
    {
        $page = StaticPage::forSlug($slug);

        return Inertia::render($this->componentForSlug($slug), [
            'page' => $page,
        ]);
    }

    public function update(LegalPageUpdateRequest $request, string $slug): RedirectResponse
    {
        $page = StaticPage::forSlug($slug);
        $validated = $request->validated();

        $page->fill([
            'type' => $this->typeForSlug($slug),
            'title' => $validated['title'],
            'slug' => $slug,
            'status' => $validated['status'] ?? 'published',
            'content' => [
                'body' => $validated['content'],
            ],
        ])->save();

        return back()->with('success', $this->successMessageForSlug($slug));
    }

    public function publicPrivacyPolicy(): Response
    {
        $page = StaticPage::forSlug('privacy-policy');

        return Inertia::render('privacy-policy', [
            'page' => [
                'title' => $page->title,
                'content' => $page->content['body'] ?? '',
                'updated_at' => $page->updated_at?->format('F j, Y'),
            ],
        ]);
    }

    public function publicTermsAndConditions(): Response
    {
        $page = StaticPage::forSlug('terms-and-conditions');

        return Inertia::render('terms-and-conditions', [
            'page' => [
                'title' => $page->title,
                'content' => $page->content['body'] ?? '',
                'updated_at' => $page->updated_at?->format('F j, Y'),
            ],
        ]);
    }

    public function publicHelpAndSupport(): Response
    {
        $page = StaticPage::forSlug('help-and-support');

        return Inertia::render('help-and-support', [
            'page' => [
                'title' => $page->title,
                'content' => $page->content['body'] ?? '',
                'updated_at' => $page->updated_at?->format('F j, Y'),
            ],
        ]);
    }

    private function componentForSlug(string $slug): string
    {
        return match ($slug) {
            'privacy-policy' => 'settings/privacy-policy',
            'terms-and-conditions' => 'settings/terms-and-conditions',
            'help-and-support' => 'settings/help-and-support',
            default => abort(404),
        };
    }

    private function typeForSlug(string $slug): string
    {
        return match ($slug) {
            'privacy-policy' => 'privacy_policy',
            'terms-and-conditions' => 'terms_and_conditions',
            'help-and-support' => 'help_and_support',
            default => 'static_page',
        };
    }

    private function successMessageForSlug(string $slug): string
    {
        return match ($slug) {
            'privacy-policy' => 'Privacy policy updated successfully.',
            'terms-and-conditions' => 'Terms and conditions updated successfully.',
            'help-and-support' => 'Help and support updated successfully.',
            default => 'Static page updated successfully.',
        };
    }
}
