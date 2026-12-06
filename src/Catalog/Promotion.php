<?php

declare(strict_types=1);

namespace App\Catalog;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class Promotion
{
    public function __construct(
        public int $percent,
        public DateRange $dates,
    ) {
        if ($percent < 1 || $percent > 100) {
            throw new InvalidArgumentException('Скидка акции должна быть от 1 до 100 процентов');
        }
    }

    public function isActiveAt(DateTimeImmutable $moment): bool
    {
        return $this->dates->contains($moment);
    }
}
