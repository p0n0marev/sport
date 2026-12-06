<?php

declare(strict_types=1);

namespace App\Catalog;

use App\MoscowTime;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class DateRange
{
    public function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
    ) {
        if ($from > $to) {
            throw new InvalidArgumentException('Дата начала позже даты окончания');
        }
    }

    public static function inclusiveDates(string $from, string $to): self
    {
        return new self(
            MoscowTime::parseDate($from),
            MoscowTime::parseDate($to)->setTime(23, 59, 59),
        );
    }

    public function contains(DateTimeImmutable $moment): bool
    {
        $moment = $moment->setTimezone($this->from->getTimezone());

        return $moment >= $this->from && $moment <= $this->to;
    }
}
