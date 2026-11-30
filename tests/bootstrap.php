<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "  ok  $message\n";
}

/** Overí, že blok vyhodí výnimku daného typu. */
function throws(string $class, callable $fn, string $message): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        check($e instanceof $class, $message . ' (' . get_class($e) . ': ' . $e->getMessage() . ')');
        return;
    }
    throw new RuntimeException($message . ': výnimka nenastala');
}
