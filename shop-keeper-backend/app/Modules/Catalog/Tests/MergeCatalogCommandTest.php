<?php

use App\Modules\Catalog\Models\CatalogChange;
use App\Modules\Catalog\Models\CatalogStatus;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

function mergeCommand(GlobalProduct|int $from, GlobalProduct|int $into, array $options = ['--yes' => true]): array
{
    $fromId = $from instanceof GlobalProduct ? $from->id : $from;
    $intoId = $into instanceof GlobalProduct ? $into->id : $into;

    return CatalogFiles::run('catalog:merge', ['from' => $fromId, 'into' => $intoId, ...$options]);
}

beforeEach(function () {
    $this->checkedWithoutBarcode = GlobalProduct::factory()->state(['translation_key' => 'products.tomato'])->named('Tomate', 'طماطم', 'Tomato')->create();
});

it('moves the barcode and the shops to the product that stays', function () {
    $pending = GlobalProduct::factory()->pending('Typed')->create();
    ['shop' => $shopA, 'token' => $token] = CatalogScenario::merchantWithShop();
    ['shop' => $shopB] = CatalogScenario::merchantWithShop();
    $onSourceOnly = CatalogScenario::linkedShopProduct($shopA, $pending, ['name' => 'Tomates du marché', 'sale_price' => 900]);
    CatalogScenario::linkedShopProduct($shopB, $this->checkedWithoutBarcode, ['name' => 'Tomate B']);

    [$exitCode, $output] = mergeCommand($pending, $this->checkedWithoutBarcode);

    expect($exitCode)->toBe(0);
    expect($output)->toContain("Merged {$pending->id} into {$this->checkedWithoutBarcode->id}: barcode moved, 1 shop products relinked, 0 unlinked");
    $source = $pending->fresh();
    expect($source->status)->toBe(CatalogStatus::Merged);
    expect($source->merged_into_id)->toBe($this->checkedWithoutBarcode->id);
    expect($source->barcode)->toBeNull();
    expect($source->terms()->count())->toBe(0);
    expect($this->checkedWithoutBarcode->fresh()->barcode)->toBe($pending->barcode);
    expect($onSourceOnly->fresh()->global_product_id)->toBe($this->checkedWithoutBarcode->id);
    expect($onSourceOnly->fresh()->sale_price)->toBe(900);
    CatalogScenario::assertLinkedShopsCountsAreExact();

    $this->withToken($token)->getJson("/api/v1/catalog/barcodes/{$pending->barcode}")
        ->assertOk()
        ->assertJsonPath('data.catalog_product.id', $this->checkedWithoutBarcode->id);

    $change = CatalogChange::query()->sole();
    expect($change->source)->toBe('catalog:merge');
    expect($change->action->value)->toBe('merge');
    expect($change->details['merged_into_id'])->toBe($this->checkedWithoutBarcode->id);
});

it('unlinks the product of a shop that is on both and keeps its name and prices', function () {
    $pending = GlobalProduct::factory()->pending()->create();
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    $onSource = CatalogScenario::linkedShopProduct($shop, $pending, ['name' => 'Biscuit', 'sale_price' => 700]);
    $onTarget = CatalogScenario::linkedShopProduct($shop, $this->checkedWithoutBarcode, ['name' => 'Tomate']);

    [$exitCode, $output] = mergeCommand($pending, $this->checkedWithoutBarcode);

    expect($exitCode)->toBe(0);
    expect($output)->toContain('0 shop products relinked, 1 unlinked');
    $kept = $onSource->fresh();
    expect($kept->global_product_id)->toBeNull();
    expect($kept->name)->toBe('Biscuit');
    expect($kept->sale_price)->toBe(700);
    expect($onTarget->fresh()->global_product_id)->toBe($this->checkedWithoutBarcode->id);
    CatalogScenario::assertLinkedShopsCountsAreExact();
});

