<?php

use App\Modules\Catalog\database\factories\GlobalProductFactory;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\FormatUnit;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

beforeEach(function () {
    ['shop' => $this->shop, 'token' => $this->token] = CatalogScenario::merchantWithShop();
});

it('reads a checked product with its brand and format', function () {
    $barcode = GlobalProductFactory::randomBarcode();
    $brand = Brand::factory()->named('Délice')->create();
    $milk = GlobalProduct::factory()
        ->withBarcode($barcode)
        ->withFormat(1, FormatUnit::Liter)
        ->state(['translation_key' => 'products.milk', 'brand_id' => $brand->id])
        ->named('Lait', 'حليب', 'Milk')
        ->create();

    $this->withToken($this->token)->getJson("/api/v1/catalog/products/{$milk->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $milk->id,
            'key' => 'products.milk',
            'status' => 'verified',
            'barcode' => $barcode,
            'names' => ['fr' => 'Lait', 'ar' => 'حليب', 'en' => 'Milk'],
            'brand' => ['id' => $brand->id, 'name' => 'Délice'],
            'format' => ['quantity' => 1, 'unit' => 'l'],
            'merged_into_id' => null,
        ]]);
});

it('reads a pending product with no names', function () {
    $pending = GlobalProduct::factory()->pending('Secret typed name')->create();

    $response = $this->withToken($this->token)->getJson("/api/v1/catalog/products/{$pending->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.names', null);

    expect($response->getContent())->not->toContain('Secret typed name');
});

it('reads a merged product and says where it went', function () {
    $target = CatalogScenario::tomatoes();
    $merged = GlobalProduct::factory()->merged($target)->create();

    $this->withToken($this->token)->getJson("/api/v1/catalog/products/{$merged->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'merged')
        ->assertJsonPath('data.merged_into_id', $target->id)
        ->assertJsonPath('data.barcode', null)
        ->assertJsonPath('data.names', null);
});

it('answers an unknown id and a non-id the same way', function (string $id) {
    $this->withToken($this->token)->getJson("/api/v1/catalog/products/{$id}")
        ->assertStatus(404)
        ->assertExactJson(['error' => ['code' => 'catalog_product.not_found']]);
})->with(['999999', 'abc']);

it('refuses a request with no session', function () {
    $this->getJson('/api/v1/catalog/products/1')
        ->assertStatus(401)
        ->assertExactJson(['error' => ['code' => 'auth.unauthenticated']]);
});

it('refuses a merchant with no shop', function () {
    $this->withToken(CatalogScenario::tokenOfMerchantWithoutShop())->getJson('/api/v1/catalog/products/1')
        ->assertStatus(403)
        ->assertExactJson(['error' => ['code' => 'shop.required']]);
});

it('refuses to add a merged catalog product', function () {
    $merged = GlobalProduct::factory()->merged(CatalogScenario::tomatoes())->create();

    postProduct($this, ['catalog_product_id' => $merged->id, 'name' => 'Tomates'])
        ->assertStatus(422)
        ->assertJsonPath('error.fields', ['catalog_product_id' => ['catalog_product_id.merged']]);
});
