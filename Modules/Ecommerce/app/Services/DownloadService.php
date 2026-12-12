<?php

namespace Modules\Ecommerce\Services;

use App\Helpers\Helper;
use App\Models\User;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Modules\Ecommerce\Models\OrderItem;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemDownload;

class DownloadService
{
    /**
     * Upload and attach digital file download to a product.
     */
    public function addDownload(ShopItem $product, string $name, UploadedFile $file, int $downloadLimit = -1): ShopItemDownload
    {
        if (! ecommerce_feature('downloadable', true)) {
            throw new Exception('Downloadable digital products feature is currently disabled.');
        }

        $filePath = Helper::uploadFile($file, 'ecommerce/downloads', 'dl_file');
        $fileSize = $file->getSize() ? round($file->getSize() / 1024, 2).' KB' : null;

        return ShopItemDownload::create([
            'shop_item_id' => $product->id,
            'name' => trim($name),
            'file_path' => $filePath,
            'file_size' => $fileSize,
            'download_limit' => $downloadLimit,
        ]);
    }

    /**
     * Delete digital file download.
     */
    public function deleteDownload(ShopItemDownload $download): void
    {
        if ($download->file_path) {
            Helper::deleteFile($download->file_path);
        }

        $download->delete();
    }

    /**
     * Get secure download links for an order item purchased by user.
     *
     * @return Collection<int, array<string, string>>
     */
    public function getSecureDownloadUrls(User $user, OrderItem $orderItem): Collection
    {
        $order = $orderItem->order;

        if ($order->user_id !== $user->id) {
            throw new Exception('Unauthorized access to order downloads.');
        }

        if (! in_array($order->status, ['processing', 'shipped', 'delivered'])) {
            throw new Exception('Downloads are not available until order payment is completed.');
        }

        $downloads = ShopItemDownload::where('shop_item_id', $orderItem->shop_item_id)->get();

        return $downloads->map(fn (ShopItemDownload $dl) => [
            'id' => $dl->id,
            'name' => $dl->name,
            'file_size' => $dl->file_size,
            'download_url' => $dl->download_full_url,
        ]);
    }
}
