<?php

namespace App\Support;

use InvalidArgumentException;

class CrmWhatsappPhoneNormalizer
{
    public static function normalize(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            throw new InvalidArgumentException('El número debe contener solo dígitos.');
        }

        if (! ctype_digit($digits)) {
            throw new InvalidArgumentException('El número debe contener solo dígitos.');
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '9')) {
            $digits = '51' . $digits;
        }

        return $digits;
    }
}
