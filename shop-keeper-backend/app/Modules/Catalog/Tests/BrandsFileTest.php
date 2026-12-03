<?php

use App\Modules\Catalog\Console\LoadCatalogCommand;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;

afterEach(fn () => CatalogFiles::clean());

function brandEntry(array $overrides = []): array
{
    return ['key' => 'brands.delice', 'name' => 'Délice', 'spellings' => ['delice', 'ديليس'], ...$overrides];
}

it('adds new brands and changes nothing when loaded again', function () {
    CatalogFiles::load($this, [], [brandEntry()])
        ->expectsOutputToContain('brands: 1 added, 0 updated')
        ->assertSuccessful();

    $brand = Brand::query()->sole();
    expect($brand->name)->toBe('Délice');
    expect($brand->spellings)->toBe(['delice', 'ديليس']);
    expect(CatalogChange::query()->sole()->action->value)->toBe('brand_create');
    $before = CatalogFiles::snapshot();

    CatalogFiles::load($this, [], [brandEntry()])
        ->expectsOutputToContain('brands: 0 added, 0 updated')
        ->assertSuccessful();

    expect(CatalogFiles::snapshot())->toBe($before);
});

it('renames a brand and rebuilds the brand terms of its products', function () {
    $entry = CatalogFiles::entry('products.milk', ['brand' => 'brands.delice']);
    CatalogFiles::load($this, [$entry], [brandEntry()])->assertSuccessful();
    $product = GlobalProduct::query()->where('translation_key', 'products.milk')->sole();
    expect($product->terms()->where('kind', 'brand')->pluck('compared')->sort()->values()->all())->toContain('delice');

    CatalogFiles::load($this, [$entry], [brandEntry(['name' => 'Délicia', 'spellings' => []])])
        ->expectsOutputToContain('brands: 0 added, 1 updated')
        ->assertSuccessful();

    expect($product->terms()->where('kind', 'brand')->pluck('compared')->all())->toBe(['delicia']);
    expect(CatalogChange::query()->where('action', 'brand_rename')->count())->toBe(1);
});

it('keeps a brand left out of the file', function () {
    CatalogFiles::load($this, [], [brandEntry()])->assertSuccessful();

    CatalogFiles::load($this, [], [])->assertSuccessful();

    expect(Brand::query()->count())->toBe(1);
});

it('lets catalog entries name a brand that is only stored', function () {
    CatalogFiles::load($this, [], [brandEntry()])->assertSuccessful();

    CatalogFiles::load($this, [CatalogFiles::entry('products.milk', ['brand' => 'brands.delice'])], [])->assertSuccessful();

    expect(GlobalProduct::query()->where('translation_key', 'products.milk')->sole()->brand->name)->toBe('Délice');
});

it('uses the default brands file when none is given', function () {
    $this->artisan('catalog:load', ['file' => CatalogFiles::write([])])->assertSuccessful();

    expect(file_exists(base_path(LoadCatalogCommand::DEFAULT_BRANDS_FILE)))->toBeTrue();
});

it('stops on a wrong brands file and changes nothing', function (array|string $brands, string $expected) {
    Brand::factory()->named('Stored')->create(['key' => 'brands.stored']);
    $before = CatalogFiles::snapshot();

    CatalogFiles::load($this, [CatalogFiles::entry('products.x')], $brands)
        ->expectsOutputToContain($expected)
        ->assertFailed();

    expect(CatalogFiles::snapshot())->toBe($before);
})->with([
    'not a list' => ['{ nope', 'brands_file.invalid'],
    'bad key' => [[brandEntry(['key' => 'Delice'])], 'brand 1 (Delice): brand.key.invalid'],
    'duplicate key' => [[brandEntry(), brandEntry(['name' => 'Autre'])], 'brand 2 (brands.delice): brand.key.duplicate'],
    'missing name' => [[brandEntry(['name' => ' '])], 'brand 1 (brands.delice): brand.name.missing'],
    'name too long' => [[brandEntry(['name' => str_repeat('a', 81)])], 'brand 1 (brands.delice): brand.name.too_long'],
    'spelling too long' => [[brandEntry(['spellings' => [str_repeat('a', 81)]])], 'brand 1 (brands.delice): brand.spelling.too_long'],
    'name taken in the file' => [[brandEntry(), brandEntry(['key' => 'brands.other', 'name' => 'delice'])], 'brand 2 (brands.other): brand.name_taken'],
    'name taken by a stored brand' => [[brandEntry(['name' => 'stored'])], 'brand 1 (brands.delice): brand.name_taken'],
]);

it('stops on an entry naming a brand in neither place', function () {
    $before = CatalogFiles::snapshot();

    CatalogFiles::load($this, [CatalogFiles::entry('products.x', ['brand' => 'brands.nobody'])], [brandEntry()])
        ->expectsOutputToContain('entry 1 (products.x): brand.unknown')
        ->assertFailed();

    expect(CatalogFiles::snapshot())->toBe($before);
});
