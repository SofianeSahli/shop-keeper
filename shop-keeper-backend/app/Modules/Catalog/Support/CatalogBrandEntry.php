<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Brand;

final readonly class CatalogBrandEntry
{
    public const SPELLING_MAX_LENGTH = 80;

    /**
     * @param  list<string>  $spellings
     */
    private function __construct(
        public string $key,
        public string $name,
        public string $compared,
        public array $spellings,
    ) {}

    public static function fromArray(mixed $entry): self
    {
        if (! is_array($entry)) {
            throw new CatalogFileError('brands_file.invalid');
        }

        $key = self::key($entry['key'] ?? null);
        $name = self::name($entry['name'] ?? null);
        $spellings = self::spellings($entry['spellings'] ?? []);
        $compared = NameComparison::compared($name);

        return new self($key, $name, $compared, $spellings);
    }

    public static function keyOf(mixed $entry): ?string
    {
        return is_array($entry) && is_string($entry['key'] ?? null) ? $entry['key'] : null;
    }

    private static function key(mixed $key): string
    {
        if (! is_string($key) || strlen($key) > Brand::KEY_MAX_LENGTH || preg_match(Brand::KEY_PATTERN, $key) !== 1) {
            throw new CatalogFileError('brand.key.invalid');
        }

        return $key;
    }

    private static function name(mixed $name): string
    {
        $trimmedName = is_string($name) ? trim($name) : '';

        if ($trimmedName === '') {
            throw new CatalogFileError('brand.name.missing');
        }

        if (mb_strlen($trimmedName) > Brand::NAME_MAX_LENGTH) {
            throw new CatalogFileError('brand.name.too_long');
        }

        return $trimmedName;
    }

    /**
     * @return list<string>
     */
    private static function spellings(mixed $spellings): array
    {
        if (! is_array($spellings) || ! array_is_list($spellings)) {
            throw new CatalogFileError('brands_file.invalid');
        }

        return array_map(self::spelling(...), $spellings);
    }

    private static function spelling(mixed $spelling): string
    {
        $trimmedSpelling = is_string($spelling) ? trim($spelling) : '';

        if ($trimmedSpelling === '') {
            throw new CatalogFileError('brands_file.invalid');
        }

        if (mb_strlen($trimmedSpelling) > self::SPELLING_MAX_LENGTH) {
            throw new CatalogFileError('brand.spelling.too_long');
        }

        return $trimmedSpelling;
    }
}
