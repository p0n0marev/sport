<?php

declare(strict_types=1);

namespace App\Cart;

final readonly class CartLine
{
    public function __construct(
        public string $productId,
        public int $quantity,
    ) {
    }
}
