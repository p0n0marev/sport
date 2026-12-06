<?php

declare(strict_types=1);

namespace App\Catalog;

use RuntimeException;

final class JsonCatalogLoader
{
    public function loadFile(string $path): Catalog
    {
        if (!is_file($path)) {
            throw new RuntimeException("Файл каталога не найден: {$path}");
        }

        $json = file_get_contents($path);
        if ($json === false) {
            throw new RuntimeException("Не удалось прочитать каталог: {$path}");
        }

        return $this->loadJson($json);
    }

    public function loadJson(string $json): Catalog
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Каталог содержит невалидный JSON', 0, $exception);
        }

        if (!is_array($data)) {
            throw new RuntimeException('Каталог должен быть JSON-объектом');
        }

        try {
            return new Catalog(
                registeredDiscountPercent: $this->int($data, 'registered_discount_percent'),
                freeDeliveryFrom: $this->int($data, 'free_delivery_from'),
                legalEntities: array_map($this->legalEntity(...), $this->list($data, 'legal_entities')),
                deliveryMethods: array_map($this->deliveryMethod(...), $this->list($data, 'delivery_methods')),
                gift: $this->gift($data['gift'] ?? null),
                categories: array_map($this->category(...), $this->list($data, 'categories')),
                products: array_map($this->product(...), $this->list($data, 'products')),
                promoCodes: array_map($this->promoCode(...), $this->list($data, 'promo_codes')),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new RuntimeException('Каталог заполнен некорректно: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param array<mixed> $data
     * @return list<mixed>
     */
    private function list(array $data, string $key): array
    {
        if (!isset($data[$key]) || !is_array($data[$key]) || !array_is_list($data[$key])) {
            throw new RuntimeException("Поле {$key} должно быть массивом");
        }

        return $data[$key];
    }

    /**
     * @param array<mixed> $data
     */
    private function int(array $data, string $key): int
    {
        if (!array_key_exists($key, $data) || !is_int($data[$key])) {
            throw new RuntimeException("Поле {$key} должно быть целым числом");
        }

        return $data[$key];
    }

    /**
     * @param array<mixed> $data
     */
    private function string(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === '') {
            throw new RuntimeException("Поле {$key} должно быть непустой строкой");
        }

        return trim($data[$key]);
    }

    private function legalEntity(mixed $row): LegalEntity
    {
        $row = $this->row($row, 'юрлицо');

        return new LegalEntity($this->string($row, 'id'), $this->string($row, 'name'));
    }

    private function deliveryMethod(mixed $row): DeliveryMethod
    {
        $row = $this->row($row, 'доставка');
        if (!isset($row['can_be_free']) || !is_bool($row['can_be_free'])) {
            throw new RuntimeException('Поле can_be_free должно быть логическим');
        }

        return new DeliveryMethod(
            $this->string($row, 'id'),
            $this->int($row, 'price'),
            $row['can_be_free'],
        );
    }

    private function gift(mixed $row): ?GiftOffer
    {
        if ($row === null) {
            return null;
        }

        $row = $this->row($row, 'подарок');

        return new GiftOffer($this->int($row, 'from'), $this->string($row, 'product_id'));
    }

    private function category(mixed $row): Category
    {
        $row = $this->row($row, 'категория');
        $parentId = $row['parent_id'] ?? null;
        if ($parentId !== null && !is_string($parentId)) {
            throw new RuntimeException('parent_id категории должен быть строкой или null');
        }

        $hidden = $row['hidden'] ?? false;
        if (!is_bool($hidden)) {
            throw new RuntimeException('Поле hidden должно быть логическим');
        }

        return new Category(
            $this->string($row, 'id'),
            $this->string($row, 'name'),
            $parentId !== null ? trim($parentId) : null,
            $hidden,
            $this->promotion($row['promotion'] ?? null),
        );
    }

    private function promotion(mixed $row): ?Promotion
    {
        if ($row === null) {
            return null;
        }

        $row = $this->row($row, 'акция');

        return new Promotion(
            $this->int($row, 'percent'),
            DateRange::inclusiveDates($this->string($row, 'from'), $this->string($row, 'to')),
        );
    }

    private function product(mixed $row): Product
    {
        $row = $this->row($row, 'товар');
        if (!isset($row['category_ids']) || !is_array($row['category_ids']) || !array_is_list($row['category_ids'])) {
            throw new RuntimeException('Поле category_ids должно быть массивом');
        }

        $categoryIds = [];
        foreach ($row['category_ids'] as $categoryId) {
            if (!is_string($categoryId) || trim($categoryId) === '') {
                throw new RuntimeException('Идентификатор категории товара должен быть строкой');
            }
            $categoryIds[] = trim($categoryId);
        }

        $purchasable = $row['purchasable'] ?? true;
        if (!is_bool($purchasable)) {
            throw new RuntimeException('Поле purchasable должно быть логическим');
        }

        return new Product(
            $this->string($row, 'id'),
            $this->string($row, 'name'),
            $this->int($row, 'price'),
            $categoryIds,
            $this->string($row, 'legal_entity'),
            $purchasable,
        );
    }

    private function promoCode(mixed $row): PromoCode
    {
        $row = $this->row($row, 'промокод');
        $minOrder = $row['min_order'] ?? null;
        if ($minOrder !== null && !is_int($minOrder)) {
            throw new RuntimeException('Поле min_order должно быть целым числом');
        }

        return new PromoCode(
            strtoupper($this->string($row, 'code')),
            $this->int($row, 'percent'),
            DateRange::inclusiveDates($this->string($row, 'from'), $this->string($row, 'to')),
            $minOrder,
        );
    }

    /**
     * @return array<mixed>
     */
    private function row(mixed $row, string $what): array
    {
        if (!is_array($row)) {
            throw new RuntimeException("Запись «{$what}» должна быть объектом");
        }

        return $row;
    }
}
