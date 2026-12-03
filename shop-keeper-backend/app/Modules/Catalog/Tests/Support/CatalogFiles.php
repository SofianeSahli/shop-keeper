<?php

namespace App\Modules\Catalog\Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;

final class CatalogFiles
{
    public const DIRECTORY = 'storage/framework/testing/catalogs';

    public static function write(array|string $contents): string
    {
        $text = is_string($contents) ? $contents : json_encode($contents, JSON_UNESCAPED_UNICODE);
        $directory = base_path(self::DIRECTORY);

        if (! is_dir($directory)) {
            mkdir($directory, recursive: true);
        }

        $hash = md5($text);
        $path = self::DIRECTORY.'/'.$hash.'.json';
        file_put_contents(base_path($path), $text);

        return $path;
    }

    public static function load(object $test, array|string $entries, array|string $brands = []): PendingCommand
    {
        $productsPath = self::write($entries);
        $brandsPath = self::write($brands);

        return $test->artisan('catalog:load', ['file' => $productsPath, '--brands' => $brandsPath]);
    }

    public static function loadQuietly(array|string $entries, array|string $brands = []): int
    {
        $productsPath = self::write($entries);
        $brandsPath = self::write($brands);

        return Artisan::call('catalog:load', ['file' => $productsPath, '--brands' => $brandsPath]);
    }

    /**
     * @return array{0: int, 1: string}
     */
    public static function run(string $command, array $parameters = []): array
    {
        $exitCode = Artisan::call($command, $parameters);

        return [$exitCode, Artisan::output()];
    }

    public static function clean(): void
    {
        $files = glob(base_path(self::DIRECTORY).'/*.json') ?: [];
        array_map(unlink(...), $files);
    }

    public static function entry(string $key, array $overrides = []): array
    {
        return ['key' => $key, 'names' => ['fr' => 'Nom', 'ar' => 'اسم', 'en' => 'Name'], ...$overrides];
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function snapshot(): array
    {
        $tables = ['global_products', 'global_product_names', 'global_product_terms', 'brands', 'catalog_changes', 'shop_products'];
        $snapshot = [];

        foreach ($tables as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $snapshot;
    }
}
