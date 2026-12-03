<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\FormatUnit;

final readonly class Format
{
    public const MIN_QUANTITY = 1;

    public const MAX_QUANTITY = 1_000_000;

    public const INVALID = 'format.invalid';

    private function __construct(
        public int $quantity,
        public FormatUnit $unit,
    ) {}

    public static function fromArray(mixed $format): ?self
    {
        if ($format === null) {
            return null;
        }

        if (! is_array($format) || ! isset($format['quantity'], $format['unit'])) {
            throw new CatalogFileError(self::INVALID);
        }

        $quantity = $format['quantity'];
        $unit = is_string($format['unit']) ? FormatUnit::tryFrom($format['unit']) : null;

        if (! is_int($quantity) || $quantity < self::MIN_QUANTITY || $quantity > self::MAX_QUANTITY || $unit === null) {
            throw new CatalogFileError(self::INVALID);
        }

        return new self($quantity, $unit);
    }

    public function sameAs(?int $quantity, ?FormatUnit $unit): bool
    {
        return $this->quantity === $quantity && $this->unit === $unit;
    }
}
