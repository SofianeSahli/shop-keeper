<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogLanguage;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Support\NameComparison;

final class SyncCatalogNames
{
    private const NAME_OR_KEY_DIFFERS = '(name COLLATE utf8mb4_bin <> ? OR compared_name <> ? OR identity_key IS NOT NULL)';

    public function handle(GlobalProduct $product): int
    {
        if (! $product->isVerified() || $product->barcode === null) {
            return 0;
        }

        $names = $product->names()->pluck('name', 'language');
        $synced = 0;

        foreach (CatalogLanguage::cases() as $language) {
            $name = $names->get($language->value);

            if ($name !== null) {
                $synced += $this->syncLanguage($product->id, $language, $name);
            }
        }

        return $synced;
    }

    private function syncLanguage(int $productId, CatalogLanguage $language, string $name): int
    {
        $comparedName = NameComparison::compared($name);

        return ShopProduct::query()
            ->where('global_product_id', $productId)
            ->where('name_from_catalog', true)
            ->where('name_language', $language->value)
            ->whereRaw(self::NAME_OR_KEY_DIFFERS, [$name, $comparedName])
            ->update(['name' => $name, 'compared_name' => $comparedName, 'identity_key' => null]);
    }
}
