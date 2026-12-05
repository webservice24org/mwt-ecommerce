<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

/** Pure source facts, scoped to one already-read source in a resolver batch. */
final class DerivativeSourceSnapshot
{
    private ?string $digest = null;

    /** @var array{0: int, 1: int}|false|null */
    private array|false|null $header = null;

    public function __construct(
        public readonly string $path,
        public readonly string $bytes,
    ) {}

    public function digest(): string
    {
        if ($this->digest !== null) {
            return $this->digest;
        }

        return $this->digest = hash('sha256', $this->bytes);
    }

    /** @return array{0: int, 1: int}|false */
    public function header(): array|false
    {
        if ($this->header !== null) {
            return $this->header;
        }

        $header = @getimagesizefromstring($this->bytes);

        return $this->header = $header === false ? false : [$header[0], $header[1]];
    }
}
