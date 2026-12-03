<?php

namespace App\Modules\Catalog\Support;

final readonly class PendingEntry
{
    /**
     * @param  list<string>  $namesGiven
     */
    public function __construct(
        public int $id,
        public string $barcode,
        public int $shopsCount,
        public string $firstAddedDate,
        public ?string $typedName,
        public ?string $typedLanguage,
        public array $namesGiven,
    ) {}
}
