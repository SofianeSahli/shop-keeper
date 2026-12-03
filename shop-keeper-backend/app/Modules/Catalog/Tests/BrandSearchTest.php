<?php

use App\Modules\Catalog\database\factories\GlobalProductFactory;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\FormatUnit;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

beforeEach(function () {
    ['shop' => $this->shop, 'token' => $this->token] = CatalogScenario::merchantWithShop();
});

afterEach(fn () => CatalogFiles::clean());

function loadDeliceCatalog(object $test, string $brandName = 'Délice'): void
{
    $brands = [['key' => 'brands.delice', 'name' => $brandName, 'spellings' => []]];
    $entries = [
        CatalogFiles::entry('products.milk_1l', ['names' => ['fr' => 'Lait 1 L', 'ar' => 'حليب', 'en' => 'Milk 1 L'], 'brand' => 'brands.delice', 'format' => ['quantity' => 1, 'unit' => 'l']]),
        CatalogFiles::entry('products.milk_500', ['names' => ['fr' => 'Lait demi', 'ar' => 'حليب نصف', 'en' => 'Half milk'], 'brand' => 'brands.delice', 'format' => ['quantity' => 500, 'unit' => 'ml']]),
    ];
    expect(CatalogFiles::loadQuietly($entries, $brands))->toBe(0);
}

it('finds checked products by brand name or spelling, with brand and format', function () {
    loadDeliceCatalog($this);

    $data = $this->withToken($this->token)->getJson('/api/v1/products/suggestions?q=delice')->assertOk()->json('data');

    expect($data)->toHaveCount(2);
    expect(collect($data)->pluck('catalog_product.brand.name')->unique()->all())->toBe(['Délice']);
    expect(collect($data)->pluck('catalog_product.format')->all())->toContain(['quantity' => 1, 'unit' => 'l'], ['quantity' => 500, 'unit' => 'ml']);
});

it('finds a renamed brand by its new name only', function () {
    loadDeliceCatalog($this);
    loadDeliceCatalog($this, 'Délicia');

    $this->withToken($this->token)->getJson('/api/v1/products/suggestions?q=delicia')->assertOk()->assertJsonCount(2, 'data');
    $this->withToken($this->token)->getJson('/api/v1/products/suggestions?q=delice')->assertOk()->assertJsonCount(0, 'data');
});

it('does not hold a shops own product named like a brand as close to every product of the brand', function () {
    loadDeliceCatalog($this);

    postProduct($this, ['name' => 'Délice'])->assertCreated();
});

it('carries brand and format in lookups and shop products', function () {
    $barcode = GlobalProductFactory::randomBarcode();
    $brand = Brand::factory()->named('Délice')->create();
    $milk = GlobalProduct::factory()->withBarcode($barcode)->withFormat(1, FormatUnit::Liter)->state(['brand_id' => $brand->id, 'translation_key' => 'products.milk'])->named('Lait', 'حليب', 'Milk')->create();

    $this->withToken($this->token)->getJson("/api/v1/catalog/barcodes/{$barcode}")
        ->assertOk()
        ->assertJsonPath('data.catalog_product.brand', ['id' => $brand->id, 'name' => 'Délice'])
        ->assertJsonPath('data.catalog_product.format', ['quantity' => 1, 'unit' => 'l']);

    postProduct($this, ['barcode' => $barcode, 'language' => 'fr'])
        ->assertCreated()
        ->assertJsonPath('data.catalog_product.brand.name', 'Délice')
        ->assertJsonPath('data.catalog_product.format.unit', 'l');
});
