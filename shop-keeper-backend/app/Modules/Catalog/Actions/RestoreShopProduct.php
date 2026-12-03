<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use Illuminate\Support\Facades\DB;

final class RestoreShopProduct
{
    public function handle(ShopProduct $product): ShopProduct
    {
        return DB::transaction(function () use ($product): ShopProduct {
            $productId = $product->uuid();
            $locked = ShopProduct::query()->whereUuid($productId)->lockForUpdate()->with('globalProduct.names')->firstOrFail();

            if (! $locked->isRemoved()) {
                return $locked;
            }

            $locked->removed_at = null;
            $locked->save();

            if ($locked->global_product_id !== null) {
                GlobalProduct::query()->whereKey($locked->global_product_id)->increment('linked_shops_count');
            }

            return $locked;
        });
    }
}
