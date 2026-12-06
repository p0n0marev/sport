<?php

declare(strict_types=1);

namespace App\Http;

use App\Cart\CalculateCart;
use App\Cart\CartException;
use App\Catalog\Catalog;
use App\Catalog\JsonCatalogLoader;
use App\Clock;
use App\SystemClock;
use Throwable;

final class Kernel
{
    public function __construct(
        private readonly CalculateCart $calculateCart,
        private readonly CartQueryParser $parser,
    ) {
    }

    public static function fromCatalogFile(string $path, ?Clock $clock = null): self
    {
        $clock ??= new SystemClock();

        return new self(
            new CalculateCart((new JsonCatalogLoader())->loadFile($path)),
            new CartQueryParser($clock),
        );
    }

    public static function fromCatalog(Catalog $catalog, Clock $clock): self
    {
        return new self(new CalculateCart($catalog), new CartQueryParser($clock));
    }

    public function handle(string $method, string $uri, string $body): JsonResponse
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path)) {
            $path = '/';
        }

        try {
            return $this->route($method, $path, $body);
        } catch (CartException $exception) {
            return JsonResponse::error($exception->httpStatus, $exception->errorCode, $exception->getMessage());
        } catch (Throwable $exception) {
            error_log($exception->__toString());

            return JsonResponse::error(500, 'internal_error', 'Внутренняя ошибка');
        }
    }

    private function route(string $method, string $path, string $body): JsonResponse
    {
        if ($method === 'GET' && $path === '/api/v1/health') {
            return JsonResponse::json(200, ['status' => 'ok']);
        }

        if ($path === '/api/v1/cart/calculate') {
            if ($method !== 'POST') {
                return JsonResponse::error(405, 'method_not_allowed', 'Нужен метод POST');
            }

            $result = $this->calculateCart->execute($this->parser->parse($body));

            return JsonResponse::json(200, $result->toArray());
        }

        if ($method === 'GET' && $path === '/') {
            return JsonResponse::json(200, [
                'service' => 'cart-calculator',
                'calculate' => 'POST /api/v1/cart/calculate',
            ]);
        }

        return JsonResponse::error(404, 'not_found', 'Маршрут не найден');
    }
}
