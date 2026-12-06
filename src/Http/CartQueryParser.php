<?php

declare(strict_types=1);

namespace App\Http;

use App\Cart\CartException;
use App\Cart\CartLine;
use App\Cart\CartQuery;
use App\Clock;
use App\MoscowTime;
use InvalidArgumentException;

final class CartQueryParser
{
    public function __construct(private readonly Clock $clock)
    {
    }

    public function parse(string $rawBody): CartQuery
    {
        try {
            $data = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new CartException('invalid_json', 'Тело запроса должно быть JSON-объектом', 400);
        }

        if (!is_array($data) || (array_is_list($data) && $data !== [])) {
            throw new CartException('invalid_request', 'Тело запроса должно быть JSON-объектом', 400);
        }

        if (!isset($data['items']) || !is_array($data['items']) || !array_is_list($data['items'])) {
            throw new CartException('invalid_request', 'Поле items должно быть массивом строк корзины', 400);
        }
        if ($data['items'] === []) {
            throw new CartException('empty_cart', 'Корзина пуста', 422);
        }

        $items = [];
        foreach ($data['items'] as $index => $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new CartException('invalid_request', "Строка корзины {$index} должна быть объектом", 400);
            }
            if (!isset($row['product_id']) || !is_string($row['product_id']) || trim($row['product_id']) === '') {
                throw new CartException('invalid_request', "В строке {$index} нужен product_id", 400);
            }
            if (!isset($row['quantity']) || !is_int($row['quantity'])) {
                throw new CartException('invalid_request', "В строке {$index} quantity должно быть целым числом", 400);
            }

            $items[] = new CartLine(trim($row['product_id']), $row['quantity']);
        }

        $registered = false;
        if (array_key_exists('customer', $data) && $data['customer'] !== null) {
            if (!is_array($data['customer']) || (array_is_list($data['customer']) && $data['customer'] !== [])) {
                throw new CartException('invalid_request', 'Поле customer должно быть объектом', 400);
            }
            if (array_key_exists('registered', $data['customer'])) {
                if (!is_bool($data['customer']['registered'])) {
                    throw new CartException('invalid_request', 'Поле customer.registered должно быть логическим', 400);
                }
                $registered = $data['customer']['registered'];
            }
        }

        if (!isset($data['delivery']) || !is_string($data['delivery']) || trim($data['delivery']) === '') {
            throw new CartException('invalid_request', 'Поле delivery должно быть строкой', 400);
        }

        $promoCode = null;
        if (array_key_exists('promo_code', $data) && $data['promo_code'] !== null) {
            if (!is_string($data['promo_code'])) {
                throw new CartException('invalid_request', 'Поле promo_code должно быть строкой', 400);
            }
            $promoCode = trim($data['promo_code']);
            if ($promoCode === '') {
                $promoCode = null;
            }
        }

        $calculatedAt = $this->clock->now();
        if (array_key_exists('calculated_at', $data) && $data['calculated_at'] !== null) {
            if (!is_string($data['calculated_at'])) {
                throw new CartException('invalid_request', 'Поле calculated_at должно быть строкой', 400);
            }
            try {
                $calculatedAt = MoscowTime::parseMoment($data['calculated_at']);
            } catch (InvalidArgumentException $exception) {
                throw new CartException('invalid_request', $exception->getMessage(), 400);
            }
        }

        return new CartQuery(
            registered: $registered,
            promoCode: $promoCode,
            deliveryType: trim($data['delivery']),
            items: $items,
            calculatedAt: $calculatedAt,
        );
    }
}
