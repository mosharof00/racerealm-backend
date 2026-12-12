<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemDownload;
use Modules\Ecommerce\Services\DownloadService;

class DownloadController extends Controller
{
    public function __construct(private readonly DownloadService $downloadService) {}

    public function store(Request $request, ShopItem $product): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file', 'max:51200'], // max 50MB
        ]);

        try {
            $this->downloadService->addDownload(
                $product,
                $request->input('name'),
                $request->file('file')
            );

            return back()->with('success', 'Digital download file attached successfully.');
        } catch (Exception $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function destroy(ShopItemDownload $download): RedirectResponse
    {
        $this->downloadService->deleteDownload($download);

        return back()->with('success', 'Digital download file removed successfully.');
    }
}
