<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Support\InvalidCommandInput;
use App\Modules\Catalog\Support\PendingEntry;
use App\Modules\Catalog\Support\PendingPage;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Collection;
use UnexpectedValueException;

final class ListPendingProducts
{
    public const MAX_NAMES_PER_ENTRY = 20;

    private const ORDER_COLUMNS = ['linked_shops_count', 'created_at', 'id'];

    public function handle(int $limit, ?string $encodedCursor = null): PendingPage
    {
        $cursor = $this->decode($encodedCursor);

        $page = GlobalProduct::query()
            ->where('status', CatalogStatus::Pending)
            ->orderByDesc('linked_shops_count')
            ->orderBy('created_at')
            ->orderBy('id')
            ->cursorPaginate($limit, ['*'], 'cursor', $cursor);

        $products = $page->getCollection();
        $namesByProduct = $this->namesGiven($products->pluck('id')->all());
        $entries = $products
            ->map(fn (GlobalProduct $product): PendingEntry => $this->entryOf($product, $namesByProduct))
            ->values()
            ->all();
        $nextCursor = $page->nextCursor()?->encode();

        return new PendingPage($entries, $nextCursor);
    }

    private function decode(?string $encodedCursor): ?Cursor
    {
        if ($encodedCursor === null) {
            return null;
        }

        $cursor = Cursor::fromEncoded($encodedCursor);

        if ($cursor === null) {
            throw new InvalidCommandInput('cursor.invalid');
        }

        try {
            $cursor->parameters(self::ORDER_COLUMNS);
        } catch (UnexpectedValueException) {
            throw new InvalidCommandInput('cursor.invalid');
        }

        return $cursor;
    }

    /**
     * @param  list<int>  $productIds
     * @return Collection<int, list<string>>
     */
    private function namesGiven(array $productIds): Collection
    {
        return ShopProduct::query()
            ->whereIn('global_product_id', $productIds)
            ->whereNull('removed_at')
            ->where('name_from_catalog', false)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['global_product_id', 'name', 'compared_name'])
            ->groupBy('global_product_id')
            ->map(fn (Collection $products): array => $products
                ->unique('compared_name')
                ->take(self::MAX_NAMES_PER_ENTRY)
                ->pluck('name')
                ->values()
                ->all());
    }

    /**
     * @param  Collection<int, list<string>>  $namesByProduct
     */
    private function entryOf(GlobalProduct $product, Collection $namesByProduct): PendingEntry
    {
        $firstAddedDate = $product->created_at->format('Y-m-d');

        return new PendingEntry(
            id: $product->id,
            barcode: $product->barcode,
            shopsCount: $product->linked_shops_count,
            firstAddedDate: $firstAddedDate,
            typedName: $product->pending_name,
            typedLanguage: $product->pending_language,
            namesGiven: $namesByProduct->get($product->id, []),
        );
    }
}
