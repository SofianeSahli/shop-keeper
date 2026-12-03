<?php

use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Catalog\Tests\Support\CatalogScenario;
use Illuminate\Support\Str;

function productAction(object $test, ShopProduct|string $product, string $action, ?string $token = null)
{
    app('auth')->forgetGuards();
    $id = $product instanceof ShopProduct ? $product->uuid() : $product;

    return $test->withToken($token ?? $test->token)->postJson("/api/v1/products/{$id}/{$action}");
}

beforeEach(function () {
    ['shop' => $this->shop, 'token' => $this->token] = CatalogScenario::merchantWithShop();
    $this->product = CatalogScenario::shopProduct($this->shop, ['name' => 'Pain rond', 'sale_price' => 300]);
});

it('removes a product from sale, hides it from the list and never deletes it', function () {
    productAction($this, $this->product, 'remove')
        ->assertOk()
        ->assertJsonPath('data.id', $this->product->uuid())
        ->assertJsonPath('data.removed_at', fn ($value) => $value !== null);

    $this->withToken($this->token)->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data');
    $this->withToken($this->token)->getJson('/api/v1/products?removed=true')->assertOk()->assertJsonCount(1, 'data');
    $this->withToken($this->token)->getJson("/api/v1/products/{$this->product->uuid()}")
        ->assertOk()
        ->assertJsonPath('data.removed_at', fn ($value) => $value !== null);
    expect(ShopProduct::query()->count())->toBe(1);
});

it('lists only products on sale unless removed products are asked for', function () {
    $other = CatalogScenario::shopProduct($this->shop, ['name' => 'Lait']);
    productAction($this, $this->product, 'remove')->assertOk();

    $onSale = $this->withToken($this->token)->getJson('/api/v1/products')->assertOk()->json('data.*.id');
    $removed = $this->withToken($this->token)->getJson('/api/v1/products?removed=true')->assertOk()->json('data.*.id');

    expect($onSale)->toBe([$other->uuid()]);
    expect($removed)->toBe([$this->product->uuid()]);
});

it('puts a product back with the same id, name, prices and catalog link', function () {
    $catalogProduct = CatalogScenario::tomatoes();
    $linked = CatalogScenario::linkedShopProduct($this->shop, $catalogProduct, ['name' => 'Tomates', 'sale_price' => 1500, 'purchase_price' => 900]);
    productAction($this, $linked, 'remove')->assertOk();

    productAction($this, $linked, 'restore')
        ->assertOk()
        ->assertJsonPath('data.removed_at', null);

    $restored = $linked->fresh();
    expect($restored->name)->toBe('Tomates');
    expect($restored->sale_price)->toBe(1500);
    expect($restored->purchase_price)->toBe(900);
    expect($restored->global_product_id)->toBe($catalogProduct->id);
    CatalogScenario::assertLinkedShopsCountsAreExact();
});

it('changes nothing when removing twice or restoring a product on sale', function () {
    $linked = CatalogScenario::linkedShopProduct($this->shop, GlobalProduct::factory()->pending()->create());

    productAction($this, $linked, 'restore')->assertOk()->assertJsonPath('data.removed_at', null);
    productAction($this, $linked, 'remove')->assertOk();
    $removedAt = $linked->fresh()->removed_at;
    productAction($this, $linked, 'remove')->assertOk();

    expect($linked->fresh()->removed_at->equalTo($removedAt))->toBeTrue();
    CatalogScenario::assertLinkedShopsCountsAreExact();
});

it('refuses a change of a removed product', function () {
    productAction($this, $this->product, 'remove')->assertOk();

    $this->withToken($this->token)->patchJson("/api/v1/products/{$this->product->uuid()}", ['sale_price' => 500])
        ->assertStatus(409)
        ->assertExactJson(['error' => ['code' => 'product.removed']]);
});

it('answers product.not_found for another shops product and an unknown id', function (string $action) {
    ['shop' => $otherShop] = CatalogScenario::merchantWithShop();
    $foreign = CatalogScenario::shopProduct($otherShop);

    productAction($this, $foreign, $action)
        ->assertStatus(404)
        ->assertExactJson(['error' => ['code' => 'product.not_found']]);
    productAction($this, (string) Str::uuid7(), $action)->assertStatus(404);
    expect($foreign->fresh()->removed_at)->toBeNull();
})->with(['remove', 'restore']);

it('refuses a wrong removed filter', function () {
    $this->withToken($this->token)->getJson('/api/v1/products?removed=maybe')
        ->assertStatus(422)
        ->assertJsonPath('error.fields', ['removed' => ['removed.invalid']]);
});

it('refuses a request with no session or no shop', function (string $action) {
    $this->postJson("/api/v1/products/{$this->product->uuid()}/{$action}")
        ->assertStatus(401)
        ->assertExactJson(['error' => ['code' => 'auth.unauthenticated']]);

    productAction($this, $this->product, $action, CatalogScenario::tokenOfMerchantWithoutShop())
        ->assertStatus(403)
        ->assertExactJson(['error' => ['code' => 'shop.required']]);
})->with(['remove', 'restore']);
