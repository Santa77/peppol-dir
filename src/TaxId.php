<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

use InvalidArgumentException;

/**
 * Normalizácia a offline kontrola slovenského DIČ / IČ DPH / Peppol ID (schéma 0245).
 */
final class TaxId
{
    public const SCHEME = '0245';

    /**
     * Vráti Peppol ID v tvare `0245:XXXXXXXXXX`.
     *
     * @throws InvalidArgumentException pri nepodporovanom tvare alebo (ak je kontrola zapnutá) pri nesprávnom kontrolnom súčte
     */
    public static function normalize(string $input, bool $validateChecksum = true): string
    {
        if (!preg_match('/\A(?:SK|0245:)?([0-9]{10})\z/i', trim($input), $match)) {
            throw new InvalidArgumentException('Expected a Slovak DIČ, SK-prefixed IČ DPH or 0245 identifier.');
        }
        if ($validateChecksum && !self::isValid($match[1])) {
            throw new InvalidArgumentException('The identifier has an invalid checksum (the number must be divisible by 11).');
        }
        return self::SCHEME . ':' . $match[1];
    }

    /**
     * Kontrola 10-miestneho DIČ bez siete: prvá číslica nie je nula a číslo je deliteľné 11.
     * Akceptuje aj predponu `SK` alebo `0245:`.
     */
    public static function isValid(string $input): bool
    {
        if (!preg_match('/\A(?:SK|0245:)?([1-9][0-9]{9})\z/i', trim($input), $match)) {
            return false;
        }
        return (int) $match[1] % 11 === 0;
    }
}
