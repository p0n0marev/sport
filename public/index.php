<?php

declare(strict_types=1);

use App\Http\JsonResponse;
use App\Http\Kernel;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $kernel = Kernel::fromCatalogFile(dirname(__DIR__) . '/data/catalog.json');
} catch (Throwable $exception) {
    error_log($exception->__toString());
    $response = JsonResponse::error(500, 'catalog_unavailable', 'Каталог недоступен');
    http_response_code($response->status);
    header('Content-Type: application/json; charset=utf-8');
    echo $response->body;

    return;
}

$response = $kernel->handle(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/',
    file_get_contents('php://input') ?: '',
);

http_response_code($response->status);
header('Content-Type: application/json; charset=utf-8');
echo $response->body;
