<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Test\Unit\Block\Field;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as ObjectManagerHelper;
use Magento\Framework\Url;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\CheckoutTester2\Block\Field\Link as Target;
use Yireo\CheckoutTester2\Config\Config;
use Yireo\CheckoutTester2\Utility\Multishipping;
use Yireo\CheckoutTester2\Utility\OrderToken;

class LinkTest extends TestCase
{
    private StoreManagerInterface&MockObject $storeManager;
    private Config&MockObject $config;
    private OrderToken&MockObject $orderToken;
    private Multishipping&MockObject $multishipping;
    private Escaper&MockObject $escaper;
    private array $requestParams = [];
    private array $urlCalls = [];

    protected function setUp(): void
    {
        (new ObjectManagerHelper($this))->prepareObjectManager([
            [SecureHtmlRenderer::class, $this->createMock(SecureHtmlRenderer::class)],
        ]);

        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->config = $this->createMock(Config::class);
        $this->orderToken = $this->createMock(OrderToken::class);
        $this->multishipping = $this->createMock(Multishipping::class);
        $this->escaper = $this->createMock(Escaper::class);
        $this->requestParams = [];
        $this->urlCalls = [];
    }

    public function testGetFrontendLinkWithoutOrderIdOnlyContainsStoreCode()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(1, 'default'));
        $this->orderToken->expects($this->never())->method('create');

        $this->getTarget()->getFrontendLink();

        $this->assertSame([['default', ['_query' => ['___store' => 'default']]]], $this->urlCalls);
    }

    public function testGetFrontendLinkContainsSignedOrderIdWithLifetime()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(3, 'nl'));
        $this->config->method('getOrderIdFromConfig')->with(3)->willReturn(42);
        $before = time() + Target::TOKEN_LIFETIME;
        $this->orderToken->expects($this->once())
            ->method('create')
            ->with(42, 3, $this->greaterThanOrEqual($before))
            ->willReturn('signature');

        $this->getTarget()->getFrontendLink();
        $after = time() + Target::TOKEN_LIFETIME;

        $query = $this->urlCalls[0][1]['_query'];
        $this->assertSame('nl', $this->urlCalls[0][0]);
        $this->assertSame('nl', $query['___store']);
        $this->assertSame(42, $query['order_id']);
        $this->assertSame('signature', $query['token']);
        $this->assertGreaterThanOrEqual($before, $query['expires']);
        $this->assertLessThanOrEqual($after, $query['expires']);
    }

    public function testGetFrontendLinkUsesStoreFromRequest()
    {
        $this->requestParams = ['store' => '2'];
        $this->storeManager->method('getStore')->with('2')->willReturn($this->getStoreMock(2, 'second'));
        $this->storeManager->expects($this->never())->method('getDefaultStoreView');

        $this->getTarget()->getFrontendLink();

        $this->assertSame('second', $this->urlCalls[0][0]);
    }

    public function testGetFrontendLinkUsesDefaultStoreOfWebsiteFromRequest()
    {
        $this->requestParams = ['website' => '5'];
        $website = $this->createMock(WebsiteInterface::class);
        $website->method('getDefaultGroupId')->willReturn(6);
        $group = $this->createMock(GroupInterface::class);
        $group->method('getDefaultStoreId')->willReturn(7);
        $this->storeManager->method('getWebsite')->with('5')->willReturn($website);
        $this->storeManager->method('getGroup')->with(6)->willReturn($group);
        $this->storeManager->method('getStore')->with(7)->willReturn($this->getStoreMock(7, 'website_store'));

        $this->getTarget()->getFrontendLink();

        $this->assertSame('website_store', $this->urlCalls[0][0]);
    }

    public function testGetFrontendLinkFallsBackToDefaultStoreWithUnknownStore()
    {
        $this->requestParams = ['store' => 'foobar'];
        $this->storeManager->method('getStore')->willThrowException(new NoSuchEntityException());
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(1, 'default'));

        $this->getTarget()->getFrontendLink();

        $this->assertSame('default', $this->urlCalls[0][0]);
    }

    public function testGetFrontendLinkFallsBackToDefaultStoreWithUnknownWebsite()
    {
        $this->requestParams = ['website' => '999'];
        $this->storeManager->method('getWebsite')->willThrowException(new LocalizedException(__('Unknown')));
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(1, 'default'));

        $this->getTarget()->getFrontendLink();

        $this->assertSame('default', $this->urlCalls[0][0]);
    }

    public function testGetFrontendLinkFallsBackToCurrentStoreWithoutDefaultStoreView()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn(null);
        $this->storeManager->method('getStore')->with(null)->willReturn($this->getStoreMock(1, 'current'));

        $this->getTarget()->getFrontendLink();

        $this->assertSame('current', $this->urlCalls[0][0]);
    }

    public function testElementHtmlEscapesLinkAndOpensWithoutOpener()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(1, 'default'));
        $this->escaper->method('escapeUrl')->willReturnCallback(fn ($url) => 'escaped-url:' . $url);
        $this->escaper->method('escapeHtml')->willReturnCallback(fn ($html) => 'escaped-html:' . $html);

        $target = $this->getTarget();
        $method = new \ReflectionMethod($target, '_getElementHtml');
        $html = $method->invoke($target, $this->createMock(AbstractElement::class));

        $this->assertSame(
            '<a href="escaped-url:http://example.com/checkouttester/index/success" target="_blank"'
            . ' rel="noopener noreferrer">escaped-html:Open success page in new window</a>',
            $html
        );
    }

    public function testGetFrontendLinkUsesGivenRoute()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(1, 'default'));

        $link = $this->getTarget()->getFrontendLink(Target::MULTISHIPPING_SUCCESS_ROUTE);

        $this->assertSame('http://example.com/checkouttester/multishipping/success', $link);
    }

    public function testElementHtmlAddsSignedMultishippingLinkWhenAvailable()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(3, 'nl'));
        $this->config->method('getOrderIdFromConfig')->with(3)->willReturn(42);
        $this->orderToken->method('create')->willReturn('signature');
        $this->multishipping->expects($this->once())->method('isAvailable')->with(3)->willReturn(true);
        $this->escaper->method('escapeUrl')->willReturnArgument(0);
        $this->escaper->method('escapeHtml')->willReturnArgument(0);

        $html = $this->getElementHtml($this->getTarget());

        $this->assertStringContainsString(
            '<a href="http://example.com/checkouttester/multishipping/success" target="_blank"'
            . ' rel="noopener noreferrer">Open multishipping success page in new window</a>',
            $html
        );
        $this->assertCount(2, $this->urlCalls);
        $this->assertSame(42, $this->urlCalls[1][1]['_query']['order_id']);
        $this->assertSame('signature', $this->urlCalls[1][1]['_query']['token']);
    }

    public function testElementHtmlHasNoMultishippingLinkWhenNotAvailable()
    {
        $this->storeManager->method('getDefaultStoreView')->willReturn($this->getStoreMock(1, 'default'));
        $this->multishipping->method('isAvailable')->willReturn(false);
        $this->escaper->method('escapeUrl')->willReturnArgument(0);
        $this->escaper->method('escapeHtml')->willReturnArgument(0);

        $html = $this->getElementHtml($this->getTarget());

        $this->assertStringNotContainsString('multishipping', $html);
        $this->assertCount(1, $this->urlCalls);
    }

    private function getElementHtml(Target $target): string
    {
        $method = new \ReflectionMethod($target, '_getElementHtml');

        return $method->invoke($target, $this->createMock(AbstractElement::class));
    }

    private function getTarget(): Target
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(fn ($name) => $this->requestParams[$name] ?? null);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getStoreManager')->willReturn($this->storeManager);
        $context->method('getEscaper')->willReturn($this->escaper);

        $url = $this->createMock(Url::class);
        $url->method('setScope')->willReturnCallback(function ($scope) use ($url) {
            $this->urlCalls[] = [$scope];
            return $url;
        });
        $url->method('getUrl')->willReturnCallback(function ($route, $params) {
            $this->urlCalls[count($this->urlCalls) - 1][] = $params;
            return 'http://example.com/' . $route;
        });

        return new Target($url, $context, $this->config, $this->orderToken, $this->multishipping);
    }

    private function getStoreMock(int $id, string $code): StoreInterface&MockObject
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn($id);
        $store->method('getCode')->willReturn($code);

        return $store;
    }
}
