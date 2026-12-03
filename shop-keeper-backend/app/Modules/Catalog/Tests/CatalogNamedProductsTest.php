<?php

use App\Modules\Catalog\database\factories\GlobalProductFactory;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

beforeEach(function () {
    ['shop' => $this->shop, 'token' => $this->token] = CatalogScenario::merchantWithShop();
    $this->barcode = GlobalProductFactory::randomBarcode();
    $this->tomatoes = CatalogScenario::tomatoes($this->barcode);
});

function patchProductOf(object $test, ShopProduct $product, array $fields)
{
    app('auth')->forgetGuards();

    return $test->withToken($test->token)->patchJson("/api/v1/products/{$product->uuid()}", $fields);
}

it('gives the catalog name in the language sent, by barcode and by catalog product id', function (string $by) {
    $identity = $by === 'barcode' ? ['barcode' => $this->barcode] : ['catalog_product_id' => $this->tomatoes->id];

    postProduct($this, [...$identity, 'language' => 'ar'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'طماطم')
        ->assertJsonPath('data.name_language', 'ar')
        ->assertJsonPath('data.name_from_catalog', true);

    expect(ShopProduct::query()->sole()->identity_key)->toBeNull();
})->with(['barcode', 'catalog id']);

it('refuses a name for a checked barcode and asks for a language', function (string $by) {
    $identity = $by === 'barcode' ? ['barcode' => $this->barcode] : ['catalog_product_id' => $this->tomatoes->id];

    postProduct($this, [...$identity, 'name' => 'Mes tomates', 'language' => 'fr'])
        ->assertStatus(422)
        ->assertJsonPath('error.fields', ['name' => ['name.prohibited']]);

    postProduct($this, $identity)
        ->assertStatus(422)
        ->assertJsonPath('error.fields', ['language' => ['language.required']]);
})->with(['barcode', 'catalog id']);

it('refuses a rename of a product carrying the catalog name but still changes its price', function () {
    postProduct($this, ['barcode' => $this->barcode, 'language' => 'fr'])->assertCreated();
    $product = ShopProduct::query()->sole();

    patchProductOf($this, $product, ['name' => 'Autre nom'])
        ->assertStatus(409)
        ->assertExactJson(['error' => ['code' => 'product.name_from_catalog']]);

    patchProductOf($this, $product, ['sale_price' => 2500])
        ->assertOk()
        ->assertJsonPath('data.sale_price', 2500)
        ->assertJsonPath('data.name', 'Tomate');
});

it('keeps the typed name of a pending barcode, with its language, and lets it be renamed', function () {
    $pendingBarcode = GlobalProductFactory::randomBarcode();

    postProduct($this, ['barcode' => $pendingBarcode, 'name' => 'Biscuit choco', 'language' => 'ar'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Biscuit choco')
        ->assertJsonPath('data.name_language', 'ar')
        ->assertJsonPath('data.name_from_catalog', false);

    patchProductOf($this, ShopProduct::query()->sole(), ['name' => 'Gaufrette'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Gaufrette');
});

it('lets a loose catalog product keep and change the merchant name', function () {
    $loose = GlobalProduct::factory()->state(['translation_key' => 'products.onion'])->named('Oignon', 'بصل', 'Onion')->create();

    postProduct($this, ['catalog_product_id' => $loose->id, 'name' => 'Oignons du jardin'])
        ->assertCreated()
        ->assertJsonPath('data.name_from_catalog', false);

    patchProductOf($this, ShopProduct::query()->sole(), ['name' => 'Légumes du potager'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Légumes du potager');
});
