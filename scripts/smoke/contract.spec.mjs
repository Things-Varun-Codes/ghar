/**
 * Records what the backend returns for every listed route: the Inertia `{component, props}`
 * (masked) as each working account, or the status and redirect when it is not a page.
 * Writes to $CONTRACT_OUT/pages/{account}/{route}.json; scripts/contract/run.mjs drives it.
 */

import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';

import { mask } from '../contract/mask.mjs';
import { DEV_ACCOUNTS, DEV_PASSWORD } from '../lib/dev-data.mjs';
import { artisan, expect, test } from './harness.mjs';
import { loadFixtures, privacyRoutes, resolve, routes } from './routes.mjs';

let lastOtp;
const OUT = process.env.CONTRACT_OUT;
const CODE_PHP =
    "echo app(PragmaRX\\Google2FA\\Google2FA::class)->getCurrentOtp('GHARLOCALDEVCODE');";
const ACCOUNTS = ['admin', 'ravi', 'meera', 'kabir', 'leela'];
const TWO_STEP = ['kabir', 'leela'];

test('capture', async ({ playwright, baseURL }) => {
    test.setTimeout(600_000);
    expect(OUT, 'CONTRACT_OUT').toBeTruthy();

    const config = test.info().config;
    const fixtures = loadFixtures(config);
    const secrets = [fixtures.resetToken];

    // One request context per sign-in; Laravel wants the XSRF cookie echoed as a header.
    async function signIn(email, { code = false } = {}) {
        const ctx = await playwright.request.newContext({
            baseURL,
            // The project's own admin session would otherwise leak into every account.
            storageState: { cookies: [], origins: [] },
        });
        const first = await ctx.get('/login');
        const html = await first.text();
        const version = /version(?:"|&quot;):(?:"|&quot;)([^"&]*)/.exec(
            html,
        )?.[1];
        expect(version, 'Inertia version in the login page').toBeTruthy();

        const post = async (url, data) => {
            const xsrf = (await ctx.storageState()).cookies.find(
                (c) => c.name === 'XSRF-TOKEN',
            );

            return ctx.post(url, {
                data,
                headers: {
                    'X-XSRF-TOKEN': decodeURIComponent(xsrf.value),
                    Accept: 'application/json',
                },
            });
        };

        if (email) {
            const login = await post('/login', {
                email,
                password: DEV_PASSWORD,
            });
            expect(login.ok(), `sign in as ${email}`).toBe(true);
        }

        if (code) {
            // A code works once per 30 s window and both accounts share a secret: wait for the next.
            let otp;

            do {
                otp = artisan(config, 'tinker', `--execute=${CODE_PHP}`)
                    .trim()
                    .split('\n')
                    .pop();

                if (otp === lastOtp) {
                    await new Promise((r) => setTimeout(r, 2000));
                }
            } while (otp === lastOtp);

            lastOtp = otp;
            const challenge = await post('/two-factor-challenge', {
                code: otp,
            });
            expect(challenge.ok(), `code for ${email}`).toBe(true);
        }

        return { ctx, version, post };
    }

    async function record(who, session, route) {
        if (route.confirmPassword) {
            await session.post('/user/confirm-password', {
                password: DEV_PASSWORD,
            });
        }

        const response = await session.ctx.get(resolve(route.path, fixtures), {
            maxRedirects: 0,
            headers: {
                'X-Inertia': 'true',
                'X-Inertia-Version': session.version,
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html, application/xhtml+xml',
            },
        });
        const headers = response.headers();
        let body = { status: response.status() };

        if (headers['x-inertia']) {
            const { component, props } = await response.json();

            // The git sha of the build: it changes with every commit.
            if (props.version) {
                props.version = '<build>';
            }

            body = { component, props };
        } else if (headers.location) {
            body.location = new URL(headers.location, baseURL).pathname;
        }

        const file = path.join(
            OUT,
            'pages',
            who,
            `${route.path.replace(/[^A-Za-z0-9]+/g, '_')}.json`,
        );
        mkdirSync(path.dirname(file), { recursive: true });
        writeFileSync(
            file,
            JSON.stringify(mask(body, secrets), null, 2) + '\n',
        );
    }

    const pages = routes.filter((r) => !r.json);

    for (const who of ACCOUNTS) {
        const session = await signIn(DEV_ACCOUNTS[who], {
            code: TWO_STEP.includes(who),
        });

        for (const route of [
            ...pages.filter((r) => r.auth),
            ...privacyRoutes,
        ]) {
            await record(who, session, route);
        }

        await session.ctx.dispose();
    }

    // Signed out, or halfway through sign-in (password given, code not) for `signInAs`.
    for (const route of pages.filter((r) => !r.auth)) {
        const session = await signIn(route.signInAs ?? null);

        await record(
            route.signInAs ? 'password-only' : 'guest',
            session,
            route,
        );
        await session.ctx.dispose();
    }
});
