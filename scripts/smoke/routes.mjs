/**
 * The routes both the smoke walk and the contract capture visit, and the seeded fixtures
 * their `{name}` placeholders are filled from. scripts/check-smoke-routes.mjs reads the paths.
 */

import { DEV_ACCOUNTS, DEV_INVITE_TOKEN } from '../lib/dev-data.mjs';
import { artisan } from './harness.mjs';

export const routes = [
    {
        path: '/login',
        auth: false,
        description: '/login (unauthenticated sentinel)',
    },
    {
        path: '/forgot-password',
        auth: false,
        description: '/forgot-password (unauthenticated sentinel)',
    },
    {
        path: '/dashboard',
        auth: true,
        description: '/dashboard (authenticated)',
    },
    { path: '/settings', auth: true, description: '/settings (list)' },
    { path: '/settings/profile', auth: true, description: '/settings/profile' },
    {
        path: '/settings/password',
        auth: true,
        description: '/settings/password',
    },
    {
        path: '/user/confirm-password',
        auth: true,
        chevron: false,
        description:
            '/user/confirm-password (password check before security changes)',
    },
    {
        path: '/settings/security',
        auth: true,
        confirmPassword: true,
        description: '/settings/security (two-step sign-in)',
    },
    {
        // Reached only between the password and the code, so the walk signs in as Leela.
        path: '/two-factor-challenge',
        auth: false,
        signInAs: DEV_ACCOUNTS.leela,
        description: '/two-factor-challenge (the code after the password)',
    },
    { path: '/admin', auth: true, description: '/admin (list)' },
    { path: '/admin/users', auth: true, description: '/admin/users' },
    {
        path: '/admin/rooms',
        auth: true,
        description: '/admin/rooms (rooms the admin chooses)',
    },
    { path: '/admin/invites', auth: true, description: '/admin/invites' },
    {
        path: '/admin/users/{otherUserId}/edit',
        auth: true,
        description: '/admin/users/{id}/edit (admin user edit)',
    },
    {
        path: '/invitations/{inviteToken}',
        auth: false,
        description: '/invitations/{token} (unauthenticated invite accept)',
    },
    {
        path: '/reset-password/{resetToken}?email={resetEmail}',
        auth: false,
        description: '/reset-password/{token}',
    },
    {
        path: '/apps/our-history',
        auth: true,
        description: '/apps/our-history (Our History timeline)',
    },
    {
        // Opens the sheet on the seeded moment with comments and reactions.
        path: '/apps/our-history?moment=5',
        auth: true,
        overlay: true,
        description: '/apps/our-history?moment=5 (Our History moment sheet)',
    },
    {
        path: '/apps/our-history/gallery',
        auth: true,
        description: '/apps/our-history/gallery (Our History gallery)',
    },
    {
        path: '/apps/our-history/calendar',
        auth: true,
        description: '/apps/our-history/calendar (Our History calendar)',
    },
    {
        path: '/apps/our-history/map',
        auth: true,
        description: '/apps/our-history/map (Our History map)',
    },
    {
        path: '/apps/our-history/map?moment=5',
        auth: true,
        overlay: true,
        description:
            '/apps/our-history/map?moment=5 (Our History map, moment sheet)',
    },
    {
        path: '/settings/appearance',
        auth: true,
        description: '/settings/appearance (light, dark or the device)',
    },
    {
        path: '/settings/assistants',
        auth: true,
        description: '/settings/assistants (connected AI assistants)',
    },
    {
        path: '/settings/notifications',
        auth: true,
        description: '/settings/notifications (push opt-in settings)',
    },
    {
        path: '/admin/notifications',
        auth: true,
        description: '/admin/notifications (admin send notification)',
    },
    {
        path: '/admin/shortlinks',
        auth: true,
        description: '/admin/shortlinks (NFC short links admin)',
    },
    {
        path: '/admin/bin',
        auth: true,
        description: '/admin/bin (what was deleted, to restore)',
    },
    {
        path: '/apps/our-shelf',
        auth: true,
        description: '/apps/our-shelf (Our Shelf landing)',
    },
    {
        path: '/apps/our-shelf/{corner.legacy.slug}',
        auth: true,
        description: '/apps/our-shelf/{list} (a list past one page)',
    },
    {
        path: '/apps/our-shelf/{corner.longName.slug}',
        auth: true,
        description: '/apps/our-shelf/{list} (a list with a long name)',
    },
    {
        path: '/apps/our-shelf/{corner.everything.slug}',
        auth: true,
        description: '/apps/our-shelf/{list} (links, pictures and places)',
    },
    {
        path: '/apps/our-shelf/{corner.everything.slug}/{corner.everything.item}',
        auth: true,
        description:
            '/apps/our-shelf/{list}/{item} (a link, a picture and a place)',
    },
    {
        path: '/apps/our-shelf/{corner.place.slug}/{corner.place.item}',
        auth: true,
        description: '/apps/our-shelf/{list}/{item} (a place: a map link)',
    },
    {
        path: '/apps/our-shelf/{corner.nameOnly.slug}/{corner.nameOnly.item}',
        auth: true,
        description: '/apps/our-shelf/{list}/{item} (a name and nothing else)',
    },
    {
        path: '/apps/our-shelf/{corner.legacy.slug}/{corner.legacy.item}',
        auth: true,
        description:
            '/apps/our-shelf/{list}/{item} (an old link, by the id it had before lists)',
    },
    {
        path: '/apps/our-shelf/{cornerEmptyList}',
        auth: true,
        description: '/apps/our-shelf/{list} (an empty list)',
    },
    {
        path: '/apps/our-exchange',
        auth: true,
        description: '/apps/our-exchange (Our Exchange landing)',
    },
    {
        path: '/apps/our-exchange/citations',
        auth: true,
        description: '/apps/our-exchange/citations (Citations index)',
    },
    {
        path: '/apps/our-exchange/citations/{mailboxCitationId}',
        auth: true,
        description:
            '/apps/our-exchange/citations/{citation} (Citation artifact/show)',
    },
    {
        path: '/apps/our-exchange/coupons',
        auth: true,
        description: '/apps/our-exchange/coupons (Coupons index)',
    },
    {
        path: '/apps/our-exchange/coupons/{mailboxCouponId}',
        auth: true,
        description:
            '/apps/our-exchange/coupons/{coupon} (Coupon voucher artifact/show)',
    },
    {
        path: '/apps/our-exchange/postcards',
        auth: true,
        description: '/apps/our-exchange/postcards (Postcards index)',
    },
    {
        path: '/apps/our-exchange/expenses',
        auth: true,
        description: '/apps/our-exchange/expenses (Expenses index)',
    },
    {
        path: '/apps/our-exchange/expenses/groups/{mailboxExpenseGroupId}',
        auth: true,
        description:
            '/apps/our-exchange/expenses/groups/{group} (an expense group)',
    },
    {
        path: '/apps/our-exchange/expenses/balances',
        auth: true,
        description:
            '/apps/our-exchange/expenses/balances (who owes whom, and settling up)',
    },
    {
        path: '/apps/our-exchange/expenses/{mailboxExpenseId}',
        auth: true,
        description: '/apps/our-exchange/expenses/{expense} (one expense)',
    },
    // JSON, no React app: the heading checks don't apply. The scheduler and a worker
    // run first, so the heartbeats it reads are fresh.
    {
        path: '/healthz',
        auth: false,
        json: true,
        description: '/healthz (JSON readiness probe)',
    },
];

