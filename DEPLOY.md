# Self-hosting Ghar

Ghar is one container (nginx, PHP-FPM, a queue worker and the scheduler) plus PostgreSQL 17 and, in
the self-host stack, a small Valkey cache. It runs on anything with Docker: a home server, a small
VPS, an arm64 board such as a Raspberry Pi 4 or 5, or a PaaS such as Coolify, Dokploy or CapRover.
Images are published for amd64 and arm64.

It uses about 200 MB of RAM when idle. Photos and videos stay on your own disk unless you point it
at a bucket. Mail is the only outside service you need, and even that can wait until you invite
people.

Examples below use `ghar.example.com`. Substitute your own address.

---

## What you need

- Docker with Compose, on amd64 or arm64.
- About 200 MB of free RAM when Ghar is idle, and disk for your photos.
- Nothing else to try it. For real use: an address with HTTPS, and a mail provider so invites reach
  people.

The stack is three containers: Ghar itself, PostgreSQL 17 and a small Valkey cache. Only Ghar has a
published port, 8080 by default.

---

## Quick start

```sh
mkdir ghar && cd ghar
curl -LO https://raw.githubusercontent.com/Things-Varun-Codes/ghar/main/docker-compose.selfhost.yml
curl -L -o .env https://raw.githubusercontent.com/Things-Varun-Codes/ghar/main/.env.selfhost.example
```

Open `.env` and fill in the three required lines: `APP_URL`, `DB_PASSWORD` (`openssl rand -hex 24`
makes one) and `GHAR_ADMIN_EMAIL`. Then:

```sh
docker compose -f docker-compose.selfhost.yml up -d
docker compose -f docker-compose.selfhost.yml logs app | grep -A1 "Admin account created"
```

The log shows the admin's password once. Log in at <http://localhost:8080> (change the port with
`GHAR_PORT`), change the password under Settings, turn on the rooms you want under Admin, Rooms
(a new install has none on, so Home is empty until you do), and invite your family from Admin,
Invites.

### What the first start does

The container waits for the database, creates the encryption key and the Web Push keys if you
haven't set them, runs the database migrations, and creates the admin from `GHAR_ADMIN_EMAIL` if
there isn't one yet. The keys are kept in the `app_storage` volume, so there's nothing to generate
by hand. To manage them yourself, set `APP_KEY`, `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` in
`.env`. Values in `.env` always win. Every later start repeats the same steps and changes nothing
that already exists.

