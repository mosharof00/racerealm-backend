<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class ShopTag extends Model
{
    protected $table = 'shop_tags';

    protected $fillable = [
        'name',
        'slug',
    ];
}
