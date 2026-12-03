<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\database\factories\BrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name', 'compared', 'spellings'])]
class Brand extends Model
{
    use HasFactory;

    public const KEY_PATTERN = '/^brands\.[a-z0-9_]+$/';

    public const KEY_MAX_LENGTH = 100;

    public const NAME_MAX_LENGTH = 80;

    public function globalProducts(): HasMany
    {
        return $this->hasMany(GlobalProduct::class);
    }

    protected function casts(): array
    {
        return ['spellings' => 'array'];
    }

    protected static function newFactory(): BrandFactory
    {
        return BrandFactory::new();
    }
}
