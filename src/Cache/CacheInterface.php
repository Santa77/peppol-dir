<?php

declare(strict_types=1);

namespace Santa77\PeppolDir\Cache;

/**
 * Minimálne rozhranie cache pre výsledky lookup() a vyhľadávania podľa názvu.
 * Pre PSR-16 použi Psr16Cache.
 */
interface CacheInterface
{
    /** @return array<mixed>|null null, ak záznam chýba alebo expiroval */
    public function get(string $key): ?array;

    /** @param array<mixed> $value */
    public function set(string $key, array $value, int $ttl): void;
}
