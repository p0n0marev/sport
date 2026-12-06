<?php

declare(strict_types=1);

namespace App\Cart;

final readonly class PromoApplication
{
    private function __construct(
        public ?string $code,
        public bool $applied,
        public int $percent,
        public ?string $reason,
        public ?string $message,
        public ?int $minOrder,
        public ?int $missingAmount,
    ) {
    }

    public static function none(): self
    {
        return new self(null, false, 0, null, null, null, null);
    }

    public static function applied(string $code, int $percent): self
    {
        return new self($code, true, $percent, null, null, null, null);
    }

    public static function rejected(
        string $code,
        string $reason,
        string $message,
        ?int $minOrder = null,
        ?int $missingAmount = null,
    ): self {
        return new self($code, false, 0, $reason, $message, $minOrder, $missingAmount);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function toArray(): ?array
    {
        if ($this->code === null) {
            return null;
        }

        $payload = [
            'code' => $this->code,
            'applied' => $this->applied,
            'percent' => $this->percent,
        ];

        if (!$this->applied) {
            $payload['reason'] = $this->reason;
            $payload['message'] = $this->message;
            if ($this->minOrder !== null) {
                $payload['min_order'] = $this->minOrder;
                $payload['missing_amount'] = $this->missingAmount;
            }
        }

        return $payload;
    }
}
