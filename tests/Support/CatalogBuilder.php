<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Catalog\Catalog;
use App\Catalog\Category;
use App\Catalog\DateRange;
use App\Catalog\DeliveryMethod;
use App\Catalog\GiftOffer;
use App\Catalog\LegalEntity;
use App\Catalog\Product;
use App\Catalog\PromoCode;
use App\Catalog\Promotion;

final class CatalogBuilder
{
    private int $registeredDiscountPercent = 5;

    private int $freeDeliveryFrom = 3000;

    private ?GiftOffer $gift;

    /** @var list<LegalEntity> */
    private array $legalEntities;

    /** @var list<DeliveryMethod> */
    private array $deliveryMethods;

    /** @var list<Category> */
    private array $categories;

    /** @var list<Product> */
    private array $products;

    /** @var list<PromoCode> */
    private array $promoCodes = [];

    public function __construct()
    {
        $this->legalEntities = [
            new LegalEntity('nutrition', 'ООО «Нутришн»'),
            new LegalEntity('merch', 'ООО «Мерч»'),
        ];
        $this->deliveryMethods = [
            new DeliveryMethod('standard', 350, true),
            new DeliveryMethod('express', 790, false),
        ];
        $this->categories = [
            new Category('goods', 'Товары', null, false, null),
        ];
        $this->products = [
            new Product('sample', 'Пробник', 0, ['goods'], 'nutrition', false),
        ];
        $this->gift = new GiftOffer(4000, 'sample');
    }

    public function registeredPercent(int $percent): self
    {
        $this->registeredDiscountPercent = $percent;

        return $this;
    }

    public function freeDeliveryFrom(int $amount): self
    {
        $this->freeDeliveryFrom = $amount;

        return $this;
    }

    public function giftFrom(int $amount): self
    {
        $this->gift = new GiftOffer($amount, 'sample');

        return $this;
    }

    public function withoutGift(): self
    {
        $this->gift = null;

        return $this;
    }

    public function category(
        string $id,
        ?string $parentId = null,
        bool $hidden = false,
        ?int $percent = null,
        string $from = '2026-12-01',
        string $to = '2026-12-31',
    ): self {
        $promotion = $percent === null
            ? null
            : new Promotion($percent, DateRange::inclusiveDates($from, $to));
        $this->categories[] = new Category($id, $id, $parentId, $hidden, $promotion);

        return $this;
    }

    /**
     * @param list<string> $categoryIds
     */
    public function product(
        string $id,
        int $price,
        string $legalEntityId = 'nutrition',
        array $categoryIds = ['goods'],
        bool $purchasable = true,
    ): self {
        $this->products[] = new Product($id, $id, $price, $categoryIds, $legalEntityId, $purchasable);

        return $this;
    }

    public function promo(
        string $code,
        int $percent,
        ?int $minOrder = null,
        string $from = '2026-01-01',
        string $to = '2026-12-31',
    ): self {
        $this->promoCodes[] = new PromoCode(
            strtoupper($code),
            $percent,
            DateRange::inclusiveDates($from, $to),
            $minOrder,
        );

        return $this;
    }

    public function build(): Catalog
    {
        return new Catalog(
            $this->registeredDiscountPercent,
            $this->freeDeliveryFrom,
            $this->legalEntities,
            $this->deliveryMethods,
            $this->gift,
            $this->categories,
            $this->products,
            $this->promoCodes,
        );
    }
}