// The walk is the admin's, so the citation and coupon must be ones the admin received,
// or `view` would 403. The expense group is General, which everyone is in.
const FIXTURES_PHP = `
use App\\Shell\\Models\\User;
use App\\MiniApps\\Corner\\Models\\CornerList;
use App\\MiniApps\\Corner\\Models\\Item;
use App\\MiniApps\\Mailbox\\Models\\Citation;
use App\\MiniApps\\Mailbox\\Models\\Coupon;
use App\\MiniApps\\Mailbox\\Models\\ExpenseGroup;
use Illuminate\\Support\\Facades\\Password;

$admin = User::where('email', '${DEV_ACCOUNTS.admin}')->firstOrFail();
$kabir = User::where('email', '${DEV_ACCOUNTS.kabir}')->firstOrFail();

echo json_encode([
    'resetToken'        => Password::broker()->createToken($kabir),
    // An item of each sort, as [list slug, item id]: one with a link, a picture and notes
    // together, a place (a map link), a name and nothing else, and an old id that History
    // links still use.
    'corner' => collect([
        'everything' => Item::query()->whereNotNull('url')->whereNotNull('image_url')->whereNotNull('notes'),
        'place' => Item::query()->where('url', 'like', '%/maps/%'),
        'nameOnly' => Item::query()->whereNull('url')->whereNull('image_url')->whereNull('notes'),
    ])->map(fn ($q) => (fn ($i) => ['slug' => $i->list->slug, 'item' => $i->id])($q->with('list')->orderBy('id')->firstOrFail()))
        ->put('legacy', (fn ($i) => ['slug' => $i->list->slug, 'item' => $i->legacy_id])(Item::query()->with('list')->whereNotNull('legacy_id')->orderBy('id')->firstOrFail()))
        ->put('longName', ['slug' => CornerList::query()->orderByRaw('length(name) desc')->value('slug')]),
    'cornerEmptyList'   => CornerList::query()->whereDoesntHave('items')->value('slug'),
    'mailboxCitationId'  => Citation::where('recipient_id', $admin->id)->firstOrFail()->id,
    'mailboxCouponId'   => Coupon::where('recipient_id', $admin->id)->firstOrFail()->id,
    'mailboxCoastTripId' => ExpenseGroup::where('name', 'Coast trip')->firstOrFail()->id,
    'mailboxExpenseGroupId' => ExpenseGroup::general()->id,
    'mailboxExpenseId' => ExpenseGroup::general()->expenses()->where('is_settlement', false)->orderBy('id')->firstOrFail()->id,
    // A plain member, never the logged-in account, so no self-edit or
    // last-admin guard gets in the way of the edit page.
    'otherUserId'       => $kabir->id,
]);
`;

// Only for the contract capture (the smoke walk is the admin's, who gets a 403 on these):
// what each account is refused. Notes and postcards have no show page; their lists are walked.
export const privacyRoutes = [
    { path: '/apps/our-exchange/citations/1', auth: true },
    { path: '/apps/our-exchange/coupons/1', auth: true },
    {
        path: '/apps/our-exchange/expenses/groups/{mailboxCoastTripId}',
        auth: true,
    },
];

/** @param {import('@playwright/test').FullConfig} config */
export function loadFixtures(config) {
    const output = artisan(config, 'tinker', `--execute=${FIXTURES_PHP}`);
    const json = output.split('\n').find((line) => line.startsWith('{'));

    if (!json) {
        throw new Error(`no fixture JSON in tinker output:\n${output}`);
    }

    return {
        ...JSON.parse(json),
        inviteToken: DEV_INVITE_TOKEN,
        resetEmail: DEV_ACCOUNTS.kabir,
    };
}

export function resolve(path, fixtures) {
    return path.replace(/\{([^}]+)\}/g, (_, key) => {
        const value = key
            .split('.')
            .reduce((object, part) => object?.[part], fixtures);

        if (value === undefined || value === null) {
            throw new Error(`no fixture for {${key}}`);
        }

        return encodeURIComponent(value);
    });
}
