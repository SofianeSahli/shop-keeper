<?php

namespace App\Modules\Catalog\Support;

final readonly class PendingPage
{
    /**
     * @param  list<PendingEntry>  $entries
     */
    public function __construct(
        public array $entries,
        public ?string $nextCursor,
    ) {}
}
