<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Block\Multishipping;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address\Renderer as AddressRenderer;

class Success extends Template
{
    private AddressRenderer $addressRenderer;

    public function __construct(
        Context $context,
        AddressRenderer $addressRenderer,
        array $data = []
    ) {
        $this->addressRenderer = $addressRenderer;
        parent::__construct($context, $data);
    }

    /**
     * @return Order[]
     */
    public function getOrders(): array
    {
        $orders = $this->getData('orders');
        if (!is_array($orders)) {
            return [];
        }

        return array_values(array_filter($orders, fn ($order) => $order instanceof Order));
    }

    public function getViewOrderUrl(Order $order): string
    {
        return $this->getUrl('sales/order/view/', ['order_id' => (int)$order->getEntityId(), '_secure' => true]);
    }

    public function getShippingAddress(Order $order): string
    {
        $address = $order->getShippingAddress();
        if (!$address) {
            return '';
        }

        return (string)$this->addressRenderer->format($address, 'oneline');
    }

    public function getContinueUrl(): string
    {
        return $this->_storeManager->getStore()->getBaseUrl();
    }
}
