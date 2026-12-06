<?php

declare(strict_types=1);

namespace App\Tests;

use App\Cart\CalculateCart;
use App\Cart\CartException;
use App\Cart\CartLine;
use App\Cart\CartQuery;
use App\Catalog\Catalog;
use App\MoscowTime;
use App\Tests\Support\CatalogBuilder;
use PHPUnit\Framework\TestCase;

final class CalculateCartTest extends TestCase
{
    private const AT = '2026-12-04T12:00:00+03:00';

    public function testGuestPaysBasePriceAndDelivery(): void
    {
        $result = $this->calc(
            (new CatalogBuilder())->product('whey', 2000)->build(),
            ['items' => [['product_id' => 'whey', 'quantity' => 1]]],
        );

        self::assertSame(2000, $result['items'][0]['unit_price']);
        self::assertSame(0, $result['customer']['discount_percent']);
        self::assertNull($result['gift']);
        self::assertFalse($result['delivery']['free']);
        self::assertSame(350, $result['delivery']['price']);
        self::assertSame(2350, $result['total']);
        self::assertSame([[
            'legal_entity' => 'nutrition',
            'name' => 'ООО «Нутришн»',
            'amount' => 2350,
        ]], $result['payments']);
        $this->assertConsistent($result);
    }

    public function testRegisteredDiscountIsFivePercent(): void
    {
        $result = $this->calc(
            (new CatalogBuilder())->product('whey', 1000)->build(),
            [
                'customer' => ['registered' => true],
                'items' => [['product_id' => 'whey', 'quantity' => 1]],
            ],
        );

        self::assertSame(950, $result['items'][0]['unit_price']);
        self::assertSame(5, $result['items'][0]['discounts']['registered_percent']);
        self::assertSame(50, $result['discount_total']);
    }

    public function testThresholdsUseDiscountedSubtotal(): void
    {
        $result = $this->calc(
            (new CatalogBuilder())->product('whey', 4000)->build(),
            [
                'customer' => ['registered' => true],
                'items' => [['product_id' => 'whey', 'quantity' => 1]],
            ],
        );

        self::assertSame(3800, $result['subtotal']);
        self::assertTrue($result['delivery']['free']);
        self::assertNull($result['gift']);
        self::assertSame(3800, $result['total']);
    }

    public function testGiftAndFreeDeliveryAreInclusive(): void
    {
        $below = $this->calc(
            (new CatalogBuilder())->product('whey', 2999)->build(),
            ['items' => [['product_id' => 'whey', 'quantity' => 1]]],
        );
        $deliveryOnly = $this->calc(
            (new CatalogBuilder())->product('whey', 3000)->build(),
            ['items' => [['product_id' => 'whey', 'quantity' => 1]]],
        );
        $both = $this->calc(
            (new CatalogBuilder())->product('whey', 4000)->build(),
            ['items' => [['product_id' => 'whey', 'quantity' => 1]]],
        );

        self::assertFalse($below['delivery']['free']);
        self::assertNull($below['gift']);
        self::assertTrue($deliveryOnly['delivery']['free']);
        self::assertNull($deliveryOnly['gift']);
        self::assertTrue($both['delivery']['free']);
        self::assertSame('sample', $both['gift']['product_id']);
        self::assertSame(4000, $both['total']);
        self::assertSame(4000, $both['payments'][0]['amount']);
    }

    public function testExpressDeliveryIsNeverFree(): void
    {
        $result = $this->calc(
            (new CatalogBuilder())->product('whey', 5000)->build(),
            [
                'delivery' => 'express',
                'items' => [['product_id' => 'whey', 'quantity' => 1]],
            ],
        );

        self::assertSame('sample', $result['gift']['product_id']);
        self::assertFalse($result['delivery']['free']);
        self::assertSame(790, $result['delivery']['price']);
        self::assertSame(5790, $result['total']);
    }

