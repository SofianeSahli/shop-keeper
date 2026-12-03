<?php

namespace App\Modules\Catalog\database\factories;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Support\NameComparison;
use Illuminate\Database\Eloquent\Factories\Factory;

class BrandFactory extends Factory
{
    protected $model = Brand::class;

    public function definition(): array
    {
        $name = fake()->unique()->regexify('[A-Z][a-z]{9}');

        return [
            'key' => 'brands.'.fake()->unique()->regexify('[a-z]{12}'),
            'name' => $name,
            'compared' => NameComparison::compared($name),
            'spellings' => [],
        ];
    }

    public function named(string $name, array $spellings = []): self
    {
        $compared = NameComparison::compared($name);

        return $this->state(fn (): array => ['name' => $name, 'compared' => $compared, 'spellings' => $spellings]);
    }
}
