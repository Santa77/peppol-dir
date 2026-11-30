<?php

declare(strict_types=1);

/**
 * Cache cez ľubovoľnú PSR-16 knižnicu (Symfony Cache, Laravel Cache store, ...) pomocou adaptéra Psr16Cache.
 * Tu sa používa jednoduchý objekt s metódami get() a set(), v aplikácii dosaď svoju PSR-16 cache.
 *
 *   php examples/06-psr16-cache.php
 */

require __DIR__ . '/bootstrap.php';

use Santa77\PeppolDir\Cache\Psr16Cache;
use Santa77\PeppolDir\PeppolDir;

// Symfony: new Psr16Cache(new \Symfony\Component\Cache\Psr16Cache($pool))
// Laravel: new Psr16Cache(Cache::store('redis'))
$store = new class {
    /** @var array<string, mixed> */
    public array $items = [];
    public function get(string $key, mixed $default = null): mixed { return $this->items[$key] ?? $default; }
    public function set(string $key, mixed $value, int $ttl): bool { $this->items[$key] = $value; return true; }
};

$peppol = new PeppolDir(cache: new Psr16Cache($store), cacheTtl: 600);
$peppol->lookup('2022081721', includeDirectory: false);
$again = $peppol->lookup('2022081721', includeDirectory: false);

echo 'Druhé volanie z cache: ' . ($again['fromCache'] ? 'áno' : 'nie') . "\n";
echo 'Kľúč v PSR-16 úložisku: ' . array_key_first($store->items) . "\n";