    public function testCategoryPromotionsDoNotStackAndBestPercentWins(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('parent', percent: 5)
            ->category('child', 'parent', percent: 10)
            ->product('whey', 1000, categoryIds: ['child'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(900, $result['items'][0]['unit_price']);
        self::assertSame(10, $result['items'][0]['discounts']['category_percent']);
        self::assertSame('child', $result['items'][0]['discounts']['category_id']);
    }

    public function testChildWithoutOwnPromotionInheritsParent(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('parent', percent: 15)
            ->category('child', 'parent')
            ->product('whey', 1000, categoryIds: ['child'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(850, $result['items'][0]['unit_price']);
        self::assertSame('parent', $result['items'][0]['discounts']['category_id']);
    }

    public function testHiddenCategoryPromotionIsSkippedButParentStillApplies(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('parent', percent: 5)
            ->category('secret', 'parent', hidden: true, percent: 40)
            ->product('whey', 1000, categoryIds: ['secret'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(950, $result['items'][0]['unit_price']);
        self::assertSame('parent', $result['items'][0]['discounts']['category_id']);
    }

    public function testHiddenParentDoesNotDisableChildPromotion(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('archive', hidden: true, percent: 50)
            ->category('sale', 'archive', percent: 8)
            ->product('whey', 1000, categoryIds: ['sale'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(920, $result['items'][0]['unit_price']);
        self::assertSame('sale', $result['items'][0]['discounts']['category_id']);
    }

    public function testProductInSeveralCategoriesGetsTheHigherPromotion(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('a', percent: 10)
            ->category('b', percent: 25)
            ->product('shaker', 1000, 'merch', ['a', 'b'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'shaker', 'quantity' => 1]],
        ]);

        self::assertSame(750, $result['items'][0]['unit_price']);
        self::assertSame('b', $result['items'][0]['discounts']['category_id']);
    }

    public function testEqualPromotionPrefersTheCloserCategory(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('parent', percent: 10)
            ->category('child', 'parent', percent: 10)
            ->product('whey', 1000, categoryIds: ['child'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame('child', $result['items'][0]['discounts']['category_id']);
    }

    public function testEqualPromotionOnSameLevelPrefersEarlierCategory(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('a', percent: 10)
            ->category('b', percent: 10)
            ->product('whey', 1000, categoryIds: ['b', 'a'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame('b', $result['items'][0]['discounts']['category_id']);
    }

    public function testHiddenCategoryWithoutParentPromotionDoesNotDiscount(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('secret', hidden: true, percent: 30)
            ->product('whey', 1000, categoryIds: ['secret'])
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(1000, $result['items'][0]['unit_price']);
        self::assertNull($result['items'][0]['discounts']['category_id']);
    }

    public function testCategoryPromotionRespectsMoscowInclusiveDates(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('day', percent: 10, from: '2026-12-04', to: '2026-12-04')
            ->product('whey', 1000, categoryIds: ['day'])
            ->build();

        $active = [
            '2026-12-04T00:00:00+03:00',
            '2026-12-04T23:59:59+03:00',
            '2026-12-04',
        ];
        $inactive = [
            '2026-12-03T23:30:00+03:00',
            '2026-12-05T00:00:00+03:00',
            '2026-12-04T21:30:00Z',
        ];

        foreach ($active as $moment) {
            $result = $this->calc($catalog, [
                'calculated_at' => $moment,
                'items' => [['product_id' => 'whey', 'quantity' => 1]],
            ]);
            self::assertSame(900, $result['items'][0]['unit_price'], $moment);
        }

        foreach ($inactive as $moment) {
            $result = $this->calc($catalog, [
                'calculated_at' => $moment,
                'items' => [['product_id' => 'whey', 'quantity' => 1]],
            ]);
            self::assertSame(1000, $result['items'][0]['unit_price'], $moment);
        }
    }

    public function testDiscountsOfDifferentKindsMultiplyAndRoundOnce(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('protein', percent: 10)
            ->product('whey', 2490, categoryIds: ['protein'])
            ->promo('SALE10', 10)
            ->build();

        $result = $this->calc($catalog, [
            'customer' => ['registered' => true],
            'promo_code' => 'sale10',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(1916, $result['items'][0]['unit_price']);
        self::assertSame(5, $result['items'][0]['discounts']['registered_percent']);
        self::assertSame(10, $result['items'][0]['discounts']['category_percent']);
        self::assertSame(10, $result['items'][0]['discounts']['promo_percent']);
        self::assertTrue($result['promo']['applied']);
        self::assertSame('SALE10', $result['promo']['code']);
    }

    public function testStepwiseRoundingWouldDifferFromSingleRounding(): void
    {
        $catalog = (new CatalogBuilder())
            ->category('protein', percent: 5)
            ->product('whey', 10, categoryIds: ['protein'])
            ->build();

        $result = $this->calc($catalog, [
            'customer' => ['registered' => true],
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertSame(9, $result['items'][0]['unit_price']);
    }

    public function testDuplicateLinesAreMerged(): void
    {
        $result = $this->calc(
            (new CatalogBuilder())->product('whey', 2490)->build(),
            ['items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'whey', 'quantity' => 1],
            ]],
        );

        self::assertSame(2, $result['items'][0]['quantity']);
        self::assertSame(4980, $result['items'][0]['line_total']);
        self::assertCount(1, $result['items']);
    }

    public function testUnknownExpiredAndFuturePromoStayUnapplied(): void
    {
        $catalog = (new CatalogBuilder())
            ->product('whey', 1000)
            ->promo('OLD20', 20, from: '2025-01-01', to: '2025-12-31')
            ->promo('NEXT15', 15, from: '2027-01-01', to: '2027-01-31')
            ->build();

        $unknown = $this->calc($catalog, [
            'promo_code' => 'NOPE',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);
        $expired = $this->calc($catalog, [
            'promo_code' => 'OLD20',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);
        $future = $this->calc($catalog, [
            'promo_code' => 'NEXT15',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertFalse($unknown['promo']['applied']);
        self::assertSame('not_found', $unknown['promo']['reason']);
        self::assertSame('expired', $expired['promo']['reason']);
        self::assertSame('not_started', $future['promo']['reason']);
        self::assertSame(1000, $unknown['items'][0]['unit_price']);
        self::assertSame(1000, $expired['items'][0]['unit_price']);
        self::assertSame(0, $expired['items'][0]['discounts']['promo_percent']);
    }

    public function testPromoMinimumUsesSumBeforePromoDiscount(): void
    {
        $notEnough = (new CatalogBuilder())
            ->registeredPercent(10)
            ->product('whey', 1000)
            ->promo('MIN', 10, 950)
            ->build();
        $enoughOnBaseOnly = (new CatalogBuilder())
            ->product('whey', 1000)
            ->promo('MIN', 10, 950)
            ->build();

        $rejected = $this->calc($notEnough, [
            'customer' => ['registered' => true],
            'promo_code' => 'MIN',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);
        $applied = $this->calc($enoughOnBaseOnly, [
            'promo_code' => 'MIN',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);

        self::assertFalse($rejected['promo']['applied']);
        self::assertSame('min_order_not_reached', $rejected['promo']['reason']);
        self::assertSame(50, $rejected['promo']['missing_amount']);
        self::assertSame(900, $rejected['items'][0]['unit_price']);

        self::assertTrue($applied['promo']['applied']);
        self::assertSame(900, $applied['items'][0]['unit_price']);
    }

    public function testDeliveryIsAddedToTheLargerLegalEntity(): void
    {
        $catalog = (new CatalogBuilder())
            ->freeDeliveryFrom(100000)
            ->giftFrom(100000)
            ->product('whey', 3000, 'nutrition')
            ->product('shirt', 1000, 'merch')
            ->build();

        $result = $this->calc($catalog, [
            'items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'shirt', 'quantity' => 1],
            ],
        ]);

        self::assertSame([
            ['legal_entity' => 'nutrition', 'name' => 'ООО «Нутришн»', 'amount' => 3350],
            ['legal_entity' => 'merch', 'name' => 'ООО «Мерч»', 'amount' => 1000],
        ], $result['payments']);
        $this->assertConsistent($result);
    }

    public function testDeliveryTieGoesToTheEarlierLegalEntity(): void
    {
        $catalog = (new CatalogBuilder())
            ->freeDeliveryFrom(100000)
            ->giftFrom(100000)
            ->product('whey', 1000, 'nutrition')
            ->product('shirt', 1000, 'merch')
            ->build();

        $result = $this->calc($catalog, [
            'items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'shirt', 'quantity' => 1],
            ],
        ]);

        self::assertSame(1350, $result['payments'][0]['amount']);
        self::assertSame('nutrition', $result['payments'][0]['legal_entity']);
        self::assertSame(1000, $result['payments'][1]['amount']);
    }

    public function testSingleLegalEntityProducesOnePayment(): void
    {
        $catalog = (new CatalogBuilder())
            ->freeDeliveryFrom(100000)
            ->product('shirt', 1000, 'merch')
            ->build();

        $result = $this->calc($catalog, [
            'items' => [['product_id' => 'shirt', 'quantity' => 1]],
        ]);

        self::assertCount(1, $result['payments']);
        self::assertSame('merch', $result['payments'][0]['legal_entity']);
        self::assertSame(1350, $result['payments'][0]['amount']);
    }

    public function testUnknownProduct(): void
    {
        $this->expectCartError('unknown_product', (new CatalogBuilder())->build(), [
            'items' => [['product_id' => 'missing', 'quantity' => 1]],
        ]);
    }

    public function testGiftProductCannotBePurchased(): void
    {
        $this->expectCartError('product_not_for_sale', (new CatalogBuilder())->build(), [
            'items' => [['product_id' => 'sample', 'quantity' => 1]],
        ]);
    }

    public function testEmptyCart(): void
    {
        $this->expectCartError('empty_cart', (new CatalogBuilder())->product('whey', 1000)->build(), [
            'items' => [],
        ]);
    }

    public function testUnknownDelivery(): void
    {
        $this->expectCartError('unknown_delivery', (new CatalogBuilder())->product('whey', 1000)->build(), [
            'delivery' => 'drone',
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function expectCartError(string $code, Catalog $catalog, array $payload): void
    {
        try {
            $this->calc($catalog, $payload);
            self::fail("Ожидалась ошибка {$code}");
        } catch (CartException $exception) {
            self::assertSame($code, $exception->errorCode);
        }
    }

    /**
     * @param array<string, mixed> $result
     */
    private function assertConsistent(array $result): void
    {
        $paid = 0;
        foreach ($result['payments'] as $payment) {
            $paid += $payment['amount'];
        }

        self::assertSame($result['total'], $paid);
        self::assertSame($result['subtotal'] + $result['delivery']['price'], $result['total']);
        self::assertSame($result['subtotal_before_discounts'] - $result['subtotal'], $result['discount_total']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function calc(Catalog $catalog, array $payload): array
    {
        $items = [];
        foreach ($payload['items'] as $item) {
            $items[] = new CartLine($item['product_id'], $item['quantity']);
        }

        $query = new CartQuery(
            registered: (bool) ($payload['customer']['registered'] ?? false),
            promoCode: $payload['promo_code'] ?? null,
            deliveryType: $payload['delivery'] ?? 'standard',
            items: $items,
            calculatedAt: MoscowTime::parseMoment($payload['calculated_at'] ?? self::AT),
        );

        return (new CalculateCart($catalog))->execute($query)->toArray();
    }
}
