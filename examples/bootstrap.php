<?php

declare(strict_types=1);

// V tvojej aplikácii stačí: require __DIR__ . '/vendor/autoload.php';
foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        return;
    }
}
require __DIR__ . '/../src/autoload.php';
