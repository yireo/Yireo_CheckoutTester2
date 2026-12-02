<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Eris\Block\Multishipping;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Block\Multishipping\Success;

final class SuccessPropertyTest extends TestCase
{
    use TestTrait;

    public function testGetOrdersReturnsOnlyConcreteOrdersInInputOrderWithSequentialKeys(): void
    {
        $block = $this->getMockBuilder(Success::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $orders = [$this->createStub(Order::class), $this->createStub(Order::class)];
        $other = $this->createStub(OrderInterface::class);

        $this->forAll(Generators::seq(Generators::choose(0, 3)))->then(
            static function (array $choices) use ($block, $orders, $other): void {
                $input = [];
                $expected = [];
                foreach ($choices as $index => $choice) {
                    if (isset($orders[$choice])) {
                        $input['item-' . $index] = $orders[$choice];
                        $expected[] = $orders[$choice];
                    } else {
                        $input['item-' . $index] = $choice === 2 ? $other : null;
                    }
                }

                $block->setData('orders', $input);
                self::assertSame($expected, $block->getOrders());
            }
        );
    }
}
