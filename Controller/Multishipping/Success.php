<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Controller\Multishipping;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Yireo\CheckoutTester2\Config\Config as ModuleConfig;
use Yireo\CheckoutTester2\Exception\ForbiddenAccess;
use Yireo\CheckoutTester2\Exception\InvalidOrderId;
use Yireo\CheckoutTester2\Utility\Access;
use Yireo\CheckoutTester2\Utility\GetMultishippingOrders;
use Yireo\CheckoutTester2\Utility\GetOrder;
use Yireo\CheckoutTester2\Utility\Multishipping;

class Success implements HttpGetActionInterface
{
    public const EVENT_NAME = 'multishipping_checkout_controller_success_action';
    public const BLOCK_NAME = 'checkouttester2.multishipping.success';

    private PageFactory $resultPageFactory;
    private ModuleConfig $moduleConfig;
    private Multishipping $multishipping;
    private Access $access;
    private GetOrder $getOrder;
    private GetMultishippingOrders $getMultishippingOrders;
    private EventManager $eventManager;

    public function __construct(
        PageFactory $resultPageFactory,
        ModuleConfig $moduleConfig,
        Multishipping $multishipping,
        Access $access,
        GetOrder $getOrder,
        GetMultishippingOrders $getMultishippingOrders,
        EventManager $eventManager
    ) {
        $this->resultPageFactory = $resultPageFactory;
        $this->moduleConfig = $moduleConfig;
        $this->multishipping = $multishipping;
        $this->access = $access;
        $this->getOrder = $getOrder;
        $this->getMultishippingOrders = $getMultishippingOrders;
        $this->eventManager = $eventManager;
    }

    public function execute(): Page
    {
        if ($this->moduleConfig->enabled() === false) {
            throw new ForbiddenAccess(__('Module is disabled'));
        }

        if ($this->multishipping->isAvailable() === false) {
            throw new ForbiddenAccess(__('Multishipping is disabled'));
        }

        if ($this->access->hasAccess() === false) {
            throw new ForbiddenAccess(__('Access denied'));
        }

        $order = $this->getOrder->get();
        if (!$order->getEntityId()) {
            throw new InvalidOrderId(__('Invalid order ID'));
        }

        $orders = $this->getMultishippingOrders->get($order);

        $resultPage = $this->resultPageFactory->create();
        $block = $resultPage->getLayout()->getBlock(self::BLOCK_NAME);
        if ($block instanceof AbstractBlock) {
            $block->setData('orders', $orders);
        }

        $this->dispatchEvents($orders);

        return $resultPage;
    }

    /**
     * @param OrderInterface[] $orders
     */
    public function dispatchEvents(array $orders): void
    {
        if (!$this->moduleConfig->allowDispatchCheckoutOnepageControllerSuccessAction()) {
            return;
        }

        if (!$this->getOrder->isTrustedSource()) {
            return;
        }

        $orderIds = [];
        foreach ($orders as $order) {
            $orderIds[] = (int)$order->getEntityId();
        }

        $this->eventManager->dispatch(self::EVENT_NAME, ['order_ids' => $orderIds]);
    }
}
