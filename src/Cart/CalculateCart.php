<?php

declare(strict_types=1);

namespace App\Cart;

use App\Catalog\Catalog;
use App\Catalog\CategoryDiscount;
use App\Catalog\DeliveryMethod;
use App\Catalog\Product;
use App\Pricing\RublePrice;

final class CalculateCart
{
    public function __construct(private readonly Catalog $catalog)
    {
    }

    public function execute(CartQuery $query): Calculation
    {
        $lines = $this->lines($query);
        $prepared = $this->prepare($lines, $query);
        $registeredPercent = $query->registered ? $this->catalog->registeredDiscountPercent : 0;

        $subtotalBeforePromo = 0;
        foreach ($prepared as $row) {
            $unit = $this->unitPrice($row['product'], $registeredPercent, $row['category_percent'], 0);
            $subtotalBeforePromo += $unit * $row['line']->quantity;
        }

        $promo = $this->promo($query->promoCode, $subtotalBeforePromo, $query);
        $promoPercent = $promo->percent;

        $items = [];
        $subtotalBeforeDiscounts = 0;
        $subtotal = 0;
        $goodsByEntity = [];
        foreach ($this->catalog->legalEntities() as $entity) {
            $goodsByEntity[$entity->id] = 0;
        }

        foreach ($prepared as $row) {
            /** @var Product $product */
            $product = $row['product'];
            /** @var CartLine $line */
            $line = $row['line'];
            $unit = $this->unitPrice($product, $registeredPercent, $row['category_percent'], $promoPercent);
            $lineTotal = $unit * $line->quantity;
            $baseTotal = $product->price * $line->quantity;

            $subtotalBeforeDiscounts += $baseTotal;
            $subtotal += $lineTotal;
            $goodsByEntity[$product->legalEntityId] += $lineTotal;

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'quantity' => $line->quantity,
                'base_price' => $product->price,
                'unit_price' => $unit,
                'line_total' => $lineTotal,
                'legal_entity' => $product->legalEntityId,
                'discounts' => [
                    'registered_percent' => $registeredPercent,
                    'category_percent' => $row['category_percent'],
                    'category_id' => $row['category_id'],
                    'promo_percent' => $promoPercent,
                ],
            ];
        }

        $deliveryMethod = $this->delivery($query->deliveryType);
        $deliveryFree = $deliveryMethod->canBeFree && $subtotal >= $this->catalog->freeDeliveryFrom;
        $deliveryPrice = $deliveryFree ? 0 : $deliveryMethod->price;

        $payableByEntity = $goodsByEntity;
        if ($deliveryPrice > 0) {
            $payableByEntity[$this->deliveryPayer($goodsByEntity)] += $deliveryPrice;
        }

        $payments = [];
        foreach ($this->catalog->legalEntities() as $entity) {
            $amount = $payableByEntity[$entity->id];
            if ($amount === 0) {
                continue;
            }
            $payments[] = [
                'legal_entity' => $entity->id,
                'name' => $entity->name,
                'amount' => $amount,
            ];
        }

        $total = $subtotal + $deliveryPrice;
        $paid = 0;
        foreach ($payments as $payment) {
            $paid += $payment['amount'];
        }
        if ($paid !== $total) {
            throw new \LogicException('Сумма платежей не сходится с итогом корзины');
        }

