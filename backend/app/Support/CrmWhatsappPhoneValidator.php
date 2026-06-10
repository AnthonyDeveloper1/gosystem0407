<?php

namespace App\Support;

class CrmWhatsappPhoneValidator
{
    public static function isValid(?string $phone): bool
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return false;
        }

        if (strlen($digits) === 9) {
            return str_starts_with($digits, '9');
        }

        if (strlen($digits) === 11) {
            return str_starts_with($digits, '51') && ($digits[2] ?? '') === '9';
        }

        return false;
    }
}
