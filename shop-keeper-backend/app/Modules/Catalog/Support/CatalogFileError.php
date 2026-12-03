<?php

namespace App\Modules\Catalog\Support;

use RuntimeException;

final class CatalogFileError extends RuntimeException
{
    public const ENTRY = 'entry';

    public const BRAND = 'brand';

    public function __construct(
        public readonly string $reason,
        public readonly ?int $position = null,
        public readonly ?string $key = null,
        public readonly string $subject = self::ENTRY,
    ) {
        parent::__construct($reason);
    }

    public function at(int $position, ?string $key, string $subject = self::ENTRY): self
    {
        return new self($this->reason, $position, $key, $subject);
    }

    public function describe(): string
    {
        return $this->position === null
            ? $this->reason
            : sprintf('%s %d (%s): %s', $this->subject, $this->position, $this->key ?? '?', $this->reason);
    }
}
