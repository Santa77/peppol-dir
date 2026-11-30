<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

/** Hodnota poľa `smpStatus` vo výsledku lookup(). */
enum SmpStatus: string
{
    case Available = 'available';
    case NotFound = 'not_found';
    case Unavailable = 'unavailable';
    case NotChecked = 'not_checked';
}
