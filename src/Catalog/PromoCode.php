<?php

declare(strict_types=1);

namespace App\Catalog;

use InvalidArgumentException;

final readonly class PromoCode
{
    public function __construct(
        public string $code,
        public int $percent,
        public DateRange $dates,
        public ?int $minOrder,
    ) {
        if ($percent < 1 || $percent > 100) {
            throw new InvalidArgumentException('Скидка промокода должна быть от 1 до 100 процентов');
        }
        if ($minOrder !== null && $minOrder < 0) {
            throw new InvalidArgumentException('Минимальная сумма промокода не может быть отрицательной');
        }
    }

    public function isActiveAt(\DateTimeImmutable $moment): bool
    {
        return $this->dates->contains($moment);
    }
}
