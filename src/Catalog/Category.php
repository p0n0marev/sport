<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class Category
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $parentId,
        public bool $hidden,
        public ?Promotion $promotion,
    ) {
    }
}
