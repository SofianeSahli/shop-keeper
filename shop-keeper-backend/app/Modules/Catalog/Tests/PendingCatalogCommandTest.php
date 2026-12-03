<?php

use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Tests\Support\CatalogFiles;
use App\Modules\Catalog\Tests\Support\CatalogScenario;

function pendingWithShops(array $names, array $attributes = []): GlobalProduct
{
    $pending = GlobalProduct::factory()->pending('Typed first')->state($attributes)->create();

    foreach ($names as $name) {
        ['shop' => $shop] = CatalogScenario::merchantWithShop();
        CatalogScenario::linkedShopProduct($shop, $pending, ['name' => $name]);
    }

    return $pending;
}

it('lists the most used product first, with the names shops gave and no shop data', function () {
    ['shop' => $secretShop] = CatalogScenario::merchantWithShop();
    $lonely = GlobalProduct::factory()->pending('Lonely typed')->create();
    CatalogScenario::linkedShopProduct($secretShop, $lonely, ['name' => 'Lonely name']);
    $popular = pendingWithShops(['Biscuit du quartier', 'Choco', 'biscuits quartier']);

    [$exitCode, $output] = CatalogFiles::run('catalog:pending');

    expect($exitCode)->toBe(0);
    expect(strpos($output, $popular->barcode))->toBeLessThan(strpos($output, $lonely->barcode));
    expect($output)->toContain('3 shops', '1 shop', 'typed (fr): Typed first', 'names given: Biscuit du quartier | Choco');
    expect($output)->not->toContain($secretShop->name)->not->toContain((string) $secretShop->city);
    expect($output)->not->toContain('Next page');
});

it('breaks ties by oldest first and pages without overlap', function () {
    $oldest = pendingWithShops(['A'], ['created_at' => now()->subDays(3)]);
    $middle = pendingWithShops(['B'], ['created_at' => now()->subDays(2)]);
    $newest = pendingWithShops(['C'], ['created_at' => now()->subDay()]);

    [, $firstPage] = CatalogFiles::run('catalog:pending', ['--limit' => 2]);

    expect($firstPage)->toContain($oldest->barcode, $middle->barcode)->not->toContain($newest->barcode);
    expect($firstPage)->toContain('Next page: php artisan catalog:pending --cursor=');
    preg_match('/--cursor=(\S+)/', $firstPage, $found);

    [, $secondPage] = CatalogFiles::run('catalog:pending', ['--limit' => 2, '--cursor' => $found[1]]);

    expect($secondPage)->toContain($newest->barcode)->not->toContain($oldest->barcode)->not->toContain('Next page');
});

it('leaves checked, merged and removed names out of the queue', function () {
    GlobalProduct::factory()->create();
    GlobalProduct::factory()->merged()->create();
    $pending = pendingWithShops(['Kept name']);
    ['shop' => $shop] = CatalogScenario::merchantWithShop();
    CatalogScenario::linkedShopProduct($shop, $pending, ['name' => 'Removed name', 'removed_at' => now()]);

    [, $output] = CatalogFiles::run('catalog:pending');

    expect($output)->toContain($pending->barcode, 'Kept name')->not->toContain('Removed name');
    expect(substr_count($output, 'typed ('))->toBe(1);
});

it('says when nothing is waiting', function () {
    [$exitCode, $output] = CatalogFiles::run('catalog:pending');

    expect($exitCode)->toBe(0);
    expect($output)->toContain('No product waiting to be checked.');
});

it('refuses a wrong limit or cursor and prints no queue', function (array $options, string $reason) {
    $pending = pendingWithShops(['Name']);

    [$exitCode, $output] = CatalogFiles::run('catalog:pending', $options);

    expect($exitCode)->not->toBe(0);
    expect($output)->toContain("Nothing changed. {$reason}")->not->toContain($pending->barcode);
})->with([
    'zero' => [['--limit' => '0'], 'limit.invalid'],
    'too high' => [['--limit' => '101'], 'limit.invalid'],
    'text' => [['--limit' => 'abc'], 'limit.invalid'],
    'cursor' => [['--cursor' => 'nonsense'], 'cursor.invalid'],
]);
