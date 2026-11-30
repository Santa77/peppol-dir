<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

/**
 * Plánovač založený na Fibers a curl_multi. Kód lookup() zostáva sekvenčný: keď čaká na sieť
 * alebo na limiter, fiber sa pozastaví a beží ďalší dopyt.
 *
 * @internal
 */
final class Async
{
    private static bool $active = false;

    public static function isActive(): bool
    {
        return self::$active;
    }

    /** Spí bez blokovania ostatných dopytov, ak beží v plánovači. */
    public static function sleep(float $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }
        if (self::$active && \Fiber::getCurrent() !== null) {
            \Fiber::suspend(['wait', microtime(true) + $seconds]);
            return;
        }
        usleep((int) round($seconds * 1_000_000));
    }

    /** @return array{0: int, 1: string, 2: ?string} */
    public static function fetch(string $url): array
    {
        [$curl, $state] = Http::prepare($url);
        return \Fiber::suspend(['curl', $curl, $state]);
    }

    /**
     * Spustí úlohy s najviac $concurrency súčasne rozbehnutými. Poradie výsledkov zodpovedá vstupu.
     *
     * @param array<string|int, callable(): mixed> $tasks
     * @return array<string|int, array{ok?: mixed, error?: \Throwable}>
     */
    public static function run(array $tasks, int $concurrency = 8): array
    {
        if (self::$active) {
            $out = [];
            foreach ($tasks as $key => $task) {
                try {
                    $out[$key] = ['ok' => $task()];
                } catch (\Throwable $e) {
                    $out[$key] = ['error' => $e];
                }
            }
            return $out;
        }

        $concurrency = max(1, $concurrency);
        self::$active = true;
        $multi = curl_multi_init();
        $queue = $tasks;
        $running = [];
        $results = [];

        $step = static function (string|int $key, callable $advance) use (&$running, &$results, $multi): void {
            $fiber = $running[$key]['fiber'];
            try {
                $signal = $advance($fiber);
            } catch (\Throwable $e) {
                $results[$key] = ['error' => $e];
                unset($running[$key]);
                return;
            }
            if ($fiber->isTerminated()) {
                $results[$key] = ['ok' => $fiber->getReturn()];
                unset($running[$key]);
            } elseif (($signal[0] ?? null) === 'curl') {
                curl_multi_add_handle($multi, $signal[1]);
                $running[$key]['curl'] = $signal[1];
                $running[$key]['state'] = $signal[2];
            } else {
                $running[$key]['until'] = $signal[1] ?? microtime(true);
            }
        };

        try {
            while ($queue !== [] || $running !== []) {
                while ($queue !== [] && count($running) < $concurrency) {
                    $key = array_key_first($queue);
                    $task = $queue[$key];
                    unset($queue[$key]);
                    $running[$key] = ['fiber' => new \Fiber($task), 'curl' => null, 'state' => null, 'until' => null];
                    $step($key, static fn (\Fiber $fiber) => $fiber->start());
                }

                $now = microtime(true);
                foreach ($running as $key => $slot) {
                    if (isset($running[$key]) && $slot['until'] !== null && $slot['until'] <= $now) {
                        $running[$key]['until'] = null;
                        $step($key, static fn (\Fiber $fiber) => $fiber->resume(null));
                    }
                }

                $active = 0;
                curl_multi_exec($multi, $active);
                while (($info = curl_multi_info_read($multi)) !== false) {
                    foreach ($running as $key => $slot) {
                        if ($slot['curl'] === $info['handle']) {
                            curl_multi_remove_handle($multi, $info['handle']);
                            $running[$key]['curl'] = null;
                            if ($info['result'] === CURLE_OK) {
                                $payload = Http::result($info['handle'], $slot['state']);
                                $step($key, static fn (\Fiber $fiber) => $fiber->resume($payload));
                            } else {
                                $error = new TransientException('HTTPS request failed: ' . curl_strerror($info['result']));
                                $step($key, static fn (\Fiber $fiber) => $fiber->throw($error));
                            }
                            break;
                        }
                    }
                }

                if ($running !== []) {
                    $waiting = array_filter(array_column($running, 'until'), static fn ($v): bool => $v !== null);
                    $hasCurl = array_filter(array_column($running, 'curl')) !== [];
                    if ($hasCurl) {
                        if (curl_multi_select($multi, 0.05) === -1) {
                            usleep(2000);
                        }
                    } elseif ($waiting !== []) {
                        usleep((int) max(1000, min(50000, (min($waiting) - microtime(true)) * 1_000_000)));
                    }
                }
            }
        } finally {
            foreach ($running as $slot) {
                if ($slot['curl'] !== null) {
                    curl_multi_remove_handle($multi, $slot['curl']);
                }
            }
            curl_multi_close($multi);
            self::$active = false;
        }

        $ordered = [];
        foreach (array_keys($tasks) as $key) {
            $ordered[$key] = $results[$key];
        }
        return $ordered;
    }
}
