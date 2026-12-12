<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\OrderItem;
use Modules\Ecommerce\Services\DownloadService;

class DownloadApiController extends Controller
{
    public function __construct(private readonly DownloadService $downloadService) {}

    /**
     * Get secure digital download links for purchased order item.
     */
    public function show(Request $request, int $orderItemId): JsonResponse
    {
        $orderItem = OrderItem::with('order')->find($orderItemId);

        if (! $orderItem) {
            return $this->error('Order item not found.', 404);
        }

        try {
            $downloads = $this->downloadService->getSecureDownloadUrls($request->user(), $orderItem);

            return $this->success($downloads, 'Digital file downloads retrieved successfully.');
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 403);
        }
    }
}
