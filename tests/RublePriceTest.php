<?php

declare(strict_types=1);

namespace App\Tests;

use App\Pricing\RublePrice;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RublePriceTest extends TestCase
{
    public function testHalfUpRoundsOnceOnTheOriginalPrice(): void
    {
        self::assertSame(10, RublePrice::afterDiscounts(10, [5]));
        self::assertSame(9, RublePrice::afterDiscounts(10, [15]));
        self::assertSame(9, RublePrice::afterDiscounts(10, [5, 5]));
        self::assertSame(1000, RublePrice::afterDiscounts(1000, []));
    }

    public function testRejectsNegativePrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RublePrice::afterDiscounts(-1, []);
    }
}
