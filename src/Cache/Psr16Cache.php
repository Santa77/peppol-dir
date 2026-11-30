<?php

declare(strict_types=1);

namespace Santa77\PeppolDir\Cache;

/**
 * Adaptér na ľubovoľnú PSR-16 cache (Symfony Cache, Laravel Cache store, ...) bez závislosti na psr/simple-cache.
 * Kľúče sú v tvare povolenom PSR-16 (písmená, číslice, bodka, podčiarkovník).
 */
final class Psr16Cache implements CacheInterface
{
    /** @param object $cache objekt s metódami get(string $key, mixed $default = null) a set(string $key, mixed $value, int $ttl) */
    public function __construct(private readonly object $cache)
    {
    }

    public function get(string $key): ?array
    {
        $value = $this->cache->get($this->key($key));
        return is_array($value) ? $value : null;
    }

    public function set(string $key, array $value, int $ttl): void
    {
        $this->cache->set($this->key($key), $value, $ttl);
    }

    private function key(string $key): string
    {
        return 'peppoldir.' . sha1($key);
    }
}
