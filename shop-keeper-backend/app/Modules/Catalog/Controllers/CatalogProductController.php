<?php

namespace App\Modules\Catalog\Controllers;

use App\Modules\Catalog\Controllers\Resources\CatalogProductResource;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Shared\Errors\ApiException;
use Symfony\Component\HttpFoundation\Response;

final class CatalogProductController
{
    public function show(string $catalogProduct): CatalogProductResource
    {
        $isNumber = ctype_digit($catalogProduct);
        $foundProduct = $isNumber ? GlobalProduct::query()->with(['names', 'brand'])->find((int) $catalogProduct) : null;

        if ($foundProduct === null) {
            throw new ApiException('catalog_product.not_found', Response::HTTP_NOT_FOUND);
        }

        return new CatalogProductResource($foundProduct);
    }
}
