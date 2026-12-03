<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\CatalogChangeAction;
use App\Modules\Catalog\Models\CatalogLanguage;
use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\CatalogTermKind;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\GlobalProductTerm;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Support\CatalogBrandEntry;
use App\Modules\Catalog\Support\CatalogFileEntry;
use App\Modules\Catalog\Support\CatalogFileError;
use App\Modules\Catalog\Support\CatalogLoadResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LoadCatalogFile
{
    public function __construct(
        private ReplaceCatalogNames $replaceCatalogNames,
        private RebuildBrandTerms $rebuildBrandTerms,
        private SyncCatalogNames $syncCatalogNames,
        private RecordCatalogChange $recordCatalogChange,
    ) {}

    public function handle(string $path, ?string $brandsPath = null): CatalogLoadResult
    {
        $brandEntries = $brandsPath === null ? [] : $this->readBrandEntries($brandsPath);
        $entries = $this->readEntries($path);

        return DB::transaction(function () use ($entries, $brandEntries): CatalogLoadResult {
            $storedBrands = Brand::query()->orderBy('id')->lockForUpdate()->get()->keyBy('key');
            $this->refuseBrandNamesTaken($brandEntries, $storedBrands);
            $this->refuseUnknownBrands($entries, $brandEntries, $storedBrands);
            $targets = $this->targetsInDatabase($entries);

            $brandLoad = $this->applyBrands($brandEntries, $storedBrands);
            $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0];
            $namesSynced = 0;

            foreach ($entries as $position => $entry) {
                $applied = $this->apply($entry, $targets[$position], $brandLoad['brands']);
                $counts[$applied['outcome']]++;
                $namesSynced += $applied['synced'];
            }

            $productsOfRenamedBrands = GlobalProduct::query()->whereIn('brand_id', $brandLoad['renamedIds'])->pluck('id')->all();
            $this->rebuildBrandTerms->handle($productsOfRenamedBrands);

            return new CatalogLoadResult(
                $counts['added'],
                $counts['updated'],
                $counts['unchanged'],
                $brandLoad['added'],
                $brandLoad['updated'],
                $namesSynced,
            );
        });
    }

    /**
     * @return array<int, CatalogBrandEntry>
     */
    private function readBrandEntries(string $path): array
    {
        $contents = is_file($path) ? file_get_contents($path) : false;
        $decoded = $contents === false ? null : json_decode($contents, true);

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new CatalogFileError('brands_file.invalid');
        }

        $entries = [];
        $positionsByKey = [];
        $positionsByCompared = [];

        foreach ($decoded as $index => $rawEntry) {
            $position = $index + 1;

            try {
                $entry = CatalogBrandEntry::fromArray($rawEntry);
            } catch (CatalogFileError $error) {
                $entryKey = CatalogBrandEntry::keyOf($rawEntry);

                throw $error->at($position, $entryKey, CatalogFileError::BRAND);
            }

            if (isset($positionsByKey[$entry->key])) {
                throw (new CatalogFileError('brand.key.duplicate'))->at($position, $entry->key, CatalogFileError::BRAND);
            }

            if (isset($positionsByCompared[$entry->compared])) {
                throw (new CatalogFileError('brand.name_taken'))->at($position, $entry->key, CatalogFileError::BRAND);
            }

            $positionsByKey[$entry->key] = $position;
            $positionsByCompared[$entry->compared] = $position;
            $entries[$position] = $entry;
        }

        return $entries;
    }

    /**
     * @param  array<int, CatalogBrandEntry>  $brandEntries
     * @param  Collection<string, Brand>  $storedBrands
     */
    private function refuseBrandNamesTaken(array $brandEntries, Collection $storedBrands): void
    {
        $keysInFile = collect($brandEntries)->pluck('key')->flip();
        $comparedOfOtherBrands = $storedBrands
            ->reject(fn (Brand $brand): bool => $keysInFile->has($brand->key))
            ->pluck('key', 'compared');

        foreach ($brandEntries as $position => $entry) {
            if ($comparedOfOtherBrands->has($entry->compared)) {
                throw (new CatalogFileError('brand.name_taken'))->at($position, $entry->key, CatalogFileError::BRAND);
            }
        }
    }

    /**
     * @param  array<int, CatalogFileEntry>  $entries
     * @param  array<int, CatalogBrandEntry>  $brandEntries
     * @param  Collection<string, Brand>  $storedBrands
     */
    private function refuseUnknownBrands(array $entries, array $brandEntries, Collection $storedBrands): void
    {
        $knownKeys = collect($brandEntries)->pluck('key')->merge($storedBrands->keys())->flip();

        foreach ($entries as $position => $entry) {
            if ($entry->brandKey !== null && ! $knownKeys->has($entry->brandKey)) {
                throw (new CatalogFileError('brand.unknown'))->at($position, $entry->key);
            }
        }
    }

    /**
     * @param  array<int, CatalogBrandEntry>  $brandEntries
     * @param  Collection<string, Brand>  $storedBrands
     * @return array{brands: Collection<string, Brand>, added: int, updated: int, renamedIds: list<int>}
     */
    private function applyBrands(array $brandEntries, Collection $storedBrands): array
    {
        $brands = $storedBrands;
        $added = 0;
        $updated = 0;
        $renamedIds = [];

        foreach ($brandEntries as $entry) {
            $stored = $brands->get($entry->key);

            if ($stored === null) {
                $brand = $this->createBrand($entry);
                $brands->put($entry->key, $brand);
                $added++;

                continue;
            }

            if ($stored->name !== $entry->name || $stored->spellings !== $entry->spellings) {
                $this->renameBrand($stored, $entry);
                $renamedIds[] = $stored->id;
                $updated++;
            }
        }

        return ['brands' => $brands, 'added' => $added, 'updated' => $updated, 'renamedIds' => $renamedIds];
    }

    private function createBrand(CatalogBrandEntry $entry): Brand
    {
        $brand = Brand::query()->create([
            'key' => $entry->key,
            'name' => $entry->name,
            'compared' => $entry->compared,
            'spellings' => $entry->spellings,
        ]);

        $this->recordCatalogChange->handle(CatalogChange::SOURCE_LOAD, CatalogChangeAction::BrandCreate, brandId: $brand->id);

        return $brand;
    }

    private function renameBrand(Brand $brand, CatalogBrandEntry $entry): void
    {
        $brand->fill(['name' => $entry->name, 'compared' => $entry->compared, 'spellings' => $entry->spellings]);
        $brand->save();

        $this->recordCatalogChange->handle(CatalogChange::SOURCE_LOAD, CatalogChangeAction::BrandRename, brandId: $brand->id);
    }

    /**
     * @return array<int, CatalogFileEntry>
     */
    private function readEntries(string $path): array
    {
        $contents = is_file($path) ? file_get_contents($path) : false;
        $decoded = $contents === false ? null : json_decode($contents, true);

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new CatalogFileError('file.invalid');
        }

        $entries = [];
        $positionsByKey = [];
        $positionsByBarcode = [];

        foreach ($decoded as $index => $rawEntry) {
            $position = $index + 1;

            try {
                $entry = CatalogFileEntry::fromArray($rawEntry);
            } catch (CatalogFileError $error) {
                $entryKey = CatalogFileEntry::keyOf($rawEntry);

                throw $error->at($position, $entryKey);
            }

            if (isset($positionsByKey[$entry->key])) {
                throw (new CatalogFileError('key.duplicate'))->at($position, $entry->key);
            }

            if ($entry->barcode !== null && isset($positionsByBarcode[$entry->barcode->value])) {
                throw (new CatalogFileError('barcode.duplicate'))->at($position, $entry->key);
            }

            $positionsByKey[$entry->key] = $position;

            if ($entry->barcode !== null) {
                $positionsByBarcode[$entry->barcode->value] = $position;
            }

            $entries[$position] = $entry;
        }

        return $entries;
    }

    /**
     * @param  array<int, CatalogFileEntry>  $entries
     * @return array<int, ?GlobalProduct>
     */
    private function targetsInDatabase(array $entries): array
    {
        $entryList = collect($entries);
        $keys = $entryList->pluck('key')->all();
        $barcodes = $entryList->pluck('barcode.value')->filter()->values()->all();
        $products = GlobalProduct::query()
            ->where(fn (Builder $query) => $query->whereIn('translation_key', $keys)->orWhereIn('barcode', $barcodes))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $byKey = $products->keyBy('translation_key');
        $byBarcode = $products->whereNotNull('barcode')->keyBy('barcode');

        return $entryList
            ->map(function (CatalogFileEntry $entry, int $position) use ($byKey, $byBarcode): ?GlobalProduct {
                try {
                    return $this->targetOf($entry, $byKey, $byBarcode);
                } catch (CatalogFileError $error) {
                    throw $error->at($position, $entry->key);
                }
            })
            ->all();
    }

    private function targetOf(CatalogFileEntry $entry, Collection $byKey, Collection $byBarcode): ?GlobalProduct
    {
        $productWithKey = $byKey->get($entry->key);

        if ($productWithKey?->isMerged()) {
            throw new CatalogFileError('key.merged');
        }

        if ($entry->barcode === null) {
            return $productWithKey;
        }

        $productWithBarcode = $byBarcode->get($entry->barcode->value);

        if ($productWithKey?->barcode !== null && $productWithKey->barcode !== $entry->barcode->value) {
            throw new CatalogFileError('barcode.changed');
        }

        if ($productWithBarcode === null || $productWithBarcode->is($productWithKey)) {
            return $productWithKey;
        }

        if ($productWithBarcode->isVerified()) {
            throw new CatalogFileError('barcode.taken');
        }

        if ($productWithKey !== null) {
            throw new CatalogFileError('key.taken');
        }

        return $productWithBarcode;
    }

    /**
     * @param  Collection<string, Brand>  $brands
     * @return array{outcome: string, synced: int}
     */
    private function apply(CatalogFileEntry $entry, ?GlobalProduct $target, Collection $brands): array
    {
        $brandId = $entry->brandKey === null ? null : $brands->get($entry->brandKey)->id;

        if ($target === null) {
            $this->add($entry, $brandId);

            return ['outcome' => 'added', 'synced' => 0];
        }

        if ($this->isUnchanged($entry, $target, $brandId)) {
            return ['outcome' => 'unchanged', 'synced' => 0];
        }

        $synced = $this->update($entry, $target, $brandId);

        return ['outcome' => 'updated', 'synced' => $synced];
    }

    private function add(CatalogFileEntry $entry, ?int $brandId): void
    {
        $product = GlobalProduct::query()->create([
            'translation_key' => $entry->key,
            'status' => CatalogStatus::Verified,
            'barcode' => $entry->barcode?->value,
            'brand_id' => $brandId,
            'format_quantity' => $entry->format?->quantity,
            'format_unit' => $entry->format?->unit,
        ]);
        $this->replaceCatalogNames->handle($product, $entry->names, $entry->spellings);
        $this->rebuildBrandTerms->handle([$product->id]);
    }

    private function update(CatalogFileEntry $entry, GlobalProduct $target, ?int $brandId): int
    {
        $wasPending = ! $target->isVerified();

        $target->fill([
            'translation_key' => $entry->key,
            'status' => CatalogStatus::Verified,
            'barcode' => $entry->barcode?->value ?? $target->barcode,
            'pending_name' => null,
            'pending_language' => null,
            'brand_id' => $brandId,
            'format_quantity' => $entry->format?->quantity,
            'format_unit' => $entry->format?->unit,
        ]);

        if ($wasPending) {
            $target->checked_at = now();
        }

        $target->save();
        $this->replaceCatalogNames->handle($target, $entry->names, $entry->spellings);
        $this->rebuildBrandTerms->handle([$target->id]);

        if ($wasPending) {
            ShopProduct::query()->where('global_product_id', $target->id)->update(['name_from_catalog' => true]);
        }

        $synced = $this->syncCatalogNames->handle($target);
        $action = $wasPending ? CatalogChangeAction::Check : CatalogChangeAction::Correct;
        $this->recordCatalogChange->handle(CatalogChange::SOURCE_LOAD, $action, $target->id, details: ['names_synced' => $synced]);

        return $synced;
    }

    private function isUnchanged(CatalogFileEntry $entry, GlobalProduct $target, ?int $brandId): bool
    {
        return $target->isVerified()
            && $target->translation_key === $entry->key
            && ($entry->barcode === null || $entry->barcode->value === $target->barcode)
            && $target->brand_id === $brandId
            && $this->hasFormat($entry, $target)
            && $this->storedNames($target) === $entry->names
            && $this->storedSpellings($target) === $entry->spellings;
    }

    private function hasFormat(CatalogFileEntry $entry, GlobalProduct $target): bool
    {
        if ($entry->format === null) {
            return $target->format_quantity === null && $target->format_unit === null;
        }

        return $entry->format->sameAs($target->format_quantity, $target->format_unit);
    }

    private function storedNames(GlobalProduct $product): array
    {
        $names = $product->names()->pluck('name', 'language');

        return $this->byLanguage(fn (string $language): ?string => $names->get($language));
    }

    private function storedSpellings(GlobalProduct $product): array
    {
        $spellings = $product->terms()
            ->where('kind', CatalogTermKind::Spelling)
            ->orderBy('id')
            ->get()
            ->groupBy('language');
        $noSpellings = collect();

        return $this->byLanguage(fn (string $language): array => $spellings
            ->get($language, $noSpellings)
            ->map(fn (GlobalProductTerm $term): string => $term->term)
            ->all());
    }

    private function byLanguage(callable $valueOf): array
    {
        $languages = CatalogLanguage::cases();

        return collect($languages)
            ->mapWithKeys(fn (CatalogLanguage $language): array => [$language->value => $valueOf($language->value)])
            ->all();
    }
}
