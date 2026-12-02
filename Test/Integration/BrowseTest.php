<?php declare(strict_types=1);
/**
 * CheckoutTester2 plugin for Magento
 *
 * @package     Yireo_EmailTester2
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2022 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\CheckoutTester2\Test\Integration;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Event\Manager as EventManager;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\TestCase\AbstractController as ControllerTestCase;
use Laminas\Stdlib\Parameters;
use Yireo\CheckoutTester2\Config\Config;
use Yireo\CheckoutTester2\Utility\OrderToken;

class BrowseTest extends ControllerTestCase
{
    private const SUCCESS_EVENT = 'checkout_onepage_controller_success_action';

    private ?EventManager $originalEventManager = null;
    private array $dispatchedEvents = [];
    private array $originalDefaultConfig = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setServer(['REMOTE_ADDR' => '127.0.0.1']);
        $this->dispatchedEvents = [];
    }

    protected function tearDown(): void
    {
        if ($this->originalEventManager instanceof EventManager) {
            $this->_objectManager->addSharedInstance($this->originalEventManager, EventManager::class, true);
            $this->originalEventManager = null;
        }

        $config = $this->_objectManager->get(MutableScopeConfigInterface::class);
        foreach ($this->originalDefaultConfig as $path => $value) {
            $config->setValue($path, $value, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
        }
        $this->originalDefaultConfig = [];

        $this->_objectManager->removeSharedInstance(Config::class);
        $this->_objectManager->get(MutableScopeConfigInterface::class)->setValue(
            'checkouttester2/settings/order_id',
            0,
            ScopeInterface::SCOPE_STORE,
            'default'
        );

        parent::tearDown();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageFailsFromPublicIpWithoutConfiguredIp()
    {
        $this->setDefaultConfig('checkouttester2/settings/ip', '');
        $this->setDefaultConfig('checkouttester2/settings/trusted_proxies', '');
        $this->setServer(['REMOTE_ADDR' => '8.8.8.8']);
        $this->dispatch('/checkouttester/index/success');
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 0
     */
    public function testIfPageFailsIfDisabled()
    {
        $this->dispatch('/checkouttester/index/success');
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageWorksByDefault()
    {
        $this->dispatch('/checkouttester/index/success');
        $body = (string)$this->getResponse()->getBody();
        $this->assertNotEmpty($body);
        $this->assertTrue((bool)strpos($body, 'Thank you for your purchase!'));
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageFailsWithoutValidOrder()
    {
        $this->dispatch('/checkouttester/index/success');
        $this->assert404NotFound();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture default/checkouttester2/settings/ip 1.1.1.1
     */
    public function testIfPageFailsWithWrongIpSettings()
    {
        $this->setServer(['REMOTE_ADDR' => '1.1.1.2']);
        $this->dispatch('/checkouttester/index/success');
        $this->assert404NotFound();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture default/checkouttester2/settings/ip 1.1.1.1
     */
    public function testIfPageFailsWithSpoofedProxyHeaders()
    {
        $this->setServer([
            'REMOTE_ADDR' => '6.6.6.6',
            'HTTP_CLIENT_IP' => '1.1.1.1',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1',
        ]);
        $this->dispatch('/checkouttester/index/success');
        $this->assert404NotFound();
        $this->assertStringNotContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture default/checkouttester2/settings/ip 1.1.1.1
     */
    public function testIfPageWorksWithCorrectIpSettings()
    {
        $this->setServer(['REMOTE_ADDR' => '1.1.1.1']);
        $this->dispatch('/checkouttester/index/success');
        $body = (string)$this->getResponse()->getBody();
        $this->assertNotEmpty($body);
        $this->assertTrue((bool)strpos($body, 'Thank you for your purchase!'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageShowsOrderFromUrl()
    {
        $order = $this->getFixtureOrder();
        $orderId = (int)$order->getEntityId();
        $storeId = (int)$this->_objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $expires = time() + 3600;
        $token = $this->_objectManager->get(OrderToken::class)->create($orderId, $storeId, $expires);
        $this->dispatch('/checkouttester/index/success/order_id/' . $orderId . '/expires/' . $expires . '/token/' . $token);

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('Thank you for your purchase!', $body);
        $this->assertStringContainsString((string)$order->getIncrementId(), $body);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageFallsBackToLatestOrderWithUnknownOrderId()
    {
        $this->dispatch('/checkouttester/index/success/order_id/999999999');

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('Thank you for your purchase!', $body);
        $this->assertStringContainsString((string)$this->getFixtureOrder()->getIncrementId(), $body);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfOrderIsRegisteredButNotStoredInSession()
    {
        $order = $this->getFixtureOrder();
        $checkoutSession = $this->_objectManager->get(CheckoutSession::class);
        $checkoutSession->setLastOrderId(null)->setLastRealOrderId(null);

        $this->dispatch('/checkouttester/index/success');
        $this->assertStringContainsString((string)$order->getIncrementId(), (string)$this->getResponse()->getBody());

        $currentOrder = $this->_objectManager->get(Registry::class)->registry('current_order');
        $this->assertInstanceOf(OrderInterface::class, $currentOrder);
        $this->assertSame((int)$order->getEntityId(), (int)$currentOrder->getEntityId());

        $this->assertEmpty($checkoutSession->getLastOrderId());
        $this->assertEmpty($checkoutSession->getLastRealOrderId());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageHasTitleAndRobotsMeta()
    {
        $this->dispatch('/checkouttester/index/success');

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('<title>CheckoutTester Success Page</title>', $body);
        $this->assertMatchesRegularExpression('/<meta name="robots" content="NOINDEX,NOFOLLOW"/', $body);
        $this->assertMatchesRegularExpression('/<body[^>]+class="[^"]*checkout-onepage-success/', $body);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageHasNoRegistrationBlockAndIsNotCacheable()
    {
        $this->dispatch('/checkouttester/index/success');
        $this->assertStringContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());

        $layout = $this->_objectManager->get(LayoutInterface::class);
        $this->assertContains('checkouttester_index_index', $layout->getUpdate()->getHandles());
        $this->assertFalse($layout->getBlock('checkout.registration'));
        $this->assertNotFalse($layout->getBlock('checkouttester2.nocache'));
        $this->assertFalse($layout->isCacheable());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/checkout_onepage_controller_success_action 1
     */
    public function testIfEventIsDispatchedForTrustedOrder()
    {
        $this->spyOnEvents();
        $this->dispatch('/checkouttester/index/success');

        $events = $this->getDispatchedSuccessEvents();
        $this->assertCount(1, $events);
        $orderId = (int)$this->getFixtureOrder()->getEntityId();
        $this->assertSame([$orderId], array_map('intval', $events[0]['order_ids']));
        $this->assertSame($orderId, (int)$events[0]['order']->getEntityId());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/checkout_onepage_controller_success_action 1
     */
    public function testIfEventIsNotDispatchedForUnsignedOrderId()
    {
        $this->spyOnEvents();
        $this->dispatch('/checkouttester/index/success/order_id/' . $this->getFixtureOrder()->getEntityId());

        $this->assertStringContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());
        $this->assertSame([], $this->getDispatchedSuccessEvents());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfEventIsNotDispatchedByDefault()
    {
        $this->spyOnEvents();
        $this->dispatch('/checkouttester/index/success');

        $this->assertStringContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());
        $this->assertSame([], $this->getDispatchedSuccessEvents());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture default/checkouttester2/settings/ip 1.1.1.1
     * @magentoConfigFixture default/checkouttester2/settings/trusted_proxies 10.0.0.1
     */
    public function testIfPageWorksThroughTrustedProxy()
    {
        $this->setServer(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1']);
        $this->dispatch('/checkouttester/index/success');
        $this->assertStringContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture default/checkouttester2/settings/ip 1.1.1.1
     */
    public function testIfPageWorksWithIpv4MappedRemoteAddress()
    {
        $this->setServer(['REMOTE_ADDR' => '::ffff:1.1.1.1']);
        $this->dispatch('/checkouttester/index/success');
        $this->assertStringContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageRestoresPreviousCheckoutSession()
    {
        $checkoutSession = $this->_objectManager->get(CheckoutSession::class);
        $checkoutSession->setLastOrderId(7)->setLastRealOrderId('000000007');

        $this->dispatch('/checkouttester/index/success');
        $this->assertStringContainsString(
            (string)$this->getFixtureOrder()->getIncrementId(),
            (string)$this->getResponse()->getBody()
        );

        $this->assertSame(7, (int)$checkoutSession->getLastOrderId());
        $this->assertSame('000000007', $checkoutSession->getLastRealOrderId());
        $checkoutSession->setLastOrderId(null)->setLastRealOrderId(null);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageFailsForPostRequest()
    {
        $this->getRequest()->setMethod('POST');
        $this->getRequest()->setPostValue('form_key', $this->_objectManager->get(FormKey::class)->getFormKey());
        $this->dispatch('/checkouttester/index/success');

        $this->assert404NotFound();
        $this->assertStringNotContainsString('Thank you for your purchase!', (string)$this->getResponse()->getBody());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     */
    public function testIfPageShowsOrderFromConfig()
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $resource->getConnection()->update(
            $resource->getTableName('sales_order'),
            ['created_at' => '2020-01-01 00:00:00'],
            ['increment_id = ?' => '100000001']
        );

        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');
        $this->_objectManager->get(MutableScopeConfigInterface::class)->setValue(
            'checkouttester2/settings/order_id',
            (int)$order->getEntityId(),
            ScopeInterface::SCOPE_STORE,
            'default'
        );

        $this->dispatch('/checkouttester/index/success');

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('Thank you for your purchase!', $body);
        $this->assertStringContainsString('100000001', $body);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/only_in_dev_mode 1
     */
    public function testIfPageFailsOutsideDeveloperModeWhenOnlyInDevModeIsEnabled()
    {
        $appState = $this->createMock(State::class);
        $appState->method('getMode')->willReturn(State::MODE_PRODUCTION);
        $this->_objectManager->addSharedInstance(
            $this->_objectManager->create(Config::class, ['appState' => $appState]),
            Config::class
        );

        $this->dispatch('/checkouttester/index/success');
        $this->assert404NotFound();
    }

    private function spyOnEvents(): void
    {
        $this->originalEventManager = $this->_objectManager->get(EventManager::class);
        $originalEventManager = $this->originalEventManager;

        $spy = $this->getMockBuilder(EventManager::class)->disableOriginalConstructor()->getMock();
        $spy->method('dispatch')->willReturnCallback(
            function ($eventName, array $data = []) use ($originalEventManager) {
                $this->dispatchedEvents[] = [$eventName, $data];
                $originalEventManager->dispatch($eventName, $data);
            }
        );

        $this->_objectManager->addSharedInstance($spy, EventManager::class, true);
    }

    private function getDispatchedSuccessEvents(): array
    {
        $events = [];
        foreach ($this->dispatchedEvents as [$eventName, $data]) {
            if ($eventName === self::SUCCESS_EVENT) {
                $events[] = $data;
            }
        }

        return $events;
    }

    /**
     * Sets a default config value regardless of leftovers in the test database, restored in tearDown()
     */
    private function setDefaultConfig(string $path, string $value): void
    {
        $config = $this->_objectManager->get(MutableScopeConfigInterface::class);
        if (!array_key_exists($path, $this->originalDefaultConfig)) {
            $this->originalDefaultConfig[$path] = $config->getValue($path);
        }

        $config->setValue($path, $value, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
    }

    private function setServer(array $server): void
    {
        $this->getRequest()->setServer(new Parameters($server));
    }

    private function getFixtureOrder(): OrderInterface
    {
        $order = $this->_objectManager->create(Order::class);
        $order->loadByIncrementId('100000001');
        $this->assertNotEmpty($order->getEntityId());

        return $order;
    }
}
