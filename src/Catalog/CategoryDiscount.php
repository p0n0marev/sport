<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class CategoryDiscount
{
    public function __construct(
        public string $categoryId,
        public int $percent,
    ) {
    }
}
