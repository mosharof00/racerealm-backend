<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Requests\Admin\StoreShopTagRequest;
use Modules\Ecommerce\Http\Requests\Admin\UpdateShopTagRequest;
use Modules\Ecommerce\Models\ShopTag;
use Modules\Ecommerce\Services\ShopTagService;

class ShopTagController extends Controller
{
    public function __construct(private readonly ShopTagService $tagService) {}

    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $tags = $this->tagService->paginate(15, is_string($search) ? $search : null);

        return Inertia::render('tags/index', [
            'tags' => $tags,
            'filters' => [
                'search' => $search ?? '',
            ],
        ]);
    }

    public function store(StoreShopTagRequest $request): RedirectResponse
    {
        $this->tagService->create($request->validated());

        return back()->with('success', 'Tag created successfully.');
    }

    public function update(UpdateShopTagRequest $request, ShopTag $tag): RedirectResponse
    {
        $this->tagService->update($tag, $request->validated());

        return back()->with('success', 'Tag updated successfully.');
    }

    public function destroy(ShopTag $tag): RedirectResponse
    {
        $this->tagService->delete($tag);

        return back()->with('success', 'Tag deleted successfully.');
    }
}
