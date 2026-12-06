<?php

declare(strict_types=1);

namespace App\Catalog;

use DateTimeImmutable;
use InvalidArgumentException;

final class Catalog
{
    /** @var array<string, LegalEntity> */
    private array $legalEntities;

    /** @var array<string, DeliveryMethod> */
    private array $deliveryMethods;

    /** @var array<string, Category> */
    private array $categories;

    /** @var array<string, Product> */
    private array $products;

    /** @var array<string, PromoCode> */
    private array $promoCodes;

    /**
     * @param list<LegalEntity> $legalEntities
     * @param list<DeliveryMethod> $deliveryMethods
     * @param list<Category> $categories
     * @param list<Product> $products
     * @param list<PromoCode> $promoCodes
     */
    public function __construct(
        public readonly int $registeredDiscountPercent,
        public readonly int $freeDeliveryFrom,
        array $legalEntities,
        array $deliveryMethods,
        public readonly ?GiftOffer $gift,
        array $categories,
        array $products,
        array $promoCodes,
    ) {
        if ($registeredDiscountPercent < 0 || $registeredDiscountPercent > 100) {
            throw new InvalidArgumentException('Скидка зарегистрированного покупателя должна быть от 0 до 100');
        }
        if ($freeDeliveryFrom < 0) {
            throw new InvalidArgumentException('Порог бесплатной доставки не может быть отрицательным');
        }

        $this->legalEntities = $this->index($legalEntities, 'юрлица');
        $this->deliveryMethods = $this->index($deliveryMethods, 'способы доставки');
        $this->categories = $this->index($categories, 'категории');
        $this->products = $this->index($products, 'товары');
        $this->promoCodes = [];
        foreach ($promoCodes as $promoCode) {
            $key = strtoupper($promoCode->code);
            if (isset($this->promoCodes[$key])) {
                throw new InvalidArgumentException("Дублируется промокод {$promoCode->code}");
            }
            $this->promoCodes[$key] = $promoCode;
        }

        if ($this->legalEntities === []) {
            throw new InvalidArgumentException('В каталоге нужно хотя бы одно юрлицо');
        }
        if ($this->deliveryMethods === []) {
            throw new InvalidArgumentException('В каталоге нужен хотя бы один способ доставки');
        }

        foreach ($this->deliveryMethods as $method) {
            if ($method->price < 0) {
                throw new InvalidArgumentException("Отрицательная цена доставки {$method->id}");
            }
        }

        foreach ($this->categories as $category) {
            $this->assertCategoryChain($category);
        }

        foreach ($this->products as $product) {
            if ($product->price < 0) {
                throw new InvalidArgumentException("Отрицательная цена товара {$product->id}");
            }
            if ($product->categoryIds === []) {
                throw new InvalidArgumentException("У товара {$product->id} нет категорий");
            }
            foreach ($product->categoryIds as $categoryId) {
                if (!isset($this->categories[$categoryId])) {
                    throw new InvalidArgumentException("У товара {$product->id} неизвестная категория {$categoryId}");
                }
            }
            if (!isset($this->legalEntities[$product->legalEntityId])) {
                throw new InvalidArgumentException("У товара {$product->id} неизвестное юрлицо {$product->legalEntityId}");
            }
        }

        if ($this->gift !== null) {
            if ($this->gift->from < 0) {
                throw new InvalidArgumentException('Порог подарка не может быть отрицательным');
            }
            $giftProduct = $this->products[$this->gift->productId] ?? null;
            if (!$giftProduct instanceof Product) {
                throw new InvalidArgumentException("Подарок {$this->gift->productId} отсутствует в каталоге");
            }
            if ($giftProduct->purchasable) {
                throw new InvalidArgumentException("Подарок {$giftProduct->id} нельзя продавать как обычный товар");
            }
        }
    }

    public function product(string $id): ?Product
    {
        return $this->products[$id] ?? null;
    }

    public function promoCode(string $code): ?PromoCode
    {
        return $this->promoCodes[strtoupper(trim($code))] ?? null;
    }

    public function deliveryMethod(string $id): ?DeliveryMethod
    {
        return $this->deliveryMethods[$id] ?? null;
    }

    /**
     * @return list<LegalEntity>
     */
    public function legalEntities(): array
    {
        return array_values($this->legalEntities);
    }

    public function bestCategoryDiscount(Product $product, DateTimeImmutable $at): ?CategoryDiscount
    {
        $best = null;
        $bestRank = null;

        foreach ($product->categoryIds as $position => $categoryId) {
            $specificity = 0;
            $currentId = $categoryId;
            $guard = 0;

            while ($currentId !== null) {
                $category = $this->categories[$currentId] ?? null;
                if (!$category instanceof Category) {
                    throw new InvalidArgumentException("Неизвестная категория {$currentId}");
                }

                $promotion = $category->promotion;
                if (!$category->hidden && $promotion instanceof Promotion && $promotion->isActiveAt($at)) {
                    $rank = [$promotion->percent, -$specificity, -$position];
                    if ($bestRank === null || $rank > $bestRank) {
                        $best = new CategoryDiscount($category->id, $promotion->percent);
                        $bestRank = $rank;
                    }
                }

                $currentId = $category->parentId;
                $specificity++;
                if (++$guard > 50) {
                    throw new InvalidArgumentException('Слишком глубокое дерево категорий');
                }
            }
        }

        return $best;
    }

    /**
     * @param list<object> $items
     * @return array<string, object>
     */
    private function index(array $items, string $what): array
    {
        $indexed = [];
        foreach ($items as $item) {
            $id = $item->id ?? null;
            if (!is_string($id) || $id === '') {
                throw new InvalidArgumentException("Пустой идентификатор у записи ({$what})");
            }
            if (isset($indexed[$id])) {
                throw new InvalidArgumentException("Дублируется идентификатор {$id} ({$what})");
            }
            $indexed[$id] = $item;
        }

        return $indexed;
    }

    private function assertCategoryChain(Category $category): void
    {
        $seen = [];
        $currentId = $category->id;

        while ($currentId !== null) {
            if (isset($seen[$currentId])) {
                throw new InvalidArgumentException("Цикл в дереве категорий у {$category->id}");
            }
            $seen[$currentId] = true;

            $current = $this->categories[$currentId] ?? null;
            if (!$current instanceof Category) {
                throw new InvalidArgumentException("У категории {$category->id} нет родителя {$currentId}");
            }

            $currentId = $current->parentId;
        }
    }
}
