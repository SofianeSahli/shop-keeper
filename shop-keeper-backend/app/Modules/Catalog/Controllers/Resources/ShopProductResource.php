<?php

namespace App\Modules\Catalog\Controllers\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ShopProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid(),
            'name' => $this->name,
            'name_language' => $this->name_language,
            'name_from_catalog' => $this->name_from_catalog,
            'sale_price' => $this->sale_price,
            'purchase_price' => $this->purchase_price,
            'stock_quantity' => $this->stock_quantity ?? 0,
            'low_stock_level' => $this->low_stock_level,
            'catalog_product' => $this->globalProduct === null ? null : new CatalogProductResource($this->globalProduct),
            'removed_at' => $this->removed_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
        ];
    }
}
