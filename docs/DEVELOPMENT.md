# Development

How to build, test and package EmpirePanel MCP from this repository. The repository is a stand-alone extension
package; it does not live inside a panel checkout.

## Prerequisites

| Tool | Why |
|---|---|
| Node.js >= 22.12 and npm | Frontend build, typecheck and tests |
| A checkout of the panel at tag `v2.0.0-beta.4` | Provides `@pterodactyl/sdk` (see below) |
| Bash and `tar` | `scripts/package.sh` |
| SSH access to a Docker host that already has the image `ghcr.io/pterodactyl/panel:v2.0.0-beta.4` | `p:extension:doctor` / `p:extension:pack` and `php -l` (no local PHP or Composer is needed) |

### Why a panel checkout?

`@pterodactyl/sdk` (types, the Vite preset and the test runtime) is not published to the npm registry. The panel
scaffolder (`p:extension:make`) links it from `packages/sdk` of the panel source, and so do we. `npm run setup`
symlinks `node_modules/@pterodactyl/sdk` to `<panel>/packages/sdk`. The SDK in tag `v2.0.0-beta.4` reports version
`2.0.0-beta.6` (`config/extensions.php` `sdk_version`).

```sh
git clone --depth 1 --branch v2.0.0-beta.4 https://github.com/pterodactyl/panel ../pterodactyl-panel
```

The location defaults to `../pterodactyl-panel`; override it with `PTERODACTYL_PANEL_PATH` (absolute, or relative to
this repository).

## Setup

```sh
SETUP_PANEL=1 npm run setup
```

This installs the panel's npm dependencies, runs `npm run sdk:generate` and `npm run sdk:testing` there (they
produce `core-classes.txt` and `testing-runtime/`, both required by the SDK's build and test presets), installs this
extension's dependencies and links the SDK. Without `SETUP_PANEL=1`, the panel steps run only if their output is
missing. Every `npm ci` runs with `--ignore-scripts`; none of the dependencies needs an install script to build
(the only ones that declare one are `@swc/core`, panel only, and the macOS-only `fsevents`).

## Build, typecheck, test

```sh
npm run typecheck   # tsc
npm test            # vitest (jsdom, SDK test host)
npm run build       # vite build -> dist/client.js (+ one CSS file); dist/ is git-ignored
npm run dev         # rebuild on change
```

All utility classes in the UI must use the Tailwind prefix `emcp` (for example `emcp:flex`).

## PHP

There is no local PHP. Lint and test with the panel image on a Docker host (every test is self-contained: in-memory sqlite, array cache, no network):

```sh
tar --exclude=node_modules --exclude=.git --exclude=build -cf - extension.json src routes database resources tests scripts dist | ssh <host> 'mkdir -p /var/tmp/x && tar -xf - -C /var/tmp/x'
ssh <host> 'docker run --rm --network none --entrypoint sh -v /var/tmp/x:/ext:ro -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.4 -c "find . -name \"*.php\" -print0 | xargs -0 -n1 php -l"'
```

Tests (each prints its own summary and exits non-zero on failure; run them with `--entrypoint php` so the image's
entrypoint does not interfere, mount the repository at `/ext`, and the environment below for the ones that boot the panel):

| Test | What it covers |
|---|---|
| `tests/smoke.php` | Core: settings (22 keys), policy, JSON-RPC server, authenticator, audit, PanelClient. It includes `tests/smoke-wave2.php` (admin group and settings, `langKey`/`rootOnly`, root-only listing and calls, `/state` tools, activity-tag signature, 2FA, `ensureServerReady`); that file is not run on its own |
| `tests/Tools/run.php` | The 57 user tools against a fake PanelClient (limits, bombs, paging, waits, archives, lang keys) |
| `tests/Tools/admin.php` | The 12 admin tools against a fake Application API (root-only, exact-name delete, egg defaults, no secrets in output) |
| `tests/OAuth/oauth-flow.php` | Discovery, registration, authorize/consent, tokens, refresh rotation, revocation, limits, `iss`, `resource`, e-mail notice |
| `tests/OAuth/discovery.php` | The five root `/.well-known` routes on the real panel router, ahead of the SPA catch-all, with and without `route:cache` |
| `tests/lang.php` | `en` and `pt` have identical keys and placeholders in every group; every key the frontend uses exists; `src/client/fallback.en.json` equals the English messages (`--write-fallback` regenerates it) |
| `tests/Integration/boot.php` | Boots the real panel, loads the extension through the panel's own provider loader, checks that the routes exist, that `POST /mcp` without a bearer answers 401 with `WWW-Authenticate`, and the JSON shapes the frontend reads. Uses `dist/` when built, else a placeholder entry file |

