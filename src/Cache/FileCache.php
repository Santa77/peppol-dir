<?php

declare(strict_types=1);

namespace Santa77\PeppolDir\Cache;

use RuntimeException;

/** Cache v súboroch (JSON) pre viac PHP procesov. Zápis je atómový (dočasný súbor a premenovanie). */
final class FileCache implements CacheInterface
{
    public function __construct(private readonly string $directory)
    {
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Cache directory '$directory' cannot be created.");
        }
    }

    public function get(string $key): ?array
    {
        $file = $this->file($key);
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }
        $item = json_decode($raw, true);
        if (!is_array($item) || !isset($item['expires'], $item['value']) || $item['expires'] <= time()) {
            @unlink($file);
            return null;
        }
        return is_array($item['value']) ? $item['value'] : null;
    }

    public function set(string $key, array $value, int $ttl): void
    {
        $file = $this->file($key);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode(['expires' => time() + $ttl, 'value' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || @file_put_contents($tmp, $json) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException("Cache file '$file' cannot be written.");
        }
    }

    private function file(string $key): string
    {
        return rtrim($this->directory, '/\\') . '/peppoldir-' . sha1($key) . '.json';
    }
}
