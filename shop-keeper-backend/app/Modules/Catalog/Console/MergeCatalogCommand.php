<?php

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Actions\FindProductsToMerge;
use App\Modules\Catalog\Actions\MergeCatalogProducts;
use App\Modules\Catalog\Models\GlobalProduct;
use App\Modules\Catalog\Support\CatalogMergeError;
use App\Modules\Catalog\Support\InvalidCommandInput;
use Illuminate\Console\Command;

final class MergeCatalogCommand extends Command
{
    protected $signature = 'catalog:merge {from : Id of the catalog product merged away} {into : Id of the catalog product that stays} {--yes : Merge without asking}';

    protected $description = 'Merge one catalog product into another';

    public function handle(FindProductsToMerge $findProductsToMerge, MergeCatalogProducts $mergeCatalogProducts): int
    {
        try {
            $fromId = $this->idOf('from');
            $intoId = $this->idOf('into');
            $products = $findProductsToMerge->handle($fromId, $intoId);
            $this->describe('From', $products['from']);
            $this->describe('Into', $products['into']);
            $this->requireConfirmation();
            $result = $mergeCatalogProducts->handle($fromId, $intoId);
        } catch (InvalidCommandInput|CatalogMergeError $error) {
            $this->error('Nothing changed. '.$error->getMessage());

            return self::FAILURE;
        }

        $barcode = $result->barcodeMoved ? 'barcode moved' : 'no barcode to move';
        $this->info(sprintf(
            'Merged %d into %d: %s, %d shop products relinked, %d unlinked, %d names synced.',
            $result->fromId,
            $result->intoId,
            $barcode,
            $result->relinked,
            $result->unlinked,
            $result->namesSynced,
        ));

        return self::SUCCESS;
    }

    private function idOf(string $argument): int
    {
        $value = (string) $this->argument($argument);

        if (! ctype_digit($value) || (int) $value < 1) {
            throw new InvalidCommandInput('id.invalid');
        }

        return (int) $value;
    }

    private function describe(string $label, GlobalProduct $product): void
    {
        $this->line(sprintf(
            '%s #%d  %s  barcode %s  %s  %d shops',
            $label,
            $product->id,
            $product->translation_key,
            $product->barcode ?? '-',
            $product->status->value,
            $product->linked_shops_count,
        ));
    }

    private function requireConfirmation(): void
    {
        if ($this->option('yes')) {
            return;
        }

        $isInteractive = $this->input->isInteractive();

        if (! $isInteractive || ! $this->confirm('Merge these products? This cannot be undone.', false)) {
            throw new CatalogMergeError('merge.cancelled');
        }
    }
}
