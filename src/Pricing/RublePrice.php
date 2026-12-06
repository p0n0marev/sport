<?php

declare(strict_types=1);

namespace App\Pricing;

use InvalidArgumentException;

final class RublePrice
{
    /**
     * Считает цену в целых рублях: все проценты — множители к исходной цене,
     * округление половины вверх выполняется один раз.
     *
     * @param list<int> $percents
     */
    public static function afterDiscounts(int $base, array $percents): int
    {
        if ($base < 0) {
            throw new InvalidArgumentException('Цена не может быть отрицательной');
        }

        $numerator = $base;
        $denominator = 1;

        foreach ($percents as $percent) {
            if ($percent < 0 || $percent > 100) {
                throw new InvalidArgumentException('Скидка должна быть от 0 до 100 процентов');
            }
            if ($percent === 0) {
                continue;
            }

            $numerator *= (100 - $percent);
            $denominator *= 100;
        }

        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }
}
