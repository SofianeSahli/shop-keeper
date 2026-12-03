<?php

use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\GlobalProductTerm;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;
use Illuminate\Support\Carbon;

afterEach(fn () => CatalogFiles::clean());

function checkedEntry(GlobalProduct $pending, array $overrides = []): array
{
    return CatalogFiles::entry('products.choco_biscuit', ['barcode' => $pending->barcode, ...$overrides]);
}

it('checks a pending barcode in place and records it', function () {
    $pending = GlobalProduct::factory()->pending('Typed by a shop')->create();
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    $linked = CatalogScenario::linkedShopProduct($shop, $pending, ['name' => 'Biscuit du coin', 'sale_price' => 1234]);

    CatalogFiles::load($this, [checkedEntry($pending)])
        ->expectsOutputToContain('0 added, 1 updated, 0 unchanged')
        ->assertSuccessful();

    $checked = $pending->fresh();
    expect($checked->status)->toBe(CatalogStatus::Verified);
    expect($checked->barcode)->toBe($pending->barcode);
    expect($checked->pending_name)->toBeNull();
    expect($checked->checked_at)->not->toBeNull();
    expect($linked->fresh()->global_product_id)->toBe($pending->id);
    expect($linked->fresh()->sale_price)->toBe(1234);

    $change = CatalogChange::query()->sole();
    expect($change->source)->toBe('catalog:load');
    expect($change->action->value)->toBe('check');
    expect($change->global_product_id)->toBe($pending->id);
    expect(json_encode($change->details))->not->toContain('Typed by a shop');
});

it('lets a shop that never had the barcode see the names after the check', function () {
    $pending = GlobalProduct::factory()->pending('Typed by a shop')->create();
    ['token' => $token] = CatalogScenario::merchantWithShop();

    CatalogFiles::load($this, [checkedEntry($pending)])->assertSuccessful();

    $this->withToken($token)->getJson("/api/v1/catalog/barcodes/{$pending->barcode}")
        ->assertOk()
        ->assertJsonPath('data.status', 'verified')
        ->assertJsonPath('data.catalog_product.names', ['fr' => 'Nom', 'ar' => 'اسم', 'en' => 'Name']);
});

it('corrects a checked product and rebuilds its terms', function () {
    CatalogFiles::load($this, [CatalogFiles::entry('products.tomato')])->assertSuccessful();

    CatalogFiles::load($this, [CatalogFiles::entry('products.tomato', [
        'names' => ['fr' => 'Tomate ronde', 'ar' => 'طماطم', 'en' => 'Tomato'],
        'spellings' => ['fr' => ['tomatina']],
        'format' => ['quantity' => 500, 'unit' => 'g'],
    ])])->expectsOutputToContain('0 added, 1 updated, 0 unchanged')->assertSuccessful();

    $product = GlobalProduct::query()->where('translation_key', 'products.tomato')->sole();
    expect($product->format_quantity)->toBe(500);
    expect($product->format_unit->value)->toBe('g');
    expect(GlobalProductTerm::query()->where('compared', 'tomatina')->exists())->toBeTrue();
    expect(CatalogChange::query()->sole()->action->value)->toBe('correct');
});

it('changes nothing and records nothing when the same file is loaded again', function () {
    $pending = GlobalProduct::factory()->pending()->create();
    $entries = [checkedEntry($pending), CatalogFiles::entry('products.other', ['format' => ['quantity' => 1, 'unit' => 'l']])];
    CatalogFiles::load($this, $entries)->assertSuccessful();
    $before = CatalogFiles::snapshot();
    Carbon::setTestNow(now()->addHour());

    CatalogFiles::load($this, $entries)
        ->expectsOutputToContain('0 added, 0 updated, 2 unchanged')
        ->assertSuccessful();

    expect(CatalogFiles::snapshot())->toBe($before);
});

it('stops on a wrong entry, says which one, and changes nothing', function (array $entries, string $expectedError) {
    $taken = GlobalProduct::factory()->state(['translation_key' => 'products.taken'])->named('A', 'ب', 'C')->create();
    GlobalProduct::factory()->merged($taken)->state(['translation_key' => 'products.gone'])->create();
    $before = CatalogFiles::snapshot();

    CatalogFiles::load($this, $entries)
        ->expectsOutputToContain($expectedError)
        ->assertFailed();

    expect(CatalogFiles::snapshot())->toBe($before);
})->with([
    'reserved key' => [[CatalogFiles::entry('products.barcode_6191234567897')], 'entry 1 (products.barcode_6191234567897): key.reserved'],
    'merged key' => [[CatalogFiles::entry('products.gone')], 'entry 1 (products.gone): key.merged'],
    'missing name' => [[CatalogFiles::entry('products.x', ['names' => ['fr' => 'a', 'en' => 'c']])], 'entry 1 (products.x): name.missing'],
    'unknown brand' => [[CatalogFiles::entry('products.x', ['brand' => 'brands.nobody'])], 'entry 1 (products.x): brand.unknown'],
    'decimal quantity' => [[CatalogFiles::entry('products.x', ['format' => ['quantity' => 1.5, 'unit' => 'l']])], 'entry 1 (products.x): format.invalid'],
    'zero quantity' => [[CatalogFiles::entry('products.x', ['format' => ['quantity' => 0, 'unit' => 'l']])], 'entry 1 (products.x): format.invalid'],
    'unknown unit' => [[CatalogFiles::entry('products.x', ['format' => ['quantity' => 1, 'unit' => 'oz']])], 'entry 1 (products.x): format.invalid'],
    'one field missing' => [[CatalogFiles::entry('products.x', ['format' => ['quantity' => 1]])], 'entry 1 (products.x): format.invalid'],
]);

it('prints counts only', function () {
    $pending = GlobalProduct::factory()->pending('Secret typed')->create();
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    CatalogScenario::linkedShopProduct($shop, $pending, ['name' => 'Secret shop name']);

    [$exitCode, $output] = CatalogFiles::run('catalog:load', [
        'file' => CatalogFiles::write([checkedEntry($pending)]),
        '--brands' => CatalogFiles::write([]),
    ]);

    expect($exitCode)->toBe(0);
    expect($output)->toContain('Catalog loaded: 0 added, 1 updated, 0 unchanged; brands: 0 added, 0 updated; 1 shop product names synced.');
    expect($output)->not->toContain('Secret');
});
