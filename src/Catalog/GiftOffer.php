<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class GiftOffer
{
    public function __construct(
        public int $from,
        public string $productId,
    ) {
    }
}
