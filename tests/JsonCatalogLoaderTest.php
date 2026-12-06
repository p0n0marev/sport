<?php

declare(strict_types=1);

namespace App\Tests;

use App\Catalog\JsonCatalogLoader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class JsonCatalogLoaderTest extends TestCase
{
    public function testShopCatalogLoads(): void
    {
        $catalog = (new JsonCatalogLoader())->loadFile(dirname(__DIR__) . '/data/catalog.json');

        self::assertSame(2490, $catalog->product('whey')?->price);
        self::assertSame('merch', $catalog->product('shaker')?->legalEntityId);
        self::assertFalse($catalog->product('protein-sample')?->purchasable);
        self::assertNotNull($catalog->promoCode('sale10'));
        self::assertNotNull($catalog->deliveryMethod('express'));
        self::assertFalse($catalog->deliveryMethod('express')?->canBeFree);
    }

    public function testRejectsACategoryCycle(): void
    {
        $json = <<<'JSON'
        {
            "registered_discount_percent": 5,
            "free_delivery_from": 3000,
            "legal_entities": [{"id": "nutrition", "name": "ООО"}],
            "delivery_methods": [{"id": "standard", "price": 350, "can_be_free": true}],
            "gift": null,
            "categories": [
                {"id": "a", "name": "A", "parent_id": "b", "promotion": null},
                {"id": "b", "name": "B", "parent_id": "a", "promotion": null}
            ],
            "products": [],
            "promo_codes": []
        }
        JSON;

        $this->expectException(RuntimeException::class);
        (new JsonCatalogLoader())->loadJson($json);
    }
}
