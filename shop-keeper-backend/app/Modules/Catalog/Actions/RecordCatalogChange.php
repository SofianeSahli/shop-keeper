<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\CatalogChangeAction;

final class RecordCatalogChange
{
    /**
     * @param  array<string, int|string|null>  $details
     */
    public function handle(
        string $source,
        CatalogChangeAction $action,
        ?int $globalProductId = null,
        ?int $brandId = null,
        array $details = [],
    ): void {
        CatalogChange::query()->create([
            'source' => $source,
            'action' => $action,
            'global_product_id' => $globalProductId,
            'brand_id' => $brandId,
            'details' => $details,
        ]);
    }
}
