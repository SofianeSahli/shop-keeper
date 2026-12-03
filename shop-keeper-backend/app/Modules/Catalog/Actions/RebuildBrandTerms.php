<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogLanguage;
use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\CatalogTermKind;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\GlobalProductTerm;
use App\Modules\Catalog\Support\NameComparison;

final class RebuildBrandTerms
{
    public const TERM_LANGUAGE = CatalogLanguage::French;

    /**
     * @param  list<int>  $productIds
     */
    public function handle(array $productIds): void
    {
        $products = GlobalProduct::query()->with('brand')->whereIn('id', $productIds)->get();

        foreach ($products as $product) {
            GlobalProductTerm::query()
                ->where('global_product_id', $product->id)
                ->where('kind', CatalogTermKind::Brand)
                ->delete();

            if ($product->brand !== null && $product->status === CatalogStatus::Verified) {
                $this->addTerms($product);
            }
        }
    }

    private function addTerms(GlobalProduct $product): void
    {
        $brand = $product->brand;
        $spellings = $brand->spellings ?? [];
        $terms = [$brand->name, ...$spellings];

        foreach ($terms as $term) {
            $comparedTerm = NameComparison::compared($term);

            $product->terms()->create([
                'language' => self::TERM_LANGUAGE->value,
                'kind' => CatalogTermKind::Brand,
                'term' => $term,
                'compared' => $comparedTerm,
            ]);
        }
    }
}
