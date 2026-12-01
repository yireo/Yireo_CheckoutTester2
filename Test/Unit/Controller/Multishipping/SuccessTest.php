<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Unit\Controller\Multishipping;

use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Config\Config;
use Yireo\CheckoutTester2\Controller\Multishipping\Success as Target;
use Yireo\CheckoutTester2\Exception\ForbiddenAccess;
use Yireo\CheckoutTester2\Exception\InvalidOrderId;
use Yireo\CheckoutTester2\Utility\Access;
use Yireo\CheckoutTester2\Utility\GetMultishippingOrders;
use Yireo\CheckoutTester2\Utility\GetOrder;
use Yireo\CheckoutTester2\Utility\Multishipping;

class SuccessTest extends TestCase
{
    private Config&MockObject $config;
    private Multishipping&MockObject $multishipping;
    private Access&MockObject $access;
    private GetOrder&MockObject $getOrder;
    private GetMultishippingOrders&MockObject $getMultishippingOrders;
    private EventManager&MockObject $eventManager;
    private PageFactory&MockObject $pageFactory;
    private LayoutInterface&MockObject $layout;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->multishipping = $this->createMock(Multishipping::class);
        $this->access = $this->createMock(Access::class);
        $this->getOrder = $this->createMock(GetOrder::class);
        $this->getMultishippingOrders = $this->createMock(GetMultishippingOrders::class);
        $this->eventManager = $this->createMock(EventManager::class);
        $this->pageFactory = $this->createMock(PageFactory::class);
        $this->layout = $this->createMock(LayoutInterface::class);

        $page = $this->createMock(Page::class);
        $page->method('getLayout')->willReturn($this->layout);
        $this->pageFactory->method('create')->willReturn($page);
    }

    public function testExecuteFailsWhenDisabled()
    {
        $this->config->method('enabled')->willReturn(false);
        $this->multishipping->expects($this->never())->method('isAvailable');
        $this->pageFactory->expects($this->never())->method('create');

        $this->expectException(ForbiddenAccess::class);
        $this->expectExceptionMessage('Module is disabled');
        $this->getTarget()->execute();
    }

    public function testExecuteFailsWhenMultishippingIsNotAvailable()
    {
        $this->config->method('enabled')->willReturn(true);
        $this->multishipping->method('isAvailable')->willReturn(false);
        $this->access->expects($this->never())->method('hasAccess');
        $this->pageFactory->expects($this->never())->method('create');

        $this->expectException(ForbiddenAccess::class);
        $this->expectExceptionMessage('Multishipping is disabled');
        $this->getTarget()->execute();
    }

    public function testExecuteFailsWithoutAccess()
    {
        $this->config->method('enabled')->willReturn(true);
        $this->multishipping->method('isAvailable')->willReturn(true);
        $this->access->method('hasAccess')->willReturn(false);
        $this->getOrder->expects($this->never())->method('get');

        $this->expectException(ForbiddenAccess::class);
        $this->expectExceptionMessage('Access denied');
        $this->getTarget()->execute();
    }

    public function testExecuteFailsWithoutValidOrder()
    {
        $this->allowAccess();
        $this->getOrder->method('get')->willReturn($this->getOrderMock(null));
        $this->getMultishippingOrders->expects($this->never())->method('get');
        $this->pageFactory->expects($this->never())->method('create');

        $this->expectException(InvalidOrderId::class);
        $this->getTarget()->execute();
    }

    public function testExecutePassesAllOrdersOfQuoteToBlock()
    {
        $order = $this->getOrderMock(42);
        $orders = [$order, $this->getOrderMock(43)];
        $this->allowAccess();
        $this->getOrder->method('get')->willReturn($order);
        $this->getMultishippingOrders->expects($this->once())->method('get')->with($order)->willReturn($orders);
        $block = $this->createMock(Template::class);
        $block->expects($this->once())->method('setData')->with('orders', $orders);
        $this->layout->method('getBlock')->with(Target::BLOCK_NAME)->willReturn($block);

        $this->getTarget()->execute();
    }

    public function testExecuteWorksWithoutBlockInLayout()
    {
        $this->allowAccess();
        $this->getOrder->method('get')->willReturn($this->getOrderMock(42));
        $this->getMultishippingOrders->method('get')->willReturn([$this->getOrderMock(42)]);
        $this->layout->method('getBlock')->willReturn(false);

        $this->assertInstanceOf(Page::class, $this->getTarget()->execute());
    }

    public function testExecuteDispatchesEventForTrustedOrderSource()
    {
        $this->allowAccess();
        $this->config->method('allowDispatchCheckoutOnepageControllerSuccessAction')->willReturn(true);
        $this->getOrder->method('get')->willReturn($this->getOrderMock(42));
        $this->getOrder->method('isTrustedSource')->willReturn(true);
        $this->getMultishippingOrders->method('get')->willReturn([$this->getOrderMock(42), $this->getOrderMock(43)]);
        $this->layout->method('getBlock')->willReturn(false);
        $this->eventManager->expects($this->once())
            ->method('dispatch')
            ->with(Target::EVENT_NAME, ['order_ids' => [42, 43]]);

        $this->getTarget()->execute();
    }

    public function testDispatchEventsWhenNotAllowed()
    {
        $this->config->method('allowDispatchCheckoutOnepageControllerSuccessAction')->willReturn(false);
        $this->getOrder->method('isTrustedSource')->willReturn(true);
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->getTarget()->dispatchEvents([$this->getOrderMock(42)]);
    }

    public function testDispatchEventsNotWithUntrustedOrderSource()
    {
        $this->config->method('allowDispatchCheckoutOnepageControllerSuccessAction')->willReturn(true);
        $this->getOrder->method('isTrustedSource')->willReturn(false);
        $this->eventManager->expects($this->never())->method('dispatch');

        $this->getTarget()->dispatchEvents([$this->getOrderMock(42)]);
    }

    public function testDispatchEventsNeverDispatchesOnepageEvent()
    {
        $this->config->method('allowDispatchCheckoutOnepageControllerSuccessAction')->willReturn(true);
        $this->getOrder->method('isTrustedSource')->willReturn(true);
        $this->eventManager->expects($this->once())
            ->method('dispatch')
            ->with($this->logicalNot($this->equalTo('checkout_onepage_controller_success_action')));

        $this->getTarget()->dispatchEvents([$this->getOrderMock(42)]);
    }

    private function allowAccess(): void
    {
        $this->config->method('enabled')->willReturn(true);
        $this->multishipping->method('isAvailable')->willReturn(true);
        $this->access->method('hasAccess')->willReturn(true);
    }

    private function getOrderMock(?int $entityId): OrderInterface&MockObject
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn($entityId);

        return $order;
    }

    private function getTarget(): Target
    {
        return new Target(
            $this->pageFactory,
            $this->config,
            $this->multishipping,
            $this->access,
            $this->getOrder,
            $this->getMultishippingOrders,
            $this->eventManager
        );
    }
}
