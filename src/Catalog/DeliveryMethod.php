<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class DeliveryMethod
{
    public function __construct(
        public string $id,
        public int $price,
        public bool $canBeFree,
    ) {
    }
}
