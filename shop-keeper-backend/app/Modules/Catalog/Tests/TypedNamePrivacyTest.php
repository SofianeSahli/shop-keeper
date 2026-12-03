<?php

use App\Modules\Catalog\database\factories\GlobalProductFactory;
use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;
use App\Modules\Identity\Models\User;

afterEach(fn () => CatalogFiles::clean());

const SECRET_TYPED_NAME = 'Zorglub secret typed';

it('never shows a name typed by another shop after a check or a merge', function () {
    ['token' => $firstToken] = CatalogScenario::merchantWithShop();
    ['token' => $secondToken] = CatalogScenario::merchantWithShop();
    $barcode = GlobalProductFactory::randomBarcode();
    postProduct($this, ['barcode' => $barcode, 'name' => SECRET_TYPED_NAME, 'language' => 'fr'], $firstToken)->assertCreated();
    $pending = GlobalProduct::query()->where('barcode', $barcode)->sole();

    $exitCode = CatalogFiles::loadQuietly([CatalogFiles::entry('products.checked', ['barcode' => $barcode])]);
    expect($exitCode)->toBe(0);

    $answers = [
        $this->withToken($secondToken)->getJson("/api/v1/catalog/barcodes/{$barcode}")->assertOk()->getContent(),
        $this->withToken($secondToken)->getJson("/api/v1/catalog/products/{$pending->id}")->assertOk()->getContent(),
        $this->withToken($secondToken)->getJson('/api/v1/products/suggestions?q=Zorglub')->assertOk()->getContent(),
        json_encode(CatalogChange::query()->get()->toArray()),
    ];

    foreach ($answers as $answer) {
        expect($answer)->not->toContain('Zorglub');
    }
});

it('prints no shop or owner details in any catalog command', function () {
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    $pending = GlobalProduct::factory()->pending('Typed')->create();
    $checked = CatalogScenario::tomatoes();
    CatalogScenario::linkedShopProduct($shop, $pending, ['name' => 'Name']);

    [, $queue] = CatalogFiles::run('catalog:pending');
    [, $merge] = CatalogFiles::run('catalog:merge', ['from' => $pending->id, 'into' => $checked->id, '--yes' => true]);

    $ownerEmail = User::query()->whereKey($shop->owner_id)->value('email');

    foreach ([$queue, $merge] as $output) {
        expect($output)->not->toContain($shop->name)->not->toContain($ownerEmail);
    }
});
