<?php

namespace App\Modules\Catalog\Controllers\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CatalogProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('brand');
        $brand = $this->brand;
        $hasFormat = $this->format_quantity !== null && $this->format_unit !== null;

        return [
            'id' => $this->id,
            'key' => $this->translation_key,
            'status' => $this->status->value,
            'barcode' => $this->barcode,
            'names' => $this->namesByLanguage(),
            'brand' => $brand === null ? null : ['id' => $brand->id, 'name' => $brand->name],
            'format' => $hasFormat ? ['quantity' => $this->format_quantity, 'unit' => $this->format_unit->value] : null,
            'merged_into_id' => $this->merged_into_id,
        ];
    }
}
