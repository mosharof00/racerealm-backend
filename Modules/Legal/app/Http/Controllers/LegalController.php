<?php

namespace Modules\Legal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Legal\Models\StaticPage;

class LegalController extends Controller
{
    public function termsAndConditions(): JsonResponse
    {
        $page = StaticPage::forSlug('terms-and-conditions');

        return $this->success([
            'title' => $page->title,
            'content' => $page->content['body'] ?? '',
        ], 'Terms and conditions fetched successfully');
    }

    public function privacyPolicy(): JsonResponse
    {
        $page = StaticPage::forSlug('privacy-policy');

        return $this->success([
            'title' => $page->title,
            'content' => $page->content['body'] ?? '',
        ], 'Privacy policy fetched successfully');
    }

    public function helpAndSupport(): JsonResponse
    {
        $page = StaticPage::forSlug('help-and-support');

        return $this->success([
            'title' => $page->title,
            'content' => $page->content['body'] ?? '',
        ], 'Help and support fetched successfully');
    }
}
