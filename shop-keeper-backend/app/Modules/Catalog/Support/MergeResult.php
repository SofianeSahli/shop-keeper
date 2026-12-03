<?php

namespace App\Modules\Catalog\Support;

final readonly class MergeResult
{
    public function __construct(
        public int $fromId,
        public int $intoId,
        public bool $barcodeMoved,
        public int $relinked,
        public int $unlinked,
        public int $namesSynced,
    ) {}
}
