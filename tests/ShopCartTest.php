<?php

declare(strict_types=1);

namespace App\Tests;

use App\Catalog\JsonCatalogLoader;
use App\Http\Kernel;
use App\FrozenClock;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ShopCartTest extends TestCase
{
    private const AT = '2026-12-04T12:00:00+03:00';

    public function testRegisteredCartSplitsPaymentsAndDropsStandardDelivery(): void
    {
        $body = $this->calculate([
            'customer' => ['registered' => true],
            'delivery' => 'standard',
            'items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'tshirt', 'quantity' => 1],
            ],
        ]);

        self::assertSame(2129, $body['items'][0]['unit_price']);
        self::assertSame('protein', $body['items'][0]['discounts']['category_id']);
        self::assertSame(1607, $body['items'][1]['unit_price']);
        self::assertSame('clothing', $body['items'][1]['discounts']['category_id']);
        self::assertSame(3736, $body['subtotal']);
        self::assertSame(744, $body['discount_total']);
        self::assertTrue($body['delivery']['free']);
        self::assertNull($body['gift']);
        self::assertSame(3736, $body['total']);
        self::assertSame(2129, $body['payments'][0]['amount']);
        self::assertSame(1607, $body['payments'][1]['amount']);
    }

    public function testPromoStacksAndVitaminsIgnoreHiddenPromotion(): void
    {
        $withPromo = $this->calculate([
            'customer' => ['registered' => true],
            'promo_code' => 'SALE10',
            'delivery' => 'standard',
            'items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'tshirt', 'quantity' => 1],
            ],
        ]);
        $vitamins = $this->calculate([
            'customer' => ['registered' => true],
            'delivery' => 'standard',
            'items' => [['product_id' => 'multi', 'quantity' => 1]],
        ]);
        $shaker = $this->calculate([
            'customer' => ['registered' => true],
            'delivery' => 'standard',
            'items' => [['product_id' => 'shaker', 'quantity' => 1]],
        ]);

        self::assertSame(1916, $withPromo['items'][0]['unit_price']);
        self::assertSame(1446, $withPromo['items'][1]['unit_price']);
        self::assertSame(3362, $withPromo['total']);
        self::assertSame(803, $vitamins['items'][0]['unit_price']);
        self::assertSame('sport-nutrition', $vitamins['items'][0]['discounts']['category_id']);
        self::assertSame(590, $shaker['items'][0]['unit_price']);
        self::assertSame('protein', $shaker['items'][0]['discounts']['category_id']);
        self::assertSame('merch', $shaker['items'][0]['legal_entity']);
    }

    public function testGiftStaysFreeAndExpressIsChargedToTheLargerEntity(): void
    {
        $body = $this->calculate([
            'customer' => ['registered' => true],
            'delivery' => 'express',
            'items' => [
                ['product_id' => 'whey', 'quantity' => 2],
                ['product_id' => 'tshirt', 'quantity' => 1],
            ],
        ]);

        self::assertSame(5865, $body['subtotal']);
        self::assertSame('protein-sample', $body['gift']['product_id']);
        self::assertSame(790, $body['delivery']['price']);
        self::assertSame(6655, $body['total']);
        self::assertSame('nutrition', $body['payments'][0]['legal_entity']);
        self::assertSame(5048, $body['payments'][0]['amount']);
        self::assertSame(1607, $body['payments'][1]['amount']);
    }

    public function testBigPromoAppliesOnlyAfterTheMinimumOnTheDiscountedSum(): void
    {
        $small = $this->calculate([
            'customer' => ['registered' => true],
            'promo_code' => 'BIG7',
            'delivery' => 'standard',
            'items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'tshirt', 'quantity' => 1],
            ],
        ]);
        $large = $this->calculate([
            'customer' => ['registered' => true],
            'promo_code' => 'BIG7',
            'delivery' => 'standard',
            'items' => [
                ['product_id' => 'whey', 'quantity' => 2],
                ['product_id' => 'tshirt', 'quantity' => 1],
            ],
        ]);

        self::assertFalse($small['promo']['applied']);
        self::assertSame(1264, $small['promo']['missing_amount']);
        self::assertSame(3736, $small['subtotal']);
        self::assertTrue($large['promo']['applied']);
        self::assertSame(1980, $large['items'][0]['unit_price']);
        self::assertSame(1494, $large['items'][1]['unit_price']);
        self::assertSame(5454, $large['subtotal']);
        self::assertNotNull($large['gift']);
    }

    public function testClothingPromotionEndsOn15DecemberInclusive(): void
    {
        $lastDay = $this->calculate([
            'customer' => ['registered' => true],
            'delivery' => 'standard',
            'calculated_at' => '2026-12-15T23:59:59+03:00',
            'items' => [['product_id' => 'tshirt', 'quantity' => 1]],
        ]);
        $nextDay = $this->calculate([
            'customer' => ['registered' => true],
            'delivery' => 'standard',
            'calculated_at' => '2026-12-16T00:00:00+03:00',
            'items' => [['product_id' => 'tshirt', 'quantity' => 1]],
        ]);

        self::assertSame(1607, $lastDay['items'][0]['unit_price']);
        self::assertSame(1891, $nextDay['items'][0]['unit_price']);
        self::assertSame(0, $nextDay['items'][0]['discounts']['category_percent']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function calculate(array $payload): array
    {
        $payload['calculated_at'] ??= self::AT;
        $catalog = (new JsonCatalogLoader())->loadFile(dirname(__DIR__) . '/data/catalog.json');
        $kernel = Kernel::fromCatalog(
            $catalog,
            new FrozenClock(new DateTimeImmutable(self::AT)),
        );
        $response = $kernel->handle(
            'POST',
            '/api/v1/cart/calculate',
            json_encode($payload, JSON_THROW_ON_ERROR),
        );

        self::assertSame(200, $response->status, $response->body);
        $decoded = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
