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
    SKU,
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

    test('preserves the signed-in shopper’s cart and shipping address across a preview and refresh', async function ({page}) {
        const email = 'checkouttester2-cart-preservation@example.test';
        await configure(page, theme, {...MULTISHIPPING, 'checkouttester2/settings/order_id': firstOrder.entityId},
            {email, login: true});

        const cartPath = '/rest/default/V1/carts/mine';
        const headers = {'X-Requested-With': 'XMLHttpRequest'};
        const account = await page.request.get('/rest/default/V1/customers/me', {headers});
        await expect(account).toBeOK();
        const customer = await account.json();
        expect(customer.email).toBe(email);
        const saved = customer.addresses.find((entry: {default_shipping?: boolean}) => !entry.default_shipping)
            ?? customer.addresses[0];
        const address = saved ? {
            customer_address_id: saved.id, firstname: saved.firstname, lastname: saved.lastname,
            street: saved.street, city: saved.city, postcode: saved.postcode, country_id: saved.country_id,
            telephone: saved.telephone, email,
        } : {
            firstname: 'Cart', lastname: 'Shopper', street: ['41 Preview Lane'],
            city: 'Rotterdam', postcode: '3011AA', country_id: 'NL', telephone: '0101234567', email,
        };
        const shippingAddress = saved ? {...address, region_id: saved.region_id, region: saved.region?.region} : address;
        const readCart = async () => {
            const response = await page.request.get(cartPath, {headers});
            await expect(response).toBeOK();
            return response.json();
        };
        const clearItems = async () => {
            for (const item of (await readCart()).items) {
                await expect(await page.request.delete(`${cartPath}/items/${item.item_id}`, {headers})).toBeOK();
            }
        };
        const cart = await page.request.post(cartPath, {headers, data: {}});
        await expect(cart).toBeOK();
        const cartId = await cart.json();
        try {
            await clearItems();
            await expect(await page.request.post(`${cartPath}/items`, {
                headers, data: {cartItem: {sku: SKU, qty: 3, quote_id: cartId}},
            })).toBeOK();
            await expect(await page.request.post(`${cartPath}/shipping-information`, {
                headers, data: {addressInformation: {
                    shipping_address: shippingAddress, billing_address: shippingAddress,
                    shipping_carrier_code: 'flatrate', shipping_method_code: 'flatrate',
                }},
            })).toBeOK();

            const expectActiveCart = async () => {
                expect(await readCart()).toMatchObject({
                    id: cartId, is_active: true, customer: {email},
                    items: [{sku: SKU, qty: 3}],
                    extension_attributes: {shipping_assignments: [{shipping: {address}}]},
                });
            };
            await page.goto('/checkout/');
            await expect(page).toHaveTitle('Checkout');
            await expectActiveCart();
            await expectSuccessPage(page, await openPage(page), firstOrder.incrementId);
            const refreshed = await page.reload();
            expect(refreshed).not.toBeNull();
            await expectSuccessPage(page, refreshed!, firstOrder.incrementId);
            await expectActiveCart();
            await page.goto('/checkout/');
            await expect(page).toHaveTitle('Checkout');
            await expectActiveCart();
        } finally {
            await clearItems();
        }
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
