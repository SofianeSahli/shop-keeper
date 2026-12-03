<?php

use App\Modules\Catalog\database\factories\GlobalProductFactory;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

beforeEach(function () {
    ['shop' => $this->shop, 'token' => $this->token] = CatalogScenario::merchantWithShop();
});

function removedExistingError(string $id): array
{
    return ['error' => ['code' => 'product.removed', 'existing_product_id' => $id]];
}

it('answers product.removed when the barcode, the catalog product or the name is that of a removed product', function (string $by) {
    $barcode = GlobalProductFactory::randomBarcode();
    $catalogProduct = $by === 'name'
        ? null
        : GlobalProduct::factory()->withBarcode($barcode)->state(['translation_key' => 'products.milk'])->named('Lait', 'حليب', 'Milk')->create();
    $removed = $catalogProduct === null
        ? CatalogScenario::shopProduct($this->shop, ['name' => 'Pain rond', 'removed_at' => now()])
        : CatalogScenario::linkedShopProduct($this->shop, $catalogProduct, ['name' => 'Lait', 'removed_at' => now()]);

    $body = match ($by) {
        'barcode' => ['barcode' => $barcode, 'language' => 'fr'],
        'catalog' => ['catalog_product_id' => $catalogProduct->id, 'language' => 'fr'],
        'name' => ['name' => 'pain ROND'],
    };

    postProduct($this, $body)->assertStatus(409)->assertExactJson(removedExistingError($removed->uuid()));
    postProduct($this, [...$body, 'confirm_different' => true])->assertStatus(409)->assertExactJson(removedExistingError($removed->uuid()));
})->with(['barcode', 'catalog', 'name']);

it('answers product.removed when another product is renamed to a removed products name', function () {
    $removed = CatalogScenario::shopProduct($this->shop, ['name' => 'Pain rond', 'removed_at' => now()]);
    $other = CatalogScenario::shopProduct($this->shop, ['name' => 'Lait']);

    $this->withToken($this->token)->patchJson("/api/v1/products/{$other->uuid()}", ['name' => 'Pain rond'])
        ->assertStatus(409)
        ->assertExactJson(removedExistingError($removed->uuid()));
});

it('leaves removed products out of close matches and unlinked removed products out of suggestions', function () {
    CatalogScenario::shopProduct($this->shop, ['name' => 'Tomates cerises', 'removed_at' => now()]);

    postProduct($this, ['name' => 'Tomate cerise'])->assertCreated();

    $this->withToken($this->token)->getJson('/api/v1/products/suggestions?q=cerises')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('keeps suggesting a catalog product whose shop product is removed, with its removal date', function () {
    $tomatoes = CatalogScenario::tomatoes();
    CatalogScenario::linkedShopProduct($this->shop, $tomatoes, ['name' => 'Tomates rondes', 'removed_at' => now()]);

    $data = $this->withToken($this->token)->getJson('/api/v1/products/suggestions?q=tomat')->assertOk()->json('data');

    expect($data)->toHaveCount(1);
    expect($data[0]['catalog_product']['id'])->toBe($tomatoes->id);
    expect($data[0]['shop_product']['removed_at'])->not->toBeNull();
});

it('adds a checked barcode whose catalog name matches a removed own product', function () {
    $barcode = GlobalProductFactory::randomBarcode();
    CatalogScenario::tomatoes($barcode);
    CatalogScenario::shopProduct($this->shop, ['name' => 'Tomate', 'removed_at' => now()]);

    postProduct($this, ['barcode' => $barcode, 'language' => 'fr'])->assertCreated();
});

it('counts a shop product for the queue only while it is on sale', function () {
    $pending = GlobalProduct::factory()->pending('Typed')->create();
    $product = CatalogScenario::linkedShopProduct($this->shop, $pending, ['name' => 'Biscuit du coin']);
    CatalogScenario::assertLinkedShopsCountsAreExact();
    expect($pending->fresh()->linked_shops_count)->toBe(1);

    $this->withToken($this->token)->postJson("/api/v1/products/{$product->uuid()}/remove")->assertOk();
    [, $whileRemoved] = CatalogFiles::run('catalog:pending');
    expect($pending->fresh()->linked_shops_count)->toBe(0);
    expect($whileRemoved)->not->toContain('Biscuit du coin');
    CatalogScenario::assertLinkedShopsCountsAreExact();

    app('auth')->forgetGuards();
    $this->withToken($this->token)->postJson("/api/v1/products/{$product->uuid()}/restore")->assertOk();
    [, $afterRestore] = CatalogFiles::run('catalog:pending');
    expect($pending->fresh()->linked_shops_count)->toBe(1);
    expect($afterRestore)->toContain('Biscuit du coin');
    CatalogScenario::assertLinkedShopsCountsAreExact();
});
