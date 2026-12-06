<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;

final class FrozenClock implements Clock
{
    public function __construct(private readonly DateTimeImmutable $moment)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->moment;
    }
}