Before real use, put it behind HTTPS (next section), set up [mail](#mail) so invites reach people,
and set up [backups](#backups-and-restore).

---

## HTTPS with Caddy

Browsers only allow installing the app, Web Push and secure cookies over HTTPS. Caddy gets and
renews a certificate for you. Point a DNS record at your machine, open ports 80 and 443, and add two
files next to the compose file.

`Caddyfile`:

```caddyfile
ghar.example.com {
	reverse_proxy app:80
}
```

`docker-compose.caddy.yml`:

```yaml
services:
    app:
        ports: !reset []
    caddy:
        image: caddy:2.10.2-alpine
        restart: unless-stopped
        ports:
            - '80:80'
            - '443:443'
            - '443:443/udp'
        volumes:
            - ./Caddyfile:/etc/caddy/Caddyfile:ro
            - caddy_data:/data
            - caddy_config:/config
volumes:
    caddy_data:
    caddy_config:
```

Set `APP_URL=https://ghar.example.com` in `.env` and start both:

```sh
docker compose -f docker-compose.selfhost.yml -f docker-compose.caddy.yml up -d
```

Traefik, Nginx Proxy Manager or your PaaS's proxy work the same way: forward to the container's
port 80 and pass `X-Forwarded-For` and `X-Forwarded-Proto` (they all do by default). For a home
server only your family reaches, Tailscale with `tailscale serve` also works and needs no open ports.

### Reverse proxy and client IPs

`TRUSTED_PROXIES` says whose `X-Forwarded-*` headers to believe. The per-IP login throttle and the
logs depend on it.

| Value                 | When                                                                                    |
| --------------------- | --------------------------------------------------------------------------------------- |
| `private` (default)   | A proxy on the same machine or Docker network: Caddy, Traefik, a PaaS.                  |
| `cloudflare,private`  | Cloudflare proxies your DNS and a local proxy sits behind it. Reads `CF-Connecting-IP`. |
| `203.0.113.4,private` | A proxy elsewhere with a fixed address. Any IPs and CIDR ranges can be listed.          |

`private` also trusts the rest of your LAN, which is fine at home. On a VPS, don't publish the app's
port to the internet; let only the proxy reach it. An unknown value stops the container with an
error rather than guessing.

---

## Mail

Invites and password resets go by email. `MAIL_MAILER=log` writes them to the app log instead,
which is enough to try Ghar: copy the invite link from
`docker compose -f docker-compose.selfhost.yml logs app`.

For real use, set `MAIL_FROM_ADDRESS` to an address your provider will send from, then either:

- `MAIL_MAILER=smtp` with `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` and `MAIL_PASSWORD` (plus
  `MAIL_SCHEME=smtps` for port 465). Any provider works, including your email host or a relay such
  as Brevo, Mailgun or Amazon SES.
- `MAIL_MAILER=resend` with `RESEND_API_KEY` and a domain verified in Resend.

---

## Media storage

`MEDIA_DISK` decides where photos, videos and postcard pictures go. Choose before anyone uploads,
because switching later means moving every file yourself.

**`local` (default).** Files live in the `media` volume, mounted at
`/var/www/html/storage/app/private`. Every view goes through a signed link that expires, so a
copied link stops working: within two days for avatars and the smaller copies of photos that pages
show, within two hours for originals, videos, postcard pictures and receipts. To keep the files in a folder of your choice, such as a NAS
mount, set `GHAR_MEDIA_PATH=/srv/ghar/media` and make it writable by uid 82
(`chown -R 82:82 /srv/ghar/media`).

**`s3`.** Any S3-compatible bucket. It stays private, and every view is a presigned link that
expires as above. The link for a file stays the same for a day at a time (an hour for the
second group), so browsers can cache what they have already loaded.

**Upload limits.** A photo can be up to 20 MB (JPEG, PNG, WebP, HEIC or HEIF) and a video up to
96 MB (MP4, MOV or WebM). SVG is refused. The 96 MB ceiling is set in `docker/nginx/default.conf`
and `docker/php/php.ini`; change both together.

| Provider      | `S3_ENDPOINT`                                   | `S3_REGION`         | `S3_USE_PATH_STYLE_ENDPOINT` |
| ------------- | ----------------------------------------------- | ------------------- | ---------------------------- |
| Cloudflare R2 | `https://<account-id>.r2.cloudflarestorage.com` | `auto`              | `true`                       |
| Backblaze B2  | `https://s3.<region>.backblazeb2.com`           | e.g. `us-west-004`  | `true`                       |
| MinIO, Garage | your server, e.g. `https://minio.example.com`   | `us-east-1` / yours | `true`                       |
| AWS S3        | leave empty                                     | e.g. `eu-west-1`    | `false`                      |

Also set `S3_BUCKET`, `S3_ACCESS_KEY_ID` and `S3_SECRET_ACCESS_KEY`, with read and write access to
that bucket only. Use the provider's API endpoint, not a custom domain: presigned links only work
against the API. Browsers load files straight from the bucket, and Ghar adds the bucket's address to
its Content Security Policy by itself.

---

## Cache

Rate limits (login, invites), the health heartbeats, lookups from other sites (places, link previews,
the map's style) and, with `MEDIA_DISK=s3`, signed media links go through the cache. Nothing in it needs to
outlive a restart; sessions and the job queue stay in Postgres.

`docker-compose.selfhost.yml` runs [Valkey](https://valkey.io), the open-source Redis fork, as the
`cache` service. It holds at most 64 MB, writes nothing to disk and has no published port, so
there is nothing to configure or back up. After it restarts, `/healthz` can report `queue` and
`scheduler` as failing for up to a minute, until the next heartbeat.

Building from source with `docker-compose.yml`, the cache defaults to Postgres
(`CACHE_STORE=database`), where a nightly job clears what has expired. To use Valkey or Redis, provision one next to the app and set
`CACHE_STORE=redis`, `REDIS_HOST` and, if it needs them, `REDIS_PASSWORD` and `REDIS_USERNAME`.

Shelf pictures and map tiles fetched from other sites are kept on disk instead, under
`storage/framework/cache/data`, at most 64 MB each. They can be deleted at any time.

---

## Upgrading

Ghar's images are tagged by exact version (`1.2.3`), minor (`1.2`) and major (`1`). A major in
`GHAR_VERSION` follows every release in it, and none of those needs you to change anything;
`.env.selfhost.example` starts a new install on the newest major. A new major only reaches you
when you change `GHAR_VERSION` to it, and its section in [`CHANGELOG.md`](./CHANGELOG.md) says
what to do first under **Upgrading**.

1. Read the changelog entries since your version.
2. [Back up](#backups-and-restore) the database and media, before every upgrade.
3. For a new major, do what its **Upgrading** says and set `GHAR_VERSION` to it. Then:

    ```sh
    docker compose -f docker-compose.selfhost.yml pull
    docker compose -f docker-compose.selfhost.yml up -d
    ```

4. Check `/healthz` (see [Monitoring](#monitoring)).

The container runs database migrations when it starts. They only go forward, so going back to an
older version means restoring the backup from step 2 and pinning the old `GHAR_VERSION`.

---

## Backups and restore

Three things hold a Ghar install's data: the database, the media (with `MEDIA_DISK=local`) and the generated
keys in the storage volume. Run these from the folder with the compose file:

```sh
C="docker compose -f docker-compose.selfhost.yml"

$C exec -T db pg_dump -U ghar --format=custom ghar > ghar-$(date +%F).dump
$C exec -T app tar czf - -C storage/app/private . > ghar-media-$(date +%F).tgz
$C exec -T app cat storage/app/generated-secrets.env > ghar-secrets.env   # once is enough
```

Run the first two on a schedule (cron, or your NAS's task scheduler) and copy the files to another
machine; `restic` or `rclone` to another disk or a cloud bucket works well. Keep
`ghar-secrets.env` and your `.env` somewhere safe, such as a password manager. Losing `APP_KEY`
logs everyone out and locks out everyone with two-step sign-in on (their secrets are encrypted
with it), and losing the Web Push keys means every device has to turn notifications on
again.

With `MEDIA_DISK=s3`, back up the bucket instead. R2 has no object versioning, so a deleted file is
gone; an `rclone sync` to a second bucket, or a provider with versioning, covers it.

**Restore** onto a fresh install, with the same `.env` and the secrets file's lines copied into it:

```sh
$C up -d db
$C exec -T db pg_restore -U ghar -d ghar --clean --if-exists < ghar-2026-01-01.dump
$C up -d
$C exec -T app tar xzf - -C storage/app/private < ghar-media-2026-01-01.tgz
```

Try a restore once before you need it, on another machine or under another project name
(`docker compose -p ghar-restore-test ...`).

---

## Monitoring

- **`/up`** is liveness: `200` while nginx and PHP answer. The container's healthcheck uses it, so
  a database outage never restarts the app.
- **`/healthz`** is readiness: `200` or `503` with `{status, checks}`, where `database`, `queue`,
  `scheduler` and `disk` each read `ok` or `failing`. It shows nothing else and is rate-limited to
  60 requests a minute per IP. Mail, push and the bucket never affect it.

```sh
curl -s https://ghar.example.com/healthz
# {"status":"ok","checks":{"database":"ok","queue":"ok","scheduler":"ok","disk":"ok"}}
```

`queue` fails when no job has been processed for 10 minutes, `scheduler` after 3 minutes without a
tick, and `disk` under 512 MB free on the storage volume. For 5 minutes after a start, missing
queue and scheduler heartbeats still read `ok`.

Point an uptime monitor (Uptime Kuma, Healthchecks.io, Gatus) at `/healthz` every 60 seconds and
treat anything but `200` as down. Run it on a different machine from Ghar.

**Error tracking.** Set `SENTRY_LARAVEL_DSN` (server) and `SENTRY_BROWSER_DSN` (browser) to DSNs
from Sentry or a self-hosted GlitchTip. Both are read at runtime, and personal data isn't sent.

**Failed jobs.** The worker tries a job three times, then moves it to `failed_jobs` and reports it
to the error tracker. In the app container, `php artisan queue:failed` lists them, and
`queue:retry {id}` or `queue:retry all` requeues them once the cause is fixed. Failed jobs older
than 90 days are pruned weekly.

---

## Optional features

- **Web Push** works once the site is on HTTPS, using the keys made on first start.
  `VAPID_SUBJECT` defaults to `APP_URL`; a `mailto:` address works too. On iOS, push needs the app
  added to the Home Screen first (Share, Add to Home Screen).
- **Location search** in Our History searches OpenStreetMap through Photon, asked from the server:
  `photon.komoot.io` unless `PHOTON_URL` points at your own. Someone can always keep what they
  typed as the place. Our Shelf never needs it: a place there is a pasted map link, coordinates or a
  typed name.
- **The map** in Our History shows every moment with a picked place. Its tiles come from
  OpenFreeMap (`tiles.openfreemap.org`), fetched by the server, so the tile host sees which areas
  were viewed but never who viewed them. `MAP_TILES_URL` points it at another host laid out like
  OpenFreeMap, such as your own copy.
- **Postcards** in Our Exchange are pictures made from a prompt by an image model you choose,
  set with `IMAGE_AI_PROVIDER`:
    - `openai`: any server that answers OpenAI's `POST /images/generations` with a base64 image
      (OpenAI itself, LocalAI, LiteLLM and others). Set `IMAGE_AI_URL` to the base address
      (`https://api.openai.com/v1`), `IMAGE_AI_MODEL` to the model, and `IMAGE_AI_KEY` unless your
      own server takes no key.
    - `cloudflare`: Workers AI. `IMAGE_AI_URL` is
      `https://api.cloudflare.com/client/v4/accounts/<account id>/ai/run`, `IMAGE_AI_KEY` a token
      scoped to Workers AI, and `IMAGE_AI_MODEL` a model such as
      `@cf/black-forest-labs/flux-1-schnell`.
    - `fake` draws a placeholder instead.

    `IMAGE_AI_SIZE` (`1024x1536`) is optional and only used by `openai`. Every prompt a member
    writes is sent to that server. The provider has no default: until it and what it needs are set,
    Postcards is switched off in Admin → Rooms, which says what is missing.

- **AI assistants** (`MCP_ENABLED=true`): a member can connect an assistant such as Claude or
  ChatGPT under Settings → Assistants, which shows the address to add (`{APP_URL}/mcp`). The
  assistant sends them here to sign in (two-step sign-in and single sign-on included) and approve
  it, then acts as them: what they can see and do, nothing more, and the household sees its changes
  as theirs. claude.ai and ChatGPT reach your server from the internet, so the site must be on
  public HTTPS with `APP_URL` set to that address; a desktop client also works on a home network.
  `MCP_REDIRECT_DOMAINS` lists the sites an assistant may send someone back to after they approve
  it (comma separated prefixes, default Claude's callback folder, ChatGPT and localhost); anyone
  can register an assistant, so keep it short and as narrow as each client allows. The keys that sign assistants' tokens are made on first start in the storage
  volume (`storage/oauth-*.key`); losing them only means connecting again. Each member can
  disconnect an assistant in Settings, and removing a member disconnects theirs.
- **Short links for NFC tags** (`/go/{code}`, managed in Admin) sit behind login. iOS opens NFC
  taps in Safari, not in the installed app, so log in once in Safari with "Remember me" ticked.

---

## Single sign-on

Members can sign in through an OpenID Connect provider you already run: Authentik, Pocket ID,
Authelia, Keycloak, Zitadel, Google and others. It is off until you set it up, and by default it is
another way into an account that already exists: nobody gets an account by signing in at the
provider, and everyone keeps their password, which still works when the provider is down
([Only single sign-on](#only-single-sign-on) changes both).

1. At the provider, make a confidential client (a "web application") that uses the authorization
   code flow, with the redirect URI `{APP_URL}/auth/oidc/callback` exactly, for example
   `https://ghar.example.com/auth/oidc/callback`. It needs the `openid`, `email` and `profile` scopes. Leave
   the subject as the provider's own id for the person, not their email or username.
2. Set these and restart:

    ```
    OIDC_ISSUER=https://auth.example.com/application/o/ghar/
    OIDC_CLIENT_ID=...
    OIDC_CLIENT_SECRET=...
    OIDC_LABEL=Sign in with Authentik
    ```

`OIDC_ISSUER` is the `issuer` value in the provider's `/.well-known/openid-configuration`, copied
exactly, a trailing slash included.

| Provider  | `OIDC_ISSUER`                                        |
| --------- | ---------------------------------------------------- |
| Authentik | `https://auth.example.com/application/o/<slug>/`     |
| Pocket ID | `https://id.example.com`                             |
| Authelia  | `https://auth.example.com`                           |
| Keycloak  | `https://auth.example.com/realms/<realm>`            |
| Zitadel   | `https://<instance>.zitadel.cloud`                   |
| Google    | `https://accounts.google.com`                        |
| Entra ID  | `https://login.microsoftonline.com/<tenant-id>/v2.0` |

**Who gets in.** Each member signs in with their password once and presses **Connect** under
Settings → Two-step sign-in. From then on the button on the sign-in page signs them in. The link is
the provider's own id for the person, so a changed email on either side doesn't matter. Someone
with two-step sign-in on is still asked for their code. Disconnecting under Settings ends that
member's other sessions; a device where they signed in with their password and ticked Remember me
stays signed in.

**What is copied.** Each time someone signs in through the provider, or presses Connect, their
name, birthday and picture here are set from what the provider says (the `name`, `birthdate` and
`picture` claims, from the ID token or the UserInfo endpoint). What the provider leaves out stays
as it is, so a change made under Settings → Profile lasts until the next sign-in through the
provider that says otherwise. The email address is never changed from the provider. Someone who is
asked for their two-step code is updated only when they press Connect. A picture kept somewhere
other than the provider's own address has to be on the public internet.

**Linking by email (`OIDC_LINK_BY_EMAIL=true`, off by default).** With it on, nobody has to press
Connect: a first sign-in is linked to the account with the same email address, if the provider
says the address is verified (`email_verified: true`) and that account has no two-step sign-in
and no link already.
Turn it on only if people can't change their own email address at the provider: some providers
call every address verified, and there anyone who can set their email to a member's becomes that
member here. A provider that doesn't send `email_verified` as `true` (Entra ID sends none) links
nobody by email: its people press Connect.

**What you are trusting.** Whoever runs the provider can sign in as any member who has connected,
an admin included, and with `OIDC_LINK_BY_EMAIL` on as any member without two-step sign-in. If you
rebuild the provider at the same address, people must get the same ids as before or they could
land in each other's accounts; pointing `OIDC_ISSUER` at a different address leaves the old links
unused. An account linked at the old address is never linked again by email: its owner signs in
with their password and presses Connect, so unset `OIDC_ONLY` before you change the issuer.

**What is checked.** Ghar uses the authorization code flow with PKCE, state and a nonce, gives a
sign-in ten minutes to finish, checks the ID token's signature against the provider's published
keys (RS256, ES256 and EdDSA among others), and refuses a token made for another issuer or another
client, or one that has expired.

**What it needs.**

- The issuer must use `https`, also on your own network (plain `http` only on `localhost`). A
  certificate from a private authority has to be trusted inside the container.
- The server talks to the provider directly, so the container must be able to reach the issuer's
  address, and their clocks must agree to within a minute.
- `SESSION_SAME_SITE` must stay `lax`: with `strict` the browser drops the session on the way back.

Signing out of Ghar doesn't sign anyone out at the provider, and signing out there doesn't end a
Ghar session. Removing someone under Admin → Users does.

### Only single sign-on

`OIDC_ONLY=true` turns password sign-in off: the provider is the one way in. It does nothing unless
the issuer, client id and secret are set too, so a half-finished setup keeps its passwords.

What changes:

- The sign-in page shows only the provider's button. Forgot password, Settings → Password and
  Settings → Two-step sign-in are gone.
- Ghar's own two-step code is no longer asked. A second step is the provider's job now.
- A first sign-in always links by email, as with `OIDC_LINK_BY_EMAIL`, for every account that
  isn't linked yet, including an admin's and those that had two-step sign-in.
- An invite asks for a name and then signs the person in at the provider. Their account is linked
  to whoever signs in there, whatever email the provider has for them. It is refused if that
  sign-in, or its email address, already belongs to an account here.

Before you set it:

1. Set up single sign-on without it, press Connect under Settings → Two-step sign-in, and sign in
   through the provider yourself.
2. Have everyone press Connect too (with `OIDC_LINK_BY_EMAIL` on, signing in through the provider
   once also links an account that has no two-step sign-in). Until an account is linked, whoever
   the provider calls the verified owner of its email address gets it.
3. Then set `OIDC_ONLY=true` and restart.

Someone whose address at the provider differs from their address here, and who hasn't connected,
can't get in while it is on.

**Getting back in.** If the provider breaks, unset `OIDC_ONLY` and restart. Passwords and two-step
sign-in are stored untouched, so everyone signs in as before. Someone invited while it was on has
no password they know: they use "Forgot password". People who were already signed in stay signed
in when you set it.

**What you are trusting.** With `OIDC_ONLY` the provider alone decides who is whom, admins included,
and nothing in Ghar stands between it and an account.

## Behind Cloudflare

Cloudflare in front of Ghar is optional. If you use it:

- Proxy the DNS record (orange cloud) with SSL mode **Full (strict)**, and set
  `TRUSTED_PROXIES=cloudflare,private`.
- Allow ports 80 and 443 only from [Cloudflare's ranges](https://www.cloudflare.com/ips/), so
  nobody can reach the origin directly and forge headers.
- Add a Cache Rule that **bypasses cache** for `/manifest.webmanifest`, `/sw.js`, `/offline.html`,
  `/healthz` and anything starting with `/go/`. The first four keep app updates and probes fresh. `/go/` matters
  for correctness: a cached short-link redirect would keep working after you disable the link.

    ```sh
    curl -sI https://ghar.example.com/healthz | grep -iE 'cf-cache-status|cache-control'
    # cf-cache-status: BYPASS, cache-control: no-store, ...
    ```

- Cloudflare returns a 502 once the origin's response headers pass about 6 KB. The Content Security
  Policy is the largest header, so after adding an error tracker, check that
  `curl -sI https://ghar.example.com/login` still answers.
- Cloudflare's free plan caps uploads at 100 MB. Ghar's limit is 96 MB, set in
  `docker/nginx/default.conf` and `docker/php/php.ini`; change both together.

---

## Staying out of search engines

Ghar asks not to be indexed in three ways, and none of them needs setting up: `robots.txt` turns
away every crawler, every page has a `noindex` robots tag, and every response (pages, redirects,
photos, scripts) carries an `X-Robots-Tag: noindex, nofollow` header. To check yours:

```sh
curl -sI https://ghar.example.com/login | grep -i x-robots-tag
curl -sI https://ghar.example.com/sw.js | grep -i x-robots-tag
# x-robots-tag: noindex, nofollow
```

A few things are still yours to decide:

- These are requests, and only well-behaved crawlers honour them. What keeps your household's
  content private is the login, not the robots rules.
- `APP_NAME` is public. It is the title of the sign-in page and the name in
  `/manifest.webmanifest`, so anyone who has the address can read it, and a chat app that previews
  a pasted link will show it. Leave it as `Ghar`, or choose a name you don't mind strangers seeing.
- An invite link works for whoever opens it, and the page it opens shows the invited email address.
  Send it straight to the person rather than into a group chat.
- If a proxy or CDN in front of Ghar rewrites response headers, make sure it leaves `X-Robots-Tag`
  alone.

---

## Building from source

`docker-compose.yml` builds the image from this repository. It's the file a PaaS such as Coolify
points at, and it has no database or published port: provide Postgres yourself (`DB_HOST` and
friends) and route your proxy to the container's port 80. `docker-compose.override.yml` is for
development only and Compose merges it automatically when present, so on a server pass the file
explicitly:

```sh
docker compose -f docker-compose.yml up -d --build
```

The build needs about 2 GB of RAM. For readable browser stack traces, set the build arguments
`SENTRY_URL`, `SENTRY_AUTH_TOKEN`, `SENTRY_ORG` and `SENTRY_PROJECT`, and the build uploads
sourcemaps. They are build-time only and never reach the running container.

Publishing a new version of the images is in [`RELEASE.md`](./RELEASE.md).

---

## Troubleshooting

Start with `docker compose -f docker-compose.selfhost.yml logs app`.

- **`required variable DB_PASSWORD is missing a value: Set DB_PASSWORD in .env`**: printed by
  `docker compose up` itself, not in the log. `.env` is missing, isn't next to the compose file, or
  `DB_PASSWORD` is empty.
- **`[entrypoint] FATAL: 'storage/app/private' is not writable by www-data (uid=82)`**: the folder
  in `GHAR_MEDIA_PATH` belongs to someone else. Run `chown -R 82:82` on it and start again.
- **`[entrypoint] database did not become available after 60s; aborting`**: the app can't reach or
  log in to Postgres. If you changed `DB_PASSWORD` after the first start, the database volume still
  has the old one.
- **`[entrypoint] FATAL: DB_HOST is empty.`**: only when building from source. Set the `DB_*`
  variables in your host's environment.
- **`TRUSTED_PROXIES: '...' is not an IP, a CIDR range, 'private', 'cloudflare' or '*'.`**: a typo
  in `TRUSTED_PROXIES`. See [Reverse proxy and client IPs](#reverse-proxy-and-client-ips).
- **Postcards can't be turned on in Admin → Rooms**: the line under the switch names the
  `IMAGE_AI_*` settings still missing. Set them and restart. See
  [Optional features](#optional-features).
- **`grep "Admin account created"` prints nothing**: the password is printed only on the start that
  creates the admin. If `GHAR_ADMIN_EMAIL` was empty, set it and run `up -d` again. If you lost the
  password, use "Forgot password" on the login page; with `MAIL_MAILER=log` the reset link is in
  the app log.
- **"Single sign-on didn't work. Try again."**: the reason is in
  the app log. The usual ones: `OIDC_ISSUER` isn't the provider's issuer exactly (the log says
  `Invalid issuer`), the redirect URI at the provider isn't
  `{APP_URL}/auth/oidc/callback`, the client secret is wrong, the container can't reach the
  provider, or the sign-in took longer than ten minutes.
- **"That sign-in isn't connected to an account here."**: the person hasn't connected it yet. They
  sign in with their password and press Connect under Settings → Two-step sign-in. With
  `OIDC_LINK_BY_EMAIL` on it also means there is no account with that email, the provider didn't
  say the email is verified, or the account has two-step sign-in or is already linked to another
  sign-in. With `OIDC_ONLY` the message
  ends "Ask whoever runs this home…": the person's email at the provider doesn't match an account
  here or isn't verified there, or they need an invite.
- **Someone lost the phone with their authenticator and their recovery codes**: turn two-step
  sign-in off for them with `docker compose -f docker-compose.selfhost.yml exec app php artisan ghar:two-factor-off their@email`, and they
  sign in with their password alone. They can turn it on again under Settings.
- **`413 Request Entity Too Large`** on upload: the file is over 96 MB, or a proxy in front has a
  lower limit.
- **"That photo's too big. Keep photos under 20 MB."** or **"That file type isn't supported."**:
  see the upload limits under [Media storage](#media-storage).

---

## Environment variables

Every key in `.env.example`; `scripts/check-env-deploy-sync.sh` checks them against the block
below. A self-host install only needs the few in `.env.selfhost.example`, because
`docker-compose.selfhost.yml` fixes the database, session, cache, queue and log settings itself.

- `APP_NAME`: the name shown everywhere (sign-in page, sidebar, browser tab, installed app, mail),
  `Ghar` by default. Anyone who can reach the sign-in page can read it. Read at runtime. An already-installed app keeps its old name until reinstalled.
- `APP_ENV` / `APP_DEBUG`: `production` / `false` on a server.
- `APP_KEY`: generated on first start when empty. `php artisan key:generate --show` makes one.
- `APP_URL`: the address people open, with `https://` once it's behind TLS.
- `APP_LOCALE` / `APP_FALLBACK_LOCALE` / `APP_FAKER_LOCALE`: `en` / `en` / `en_US`.
- `APP_MAINTENANCE_DRIVER`: `file`. `BCRYPT_ROUNDS`: `12`.
- `TRUSTED_PROXIES`: see [Reverse proxy and client IPs](#reverse-proxy-and-client-ips).
- `GHAR_ADMIN_EMAIL` / `GHAR_ADMIN_NAME`: the admin created on first start, if none exists yet.
- `GHAR_TIMEZONE`: where the household lives, such as `Asia/Kolkata` (`UTC` by default). It decides
  "today", what is due and when, and the day and time a moment is shown on, on every device. Stored
  times stay in UTC, so changing it later moves nothing. Read at runtime.
- `GHAR_LOCALE`: how dates read, such as `en-IN` or `en-GB`: the order of day and month, the names
  of months and weekdays, and the day a calendar week starts. Empty follows the timezone's country
  (`Asia/Kolkata` reads `en-IN`; `UTC` reads `en-GB`). Read at runtime.
- `GHAR_CURRENCY`: the currency Exchange's shared expenses are counted in, as a three-letter code
  such as `INR` or `EUR`. Empty follows the timezone's country (`Asia/Kolkata` counts in `INR`;
  `UTC` in `GBP`). Settle it, and the timezone, before anyone adds an expense: amounts are stored as
  whole paise or cents with no currency beside them, so changing it later relabels them, and
  moving to a currency with a different number of decimals (`JPY`, `KWD`) also rescales them.
- `LOG_CHANNEL` / `LOG_STACK` / `LOG_DEPRECATIONS_CHANNEL` / `LOG_LEVEL`: `stderr` / `single` /
  `null` / `warning` on a server, so Docker rotates the logs.
- `DB_CONNECTION` / `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD`: `pgsql`,
  and wherever your Postgres 17 is.
- `SESSION_DRIVER` / `SESSION_LIFETIME` / `SESSION_ENCRYPT` / `SESSION_PATH` / `SESSION_DOMAIN`:
  `database` / `43200` (30 days, so "Remember me" lasts) / `false` / `/` / `null`.
- `CACHE_STORE` / `QUEUE_CONNECTION` / `FILESYSTEM_DISK`: `database` / `database` / `local`.
- `REDIS_HOST` / `REDIS_PORT` / `REDIS_USERNAME` / `REDIS_PASSWORD`: only read when
  `CACHE_STORE=redis`. See [Cache](#cache).
- `MEDIA_DISK` and `S3_*`: see [Media storage](#media-storage).
- `MAIL_*` and `RESEND_API_KEY`: see [Mail](#mail).
- `SENTRY_LARAVEL_DSN` / `SENTRY_BROWSER_DSN`: error tracking; empty turns it off.
- `TELESCOPE_ENABLED`: `false`. Telescope only loads when `APP_ENV=local`.
- `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` / `VAPID_SUBJECT`: generated on first start when empty.
  Changing them signs every device out of notifications.
- `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, `OIDC_LABEL`,
  `OIDC_LINK_BY_EMAIL`, `OIDC_ONLY`: see
  [Single sign-on](#single-sign-on).
- `MCP_ENABLED` / `MCP_REDIRECT_DOMAINS`: `false` / Claude, ChatGPT and localhost. See
  [Optional features](#optional-features).
- `PHOTON_URL`, `MAP_TILES_URL`, `IMAGE_AI_PROVIDER`, `IMAGE_AI_URL`, `IMAGE_AI_KEY`,
  `IMAGE_AI_MODEL`, `IMAGE_AI_SIZE`: see
  [Optional features](#optional-features).

```env
APP_NAME=
APP_ENV=
APP_KEY=
APP_DEBUG=
APP_URL=
APP_LOCALE=
APP_FALLBACK_LOCALE=
APP_FAKER_LOCALE=
APP_MAINTENANCE_DRIVER=
BCRYPT_ROUNDS=
TRUSTED_PROXIES=
GHAR_ADMIN_EMAIL=
GHAR_ADMIN_NAME=
GHAR_TIMEZONE=
GHAR_LOCALE=
GHAR_CURRENCY=
LOG_CHANNEL=
LOG_STACK=
LOG_DEPRECATIONS_CHANNEL=
LOG_LEVEL=
DB_CONNECTION=
DB_HOST=
DB_PORT=
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
SESSION_DRIVER=
SESSION_LIFETIME=
SESSION_ENCRYPT=
SESSION_PATH=
SESSION_DOMAIN=
CACHE_STORE=
REDIS_HOST=
REDIS_PORT=
REDIS_USERNAME=
REDIS_PASSWORD=
QUEUE_CONNECTION=
FILESYSTEM_DISK=
MEDIA_DISK=
S3_ACCESS_KEY_ID=
S3_SECRET_ACCESS_KEY=
S3_BUCKET=
S3_ENDPOINT=
S3_REGION=
S3_USE_PATH_STYLE_ENDPOINT=
MAIL_MAILER=
MAIL_HOST=
MAIL_PORT=
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_SCHEME=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME=
RESEND_API_KEY=
SENTRY_LARAVEL_DSN=
SENTRY_BROWSER_DSN=
TELESCOPE_ENABLED=
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=
VAPID_SUBJECT=
OIDC_ISSUER=
OIDC_CLIENT_ID=
OIDC_CLIENT_SECRET=
OIDC_LABEL=
OIDC_LINK_BY_EMAIL=
OIDC_ONLY=
MCP_ENABLED=
MCP_REDIRECT_DOMAINS=
PHOTON_URL=
MAP_TILES_URL=
IMAGE_AI_PROVIDER=
IMAGE_AI_URL=
IMAGE_AI_KEY=
IMAGE_AI_MODEL=
IMAGE_AI_SIZE=
```

---

## See also

- [`CHANGELOG.md`](./CHANGELOG.md): what changed in each version.
- [`SECURITY.md`](./SECURITY.md): what Ghar protects against and how to report a problem.
- [`ROADMAP.md`](./ROADMAP.md): what's planned, and the trade-offs made on purpose.
- [`CONTRIBUTING.md`](./CONTRIBUTING.md): running it locally and testing.
