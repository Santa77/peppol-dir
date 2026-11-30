<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

use RuntimeException;

/**
 * Prechodná chyba prenosu (spojenie, timeout). Len takéto chyby a HTTP 429/502/503/504 sa opakujú.
 * Vlastný transport môže túto výnimku hádzať, ak chce opakovanie povoliť.
 */
class TransientException extends RuntimeException
{
}
