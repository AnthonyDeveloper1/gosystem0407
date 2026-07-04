<?php

namespace App\Support;

use App\Services\SmartoltSettingsService;

/**
 * @deprecated Use SmartoltSettingsService::sanitizeAuthorizeField()
 */
class SmartoltTextSanitizer
{
    public static function forAuthorizeField(?string $value, int $maxLength = 500): ?string
    {
        return SmartoltSettingsService::sanitizeAuthorizeField($value, $maxLength);
    }
}
