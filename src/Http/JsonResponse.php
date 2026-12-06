<?php

declare(strict_types=1);

namespace App\Http;

final readonly class JsonResponse
{
    public function __construct(
        public int $status,
        public string $body,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function json(int $status, array $payload): self
    {
        return new self(
            $status,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );
    }

    public static function error(int $status, string $code, string $message): self
    {
        return self::json($status, [
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ]);
    }
}
