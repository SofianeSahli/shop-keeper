<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogLanguage;
use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Support\CreatedShopProduct;
use App\Modules\Catalog\Support\NewShopProduct;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateShopProduct
{
    public function __construct(
        private FindOrCreatePendingProduct $findOrCreatePendingProduct,
        private ShopProductNameRules $nameRules,
    ) {}

    public function handle(NewShopProduct $new): CreatedShopProduct
    {
        return DB::transaction(function () use ($new): CreatedShopProduct {
            $productWithSameId = $this->productWithSameId($new);

            if ($productWithSameId !== null) {
                return new CreatedShopProduct($productWithSameId, wasCreated: false);
            }

            $catalogProduct = $this->linkedCatalogProduct($new);
            $this->refuseIfMerged($catalogProduct);
            $carriesCatalogName = $catalogProduct?->isVerified() && $catalogProduct->barcode !== null;
            $name = $this->nameOf($new, $catalogProduct, $carriesCatalogName);

            if ($catalogProduct !== null) {
                $this->nameRules->refuseIfAlreadyInShop($new->shopId, $catalogProduct);
            }

            if (! $carriesCatalogName) {
                $this->nameRules->refuseIfNameTaken($new->shopId, $name);
            }

            if ($catalogProduct === null) {
                $this->nameRules->holdIfClose($new->shopId, $name, $new->confirmedDifferent);
            }

            return $this->insert($new, $catalogProduct, $name, $carriesCatalogName);
        });
    }

    private function nameOf(NewShopProduct $new, ?GlobalProduct $catalogProduct, bool $carriesCatalogName): string
    {
        if ($carriesCatalogName || $new->name === null) {
            return $catalogProduct->nameIn($new->language);
        }

        return $new->name;
    }

    private function refuseIfMerged(?GlobalProduct $catalogProduct): void
    {
        if ($catalogProduct === null) {
            return;
        }

        $current = GlobalProduct::query()->whereKey($catalogProduct->id)->lockForUpdate()->first();

        if ($current->isMerged()) {
            throw ValidationException::withMessages(['catalog_product_id' => ['catalog_product_id.merged']]);
        }
    }

    private function productWithSameId(NewShopProduct $new, bool $readLatest = false): ?ShopProduct
    {
        $product = ShopProduct::query()
            ->whereUuid($new->id)
            ->when($readLatest, fn ($query) => $query->lockForUpdate())
            ->with('globalProduct.names')
            ->first();

        if ($product !== null && $product->shop_id !== $new->shopId) {
            throw ValidationException::withMessages(['id' => ['id.taken']]);
        }

        return $product;
    }

    private function linkedCatalogProduct(NewShopProduct $new): ?GlobalProduct
    {
        if ($new->barcode !== null) {
            return $this->catalogProductOfBarcode($new);
        }

        if ($new->catalogProductId !== null) {
            return $this->verifiedCatalogProduct($new);
        }

        $this->requireFields($new, nameRequired: true, languageRequired: false);

        return null;
    }

    private function catalogProductOfBarcode(NewShopProduct $new): GlobalProduct
    {
        $catalogProduct = GlobalProduct::query()->with('names')->where('barcode', $new->barcode->value)->first();

        if ($catalogProduct === null) {
            $this->requireFields($new, nameRequired: true, languageRequired: true);

            return $this->findOrCreatePendingProduct->handle($new->barcode, $new->name, $new->language);
        }

        if ($catalogProduct->isVerified()) {
            $this->requireCatalogName($new);

            return $catalogProduct;
        }

        $this->requireFields($new, nameRequired: true, languageRequired: $new->name === null);

        return $catalogProduct;
    }

    private function verifiedCatalogProduct(NewShopProduct $new): GlobalProduct
    {
        $catalogProduct = GlobalProduct::query()->with('names')->find($new->catalogProductId);

        if ($catalogProduct === null || $catalogProduct->status === CatalogStatus::Pending) {
            throw ValidationException::withMessages(['catalog_product_id' => ['catalog_product_id.unknown']]);
        }

        if ($catalogProduct->isMerged()) {
            throw ValidationException::withMessages(['catalog_product_id' => ['catalog_product_id.merged']]);
        }

        if ($catalogProduct->barcode !== null) {
            $this->requireCatalogName($new);

            return $catalogProduct;
        }

        $this->requireFields($new, nameRequired: false, languageRequired: $new->name === null);

        return $catalogProduct;
    }

    private function requireCatalogName(NewShopProduct $new): void
    {
        $problems = array_filter([
            'name' => $new->name !== null ? ['name.prohibited'] : null,
            'language' => $new->language === null ? ['language.required'] : null,
        ]);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    private function requireFields(NewShopProduct $new, bool $nameRequired, bool $languageRequired): void
    {
        $missing = array_filter([
            'name' => $nameRequired && $new->name === null ? ['name.required'] : null,
            'language' => $languageRequired && $new->language === null ? ['language.required'] : null,
        ]);

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }

    private function insert(NewShopProduct $new, ?GlobalProduct $catalogProduct, string $name, bool $carriesCatalogName): CreatedShopProduct
    {
        $nameLanguage = $new->language ?? CatalogLanguage::French;

        try {
            $product = ShopProduct::query()->create([
                'id' => $new->id,
                'shop_id' => $new->shopId,
                'global_product_id' => $catalogProduct?->id,
                'name' => $name,
                'name_language' => $nameLanguage->value,
                'name_from_catalog' => $carriesCatalogName,
                'sale_price' => $new->salePrice,
                'purchase_price' => $new->purchasePrice,
            ]);
        } catch (UniqueConstraintViolationException $lostRace) {
            return $this->answerAfterLostRace($new, $catalogProduct, $name, $carriesCatalogName, $lostRace);
        }

        if ($catalogProduct !== null) {
            GlobalProduct::query()->whereKey($catalogProduct->id)->increment('linked_shops_count');
        }

        $product->setRelation('globalProduct', $catalogProduct);

        return new CreatedShopProduct($product, wasCreated: true);
    }

    private function answerAfterLostRace(
        NewShopProduct $new,
        ?GlobalProduct $catalogProduct,
        string $name,
        bool $carriesCatalogName,
        UniqueConstraintViolationException $lostRace,
    ): CreatedShopProduct {
        $productWithSameId = $this->productWithSameId($new, readLatest: true);

        if ($productWithSameId !== null) {
            return new CreatedShopProduct($productWithSameId, wasCreated: false);
        }

        if ($catalogProduct !== null) {
            $this->nameRules->refuseIfAlreadyInShop($new->shopId, $catalogProduct, readLatest: true);
        }

        if (! $carriesCatalogName) {
            $this->nameRules->refuseIfNameTaken($new->shopId, $name, readLatest: true);
        }

        throw $lostRace;
    }
}