it('keeps products removed by their shop removed', function () {
    $pending = GlobalProduct::factory()->pending()->create();
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    $removed = CatalogScenario::linkedShopProduct($shop, $pending, ['removed_at' => now()]);

    mergeCommand($pending, $this->checkedWithoutBarcode);

    expect($removed->fresh()->removed_at)->not->toBeNull();
    expect($removed->fresh()->global_product_id)->toBe($this->checkedWithoutBarcode->id);
    CatalogScenario::assertLinkedShopsCountsAreExact();
});

it('merges after a yes answer', function () {
    $pending = GlobalProduct::factory()->pending()->create();

    $this->artisan('catalog:merge', ['from' => $pending->id, 'into' => $this->checkedWithoutBarcode->id])
        ->expectsConfirmation('Merge these products? This cannot be undone.', 'yes')
        ->assertSuccessful();

    expect($pending->fresh()->status)->toBe(CatalogStatus::Merged);
});

it('refuses and changes nothing', function (string $case, string $reason) {
    $pending = GlobalProduct::factory()->pending()->create();
    $otherPending = GlobalProduct::factory()->pending()->create();
    $barcoded = GlobalProduct::factory()->withBarcode()->state(['translation_key' => 'products.barcoded'])->named('A', 'ب', 'C')->create();
    $merged = GlobalProduct::factory()->merged($this->checkedWithoutBarcode)->create();
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    CatalogScenario::linkedShopProduct($shop, $pending);
    $before = CatalogFiles::snapshot();

    [$exitCode, $output] = match ($case) {
        'same' => mergeCommand($pending, $pending),
        'merged source' => mergeCommand($merged, $this->checkedWithoutBarcode),
        'merged target' => mergeCommand($pending, $merged),
        'checked into pending' => mergeCommand($this->checkedWithoutBarcode, $pending),
        'two barcodes' => mergeCommand($pending, $barcoded),
        'two pending' => mergeCommand($pending, $otherPending),
        'unknown source' => mergeCommand(999_999, $this->checkedWithoutBarcode),
        'unknown target' => mergeCommand($pending, 999_999),
        'zero id' => CatalogFiles::run('catalog:merge', ['from' => '0', 'into' => (string) $pending->id, '--yes' => true]),
        'no confirmation' => mergeCommand($pending, $this->checkedWithoutBarcode, ['--no-interaction' => true]),
    };

    expect($exitCode)->not->toBe(0);
    expect($output)->toContain("Nothing changed. {$reason}");
    expect(CatalogFiles::snapshot())->toBe($before);
})->with([
    ['same', 'merge.same_product'],
    ['merged source', 'catalog_product.merged'],
    ['merged target', 'catalog_product.merged'],
    ['checked into pending', 'merge.checked_into_pending'],
    ['two barcodes', 'merge.both_have_barcodes'],
    ['two pending', 'merge.both_have_barcodes'],
    ['unknown source', 'catalog_product.not_found'],
    ['unknown target', 'catalog_product.not_found'],
    ['zero id', 'id.invalid'],
    ['no confirmation', 'merge.cancelled'],
]);

it('refuses an id that is not a number', function () {
    $before = CatalogFiles::snapshot();

    [$exitCode, $output] = CatalogFiles::run('catalog:merge', ['from' => 'abc', 'into' => (string) $this->checkedWithoutBarcode->id, '--yes' => true]);

    expect($exitCode)->not->toBe(0);
    expect($output)->toContain('Nothing changed. id.invalid');
    expect(CatalogFiles::snapshot())->toBe($before);
});

it('prints counts and ids only', function () {
    $pending = GlobalProduct::factory()->pending('Secret typed')->create();
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    CatalogScenario::linkedShopProduct($shop, $pending, ['name' => 'Secret shop name']);

    [, $output] = mergeCommand($pending, $this->checkedWithoutBarcode);

    expect($output)->not->toContain('Secret')->not->toContain($shop->name);
});
