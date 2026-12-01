<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Utility;

use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;

class GetMultishippingOrders
{
    public const LIMIT = 50;

    private OrderRepositoryInterface $orderRepository;
    private SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory;
    private SortOrderBuilder $sortOrderBuilder;

    public function __construct(
        OrderRepositoryInterface $orderRepository,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        SortOrderBuilder $sortOrderBuilder
    ) {
        $this->orderRepository = $orderRepository;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
        $this->sortOrderBuilder = $sortOrderBuilder;
    }

    /**
     * @return OrderInterface[]
     */
    public function get(OrderInterface $order): array
    {
        $quoteId = (int)$order->getQuoteId();
        if ($quoteId < 1) {
            return [$order];
        }

        $searchCriteriaBuilder = $this->searchCriteriaBuilderFactory->create();
        $searchCriteriaBuilder->addFilter('quote_id', $quoteId);
        $searchCriteriaBuilder->addFilter('store_id', (int)$order->getStoreId());
        $searchCriteriaBuilder->addSortOrder(
            $this->sortOrderBuilder->setField('entity_id')->setDirection(SortOrder::SORT_ASC)->create()
        );
        $searchCriteriaBuilder->setPageSize(self::LIMIT);
        $searchCriteriaBuilder->setCurrentPage(1);

        $orders = [];
        foreach ($this->orderRepository->getList($searchCriteriaBuilder->create())->getItems() as $item) {
            if ($item instanceof OrderInterface) {
                $orders[] = $item;
            }
        }

        return $orders !== [] ? $orders : [$order];
    }
}
