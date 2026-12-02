<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Integration;

use Laminas\Stdlib\Parameters;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Event\Manager as EventManager;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\TestCase\AbstractController as ControllerTestCase;
use Yireo\CheckoutTester2\Controller\Multishipping\Success;
use Yireo\CheckoutTester2\Utility\Multishipping;
use Yireo\CheckoutTester2\Utility\OrderToken;

class MultishippingBrowseTest extends ControllerTestCase
{
    private const URL = '/checkouttester/multishipping/success';
    private const QUOTE_ID = 987654;

    private ?EventManagerInterface $originalEventManager = null;
    private array $dispatchedEvents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getRequest()->setServer(new Parameters(['REMOTE_ADDR' => '127.0.0.1']));
        $this->dispatchedEvents = [];
        $this->setMultishippingModuleEnabled(true);
    }

    protected function tearDown(): void
    {
        if ($this->originalEventManager instanceof EventManagerInterface) {
            $this->_objectManager->addSharedInstance($this->originalEventManager, EventManagerInterface::class, true);
            $this->originalEventManager = null;
        }

        $this->_objectManager->removeSharedInstance(Multishipping::class);
        parent::tearDown();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageFailsByDefault()
    {
        $this->dispatch(self::URL);
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 0
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageFailsIfModuleIsDisabled()
    {
        $this->dispatch(self::URL);
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageFailsIfMagentoMultishippingIsDisabled()
    {
        $this->setMultishippingModuleEnabled(false);
        $this->dispatch(self::URL);
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageFailsFromPublicIp()
    {
        $this->getRequest()->setServer(new Parameters(['REMOTE_ADDR' => '8.8.8.8']));
        $this->dispatch(self::URL);
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageFailsForPostRequest()
    {
        $this->getRequest()->setMethod('POST');
        $this->getRequest()->setPostValue('form_key', $this->_objectManager->get(FormKey::class)->getFormKey());
        $this->dispatch(self::URL);
        $this->assert404NotFound();
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testIfPageShowsAllOrdersOfQuoteInCurrentStore()
    {
        $this->prepareOrders();

        $this->dispatch(self::URL);

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('Thank you for your purchase!', $body);
        $this->assertStringContainsString('Successfully ordered', $body);
        $this->assertStringContainsString('100000001', $body);
        $this->assertStringContainsString('100000002', $body);
        $this->assertStringNotContainsString('100000003', $body);
        $this->assertStringNotContainsString('100000004', $body);
        $this->assertStringContainsString('Ship to:', $body);
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testIfPageShowsOrderFromSignedUrl()
    {
        $this->prepareOrders();
        $orderId = (int)$this->getOrder('100000004')->getEntityId();

        $this->dispatch(self::URL . $this->getSignedPath($orderId));

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('100000004', $body);
        $this->assertStringNotContainsString('100000001', $body);
        $this->assertStringNotContainsString('100000002', $body);
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testIfPageIgnoresUnsignedOrderId()
    {
        $this->prepareOrders();
        $orderId = (int)$this->getOrder('100000004')->getEntityId();

        $this->dispatch(self::URL . '/order_id/' . $orderId);

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('100000002', $body);
        $this->assertStringNotContainsString('100000004', $body);
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfPageHasOwnLayoutWithoutCoreMultishippingBlock()
    {
        $this->dispatch(self::URL);

        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('<title>CheckoutTester Multishipping Success Page</title>', $body);
        $this->assertMatchesRegularExpression('/<meta name="robots" content="NOINDEX,NOFOLLOW"/', $body);
        $this->assertMatchesRegularExpression('/<body[^>]+class="[^"]*multishipping-checkout-success/', $body);

        $layout = $this->_objectManager->get(LayoutInterface::class);
        $this->assertContains('checkouttester_multishipping_success', $layout->getUpdate()->getHandles());
        $this->assertNotFalse($layout->getBlock(Success::BLOCK_NAME));
        $this->assertFalse($layout->getBlock('checkout_success'));
        $this->assertFalse($layout->isCacheable());
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/checkout_onepage_controller_success_action 1
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testIfEventIsDispatchedWithAllOrderIdsForTrustedOrder()
    {
        $this->prepareOrders();
        $this->spyOnEvents();

        $this->dispatch(self::URL);

        $expectedIds = [
            (int)$this->getOrder('100000001')->getEntityId(),
            (int)$this->getOrder('100000002')->getEntityId(),
        ];
        $this->assertSame([['order_ids' => $expectedIds]], $this->getDispatchedEvents(Success::EVENT_NAME));
        $this->assertSame([], $this->getDispatchedEvents('checkout_onepage_controller_success_action'));
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/checkout_onepage_controller_success_action 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfEventIsNotDispatchedForUnsignedOrderId()
    {
        $this->spyOnEvents();
        $this->dispatch(self::URL . '/order_id/' . $this->getOrder('100000001')->getEntityId());

        $this->assertStringContainsString('100000001', (string)$this->getResponse()->getBody());
        $this->assertSame([], $this->getDispatchedEvents(Success::EVENT_NAME));
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIfEventIsNotDispatchedByDefault()
    {
        $this->spyOnEvents();
        $this->dispatch(self::URL);

        $this->assertStringContainsString('100000001', (string)$this->getResponse()->getBody());
        $this->assertSame([], $this->getDispatchedEvents(Success::EVENT_NAME));
    }

    /**
     * @magentoConfigFixture current_store checkouttester2/settings/enabled 1
     * @magentoConfigFixture current_store checkouttester2/settings/multishipping_enabled 1
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer_with_addresses.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple_without_custom_options.php
     */
    public function testPreviewPreservesLoggedInShoppersActiveQuote(): void
    {
        $customer = $this->_objectManager->get(CustomerRepositoryInterface::class)
            ->get('customer_with_addresses@test.com');
        $customerSession = $this->_objectManager->get(CustomerSession::class);
        $checkoutSession = $this->_objectManager->get(CheckoutSession::class);
        try {
            $customerSession->setCustomerDataAsLoggedIn($customer);
            $quote = $checkoutSession->getQuote();
            $product = $this->_objectManager->get(ProductRepositoryInterface::class)->get('simple-2');
            $this->assertInstanceOf(Item::class, $quote->addProduct($product, 3));
            $quote->getShippingAddress()->setStreet('17 Preview Shipping Road')->setCity('Shipville');
            $quote->getBillingAddress()->setStreet('42 Preview Billing Lane')->setCity('Billville');
            $this->_objectManager->get(CartRepositoryInterface::class)->save($quote);
            $checkoutSession->replaceQuote($quote)->resetCheckout();
            $quoteId = (int)$quote->getId();
            $before = $this->getPersistedCart($quoteId);
            $this->assertSame((int)$customer->getId(), (int)$before['quote'][0]['customer_id']);
            $this->assertSame(1, (int)$before['quote'][0]['is_active']);
            $this->assertSame(['simple-2'], array_column($before['items'], 'sku'));
            $this->assertSame(3.0, (float)$before['items'][0]['qty']);
            $this->assertSame(
                ['billing' => '42 Preview Billing Lane', 'shipping' => '17 Preview Shipping Road'],
                array_column($before['addresses'], 'street', 'address_type')
            );

            $this->dispatch(self::URL);
            $this->assertStringContainsString('100000001', (string)$this->getResponse()->getBody());
            $this->assertTrue($customerSession->isLoggedIn());
            $this->assertSame($quoteId, (int)$checkoutSession->getQuoteId());
            $this->assertSame($before, $this->getPersistedCart($quoteId));
        } finally {
            $checkoutSession->clearStorage();
            $customerSession->logout();
        }
    }

    private function getPersistedCart(int $quoteId): array
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return [
            'quote' => $connection->fetchAll($connection->select()
                ->from($resource->getTableName('quote'), ['customer_id', 'is_active', 'items_count', 'items_qty'])
                ->where('entity_id = ?', $quoteId)),
            'items' => $connection->fetchAll($connection->select()
                ->from($resource->getTableName('quote_item'), ['item_id', 'product_id', 'sku', 'qty'])
                ->where('quote_id = ?', $quoteId)->order('item_id')),
            'addresses' => $connection->fetchAll($connection->select()
                ->from($resource->getTableName('quote_address'), [
                    'address_id', 'address_type', 'customer_address_id', 'street', 'city', 'postcode', 'country_id',
                ])
                ->where('quote_id = ?', $quoteId)->order(['address_type', 'address_id'])),
        ];
    }

    private function setMultishippingModuleEnabled(bool $enabled): void
    {
        $originalModuleManager = $this->_objectManager->get(ModuleManager::class);
        $moduleManager = $this->createMock(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturnCallback(
            function (string $moduleName) use ($enabled, $originalModuleManager) {
                if ($moduleName === Multishipping::MODULE_NAME) {
                    return $enabled;
                }

                return $originalModuleManager->isEnabled($moduleName);
            }
        );

        $this->_objectManager->addSharedInstance(
            $this->_objectManager->create(Multishipping::class, ['moduleManager' => $moduleManager]),
            Multishipping::class
        );
    }

    /**
     * Orders 100000001 and 100000002 share a quote with 100000003 (another store), and 100000002 is the latest
     */
    private function prepareOrders(): void
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('sales_order');
        $orders = [
            '100000001' => ['2020-01-01 00:00:00', self::QUOTE_ID],
            '100000002' => ['2020-01-05 00:00:00', self::QUOTE_ID],
            '100000003' => ['2020-01-03 00:00:00', self::QUOTE_ID],
            '100000004' => ['2020-01-04 00:00:00', self::QUOTE_ID + 1],
        ];

        foreach ($orders as $incrementId => [$createdAt, $quoteId]) {
            $connection->update(
                $table,
                ['created_at' => $createdAt, 'quote_id' => $quoteId],
                ['increment_id = ?' => $incrementId]
            );
        }
    }

    private function getSignedPath(int $orderId): string
    {
        $storeId = (int)$this->_objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $expires = time() + 3600;
        $token = $this->_objectManager->get(OrderToken::class)->create($orderId, $storeId, $expires);

        return '/order_id/' . $orderId . '/expires/' . $expires . '/token/' . $token;
    }

    private function spyOnEvents(): void
    {
        $this->originalEventManager = $this->_objectManager->get(EventManagerInterface::class);
        $originalEventManager = $this->originalEventManager;

        $spy = $this->getMockBuilder(EventManager::class)->disableOriginalConstructor()->getMock();
        $spy->method('dispatch')->willReturnCallback(
            function ($eventName, array $data = []) use ($originalEventManager) {
                $this->dispatchedEvents[] = [$eventName, $data];
                $originalEventManager->dispatch($eventName, $data);
            }
        );

        $this->_objectManager->addSharedInstance($spy, EventManagerInterface::class, true);
    }

    private function getDispatchedEvents(string $name): array
    {
        $events = [];
        foreach ($this->dispatchedEvents as [$eventName, $data]) {
            if ($eventName === $name) {
                $events[] = $data;
            }
        }

        return $events;
    }

    private function getOrder(string $incrementId): OrderInterface
    {
        $order = $this->_objectManager->create(Order::class);
        $order->loadByIncrementId($incrementId);
        $this->assertNotEmpty($order->getEntityId());

        return $order;
    }
}
