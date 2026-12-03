<?php

namespace App\Modules\Catalog\Support;

use RuntimeException;

final class InvalidCommandInput extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
