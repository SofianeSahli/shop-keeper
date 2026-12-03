<?php

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Actions\LoadCatalogFile;
use App\Modules\Catalog\Support\CatalogFileError;
use Illuminate\Console\Command;

final class LoadCatalogCommand extends Command
{
    public const DEFAULT_FILE = 'app/Modules/Catalog/database/catalog/products.json';

    public const DEFAULT_BRANDS_FILE = 'app/Modules/Catalog/database/catalog/brands.json';

    protected $signature = 'catalog:load
        {file? : Path of the catalog file, from the project root}
        {--brands= : Path of the brands file, from the project root}';

    protected $description = 'Load the shared product catalog and its brands from their JSON files';

    public function handle(LoadCatalogFile $loadCatalogFile): int
    {
        $file = $this->argument('file') ?? self::DEFAULT_FILE;
        $brandsFile = $this->option('brands') ?? self::DEFAULT_BRANDS_FILE;
        $path = base_path($file);
        $brandsPath = base_path($brandsFile);

        try {
            $result = $loadCatalogFile->handle($path, $brandsPath);
        } catch (CatalogFileError $error) {
            $errorDescription = $error->describe();
            $this->error('Catalog not loaded, nothing changed. '.$errorDescription);

            return self::FAILURE;
        }

        $summary = sprintf(
            'Catalog loaded: %d added, %d updated, %d unchanged; brands: %d added, %d updated; %d shop product names synced.',
            $result->added,
            $result->updated,
            $result->unchanged,
            $result->brandsAdded,
            $result->brandsUpdated,
            $result->namesSynced,
        );
        $this->info($summary);

        return self::SUCCESS;
    }
}
