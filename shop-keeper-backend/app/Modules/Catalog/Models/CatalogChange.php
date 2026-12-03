<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['source', 'action', 'global_product_id', 'brand_id', 'details'])]
class CatalogChange extends Model
{
    public const SOURCE_LOAD = 'catalog:load';

    public const SOURCE_MERGE = 'catalog:merge';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'action' => CatalogChangeAction::class,
            'details' => 'array',
        ];
    }
}
