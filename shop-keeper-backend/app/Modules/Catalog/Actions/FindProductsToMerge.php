<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Support\CatalogMergeError;

final class FindProductsToMerge
{
    /**
     * @return array{from: GlobalProduct, into: GlobalProduct}
     */
    public function handle(int $fromId, int $intoId): array
    {
        $source = GlobalProduct::query()->find($fromId);
        $target = GlobalProduct::query()->find($intoId);

        if ($source === null || $target === null) {
            throw new CatalogMergeError('catalog_product.not_found');
        }

        return ['from' => $source, 'into' => $target];
    }
}