        return new Calculation(
            calculatedAt: $query->calculatedAt,
            registered: $query->registered,
            registeredDiscountPercent: $registeredPercent,
            items: $items,
            gift: $this->gift($subtotal),
            promo: $promo->toArray(),
            subtotalBeforeDiscounts: $subtotalBeforeDiscounts,
            subtotal: $subtotal,
            discountTotal: $subtotalBeforeDiscounts - $subtotal,
            delivery: [
                'type' => $deliveryMethod->id,
                'base_price' => $deliveryMethod->price,
                'price' => $deliveryPrice,
                'free' => $deliveryFree,
            ],
            total: $total,
            payments: $payments,
        );
    }

    /**
     * Процент зарегистрированного, одна категорийная скидка и промокод
     * перемножаются. Между собой категорийные скидки уже сведены к одной.
     *
     * @return list<int>
     */
    private function percents(int $registeredPercent, int $categoryPercent, int $promoPercent): array
    {
        return array_values(array_filter(
            [$registeredPercent, $categoryPercent, $promoPercent],
            static fn (int $percent): bool => $percent > 0,
        ));
    }

    private function unitPrice(Product $product, int $registeredPercent, int $categoryPercent, int $promoPercent): int
    {
        return RublePrice::afterDiscounts(
            $product->price,
            $this->percents($registeredPercent, $categoryPercent, $promoPercent),
        );
    }

    /**
     * @return list<CartLine>
     */
    private function lines(CartQuery $query): array
    {
        $quantities = [];
        $order = [];

        foreach ($query->items as $item) {
            if ($item->quantity < 1) {
                throw new CartException('invalid_quantity', 'Количество товара должно быть больше нуля', 400);
            }
            if ($item->quantity > 1000) {
                throw new CartException('invalid_quantity', 'Количество товара не больше 1000', 400);
            }
            if (!isset($quantities[$item->productId])) {
                $order[] = $item->productId;
                $quantities[$item->productId] = 0;
            }
            $quantities[$item->productId] += $item->quantity;
        }

        $lines = [];
        foreach ($order as $productId) {
            if ($quantities[$productId] > 1000) {
                throw new CartException('invalid_quantity', 'Количество товара не больше 1000', 400);
            }
            $lines[] = new CartLine($productId, $quantities[$productId]);
        }

        if ($lines === []) {
            throw new CartException('empty_cart', 'Корзина пуста', 422);
        }

        return $lines;
    }

    /**
     * @param list<CartLine> $lines
     * @return list<array{line: CartLine, product: Product, category_percent: int, category_id: ?string}>
     */
    private function prepare(array $lines, CartQuery $query): array
    {
        $prepared = [];
        foreach ($lines as $line) {
            $product = $this->catalog->product($line->productId);
            if (!$product instanceof Product) {
                throw new CartException(
                    'unknown_product',
                    "Товар «{$line->productId}» не найден",
                    422,
                );
            }
            if (!$product->purchasable) {
                throw new CartException(
                    'product_not_for_sale',
                    "Товар «{$product->name}» нельзя добавить в корзину",
                    422,
                );
            }

            $categoryDiscount = $this->catalog->bestCategoryDiscount($product, $query->calculatedAt);
            $prepared[] = [
                'line' => $line,
                'product' => $product,
                'category_percent' => $categoryDiscount instanceof CategoryDiscount ? $categoryDiscount->percent : 0,
                'category_id' => $categoryDiscount?->categoryId,
            ];
        }

        return $prepared;
    }

    private function promo(?string $code, int $subtotalBeforePromo, CartQuery $query): PromoApplication
    {
        if ($code === null || trim($code) === '') {
            return PromoApplication::none();
        }

        $normalized = strtoupper(trim($code));
        $promo = $this->catalog->promoCode($normalized);
        if ($promo === null) {
            return PromoApplication::rejected($normalized, 'not_found', 'Промокод не найден');
        }

        $moment = $query->calculatedAt;
        if ($moment < $promo->dates->from) {
            return PromoApplication::rejected($promo->code, 'not_started', 'Промокод ещё не действует');
        }
        if ($moment > $promo->dates->to) {
            return PromoApplication::rejected($promo->code, 'expired', 'Срок действия промокода истёк');
        }
        if ($promo->minOrder !== null && $subtotalBeforePromo < $promo->minOrder) {
            $missing = $promo->minOrder - $subtotalBeforePromo;

            return PromoApplication::rejected(
                $promo->code,
                'min_order_not_reached',
                "Промокод действует от {$promo->minOrder} ₽, не хватает {$missing} ₽",
                $promo->minOrder,
                $missing,
            );
        }

        return PromoApplication::applied($promo->code, $promo->percent);
    }

    private function delivery(string $type): DeliveryMethod
    {
        $method = $this->catalog->deliveryMethod($type);
        if (!$method instanceof DeliveryMethod) {
            throw new CartException('unknown_delivery', "Неизвестный способ доставки «{$type}»", 422);
        }

        return $method;
    }

    /**
     * Доставка ложится на юрлицо с большей суммой товаров.
     * При равенстве — на то, которое раньше указано в каталоге.
     *
     * @param array<string, int> $goodsByEntity
     */
    private function deliveryPayer(array $goodsByEntity): string
    {
        $payer = null;
        $max = -1;
        foreach ($this->catalog->legalEntities() as $entity) {
            $sum = $goodsByEntity[$entity->id] ?? 0;
            if ($sum > $max) {
                $max = $sum;
                $payer = $entity->id;
            }
        }

        if ($payer === null) {
            throw new \LogicException('В каталоге нет юрлиц');
        }

        return $payer;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function gift(int $subtotal): ?array
    {
        $offer = $this->catalog->gift;
        if ($offer === null || $subtotal < $offer->from) {
            return null;
        }

        $product = $this->catalog->product($offer->productId);
        if (!$product instanceof Product) {
            throw new \LogicException('Подарок отсутствует в каталоге');
        }

        return [
            'product_id' => $product->id,
            'name' => $product->name,
            'from' => $offer->from,
        ];
    }
}
