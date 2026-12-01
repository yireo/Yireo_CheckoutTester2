<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Unit\Utility;

use Magento\Framework\Module\ModuleManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Config\Config;
use Yireo\CheckoutTester2\Utility\Multishipping as Target;

class MultishippingTest extends TestCase
{
    public function testIsAvailableWithSettingAndModuleEnabled()
    {
        $this->assertTrue($this->getTarget(true, true)->isAvailable());
    }

    public function testIsNotAvailableWithSettingDisabled()
    {
        $this->assertFalse($this->getTarget(false, true)->isAvailable());
    }

    public function testIsNotAvailableWithModuleDisabled()
    {
        $this->assertFalse($this->getTarget(true, false)->isAvailable());
    }

    public function testIsAvailablePassesStoreIdAndChecksMultishippingModule()
    {
        $config = $this->createMock(Config::class);
        $config->expects($this->once())->method('multishippingEnabled')->with(3)->willReturn(true);
        $moduleManager = $this->createMock(ModuleManagerInterface::class);
        $moduleManager->expects($this->once())->method('isEnabled')->with('Magento_Multishipping')->willReturn(true);

        $this->assertTrue((new Target($config, $moduleManager))->isAvailable(3));
    }

    private function getTarget(bool $settingEnabled, bool $moduleEnabled): Target
    {
        $config = $this->createMock(Config::class);
        $config->method('multishippingEnabled')->willReturn($settingEnabled);
        $moduleManager = $this->createMock(ModuleManagerInterface::class);
        $moduleManager->method('isEnabled')->willReturn($moduleEnabled);

        return new Target($config, $moduleManager);
    }
}
