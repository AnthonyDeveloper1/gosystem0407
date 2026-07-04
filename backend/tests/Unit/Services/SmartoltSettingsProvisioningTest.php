<?php

namespace Tests\Unit\Services;

use App\Services\SmartoltSettingsService;
use PHPUnit\Framework\TestCase;

class SmartoltSettingsProvisioningTest extends TestCase
{
    public function test_default_overrides_include_both_olts(): void
    {
        $service = new SmartoltSettingsService();
        $overrides = $service->defaultOltProvisioningOverrides();

        $oltIds = array_column($overrides, 'olt_id');
        $this->assertContains('1', $oltIds);
        $this->assertContains('6', $oltIds);
    }

    public function test_find_override_for_ma5800(): void
    {
        $service = new SmartoltSettingsService();
        $setting = new \App\Models\SmartoltSetting(['provisioning_config' => null]);
        $override = $service->findOltProvisioningOverride('1', $setting);

        $this->assertNotNull($override);
        $this->assertSame('2002', $override['mgmt_vlan_id']);
    }

    public function test_find_override_for_ma5608t(): void
    {
        $service = new SmartoltSettingsService();
        $setting = new \App\Models\SmartoltSetting(['provisioning_config' => null]);
        $override = $service->findOltProvisioningOverride('6', $setting);

        $this->assertNotNull($override);
        $this->assertSame('3002', $override['mgmt_vlan_id']);
    }

    public function test_unknown_olt_has_no_override(): void
    {
        $service = new SmartoltSettingsService();
        $setting = new \App\Models\SmartoltSetting(['provisioning_config' => null]);
        $this->assertNull($service->findOltProvisioningOverride('99', $setting));
    }
}
