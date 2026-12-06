<?php

declare(strict_types=1);

namespace App\Tests;

use App\FrozenClock;
use App\Http\Kernel;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    public function testHealthAndUnknownRoute(): void
    {
        $kernel = $this->kernel();

        $health = $kernel->handle('GET', '/api/v1/health', '');
        $missing = $kernel->handle('GET', '/api/v1/missing', '');
        $wrongMethod = $kernel->handle('GET', '/api/v1/cart/calculate', '');

        self::assertSame(200, $health->status);
        self::assertSame(404, $missing->status);
        self::assertSame(405, $wrongMethod->status);
    }

    public function testInvalidJsonAndUnknownProduct(): void
    {
        $kernel = $this->kernel();

        $invalid = $kernel->handle('POST', '/api/v1/cart/calculate', '{');
        $unknown = $kernel->handle('POST', '/api/v1/cart/calculate', json_encode([
            'delivery' => 'standard',
            'calculated_at' => '2026-12-04T12:00:00+03:00',
            'items' => [['product_id' => 'nope', 'quantity' => 1]],
        ], JSON_THROW_ON_ERROR));
        $badQuantity = $kernel->handle('POST', '/api/v1/cart/calculate', json_encode([
            'delivery' => 'standard',
            'items' => [['product_id' => 'whey', 'quantity' => '1']],
        ], JSON_THROW_ON_ERROR));

        self::assertSame(400, $invalid->status);
        self::assertSame('invalid_json', $this->code($invalid->body));
        self::assertSame(422, $unknown->status);
        self::assertSame('unknown_product', $this->code($unknown->body));
        self::assertSame(400, $badQuantity->status);
    }

    private function kernel(): Kernel
    {
        return Kernel::fromCatalogFile(
            dirname(__DIR__) . '/data/catalog.json',
            new FrozenClock(new DateTimeImmutable('2026-12-04T12:00:00+03:00')),
        );
    }

    private function code(string $body): string
    {
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

        return $decoded['error']['code'];
    }
}
