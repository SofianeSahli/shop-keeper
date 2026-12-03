<?php

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Actions\ListPendingProducts;
use App\Modules\Catalog\Support\InvalidCommandInput;
use App\Modules\Catalog\Support\PendingEntry;
use Illuminate\Console\Command;

final class PendingCatalogCommand extends Command
{
    public const MIN_LIMIT = 1;

    public const MAX_LIMIT = 100;

    public const DEFAULT_LIMIT = 50;

    protected $signature = 'catalog:pending {--limit=50 : Products per page, 1 to 100} {--cursor= : Cursor printed by the previous page}';

    protected $description = 'List the catalog products waiting to be checked, most used first';

    public function handle(ListPendingProducts $listPendingProducts): int
    {
        try {
            $limit = $this->limit();
            $cursor = $this->option('cursor');
            $page = $listPendingProducts->handle($limit, $cursor === '' ? null : $cursor);
        } catch (InvalidCommandInput $error) {
            $this->error('Nothing changed. '.$error->reason);

            return self::FAILURE;
        }

        if ($page->entries === []) {
            $this->info('No product waiting to be checked.');

            return self::SUCCESS;
        }

        foreach ($page->entries as $entry) {
            $this->printEntry($entry);
        }

        if ($page->nextCursor !== null) {
            $this->line('Next page: php artisan catalog:pending --cursor='.$page->nextCursor);
        }

        return self::SUCCESS;
    }

    private function limit(): int
    {
        $limit = (string) $this->option('limit');
        $isNumber = ctype_digit($limit);

        if (! $isNumber || (int) $limit < self::MIN_LIMIT || (int) $limit > self::MAX_LIMIT) {
            throw new InvalidCommandInput('limit.invalid');
        }

        return (int) $limit;
    }

    private function printEntry(PendingEntry $entry): void
    {
        $shops = $entry->shopsCount === 1 ? '1 shop' : $entry->shopsCount.' shops';
        $namesGiven = implode(' | ', $entry->namesGiven);

        $this->line(sprintf('#%d  %s  %s  first added %s', $entry->id, $entry->barcode, $shops, $entry->firstAddedDate));
        $this->line(sprintf('     typed (%s): %s', $entry->typedLanguage, $entry->typedName));
        $this->line('     names given: '.$namesGiven);
    }
}
