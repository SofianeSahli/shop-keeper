<?php

namespace App\Modules\Catalog\database\factories;

use App\Modules\Catalog\Models\CatalogLanguage;
use App\Modules\Catalog\Models\ShopProduct;
use App\Modules\Shops\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ShopProductFactory extends Factory
{
    protected $model = ShopProduct::class;

    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'shop_id' => Shop::factory(),
            'global_product_id' => null,
            'name' => fake()->unique()->regexify('[A-Z][a-z]{9} [a-z]{8}'),
            'name_language' => CatalogLanguage::French->value,
            'sale_price' => fake()->numberBetween(100, 50000),
            'purchase_price' => null,
        ];
    }

    public function removed(): self
    {
        return $this->state(fn (): array => ['removed_at' => now()]);
    }

    public function carryingCatalogName(): self
    {
        return $this->state(fn (): array => ['name_from_catalog' => true]);
    }
}
