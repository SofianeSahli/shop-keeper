<?php

namespace App\Modules\Catalog\Models;

enum CatalogChangeAction: string
{
    case Check = 'check';
    case Correct = 'correct';
    case Merge = 'merge';
    case BrandCreate = 'brand_create';
    case BrandRename = 'brand_rename';
}
