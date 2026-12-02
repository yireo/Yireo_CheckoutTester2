<?php declare(strict_types=1);
/**
 * CheckoutTester2 plugin for Magento
 *
 * @package     Yireo_CheckoutTester2
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2022 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\CheckoutTester2\Test\Integration;

use Magento\Framework\App\Config\Initial as InitialConfig;
use Magento\Framework\App\Route\ConfigInterface as RouteConfig;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Controller\Index\Success;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;

class ModuleConfigTest extends TestCase
{
    use AssertModuleIsEnabled;
    use AssertModuleIsRegistered;

    public function testModuleIsRegistered()
    {
        $this->assertModuleIsRegistered('Yireo_CheckoutTester2');
    }

    public function testModuleIsEnabled()
    {
        $this->assertModuleIsEnabled('Yireo_CheckoutTester2');
    }

    public function testModuleIsDisabledByDefault()
    {
        $this->assertSame('0', $this->getDefaultSetting('enabled'));
    }

    public function testDefaultConfigValues()
    {
        $this->assertSame('1', $this->getDefaultSetting('only_in_dev_mode'));
        $this->assertSame('0', $this->getDefaultSetting('order_id'));
        $this->assertSame('', $this->getDefaultSetting('ip'));
        $this->assertSame('', $this->getDefaultSetting('trusted_proxies'));
        $this->assertSame('0', $this->getDefaultSetting('checkout_onepage_controller_success_action'));
        $this->assertSame('0', $this->getDefaultSetting('multishipping_enabled'));
    }

    public function testFrontendRouteIsRegistered()
    {
        $routeConfig = Bootstrap::getObjectManager()->get(RouteConfig::class);
        $this->assertContains('Yireo_CheckoutTester2', $routeConfig->getModulesByFrontName('checkouttester', 'frontend'));
    }

    /**
     * @magentoAppArea frontend
     */
    public function testSuccessControllerCanBeInstantiated()
    {
        $this->assertInstanceOf(Success::class, Bootstrap::getObjectManager()->create(Success::class));
    }

    /**
     * Reads the defaults from config.xml, so values saved in the test database don't matter
     */
    private function getDefaultSetting(string $name): string
    {
        $defaults = Bootstrap::getObjectManager()->get(InitialConfig::class)->getData('default');

        return (string)($defaults['checkouttester2']['settings'][$name] ?? '');
    }
}
