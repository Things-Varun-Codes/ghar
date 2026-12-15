## Project

**Ghar** is a private, auth-gated, self-hosted web platform for a family or household. A secure
shell (dashboard + OS chrome) hosts self-contained mini apps.
Installed today: **Our History** (timeline, gallery, calendar, map), **Our Shelf** (lists the household
defines: songs, films, places, books…) and **Our Exchange** (postcards, citations, coupons, shared expenses). **The admin
chooses which rooms a home has** at Admin → Rooms (`/admin/rooms`); a fresh install starts with none on.

**Core value:** new mini apps can be added — and existing ones updated — without touching the
shell or other mini apps.

What's shipped, what's next and what's still open: **`ROADMAP.md`**. Deploy and recovery:
**`DEPLOY.md`**. Releases: **`CHANGELOG.md`**; how to cut one: **`RELEASE.md`**. For contributors:
**`CONTRIBUTING.md`**. This file is the agent and architecture reference.

## Rules the code can't show

Design: **`DESIGN.md`**. Everything else below guards against a real bug; the code shows the rest.

- **Privacy.** Postcards, coupons and citations are seen only by sender and recipients, not
  admins: viewer queries start with `visibleTo`, `receivedBy` or `issuedBy`. A push or Home row
  never carries a postcard's note, a comment's text, a postcard's prompt or a citation's details (lock
  screens show them). A saved postcard prompt is its owner's alone.
  An expense group is seen only by its members, not admins, and a push or Home row never carries
  an amount, an expense's title or notes, or a group's name.
  Admin → Bin describes private things by who sent them to whom, never their contents.
  A page only some members may open gets an entry in `privacyRoutes` (`scripts/smoke/routes.mjs`),
  so the contract records who is refused.
- **Deletes are soft:** a model a member deletes uses `KeptInTheBin` and its room registers it with
  `Bin`. A raw `DB::table` query on its table adds `whereNull('deleted_at')`, and a unique index
  that a deleted row would block is partial (`where deleted_at is null`).
- **Money** is whole minor units (`bigInteger`, PHP `int`) in the one `Region::currency()`: no
  floats or decimals. Balances are never stored; the split and debt maths is `ExpenseMath`.
- **Permissions are server-side** (policies, `Gate::authorize`, `can:admin` on the `/admin`
  group); payload `can` flags only pick buttons. "Maker or admin" is `User::makerOrAdmin()`. Who may
  enter a room is `Rooms::canEnter()` alone.
- **Time.** "Today" and anything due use `Region::today()` / `Region::now()` (the household's
  zone), never `now()`; stored timestamps are UTC. Compare dates as dates, not re-parsed strings.
