<?php

use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

afterEach(fn () => CatalogFiles::clean());

function shopLinkedTo(GlobalProduct $product, array $attributes): ShopProduct
{
    ['shop' => $shop] = CatalogScenario::merchantWithShop();

    return CatalogScenario::linkedShopProduct($shop, $product, $attributes);
}

it('gives every linked shop product the catalog name in its own language after a check', function () {
    $pending = GlobalProduct::factory()->pending()->create();
    $french = shopLinkedTo($pending, ['name' => 'Biscuit', 'name_language' => 'fr', 'sale_price' => 400]);
    $arabic = shopLinkedTo($pending, ['name' => 'بسكويت', 'name_language' => 'ar', 'sale_price' => 500]);
    $english = shopLinkedTo($pending, ['name' => 'Cookie', 'name_language' => 'en', 'sale_price' => 600]);

    CatalogFiles::load($this, [CatalogFiles::entry('products.checked', [
        'barcode' => $pending->barcode,
        'names' => ['fr' => 'Biscuit exemple', 'ar' => 'بسكويت مثال', 'en' => 'Example biscuit'],
    ])])->expectsOutputToContain('3 shop product names synced')->assertSuccessful();

    expect($french->fresh()->name)->toBe('Biscuit exemple');
    expect($arabic->fresh()->name)->toBe('بسكويت مثال');
    expect($english->fresh()->name)->toBe('Example biscuit');
    expect([$french->fresh()->identity_key, $arabic->fresh()->identity_key, $english->fresh()->identity_key])->each->toBeNull();
    expect($french->fresh()->name_from_catalog)->toBeTrue();
    expect([$french->fresh()->sale_price, $arabic->fresh()->sale_price, $english->fresh()->sale_price])->toBe([400, 500, 600]);
});

it('follows a correction of the catalog name', function () {
    $pending = GlobalProduct::factory()->pending()->create();
    $linked = shopLinkedTo($pending, ['name' => 'Biscuit', 'name_language' => 'fr']);
    $entry = CatalogFiles::entry('products.checked', ['barcode' => $pending->barcode, 'names' => ['fr' => 'Biscuit exemple', 'ar' => 'ب', 'en' => 'C']]);
    CatalogFiles::load($this, [$entry])->assertSuccessful();

    $entry['names']['fr'] = 'Biscuit corrigé';
    CatalogFiles::load($this, [$entry])->assertSuccessful();

    expect($linked->fresh()->name)->toBe('Biscuit corrigé');
    expect($linked->fresh()->compared_name)->toBe('biscuit corrige');
});

it('never changes the names merchants chose for loose products', function () {
    $loose = GlobalProduct::factory()->state(['translation_key' => 'products.tomato'])->named('Tomate', 'طماطم', 'Tomato')->create();
    $linked = shopLinkedTo($loose, ['name' => 'Tomates du marché']);

    CatalogFiles::load($this, [CatalogFiles::entry('products.tomato', ['names' => ['fr' => 'Tomate ronde', 'ar' => 'طماطم', 'en' => 'Tomato']])])->assertSuccessful();

    expect($linked->fresh()->name)->toBe('Tomates du marché');
    expect($linked->fresh()->name_from_catalog)->toBeFalse();
});

it('keeps the names of products already linked when a pending barcode is merged into a checked product', function () {
    $checked = GlobalProduct::factory()->state(['translation_key' => 'products.tomato'])->named('Tomate', 'طماطم', 'Tomato')->create();
    $pending = GlobalProduct::factory()->pending()->create();
    $alreadyLinked = shopLinkedTo($checked, ['name' => 'Tomates du marché']);
    $moved = shopLinkedTo($pending, ['name' => 'Biscuit', 'name_language' => 'ar', 'sale_price' => 750]);

    [$exitCode] = CatalogFiles::run('catalog:merge', ['from' => $pending->id, 'into' => $checked->id, '--yes' => true]);

    expect($exitCode)->toBe(0);
    expect($moved->fresh()->name)->toBe('طماطم');
    expect($moved->fresh()->name_from_catalog)->toBeTrue();
    expect($moved->fresh()->sale_price)->toBe(750);
    expect($alreadyLinked->fresh()->name)->toBe('Tomates du marché');
    expect($alreadyLinked->fresh()->name_from_catalog)->toBeFalse();
});

it('makes linked shops follow a merge into a checked barcoded product', function () {
    $source = GlobalProduct::factory()->withBarcode()->state(['translation_key' => 'products.old'])->named('Vieux', 'قديم', 'Old')->create();
    $target = GlobalProduct::factory()->state(['translation_key' => 'products.new'])->named('Nouveau', 'جديد', 'New')->create();
    $carrying = shopLinkedTo($source, ['name' => 'Vieux', 'name_from_catalog' => true, 'name_language' => 'fr']);

    CatalogFiles::run('catalog:merge', ['from' => $source->id, 'into' => $target->id, '--yes' => true]);

    expect($carrying->fresh()->global_product_id)->toBe($target->id);
    expect($carrying->fresh()->name)->toBe('Nouveau');
});
