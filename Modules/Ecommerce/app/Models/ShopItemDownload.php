<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ShopItemDownload extends Model
{
    protected $table = 'shop_item_downloads';

    protected $fillable = [
        'shop_item_id',
        'name',
        'file_path',
        'file_size',
        'download_limit',
    ];

    protected $appends = [
        'download_full_url',
    ];

    protected function casts(): array
    {
        return [
            'download_limit' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'shop_item_id');
    }

    public function getDownloadFullUrlAttribute(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }

        return Storage::disk('public')->url($this->file_path);
    }
}
