<?php

namespace App\Modules\Catalog\Models;

enum FormatUnit: string
{
    case Gram = 'g';
    case Kilogram = 'kg';
    case Milliliter = 'ml';
    case Liter = 'l';
    case Piece = 'piece';
}
