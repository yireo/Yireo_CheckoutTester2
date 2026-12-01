<?php declare(strict_types=1);
/**
 * Yireo CheckoutTester2 for Magento
 *
 * @package     Yireo_CheckoutTester2
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2022 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\CheckoutTester2\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use \Yireo\CheckoutTester2\Config\Config as Target;
use Yireo\CheckoutTester2\Test\Unit\Mock\HelperContextMock;

class ConfigTest extends TestCase
{
    /**
     * Import mocking behaviour
     */
    use HelperContextMock;

    /**
     * Test whether the enabled flag works
     */
    public function testEnabled()
    {
        $this->setScopeConfigValue('checkouttester2/settings/enabled', 1);
        $target = $this->getTargetObject();
        $this->assertSame(true, $target->enabled());

        $this->setScopeConfigValue('checkouttester2/settings/enabled', 0);
        $target = $this->getTargetObject();
        $this->assertSame(false, $target->enabled());
    }

    /**
     * Test whether the URL returns some value
     */
    public function testGetOrderIdFromConfig()
    {
        $this->setScopeConfigValue('checkouttester2/settings/order_id', '42');
        $target = $this->getTargetObject();
        $this->assertSame(42, $target->getOrderIdFromConfig());
        $this->assertNotSame(41, $target->getOrderIdFromConfig());
    }

    /**
     * Test whether the URL returns some value
     */
    public function testAllowDispatchCheckoutOnepageControllerSuccessAction()
    {
        $this->setScopeConfigValue('checkouttester2/settings/checkout_onepage_controller_success_action', 1);
        $target = $this->getTargetObject();
        $this->assertSame(true, $target->allowDispatchCheckoutOnepageControllerSuccessAction());

        $this->setScopeConfigValue('checkouttester2/settings/checkout_onepage_controller_success_action', 0);
        $target = $this->getTargetObject();
        $this->assertSame(false, $target->allowDispatchCheckoutOnepageControllerSuccessAction());
    }

    public function testEnabledOnlyInDeveloperMode()
    {
        $this->setScopeConfigValue('checkouttester2/settings/enabled', 1);
        $this->setScopeConfigValue('checkouttester2/settings/only_in_dev_mode', 1);

        $target = $this->getTargetObject(State::MODE_DEVELOPER);
        $this->assertSame(true, $target->enabled());

        $target = $this->getTargetObject(State::MODE_PRODUCTION);
        $this->assertSame(false, $target->enabled());

        $target = $this->getTargetObject(State::MODE_DEFAULT);
        $this->assertSame(false, $target->enabled());
    }

    public function testEnabledInProductionModeWhenNotRestrictedToDeveloperMode()
    {
        $this->setScopeConfigValue('checkouttester2/settings/enabled', 1);
        $this->setScopeConfigValue('checkouttester2/settings/only_in_dev_mode', 0);

        $target = $this->getTargetObject(State::MODE_PRODUCTION);
        $this->assertSame(true, $target->enabled());
    }

    public function testEnabledInProductionModeWhenOnlyInDevModeIsNotSet()
    {
        $this->setScopeConfigValue('checkouttester2/settings/enabled', 1);

        $target = $this->getTargetObject(State::MODE_PRODUCTION);
        $this->assertSame(true, $target->enabled());
    }

    public function testIsDeveloperMode()
    {
        $this->assertSame(true, $this->getTargetObject(State::MODE_DEVELOPER)->isDeveloperMode());
        $this->assertSame(false, $this->getTargetObject(State::MODE_PRODUCTION)->isDeveloperMode());
        $this->assertSame(false, $this->getTargetObject(State::MODE_DEFAULT)->isDeveloperMode());
    }

    public function testGetTrustedProxies()
    {
        $this->setScopeConfigValue('checkouttester2/settings/trusted_proxies', '10.0.0.1,10.0.0.2', 'default');
        $target = $this->getTargetObject();
        $this->assertSame('10.0.0.1,10.0.0.2', $target->getTrustedProxies());
    }

    public function testDisabledInDeveloperMode()
    {
        $this->setScopeConfigValue('checkouttester2/settings/enabled', 0);
        $this->setScopeConfigValue('checkouttester2/settings/only_in_dev_mode', 1);

        $target = $this->getTargetObject(State::MODE_DEVELOPER);
        $this->assertSame(false, $target->enabled());
    }

    public function testGetIpAddress()
    {
        $this->setScopeConfigValue('checkouttester2/settings/ip', '127.0.0.1,10.0.0.1', 'default');
        $target = $this->getTargetObject();
        $this->assertSame('127.0.0.1,10.0.0.1', $target->getIpAddress());
    }

    public function testGetIpAddressIgnoresStoreScope()
    {
        $this->setScopeConfigValue('checkouttester2/settings/ip', '*');
        $this->setScopeConfigValue('checkouttester2/settings/trusted_proxies', '10.0.0.1');
        $target = $this->getTargetObject();
        $this->assertSame('', $target->getIpAddress());
        $this->assertSame('', $target->getTrustedProxies());
    }

    public function testGetIpAddressWhenEmpty()
    {
        $target = $this->getTargetObject();
        $this->assertSame('', $target->getIpAddress());
    }

    public function testGetOrderIdFromConfigWhenEmpty()
    {
        $this->setScopeConfigValue('checkouttester2/settings/order_id', '');
        $target = $this->getTargetObject();
        $this->assertSame(0, $target->getOrderIdFromConfig());
    }

    public function testGetOrderIdFromConfigForSpecificStore()
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['checkouttester2/settings/order_id', 'store', null, '42'],
            ['checkouttester2/settings/order_id', 'store', 2, '43'],
        ]);
        $target = new Target($scopeConfig, $this->createMock(State::class));

        $this->assertSame(42, $target->getOrderIdFromConfig());
        $this->assertSame(43, $target->getOrderIdFromConfig(2));
    }

    public function testMultishippingEnabled()
    {
        $this->setScopeConfigValue('checkouttester2/settings/multishipping_enabled', 1);
        $this->assertSame(true, $this->getTargetObject()->multishippingEnabled());

        $this->setScopeConfigValue('checkouttester2/settings/multishipping_enabled', 0);
        $this->assertSame(false, $this->getTargetObject()->multishippingEnabled());
    }

    public function testMultishippingDisabledWhenEmpty()
    {
        $this->assertSame(false, $this->getTargetObject()->multishippingEnabled());
    }

    public function testMultishippingEnabledForSpecificStore()
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['checkouttester2/settings/multishipping_enabled', 'store', null, '0'],
            ['checkouttester2/settings/multishipping_enabled', 'store', 2, '1'],
        ]);
        $target = new Target($scopeConfig, $this->createMock(State::class));

        $this->assertSame(false, $target->multishippingEnabled());
        $this->assertSame(true, $target->multishippingEnabled(2));
    }

    public function testDispatchIsNotAllowedWhenEmpty()
    {
        $target = $this->getTargetObject();
        $this->assertSame(false, $target->allowDispatchCheckoutOnepageControllerSuccessAction());
    }

    /**
     * @return Target
     */
    protected function getTargetObject(string $mode = State::MODE_DEFAULT)
    {
        $scopeConfig = $this->getScopeConfigMock();
        $appState = $this->createMock(State::class);
        $appState->method('getMode')->willReturn($mode);
        $target = new Target($scopeConfig, $appState);

        return $target;
    }

    /**
     * @return MockObject
     */
    protected function getRequestMock()
    {
        $request = $this->createMock(Http::class);

        $request->expects($this->any())
            ->method('getClientIp')
            ->willReturn('127.0.0.1');

        return $request;
    }
}
