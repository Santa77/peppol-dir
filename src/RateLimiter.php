<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

/**
 * Jednoduchý limit počtu dopytov za sekundu. V lookupMany() čaká bez blokovania ostatných dopytov.
 */
final class RateLimiter
{
    private float $next = 0.0;

    /** @param float $perSecond najviac toľko dopytov za sekundu, 0 = bez limitu */
    public function __construct(private readonly float $perSecond)
    {
    }

    public function wait(): void
    {
        if ($this->perSecond <= 0) {
            return;
        }
        $now = microtime(true);
        $at = max($now, $this->next);
        $this->next = $at + 1 / $this->perSecond;
        Async::sleep($at - $now);
    }
}
