<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class Product
{
    /**
     * @param list<string> $categoryIds
     */
    public function __construct(
        public string $id,
        public string $name,
        public int $price,
        public array $categoryIds,
        public string $legalEntityId,
        public bool $purchasable,
    ) {
    }
}
