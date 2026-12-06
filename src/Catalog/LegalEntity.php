<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class LegalEntity
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