```sh
ssh <host> 'docker run --rm --network none --entrypoint php   -e CACHE_STORE=array -e CACHE_DRIVER=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync   -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory:   -v /var/tmp/x:/ext -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.4 tests/smoke.php'   # or tests/Tools/run.php, ...
```

CI runs the lint and all of these tests on every pull request. `scripts/upstream-classes.php <panel-checkout>` (also run weekly by `.github/workflows/upstream.yml`) checks that every `Pterodactyl\...` class the code names still exists in the panel; in the image the panel is at `/app`:

```sh
ssh <host> 'docker run --rm --network none --entrypoint php -v /var/tmp/x:/ext:ro -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.4 scripts/upstream-classes.php /app'
```

Mount the whole repository (at least `extension.json`, `src`, `routes`, `database`, `resources`, `tests`, `scripts`): the version the extension reports comes from `extension.json`.

> **Warning for agents and scripts on Windows:** bash heredocs and inline scripts can silently eat backslashes (PHP namespaces, regular expressions). Edit PHP and any file that contains backslashes with an editor tool or write the file whole, never with `sed`/heredoc one-liners, and re-run `php -l` afterwards.

## Package

```sh
npm run pack        # or: bash scripts/package.sh
```

The script builds the frontend, uploads the runtime files (`extension.json`, `routes`, `database`, `resources`,
`src`, `dist`) to a scratch directory on the Docker host, runs `p:extension:doctor` and `p:extension:pack` inside the
panel image, and downloads the archive to `build/empire-mcp-<version>.pteroext` (git-ignored).

The panel commands run with a throwaway environment: no network, in-memory sqlite, array cache and session, a dummy
`APP_KEY` and an empty extensions directory, so nothing from a real panel is read or modified.

| Variable | Default |
|---|---|
| `PACKAGE_HOST` | required: any ssh destination with Docker |
| `PACKAGE_WORK_DIR` | `/var/tmp/empire-mcp-package` (wiped at the start and the end) |
| `PANEL_IMAGE` | `ghcr.io/pterodactyl/panel:v2.0.0-beta.4` (must already be present; the script never pulls) |
| `PACKAGE_SSH_OPTS` | `-o BatchMode=yes` |
| `SKIP_BUILD=1` | skip the frontend build |
| `KEEP_REMOTE=1` | keep the scratch directory |

Source maps are left out of the archive (they can embed the sources).

## Install in a panel

Copy the `.pteroext` to the panel host, then:

```sh
php artisan p:extension:install empire-mcp-0.1.2.pteroext --enable
```

`--enable` runs the extension's migrations. Alternatively, upload the archive in **Admin -> Extensions** and enable it
there. Use `--replace` (or the Admin screen) to upgrade an installed copy. After enabling, configure the extension in
**Admin -> MCP**; users find their own settings under **Account -> AI Agent**.

For development against a live panel, `php artisan p:extension:dev <path-to-this-repo> --enable` builds and links the
source package directly.

## Translations and the upstream locale bug

Lang directories are two-letter (`resources/lang/en`, `resources/lang/pt`): the panel only accepts locales matching
`/^[a-z][a-z]$/` (`LocaleRequest`). Upstream bug (v2.0.0-beta.4, still present on `2.0-develop`): the panel frontend
(`resources/scripts/i18n.ts`, i18next with `fallbackLng: 'en'`) requests `/locales/locale.json?locale=pt+en&namespace=...`
for any non-English user, which fails that validation (302), so `useExtensionTranslation` returns raw keys; English users
send `locale=en` and are fine. The extension therefore does not use that loader: the frontend gets its strings from
`GET /api/client/extensions/empire-mcp/messages` (`src/client/messages.ts`) with a bundled English fallback. After editing
`resources/lang/en/messages.php`, run `php tests/lang.php --write-fallback` (in the panel image, see above) to refresh
`src/client/fallback.en.json`.

## Continuous integration

`.github/workflows/ci.yml` runs on pull requests and pushes to `main`: typecheck, tests and build (with the panel
checked out at `v2.0.0-beta.4` for the SDK at `.panel` inside the workspace) and, using the panel image, `php -l` on every PHP file plus the PHP tests above. Actions are pinned
by full commit SHA. `.github/workflows/upstream.yml` runs the upstream class check on a schedule.
