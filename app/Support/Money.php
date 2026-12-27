<?php

namespace Modules\Ecommerce\Support;

use InvalidArgumentException;

/**
 * Amounts are stored as integer cents so arithmetic never rounds through floats.
 */
class Money
{
    public const PATTERN = '/^\d{1,9}(\.\d{1,2})?$/';

    public static function toCents(string|int $amount): int
    {
        $amount = trim((string) $amount);

        if (! preg_match(self::PATTERN, $amount)) {
            throw new InvalidArgumentException("Invalid money amount [{$amount}].");
        }

        [$units, $cents] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $units * 100 + (int) str_pad($cents, 2, '0');
    }

    public static function toDecimal(?int $cents): string
    {
        if ($cents === null) {
            return '';
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function format(int $cents): string
    {
        return '$'.number_format(intdiv($cents, 100)).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
