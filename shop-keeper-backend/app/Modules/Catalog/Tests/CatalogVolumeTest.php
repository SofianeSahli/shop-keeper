<?php

use App\Modules\Catalog\Actions\ListPendingProducts;
use App\Modules\Catalog\Actions\MergeCatalogProducts;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogScenario;
use App\Modules\Shops\Models\Shop;
use Illuminate\Support\Facades\DB;

const VOLUME_PENDING_PRODUCTS = 10_000;
const VOLUME_SHOPS = 1_000;

it('lists the first queue page in under 200 ms and merges a product linked to 1000 shops in under 2 s', function () {
    $rows = [];

    for ($index = 0; $index < VOLUME_PENDING_PRODUCTS; $index++) {
        $barcode = '9'.str_pad((string) $index, 12, '0', STR_PAD_LEFT);
        $rows[] = [
            'translation_key' => GlobalProduct::pendingKeyFor($barcode),
            'status' => 'pending',
            'barcode' => $barcode,
            'pending_name' => 'Typed '.$index,
            'pending_language' => 'fr',
            'linked_shops_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table('global_products')->insert($chunk);
    }

    $source = GlobalProduct::query()->where('status', 'pending')->orderBy('id')->firstOrFail();
    $target = CatalogScenario::tomatoes();
    $shops = Shop::factory()->count(VOLUME_SHOPS)->create();

    foreach ($shops as $shop) {
        CatalogScenario::linkedShopProduct($shop, $source);
    }

    $listStart = microtime(true);
    app(ListPendingProducts::class)->handle(50);
    $listSeconds = microtime(true) - $listStart;

    $mergeStart = microtime(true);
    app(MergeCatalogProducts::class)->handle($source->id, $target->id);
    $mergeSeconds = microtime(true) - $mergeStart;

    expect($listSeconds)->toBeLessThan(0.2);
    expect($mergeSeconds)->toBeLessThan(2.0);
})->group('volume');
