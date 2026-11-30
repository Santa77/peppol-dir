<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

/** Hodnota poľa `registration` vo výsledku lookup(). */
enum Registration: string
{
    case Registered = 'registered';
    case NotRegistered = 'not_registered';
    case Unknown = 'unknown';
}
