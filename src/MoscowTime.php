<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class MoscowTime
{
    public const ZONE = 'Europe/Moscow';

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::ZONE);
    }

    public static function parseDate(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, self::zone());
        if (!self::parsed($date)) {
            throw new InvalidArgumentException("Некорректная дата: {$value}");
        }

        return $date;
    }

    public static function parseMoment(string $value): DateTimeImmutable
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return self::parseDate($value);
        }

        $moment = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);
        if (!self::parsed($moment)) {
            $moment = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        }
        if (!self::parsed($moment)) {
            throw new InvalidArgumentException(
                'Дата расчёта должна быть в формате ГГГГ-ММ-ДД или ISO-8601 со смещением',
            );
        }

        return $moment->setTimezone(self::zone());
    }

    private static function parsed(mixed $moment): bool
    {
        if (!$moment instanceof DateTimeImmutable) {
            return false;
        }

        $errors = DateTimeImmutable::getLastErrors();
        if ($errors === false) {
            return true;
        }

        return ($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0;
    }
}