- **People** go to pages as `Person::short($user)` (first name); never send `avatar_key`, which is
  not fillable (a key from input could sign someone else's file).
- **Media URLs** are signed from the top of a fixed window (`SignedUrls`), so photos cache: a day for
  avatars and photo conversions, an hour for originals, postcard pictures and receipts.
- **Strict mode** is on outside production: eager-load, keep `#[Fillable]` complete. Models use
  `casts()` and `#[Fillable]`, not the array properties.
- **Push** about what the household does goes only through `PushDispatcher` (`toHousehold`,
  `toUsers`), after the transaction commits. Reactions send nothing. (The admin's Notifications
  page and `notify:test` send their own test message.)
- **Assistants (MCP)** act as the member who connected them (`/mcp`, Passport tokens, the `api`
  guard). A room's controllers don't write (`ghar.controllerWrites`): each change is an action that
  authorizes with `Gate::forUser($actor)`, validates its own input and pushes, and a tool in the
  room's `Mcp/` calls that same action. Tool inputs come from the action's rules (`RuleSchema`).
  Every room route has a tool or a reason in `Mcp/Tools.php` (`McpCoverageTest`).
- **Outbound fetches** of pasted addresses go through `SafeFetcher` (no private, loopback or
  metadata addresses); a failed fetch saves what was typed, never errors.
- **Never indexable:** `robots.txt`, the robots meta tag and `X-Robots-Tag` (middleware and nginx)
  stay in step; no Open Graph tags.
- **Dark mode** lives in the `--shell-*` tokens (`light-dark()` pairs, see DESIGN.md): no `dark:`
  utilities, no colour literal in a room, and `color-scheme` only on `:root` in `app.css`.
- **Frontend:** links are Inertia `Link` and Wayfinder helpers, never a bare `route()`. A sheet or
  dialog that composes goes through `useOverlayHistory`, and one with a draft through
  `useDraftCloseGate`. Never prefetch a page whose GET changes something (Postcards' Received
  tab marks read). Home, each room's front page, History's views, the previous calendar year,
  Exchange's doors and tabs (bar that one) and the expense groups are prefetched on arrival
  (`usePrefetchPages`), so theirs never may. Only the layout drops them (`useFreshOnArrival`).
  A page's props are closures when it has partial reloads, so opening one moment doesn't build
  the list. A write that isn't an Inertia visit (an upload) calls `router.flushAll()`.
  Toasts are `Inertia::flash('toast', …)`, not `page.props.flash`. A slow, empty or failing surface
  uses the shared `EmptyState`, `ErrorState`, `LoadingState` and `lib/mutation.ts` options.
- **`useItemActions`** (Shelf) is called once per rendered item, inside the card: hoisting it
  hides every row on one delete.
- **Releases:** follow `RELEASE.md`. Never run `npm run release`, merge the release pull request or
  push a tag unasked. Asked for a release candidate, use `npm run release:rc`, which numbers it
  from the tags: a version with only `-rc` tags is not released yet, so the next candidate is its
  next `-rc.N`, not `-rc.1` of a new version (RELEASE.md, "Release candidates").

**A new room:** an entry in `config/miniapps.php` (with `component_prefix` and `nav_label`), a
provider holding `SLUG` that registers everything in `boot()` (policies, limiters, commands,
`registerFeed`, `LinkableEntities`, `UserOwnedContent`, its `Bin` kinds, its `Mcp\Tools::register`), `routes/miniapps/{slug}.php`,
`database/migrations/{slug}/`, `MiniApps/{App}/nav-icon.tsx`, `themes/{slug}.css` imported in
`app.css`, smoke routes in `scripts/smoke/routes.mjs` (and `privacyRoutes` for its private pages), the
regenerated `tests/contract/`, and a `DevData/{App}Data.php` seeder. The shell
never names a room (`scripts/check-boundaries.sh`).

## How to test locally

**Every session uses this environment. Don't invent users or data; if a scenario isn't covered,
extend `database/seeders/DevDataSeeder.php` and this table.**

```sh
npm run dev-setup     # fresh clone to seeded environment (safe to re-run; rebuilds the database)
npm run dev-reset     # re-seed only: every row back to the known state
npm run dev-sync      # after a pull or branch switch: services, dependencies, routes, migrations
npm run dev-up        # dev-sync, then composer dev
npm run smoke-mcp     # build + serve the seeded data on 127.0.0.1:8000 (a worktree: its own port), prints the accounts
composer dev          # or: server + queue + logs + Vite, on the same port
```

Password for every account: `ghar-local-dev`. Mail lands in Mailpit at `http://127.0.0.1:8025`.

| Account              | Who                          | Use it to check                                                                                                                                                                                                                                                                                                                                                                              |
| -------------------- | ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `admin@example.test` | Asha, the only admin         | Admin pages; editing anyone's moment or Corner item; last-admin guards. Has no special access to other people's mail. Must 403 on the "Coast trip" expense group. Admin → Bin holds a deleted moment, a Shelf idea and Ravi's postcard to Meera (no note shown).                                                                                                                             |
| `ravi@example.test`  | Ravi, adult, has a picture   | **Non-admin creator**: can edit "Monsoon drive to the coast" (his), can't edit "Meera's first pottery class". Sender of the fixtures; has one saved postcard prompt ("Our street"); can't delete Kabir's comment 2 on Monsoon. In "Coast trip" with Meera, who owes him there.                                                                                                               |
| `meera@example.test` | Meera, adult, has a picture  | **Recipient**: postcard 1 (written) and postcard 12 (with a picture), coupon 1 and citation 1 are Ravi's to her alone. Can request the coupon and pay the citation. Owes Ravi in "Coast trip": settle up from Expenses. Settled with Asha: in "Housewarming" she recorded a payment from the group, then settled up from Expenses, which paid into Housewarming and General on the same day. |
| `kabir@example.test` | Kabir, younger, no push, 2FA | **Non-recipient**: `/apps/our-exchange/citations/1` and `coupons/1` must 403; postcards 1 and 12 must not be listed. Signing in asks for a code. "Coast trip" must 403 and not be listed; settled in the archived "Diwali gifts".                                                                                                                                                            |
| `leela@example.test` | Leela, adult, 2FA on         | **Two-step sign-in**: the password leads to the code page; recovery code `ghar-recovery-one` works once (`npm run dev-reset` restores it).                                                                                                                                                                                                                                                   |
| `nisha@example.test` | Nisha, a **former member**   | **Removed from the household**: signing in fails. Everywhere else she reads "Nisha (deleted)": Meera keeps her postcard and can't pay her citation; she paid for Ravi in General, where the simplified payments have Meera owing her: Meera can settle up, and Ravi can't put her on a new expense. Admin → Users can restore her.                                                           |

Kabir's and Leela's code: `php artisan tinker --execute="echo app(PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp('GHARLOCALDEVCODE');"`.

Every state the seed covers is in `database/seeders/DevDataSeeder.php` and `DevData/`; row ids are
stable after a reset. On Shelf, **Songs** is the per-person list ("Everyone marks their own"):
"Kitchen Radio" is loved by Asha, Meera and Kabir but not Ravi; every other list is shared.
In "Coast trip", "Fuel" is split by shares (Ravi one, Meera two), and "Homestay" has notes, a
receipt and a partial refund ("Refund for Homestay", half each, back to Ravi).
On History's map, "Sunday at the lake" and "Kabir's first bike" share Ulsoor Lake (a place menu),
three more moments are elsewhere, and the moments with a typed place make the "not on the map"
count.

`npm run smoke` and `npm run smoke-loadmore` seed the same household into their own databases.

**Start a session with `npm run dev-sync`.** It starts Docker, Postgres and Mailpit if they are
down, installs dependencies when a lockfile changed, installs the git hooks, regenerates Wayfinder
and migrates. If a migration that already ran was edited, it rebuilds the database from the seed.

**In a new git worktree, run `bash scripts/worktree-setup.sh` first** (and
`bash scripts/worktree-teardown.sh` before removing it). It copies `.env` from the main checkout,
installs dependencies and builds. A worktree shares the main checkout's Postgres and dev database;
PHPUnit gets its own database there (`tests/bootstrap.php`), so plain `php artisan test` is safe in
parallel worktrees. It also gives the worktree its own port (`SERVER_PORT`, 8001–8099, and
`APP_URL` to match); `smoke-mcp`, `composer dev` and both smokes, with their databases, offset from
it, so worktrees serve and smoke side by side. Open the URL `smoke-mcp` prints, not a fixed 8000.

### Constraints

- **Framework:** Laravel + Inertia.js + React — no Next.js (CVE track record).
- **Database:** PostgreSQL 17 only — prod, local dev, PHPUnit and smoke. Dev runs it from
  `docker-compose.override.yml`.
- **Cache:** `CACHE_STORE=database` in dev and for source builds, `redis` (Valkey) in the self-host
  stack; PHPUnit uses `array`. Sessions and the queue always stay in Postgres.
- **File storage:** `MEDIA_DISK=local` (default; Laravel's signed `/storage/…` URLs) or `s3` (any
  S3-compatible bucket, presigned URLs). Both private; never store a URL, only the object key.
- **Hosting:** any Docker host, amd64 or arm64. Release images at `ghcr.io/<owner>/ghar` come from
  `.github/workflows/release.yml` on a `v*` tag. Cloudflare in front is optional. See DEPLOY.md.
- **Runtime config only:** the published image must work for any install, so nothing per-install
  goes through `VITE_*`. The page reads the app name and browser DSN from meta tags.
- **Architecture:** domain-driven — the shell and each mini app are fully self-contained domains;
  **no cross-app imports and no cross-app database foreign keys** (imports: ESLint
  `import-x/no-restricted-paths` and PHPStan's `tools/phpstan/RoomBoundaryRule.php`; slugs and
  theme tokens: `scripts/check-boundaries.sh`).
- **Compose contract:** `docker-compose.yml` builds from source for a PaaS and has no database
  service. `docker-compose.override.yml` is local-dev only (Postgres, Mailpit on `127.0.0.1:1025` /
  `:8025`). `docker-compose.selfhost.yml` stands alone: the published image, Postgres, a Valkey cache, a port, and a
  `.env` from `.env.selfhost.example`. **Never add dev services to either production file.**

## Technology stack

| Package                                          | Version                             |
| ------------------------------------------------ | ----------------------------------- |
| Laravel                                          | ^13.7                               |
| PHP                                              | 8.5 image (composer ^8.4)           |
| Inertia (`inertia-laravel` / `@inertiajs/react`) | ^3.0 / ^3.0 (version independently) |
| React                                            | ^19.2.7                             |
| Vite                                             | ^8                                  |
| Tailwind CSS                                     | ^4 (no `tailwind.config.js`)        |
| TypeScript                                       | ^6.0                                |
| shadcn/ui on Base UI (`@base-ui/react`)          | ^1.9 (style `base-vega`)            |
| Motion (`motion`, through `components/motion`)   | ^14                                 |
| Vitest                                           | ^5                                  |

## Working in this repo

- **Comments:** only what a reader can't get from the code: a real why, a non-obvious constraint,
  a gotcha. No narration, retold history or PHPDoc that repeats native types (keep generics PHPStan
  needs). Don't cite internal planning, ticket or audit IDs.
- **Every change a household can notice brings its changelog entry:** a change file in `.changes/`,
  in the same pull request (format and wording: `.changes/README.md`). The pull request title is a
  Conventional Commits title, and the "Change file" check fails a `feat:` or `fix:` without a file.
  Edit an unreleased file when your change touches what it describes. Never edit `CHANGELOG.md`.
- **Branch from a fresh `origin/main`,** never from another open branch: `git fetch origin main`
  then `git switch -c <type>/<name> origin/main`.
- **The shell is zsh: quote every glob** (`grep --include='*.php'`, `ls 'app/Foo/'*.php`). An
  unquoted pattern that matches nothing fails the whole command with `no matches found`.
- **When tests are red, rerun with `--stop-on-failure` or a `--filter`.** Each failed page test
  prints the whole exception trace, so a broad red run is megabytes of output.
- **PHPStan needs `--memory-limit=1G`,** on one file as much as on the repo.
- **Don't read the lockfiles whole.** `composer.lock` (~480 KB) and `package-lock.json` (~330 KB)
  are most of a context window: use `composer show <package>` and `npm ls <package>`.
- **`.ignore` keeps the lockfiles and the two lucide data files out of ripgrep searches;** pass
  `--no-ignore` when you do need them.
- **Search the big stylesheets instead of reading them.** `app.css`, `themes/history.css` and
  `themes/mailbox.css` are 65–75 KB each; grep for the class or token you need.

## Testing

Six tiers; none replaces another. Start with [How to test locally](#how-to-test-locally).

- **Unit — `npm test`.** Vitest + jsdom, files co-located with source. Inertia `router` and sonner
  `toast` are mocked, so green proves the right call was issued, not that it landed. Pins three
  invariants that would otherwise break silently: `useItemActions`' 5000 ms deferred delete (Undo
  cancels with zero network traffic; unmounting mid-window deliberately does **not** cancel the
  delete), `useListNavigation`'s superseded-visit guard (an older visit's `onFinish` must not
  clear a newer visit's `navigating`), and `useConvertingRows`' in-place patch (History's photo
  poll asks for its own `converting` prop and swaps those rows in by id; reloading the scroll prop
  would start the list over at page one). Use this tier for new hook/utility logic with branching or
  timing. The custom ESLint rules' tests run with `npm run test:rules`, the release script's with
  `npm run test:scripts`.
- **PHPUnit — `php artisan test`.** HTTP, Inertia payload shape, DB state, policies, middleware.
  Runs on **Postgres**, like prod: the `ghar_test` database on `127.0.0.1:5432` (phpunit.xml; a real
  `DB_*` env var overrides it). Start the dev container first. `RefreshDatabase` wraps each test in a
  transaction, so sequences keep counting — never assume an id is 1.
- **Headless smoke — `npm run smoke`.** `@playwright/test` Chromium against `artisan serve` with its own env
  block and its own `ghar_smoke` database, seeded by `DevDataSeeder` (`scripts/smoke/`). Every
  listed route; fails on `pageerror`/`console.error`, non-200, or no visible
  `<h1>`/`<h2>`. Catches page-mount regressions only. Add every new authenticated page, admin page
  and auth route — `scripts/check-smoke-routes.mjs` fails if a GET route is neither listed nor on
  its skip-list.
- **Fault-injection smoke — `npm run smoke-loadmore`.** Own `ghar_smoke_loadmore` database (same
  seed) + `artisan serve` on 8877 (a worktree offsets both); forces transport failure and 5xx on the Shelf Songs cursor
  request, and transport failure on the History timeline's, and asserts each inline retry recovers. CI runs it on every pull request; run it locally
  when touching cursor pagination, the list footer or the pagination hook.
- **Contract — `npm run contract:check`.** Records every smoke route's Inertia `{component, props}`
  as each seeded account (and the routes table) on a clock frozen at 2035-06-15, and diffs it
  against `tests/contract/`. It pins the payload shape and who gets a 403, for any backend. A
  change to page props or routes reruns `npm run contract` and commits the diff. CI runs it.
- **Interactive — Playwright MCP.** Start with `npm run smoke-mcp` (rebuilds the bundle, serves the
  seeded data on `127.0.0.1:8000` or the worktree's own port; plain `artisan serve` serves a stale `public/build/`). **Required
  when** a change touches XHR/fetch/upload/drag-drop/`FormData`, any Base UI portal (Dialog, Drawer,
  Sheet, AlertDialog, Popover, Menu, Select, Tooltip), a dirty-gate or multi-step/close-intent flow, or a new mini-app
  interactive surface.

**The loop.** Locally, run the tests for what you touched: `php artisan test --filter=…` or one
test directory, and `npx vitest run <path>`. Then push and wait for CI with
`gh pr checks <n> --watch` (about three minutes). The pre-push hook is a quick gate, under a minute:
a clean tree, the `scripts/` checks, formatting of the files being pushed, and PHPStan, lint and
types across the repo. It runs no tests. If a push goes through without it, the hooks are missing:
`npm run dev-sync` installs them. `.github/workflows/ci.yml` runs the full set on every pull request and
`main` requires it to pass: the `scripts/` checks, both dependency audits, formatting, types, lint,
Vitest, the ESLint rule and release script tests, the change-file check, Pint, PHPStan, the build, PHPUnit, both headless smokes and the
production image. `npm run verify` runs that set (all but the image) locally in one command, several
minutes; use it when you want everything green before opening a pull request. The interactive tier
stays yours to run when it applies. Never use `--no-verify`.

Strictness: `tsconfig.json` enforces `noUnusedLocals`, `noUnusedParameters`, `noImplicitReturns`,
`noFallthroughCasesInSwitch`, `noImplicitOverride`; ESLint enforces `no-explicit-any`. Fix
violations — don't suppress them. The one sanctioned suppression is `local/no-silent-error`
(error; off for `scripts/**`): a catch or Inertia `onError` must call `captureSilent` /
`Sentry.capture*`, or carry `// eslint-disable-next-line local/no-silent-error -- <rationale>`
above the `} catch` when silence is the contract. `captureSilent` always toasts — use
`Sentry.captureException` directly to report without one.
