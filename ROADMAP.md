# Ghar — roadmap

What is shipped, what is planned and which risks are accepted on purpose. Keep it short: update it
when work lands, delete lines when they stop being true.

## Shipped

- **Shell** — Fortify auth with optional two-step sign-in (authenticator app, recovery codes), optional single sign-on through the household's own OpenID Connect provider, invite-only onboarding, removing and restoring former members, Spatie roles, admin UI, settings, PWA, Web Push + email notifications (`Notify::send()`), household
  membership and per-app permissions, auth-gated `/go/{code}` short links (for NFC tags), `/healthz`,
  Sentry-compatible error reporting.
- **Our History** — timeline, gallery (PhotoSwipe), calendar view, a map of its places, TipTap editor with Shelf
  cross-link pills, media on local disk or any S3 bucket, typed or OpenStreetMap locations.
- **Our Shelf** — lists the household makes itself (name, any lucide icon, done word), items
  with a name, notes, link, picture and place, generic link previews behind fetch guards, a picture
  proxy, Open in Maps, deferred-delete Undo, each person's own list order.
- **Our Exchange** — messages, AI postcards (any image model), citations, coupons, shared expenses (groups, categories suggested from the title, equal, exact, shares or percentage splits, notes, receipts, a Spending tab, CSV download, simplified debts, balances, settle up, an activity log).
- **Rooms the admin chooses** — Admin → Rooms turns History, Shelf and Exchange on or off at runtime
  (data kept), and Exchange's five entry types individually. A fresh install starts with none on; an
  upgrade keeps what it had.
- **Assistants (MCP)** — with `MCP_ENABLED`, a member connects Claude, ChatGPT or another MCP
  client at `/mcp` (OAuth through Passport, consent page, Settings → Assistants to disconnect) and it
  acts as them. Shelf has its tools; every room route needs a tool or a written skip
  (`McpCoverageTest`).
- **Quality gates** — Eloquent strict mode, GitHub Actions CI, lefthook hooks, route-drift check,
  Vitest unit tier, headless and fault-injection smoke, restrictive user-FK offboarding.
- **Development** — one-command seeded environment on PostgreSQL with a sample household.

## Planned

### Assistant tools for History and Exchange

The Shelf's pattern, room by room: move each write out of the controllers into an action that
checks the policy, validates and pushes; add the tools in `Mcp/Tools.php` in place of the "not yet"
skips; drop the room's `ghar.controllerWrites` line from `phpstan.neon`. History first, then
Exchange's postcards, coupons and citations, then expenses. An assistant reading postcards must not
mark them read.

### Treasure Hunt mini app

A branching question game: one member authors, another plays.

- Admin CRUD for questions: text, 2–4 choices, exactly one correct, a dead-end message per wrong
  choice, a hint.
- One question at a time; each answer is a POST. **Correctness is decided server-side only** — no
  correctness signal in Inertia props or page source.
- Wrong answer → its dead-end message, back to the same question; three wrong attempts reveal the
  hint.
- Progress persists in the DB (survives refresh and session expiry). A final reveal screen is
  reachable only once the run is complete.
- Fully self-contained under `app/MiniApps/TreasureHunt/` + `resources/js/MiniApps/TreasureHunt/`;
  follow "A new room" in CLAUDE.md.

### Soft deletes everywhere and durable Undo

Nothing a member deletes should be lost for good: every room's deletes become soft, with a purge
policy, and an admin can restore them (without reading private mail or expense groups to do it).
The Shelf is first:

Today Undo is a 5000 ms client-side deferral over a hard delete — close the tab mid-window and the
row is gone. Plan:

1. `SoftDeletes` + `deleted_at` on `Item` (`corner_items`), and decide whether a deleted list
   (which cascades its items today) is soft-deleted too.
2. One restore route + a `restore` policy method on `ListItemPolicy`.
3. List queries and `CursorList` exclude trashed rows; All/Active/Done counts stay correct.
4. Re-decide `useItemActions`' delete path, then update the CLAUDE.md item-actions contract and the
   unit tests.
5. Pick and document a purge policy.

Must hold: a restore keeps the original id (History `body_html` bakes `/apps/our-shelf/{slug}/{id}`
into stored pills, and pills from before custom lists find an item by its `legacy_id`); non-owner
restore → 403.

### Our History inline GIFs

A search-and-pick GIF modal in the History editor toolbar. Needs an img-capable TipTap extension, a
server-side provider proxy (the API key never reaches the client), a restricted `img` allowance in
the HTMLPurifier allowlist, and a CSP `img-src` entry — watching the ~6 KB Cloudflare header
ceiling.

### Ideas

- **Treasure Hunt → Our History** — a completed hunt creates a History event, through a shell-level
  contract (event/listener or service), never a cross-app import.
- **Notification preferences** — per-channel opt-out UI.

## Accepted risks and decisions

- **One household per install.** Every user is a member; multi-tenant is out of scope.
- **Signed media links work for anyone until they expire** (within two hours), like any presigned URL.
- **No built-in export.** Backups are `pg_dump` plus the media volume or bucket (DEPLOY.md "Backups
  and restore"); there is no in-app download of your data yet.
- **User offboarding.** Removing someone makes them a former member: their things stay and Admin →
  Users can restore them. Deleting for good is only for a former member who left nothing behind:
  the user FKs that hold shared content are `restrictOnDelete()` and rooms register them with
  `UserOwnedContent`; `invitations.invited_by_user_id` nulls on delete.
- **The identity provider is trusted.** With single sign-on configured, whoever runs the provider
  can sign in as any member who connected to it (with `OIDC_LINK_BY_EMAIL`, as any member without
  two-step sign-in). `OIDC_ONLY` turns password sign-in and Ghar's two-step sign-in off and leaves both
  to the provider. Nobody gets an account
  without an invite, signing out is local to Ghar (no RP-initiated or back-channel logout), and there is one
  provider per install.
- **Roles come only from Spatie.** There is no `is_admin` column.
