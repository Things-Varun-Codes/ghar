/**
 * Walks every listed route as the admin (or signed out) and fails on a console error,
 * a page error, a non-200 or an empty first h1/h2. `{name}` in a path is filled from
 * the seeded fixtures in routes.mjs. scripts/check-smoke-routes.mjs reads the route paths in routes.mjs.
 */

import { DEV_PASSWORD } from '../lib/dev-data.mjs';
import { artisan, expect, test } from './harness.mjs';
import { loadFixtures, resolve, routes } from './routes.mjs';

let fixtures;

test.beforeAll(() => {
    fixtures = loadFixtures(test.info().config);
});

const SIGNED_OUT = { cookies: [], origins: [] };

for (const route of routes) {
    test.describe(() => {
        if (!route.auth) {
            test.use({ storageState: SIGNED_OUT });
        }

        test(route.description, async ({ page, request }) => {
            const url = resolve(route.path, fixtures);

            if (route.json) {
                const config = test.info().config;

                artisan(config, 'schedule:run');
                artisan(config, 'queue:work', '--stop-when-empty', '--tries=1');

                const response = await request.get(url);

                expect(response.status()).toBe(200);
                expect(Object.keys(await response.json())).toEqual(
                    expect.arrayContaining(['status', 'checks']),
                );

                return;
            }

            // An empty map style: the map mounts with nothing to draw and no tile is asked for.
            await page.route('**/api/map/**', (tile) =>
                tile.fulfill({ json: { version: 8, sources: {}, layers: [] } }),
            );

            if (route.signInAs) {
                await page.goto('/login');
                await page.fill('input[name="email"]', route.signInAs);
                await page.fill('input[name="password"]', DEV_PASSWORD);
                await page.click('button[type="submit"]');
                await page.waitForURL((u) => u.pathname !== '/login');
            }

            if (route.confirmPassword) {
                await page.goto('/user/confirm-password');
                await page.fill('input[name="password"]', DEV_PASSWORD);
                await page.click('button[type="submit"]');
                await page.waitForURL(
                    (u) => u.pathname !== '/user/confirm-password',
                );
            }

            const response = await page.goto(url);

            expect(response?.status()).toBe(200);
            await expect(page.locator('h1, h2').first()).toHaveText(/\S/);

            // A modal sheet hides the page under it, chevron included: check the sheet instead.
            if (route.overlay) {
                await expect(page.getByRole('dialog').first()).toBeVisible();
            } else if (route.auth && route.chevron !== false) {
                // One link holds the chevron and the parent's name, so its name starts
                // "Back to …" whether the label shows or sits in aria-label.
                const chevron = page.getByRole('link', { name: /^Back to / });

                if (route.path === '/dashboard') {
                    await expect(chevron).toHaveCount(0);
                } else {
                    await expect(chevron).not.toHaveCount(0);
                }
            }
        });
    });
}
