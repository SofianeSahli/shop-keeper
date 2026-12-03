<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\CatalogChangeAction;
use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Support\CatalogMergeError;
use App\Modules\Catalog\Support\MergeResult;
use Illuminate\Support\Facades\DB;

final class MergeCatalogProducts
{
    public function __construct(
        private SyncCatalogNames $syncCatalogNames,
        private RecordCatalogChange $recordCatalogChange,
    ) {}

    public function handle(int $fromId, int $intoId): MergeResult
    {
        if ($fromId === $intoId) {
            throw new CatalogMergeError('merge.same_product');
        }

        return DB::transaction(function () use ($fromId, $intoId): MergeResult {
            $products = GlobalProduct::query()
                ->whereIn('id', [$fromId, $intoId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $source = $products->get($fromId);
            $target = $products->get($intoId);

            $this->refuseIfNotMergeable($source, $target);

            return $this->merge($source, $target);
        });
    }

    private function refuseIfNotMergeable(?GlobalProduct $source, ?GlobalProduct $target): void
    {
        if ($source === null || $target === null) {
            throw new CatalogMergeError('catalog_product.not_found');
        }

        if ($source->isMerged() || $target->isMerged()) {
            throw new CatalogMergeError('catalog_product.merged');
        }

        if ($source->isVerified() && ! $target->isVerified()) {
            throw new CatalogMergeError('merge.checked_into_pending');
        }

        if ($source->barcode !== null && $target->barcode !== null) {
            throw new CatalogMergeError('merge.both_have_barcodes');
        }
    }

    private function merge(GlobalProduct $source, GlobalProduct $target): MergeResult
    {
        $sourceHadBarcode = $source->barcode !== null;

        if ($sourceHadBarcode) {
            $this->moveBarcode($source, $target);
        }

        $unlinked = $this->unlinkShopsOfBothProducts($source, $target);
        $relinked = $this->relinkOtherShops($source, $target, $sourceHadBarcode);

        $source->terms()->delete();
        $source->status = CatalogStatus::Merged;
        $source->merged_into_id = $target->id;
        $source->linked_shops_count = 0;
        $source->save();

        $target->linked_shops_count = $this->shopsOnSale($target);
        $target->save();

        $namesSynced = $this->syncCatalogNames->handle($target);
        $this->recordCatalogChange->handle(CatalogChange::SOURCE_MERGE, CatalogChangeAction::Merge, $source->id, details: [
            'merged_into_id' => $target->id,
            'barcode_moved' => $sourceHadBarcode,
            'relinked_shop_products' => $relinked,
            'unlinked_shop_products' => $unlinked,
            'names_synced' => $namesSynced,
        ]);

        return new MergeResult($source->id, $target->id, $sourceHadBarcode, $relinked, $unlinked, $namesSynced);
    }

    private function moveBarcode(GlobalProduct $source, GlobalProduct $target): void
    {
        $barcode = $source->barcode;

        $source->barcode = null;
        $source->save();

        $target->barcode = $barcode;
        $target->save();
    }

    private function unlinkShopsOfBothProducts(GlobalProduct $source, GlobalProduct $target): int
    {
        $shopsOnTarget = ShopProduct::query()->where('global_product_id', $target->id)->pluck('shop_id')->all();

        return ShopProduct::query()
            ->where('global_product_id', $source->id)
            ->whereIn('shop_id', $shopsOnTarget)
            ->update(['global_product_id' => null]);
    }

    private function relinkOtherShops(GlobalProduct $source, GlobalProduct $target, bool $takesCatalogName): int
    {
        $changes = ['global_product_id' => $target->id];

        if ($takesCatalogName) {
            $changes['name_from_catalog'] = true;
        }

        return ShopProduct::query()->where('global_product_id', $source->id)->update($changes);
    }

    private function shopsOnSale(GlobalProduct $product): int
    {
        return ShopProduct::query()->where('global_product_id', $product->id)->whereNull('removed_at')->count();
    }
}
