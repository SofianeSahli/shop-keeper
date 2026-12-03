<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Support\NameComparison;
use App\Modules\Catalog\Support\ShopProductChanges;
use App\Shared\Errors\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class UpdateShopProduct
{
    private const CONFLICT_STATUS = 409;

    public function __construct(private ShopProductNameRules $nameRules) {}

    public function handle(ShopProduct $product, ShopProductChanges $changes): ShopProduct
    {
        return DB::transaction(function () use ($product, $changes): ShopProduct {
            $productId = $product->uuid();
            $locked = ShopProduct::query()->whereUuid($productId)->lockForUpdate()->with('globalProduct.names')->firstOrFail();

            if ($locked->isRemoved()) {
                throw new ApiException(ShopProductNameRules::REMOVED_CODE, self::CONFLICT_STATUS);
            }

            if ($this->isRenamed($locked, $changes)) {
                $this->refuseIfNameFromCatalog($locked);
                $this->checkNewName($locked, $changes);
                $locked->name = $changes->name;
            }

            if ($changes->salePrice !== null) {
                $locked->sale_price = $changes->salePrice;
            }

            if ($changes->changesPurchasePrice) {
                $locked->purchase_price = $changes->purchasePrice;
            }

            if ($changes->changesLowStockLevel) {
                $locked->low_stock_level = $changes->lowStockLevel;
            }

            $this->save($locked);

            return $locked;
        });
    }

    private function refuseIfNameFromCatalog(ShopProduct $product): void
    {
        if ($product->name_from_catalog) {
            throw new ApiException('product.name_from_catalog', self::CONFLICT_STATUS);
        }
    }

    private function isRenamed(ShopProduct $product, ShopProductChanges $changes): bool
    {
        return $changes->name !== null && $changes->name !== $product->name;
    }

    private function checkNewName(ShopProduct $product, ShopProductChanges $changes): void
    {
        if (NameComparison::compared($changes->name) === $product->compared_name) {
            return;
        }

        $productId = $product->uuid();
        $this->nameRules->refuseIfNameTaken($product->shop_id, $changes->name, exceptProductId: $productId);

        if ($product->globalProduct?->barcode === null) {
            $this->nameRules->holdIfClose($product->shop_id, $changes->name, $changes->confirmedDifferent, $product);
        }
    }

    private function save(ShopProduct $product): void
    {
        try {
            $product->save();
        } catch (UniqueConstraintViolationException $lostRace) {
            $productId = $product->uuid();
            $this->nameRules->refuseIfNameTaken($product->shop_id, $product->name, exceptProductId: $productId, readLatest: true);

            throw $lostRace;
        }
    }
}
