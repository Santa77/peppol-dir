<?php

declare(strict_types=1);

namespace Santa77\PeppolDir\Cache;

/** Cache v pamäti procesu. Hodí sa pre jeden beh skriptu alebo dlho bežiaci worker. */
final class InMemoryCache implements CacheInterface
{
    /** @var array<string, array{0: float, 1: array<mixed>}> */
    private array $items = [];

    public function get(string $key): ?array
    {
        $item = $this->items[$key] ?? null;
        if ($item === null) {
            return null;
        }
        if ($item[0] <= microtime(true)) {
            unset($this->items[$key]);
            return null;
        }
        return $item[1];
    }

    public function set(string $key, array $value, int $ttl): void
    {
        $this->items[$key] = [microtime(true) + $ttl, $value];
    }
}
