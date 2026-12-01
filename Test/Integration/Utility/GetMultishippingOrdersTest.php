<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Integration\Utility;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Utility\GetMultishippingOrders;

class GetMultishippingOrdersTest extends TestCase
{
    private const QUOTE_ID = 987654;

    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testGetReturnsOrdersOfSameQuoteAndStoreOnly()
    {
        $this->setQuoteIdOfOrders(['100000001', '100000002', '100000003'], self::QUOTE_ID);

        $orders = $this->getTarget()->get($this->getOrder('100000002'));

        $this->assertSame(['100000001', '100000002'], $this->getIncrementIds($orders));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testGetReturnsOnlyGivenOrderWithoutQuote()
    {
        $this->setQuoteIdOfOrders(['100000001', '100000002', '100000004'], null);

        $orders = $this->getTarget()->get($this->getOrder('100000004'));

        $this->assertSame(['100000004'], $this->getIncrementIds($orders));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testGetReturnsOnlyGivenOrderWithUniqueQuote()
    {
        $this->setQuoteIdOfOrders(['100000001', '100000002'], self::QUOTE_ID);
        $this->setQuoteIdOfOrders(['100000004'], self::QUOTE_ID + 1);

        $orders = $this->getTarget()->get($this->getOrder('100000004'));

        $this->assertSame(['100000004'], $this->getIncrementIds($orders));
    }

    private function getTarget(): GetMultishippingOrders
    {
        return $this->objectManager->create(GetMultishippingOrders::class);
    }

    /**
     * @param OrderInterface[] $orders
     * @return string[]
     */
    private function getIncrementIds(array $orders): array
    {
        return array_map(fn (OrderInterface $order) => (string)$order->getIncrementId(), $orders);
    }

    private function getOrder(string $incrementId): OrderInterface
    {
        $order = $this->objectManager->create(Order::class);
        $order->loadByIncrementId($incrementId);
        $this->assertNotEmpty($order->getEntityId(), 'Order ' . $incrementId . ' not found');

        return $order;
    }

    private function setQuoteIdOfOrders(array $incrementIds, ?int $quoteId): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $resource->getConnection()->update(
            $resource->getTableName('sales_order'),
            ['quote_id' => $quoteId],
            ['increment_id IN (?)' => $incrementIds]
        );
    }
}
