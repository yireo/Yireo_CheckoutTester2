<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Unit\Utility;

use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Utility\GetMultishippingOrders as Target;

class GetMultishippingOrdersTest extends TestCase
{
    private OrderRepositoryInterface&MockObject $orderRepository;
    private SearchCriteriaBuilder&MockObject $searchCriteriaBuilder;
    private array $filters = [];
    private array $pageSize = [];

    protected function setUp(): void
    {
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $this->filters = [];
        $this->pageSize = [];
        $this->searchCriteriaBuilder->method('addFilter')->willReturnCallback(function ($field, $value) {
            $this->filters[$field] = $value;
            return $this->searchCriteriaBuilder;
        });
        $this->searchCriteriaBuilder->method('setPageSize')->willReturnCallback(function ($size) {
            $this->pageSize[] = $size;
            return $this->searchCriteriaBuilder;
        });
        $this->searchCriteriaBuilder->method('create')->willReturn($this->createMock(SearchCriteria::class));
    }

    public function testGetReturnsOnlyGivenOrderWithoutQuote()
    {
        $order = $this->getOrderMock(42, null, 1);
        $this->orderRepository->expects($this->never())->method('getList');

        $this->assertSame([$order], $this->getTarget()->get($order));
    }

    public function testGetReturnsAllOrdersOfSameQuoteAndStore()
    {
        $order = $this->getOrderMock(42, 7, 3);
        $sibling = $this->getOrderMock(43, 7, 3);
        $this->setSearchResult([$order, $sibling]);

        $this->assertSame([$order, $sibling], $this->getTarget()->get($order));
        $this->assertSame(['quote_id' => 7, 'store_id' => 3], $this->filters);
    }

    public function testSelectedOrderAfterFirstFiftySiblingsIsOmitted(): void
    {
        $selected = $this->getOrderMock(51, 7, 1);
        $firstPage = [];
        foreach (range(1, 50) as $entityId) {
            $firstPage[] = $this->getOrderMock($entityId, 7, 1);
        }
        $this->setSearchResult($firstPage);
        $this->orderRepository->expects($this->once())->method('getList');
        $this->searchCriteriaBuilder->expects($this->once())->method('setCurrentPage')->with(1);

        $this->assertSame($firstPage, $this->getTarget()->get($selected));
        $this->assertSame([50], $this->pageSize);
    }

    public function testGetSortsOrdersByEntityId()
    {
        $order = $this->getOrderMock(42, 7, 1);
        $this->setSearchResult([$order]);
        $sortOrder = $this->createMock(SortOrder::class);
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);
        $sortOrderBuilder->expects($this->once())->method('setField')->with('entity_id')->willReturnSelf();
        $sortOrderBuilder->expects($this->once())->method('setDirection')->with(SortOrder::SORT_ASC)->willReturnSelf();
        $sortOrderBuilder->method('create')->willReturn($sortOrder);
        $this->searchCriteriaBuilder->expects($this->once())->method('addSortOrder')->with($sortOrder);

        $this->getTarget($sortOrderBuilder)->get($order);
    }

    public function testGetFallsBackToGivenOrderWithoutSearchResults()
    {
        $order = $this->getOrderMock(42, 7, 1);
        $this->setSearchResult([]);

        $this->assertSame([$order], $this->getTarget()->get($order));
    }

    public function testGetSkipsInvalidSearchResults()
    {
        $order = $this->getOrderMock(42, 7, 1);
        $this->setSearchResult([new \stdClass(), $order]);

        $this->assertSame([$order], $this->getTarget()->get($order));
    }

    public function testGetUsesFreshSearchCriteriaBuilderForEveryCall()
    {
        $order = $this->getOrderMock(42, 7, 1);
        $this->setSearchResult([$order]);
        $factory = $this->createMock(SearchCriteriaBuilderFactory::class);
        $factory->expects($this->exactly(2))->method('create')->willReturn($this->searchCriteriaBuilder);

        $target = new Target($this->orderRepository, $factory, $this->getSortOrderBuilder());
        $target->get($order);
        $target->get($order);
    }

    private function setSearchResult(array $items): void
    {
        $searchResult = $this->createMock(OrderSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn($items);
        $this->orderRepository->method('getList')->willReturn($searchResult);
    }

    private function getOrderMock(int $entityId, ?int $quoteId, int $storeId): OrderInterface&MockObject
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn($entityId);
        $order->method('getQuoteId')->willReturn($quoteId);
        $order->method('getStoreId')->willReturn($storeId);

        return $order;
    }

    private function getSortOrderBuilder(): SortOrderBuilder&MockObject
    {
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);
        $sortOrderBuilder->method('setField')->willReturnSelf();
        $sortOrderBuilder->method('setDirection')->willReturnSelf();
        $sortOrderBuilder->method('create')->willReturn($this->createMock(SortOrder::class));

        return $sortOrderBuilder;
    }

    private function getTarget(?SortOrderBuilder $sortOrderBuilder = null): Target
    {
        $factory = $this->createMock(SearchCriteriaBuilderFactory::class);
        $factory->method('create')->willReturn($this->searchCriteriaBuilder);

        return new Target($this->orderRepository, $factory, $sortOrderBuilder ?? $this->getSortOrderBuilder());
    }
}
