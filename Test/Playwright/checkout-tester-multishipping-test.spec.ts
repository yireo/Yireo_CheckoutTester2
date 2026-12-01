import type {Page} from '@playwright/test';
import {
    test,
    expect,
    configure,
    getSignedOrderParams,
    placeGuestOrders,
    openSuccessPage,
    expectSuccessPage,
    expectBlocked,
    openAdminConfig,
    adminSuccessLink,
    adminMultishippingSuccessLink,
    isMultishippingModuleEnabled,
    LUMA_THEME,
    MULTISHIPPING_SUCCESS_PATH,
    THANK_YOU,
    PlacedOrder,
} from './lib/checkout-tester';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

const theme = LUMA_THEME;
const MULTISHIPPING = {'checkouttester2/settings/multishipping_enabled': 1};

test.describe('CheckoutTester multishipping success page (Luma)', function () {
    let firstOrder: PlacedOrder;
    let latestOrder: PlacedOrder;

    test.beforeAll(async function ({browser}) {
        test.skip(!isMultishippingModuleEnabled(), 'Magento_Multishipping is not enabled');
        [firstOrder, latestOrder] = await placeGuestOrders(browser, theme);
    });

    test.afterAll(async function ({browser}) {
        const page = await browser.newPage({baseURL: process.env.TEST_URL, ignoreHTTPSErrors: true});
        await configure(page, theme);
        await page.close();
    });

    const openPage = (page: Page, params: Record<string, string> = {}, headers: Record<string, string> = {}) =>
        openSuccessPage(page, params, headers, MULTISHIPPING_SUCCESS_PATH);

    test('shows the latest order in the multishipping layout', async function ({page}) {
        await configure(page, theme, MULTISHIPPING);
        const response = await openPage(page);
        await expectSuccessPage(page, response, latestOrder.incrementId);

        const orders = page.locator('.multicheckout.success .orders-succeed .shipping-list');
        await expect(orders).toHaveCount(1);
        await expect(orders.locator('.order-id')).toContainText(latestOrder.incrementId);
        await expect(orders.locator('.shipping-label')).toHaveText('Ship to:');
        await expect(orders.locator('.shipping-address')).toContainText('Amsterdam');
        await expect(page.locator('body')).not.toContainText(firstOrder.incrementId);
    });

    test('renders the page with its own title and robots meta', async function ({page}) {
        await configure(page, theme, MULTISHIPPING);
        await openPage(page);

        await expect(page).toHaveTitle(/CheckoutTester Multishipping Success Page/);
        await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'NOINDEX,NOFOLLOW');
        await expect(page.locator('body')).toHaveClass(/multishipping-checkout-success/);
        await expect(page.locator('.page-title')).toHaveText(THANK_YOU);
    });

    test('links back to the homepage to continue shopping', async function ({page}) {
        await configure(page, theme, MULTISHIPPING);
        await openPage(page);

        const link = page.locator('#maincontent').getByRole('link', {name: 'Continue Shopping'});
        await expect(link).toBeVisible();
        expect(new URL((await link.getAttribute('href'))!, page.url()).pathname).toBe('/');
    });

    test('is blocked when the multishipping setting is disabled', async function ({page}) {
        await configure(page, theme);
        const response = await openPage(page);
        await expectBlocked(page, response);
    });

    test('is blocked when the module is disabled', async function ({page}) {
        await configure(page, theme, {...MULTISHIPPING, 'checkouttester2/settings/enabled': 0});
        const response = await openPage(page);
        await expectBlocked(page, response);
    });

    test('blocks access for an IP address that is not whitelisted', async function ({page}) {
        await configure(page, theme, {...MULTISHIPPING, 'checkouttester2/settings/ip': '10.0.0.1, 1.1.1.1'});
        const response = await openPage(page, {}, {'X-Forwarded-For': '1.1.1.1'});
        await expectBlocked(page, response);
    });

    test('shows the order of a signed admin link', async function ({page}) {
        const params = await getSignedOrderParams(page, theme, firstOrder, MULTISHIPPING, adminMultishippingSuccessLink);
        const response = await openPage(page, params);
        await expectSuccessPage(page, response, firstOrder.incrementId);
        await expect(page.locator('body')).not.toContainText(latestOrder.incrementId);
    });

    test('falls back to the latest order with a tampered token', async function ({page}) {
        const params = await getSignedOrderParams(page, theme, firstOrder, MULTISHIPPING, adminMultishippingSuccessLink);
        const token = (params.token[0] === '0' ? '1' : '0') + params.token.slice(1);
        const response = await openPage(page, {...params, token});
        await expectSuccessPage(page, response, latestOrder.incrementId);
        await expect(page.locator('body')).not.toContainText(firstOrder.incrementId);
    });

    test('opens the configured order in a new window from the admin link', async function ({page}) {
        await configure(page, theme, {...MULTISHIPPING, 'checkouttester2/settings/order_id': firstOrder.entityId});
        try {
            await openAdminConfig(page);
            await expect(adminSuccessLink(page)).toBeVisible();
            const [popup] = await Promise.all([
                page.waitForEvent('popup'),
                adminMultishippingSuccessLink(page).click(),
            ]);
            await popup.waitForLoadState();

            expect(new URL(popup.url()).pathname.replace(/\/$/, '')).toBe(MULTISHIPPING_SUCCESS_PATH);
            await expect(popup.locator('body')).toContainText(THANK_YOU);
            await expect(popup.locator('.orders-succeed')).toContainText(firstOrder.incrementId);
        } finally {
            await configure(page, theme);
        }
    });

    test('hides the admin link when the multishipping setting is disabled', async function ({page}) {
        await configure(page, theme);
        await openAdminConfig(page);

        await expect(adminSuccessLink(page)).toBeVisible();
        await expect(adminMultishippingSuccessLink(page)).toHaveCount(0);
    });

    test('does not render the page for a POST request', async function ({page}) {
        await configure(page, theme, MULTISHIPPING);
        const response = await page.request.post(
            MULTISHIPPING_SUCCESS_PATH + '?checkouttester2=' + Date.now(),
            {maxRedirects: 0}
        );

        expect(response.status(), 'POST success page status').not.toBe(200);
        expect(await response.text()).not.toContain(THANK_YOU);
    });
});
