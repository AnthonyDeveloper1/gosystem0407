<?php

namespace Tests\Unit\Support;

use App\Services\SmartoltSettingsService;
use PHPUnit\Framework\TestCase;

class SmartoltTextSanitizerTest extends TestCase
{
    public function test_removes_hash_and_degree_symbols(): void
    {
        $result = SmartoltSettingsService::sanitizeAuthorizeField('Mz L Lt #5 N 10 Urb. Ccochapampa');

        $this->assertNotNull($result);
        $this->assertStringNotContainsString('#', $result);
        $this->assertStringNotContainsString('°', $result);
    }

    public function test_transliterates_accents(): void
    {
        $result = SmartoltSettingsService::sanitizeAuthorizeField('Av. José Olaya, Mz. A');

        $this->assertNotNull($result);
        $this->assertStringNotContainsString('é', $result);
    }

    public function test_returns_null_for_empty_after_sanitize(): void
    {
        $this->assertNull(SmartoltSettingsService::sanitizeAuthorizeField('###'));
    }

    public function test_keeps_allowed_punctuation(): void
    {
        $result = SmartoltSettingsService::sanitizeAuthorizeField("Calle 1, Mz A (frente al parque)");

        $this->assertNotNull($result);
        $this->assertStringContainsString(',', $result);
        $this->assertStringContainsString('(', $result);
    }
}
