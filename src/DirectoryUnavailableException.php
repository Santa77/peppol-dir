<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

use RuntimeException;

/** Peppol Directory neodpovedá alebo vrátilo nepoužiteľnú odpoveď. DIČ lookup bez Directory funguje ďalej. */
final class DirectoryUnavailableException extends RuntimeException
{
}
