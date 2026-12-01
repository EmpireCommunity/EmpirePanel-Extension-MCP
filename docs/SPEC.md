# EmpirePanel MCP — Technical specification (shared contract)

This file is the single contract every contributor (human or agent) follows. If something here is wrong or missing,
report it instead of silently diverging. Code, identifiers, comments and English strings are in English; Portuguese
(`pt_BR`) is the additional language.

## 1. What it is

A Pterodactyl **2.0** panel extension (target: `v2.0.0-beta.4`, compatible with beta.2+; SDK `@pterodactyl/sdk` 2.0.0-beta.6 from the panel source — it is not published on npm) that makes
the panel itself a **remote MCP server** (Streamable HTTP) at `{APP_URL}/mcp`. Users connect AI agents with **OAuth 2.1
browser sign-in**; the agent then manages the game servers the user can access, using the panel's own Client API, so
every panel permission and activity log still applies. It is **generic**: nothing specific to any community is
hard-coded; everything site-specific is an admin setting.

Reference material:
- Panel source, tag `v2.0.0-beta.4` (https://github.com/pterodactyl/panel). Extension system: `app/Extensions`,
  `app/Services/Extensions`, scaffold stubs in `app/Services/Extensions/Scaffolding/stubs`, SDK in `packages/sdk`,
  example in `packages/hello-world`. Client API routes: `routes/api-client.php`.
- Extension docs: https://github.com/pterodactyl/documentation/tree/master/content/docs/v2/extensions
- The previous stand-alone stdio MCP whose tools and validation rules are ported here (kept outside this repo).

## 2. Identity

| Item | Value |
|---|---|
| Extension ID | `empire-mcp` |
| Name | `EmpirePanel MCP` |
| PHP namespace | `EmpireMcp\` → `src/` (PSR-4) |
| Provider | `EmpireMcp\EmpireMcpProvider` (`src/EmpireMcpProvider.php`) |
| Tailwind prefix | `emcp` (every utility class must use it, e.g. `emcp:flex` — check the SDK/scaffold for the exact syntax) |
| Root route prefix | `mcp` (`routes.root: ["mcp"]`) |
| DB tables | `ext_empire_mcp_*` |
| Translation namespace | `ext-empire-mcp::<group>.<key>` |
| Default MCP server name shown to users | `pterodactyl` (admin setting `server_name`) |

## 3. Repository layout and ownership

```
extension.json                      orchestrator
src/EmpireMcpProvider.php           orchestrator (agents add their registration lines in marked blocks)
src/Support/                        core   (Settings, Policy, PanelClient, Locale)
src/Mcp/                            core   (Server, JsonRpc, Tool, ToolRegistry, ToolContext, ToolException, Audit)
src/Mcp/Tools/*.php                 tools  (one class per group)
src/OAuth/                          oauth
src/Http/Controllers/Mcp*.php       core
src/Http/Controllers/OAuth*.php     oauth
src/Http/Controllers/Account*.php   core (prefs) / oauth (connections)
src/Http/Controllers/Admin*.php     core (config, overview) / oauth (connections admin)
routes/root.php                     shared: core adds MCP routes, oauth adds OAuth routes (separate marked blocks)
routes/client.php, routes/admin.php shared, marked blocks
database/migrations/                core: 2026_12_01_000100_*, oauth: 2026_12_01_000200_*
resources/lang/{en,pt_BR}/          tools.php (tools), errors.php (core), oauth.php (oauth), messages.php (frontend)
src/client/                         frontend (React)
package.json, vite/vitest/tsconfig, scripts/   devenv
docs/                               docs
tests/                              each owner tests their own part
```

Agents edit **only** the files they own plus their marked block in shared files. **Never commit or push**; the
orchestrator commits.

## 4. Settings

### 4.1 Admin (global) settings — registered with `registerSettings` (core owns the definitions)

| Key | Type | Default | Meaning |
|---|---|---|---|
| `enabled` | bool | `true` | Global kill switch. Off = `/mcp` answers 503, OAuth refuses new grants. |
| `access_mode` | `all` \| `listed` \| `admins` | `admins` | Who may use MCP. `listed` uses `allowed_users`. Default is safe. |
| `allowed_users` | string | `""` | Comma/newline separated usernames or emails (for `listed`). |
| `max_level` | `read` \| `standard` \| `full` | `full` | Highest level any user may pick. |
| `enabled_groups` | list of group names | all groups | Tool groups available at all (see §6.2). `PUT /config` also accepts a comma-separated string; an unknown group is a 422. |
| `accept_api_keys` | bool | `true` | Also accept a raw `ptlc_` Client API key as Bearer on `/mcp` (clients without OAuth). |
| `access_token_ttl` | int seconds | `3600` | OAuth access token lifetime (300–86400). |
| `refresh_token_ttl_days` | int | `30` | Refresh token sliding lifetime (1–365). |
| `max_connections_per_user` | int | `10` | Active OAuth connections per user (1–100). |
| `rate_limit_per_minute` | int | `120` | MCP tool calls per user per minute. |
| `max_read_kb` | int | `256` | `read_file` cap. |
| `max_write_kb` | int | `512` | `write_file` cap. |
| `download_domains` | string | `cdn.modrinth.com, edge.forgecdn.net, mediafilez.forgecdn.net, github.com, objects.githubusercontent.com, release-assets.githubusercontent.com, raw.githubusercontent.com, maven.neoforged.net, maven.minecraftforge.net, maven.fabricmc.net, meta.fabricmc.net` | Hosts `pull_url` accepts (exact or subdomain). Empty = tool disabled. |
| `sftp_host` | string | `""` | Overrides the SFTP host shown to users (`host` or `host:port`). |
| `database_host_note` | string | `""` | Text appended to database host output (e.g. "internal only, reachable from game servers"). |
| `server_name` | string | `pterodactyl` | MCP server name used in prompts/instructions. |
| `extra_instructions` | string | `""` | Appended to the MCP `instructions` sent on initialize. |
| `internal_api_url` | string | `""` | Base URL for loopback Client API calls. Empty = `APP_URL`. E.g. `http://127.0.0.1`. |
| `internal_api_host` | string | `""` | Host header for loopback calls when `internal_api_url` is an IP. Empty = host of `APP_URL`. |
| `audit_retention_days` | int | `180` | MCP audit rows older than this are pruned. |

None are `frontend()` except `enabled` and `server_name` (needed by the UI). Admin screen reads/writes them through
`GET/PUT /api/admin/extensions/empire-mcp/config` (never `/settings`, it is reserved); see §5.4 for the shape.

### 4.2 Per-user preferences — `settings()->forUser($user)` key `prefs` (core)

```json
{ "enabled": true, "all_servers": true, "servers": ["1a2b3c4d"], "level": "standard", "groups": ["servers","power", "..."] }
```
Defaults: enabled true, all_servers true, servers [], level `standard`, groups = all admin-enabled groups.
`all_servers: true` means every current **and future** server; `servers` is used only when `all_servers` is false.
Effective level = min(user level, admin `max_level`); effective groups = user groups ∩ admin `enabled_groups`.
Stored under the user scope of the panel's extension settings; `PUT /prefs` merges a partial change into the stored value.

## 5. HTTP surface

All root routes are in the `web` group with `throttle:extensions.root`; POST routes must be CSRF-exempt
(`->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)` — verify the exact class in
`bootstrap/app.php` of the panel source). Responses are JSON, `Cache-Control: no-store`.

### 5.1 MCP (core) — `routes/root.php`
| Method | Path | |
|---|---|---|
| POST | `/mcp` | JSON-RPC 2.0 (single message or batch). Protocol versions `2025-06-18` and `2025-03-26`; echo the client's if supported, else `2025-06-18`. Responses are plain `application/json` (no SSE). Notifications → HTTP 202 empty body. |
| GET, DELETE | `/mcp` | 405 with `Allow: POST`. |

Auth: `Authorization: Bearer <token>` (`EmpireMcp\Mcp\Authenticator::authenticate(Request): McpSession`, throws `AuthException`). Missing/invalid → 401 with
`WWW-Authenticate: Bearer resource_metadata="{APP_URL}/mcp/.well-known/oauth-protected-resource"` (plus
`error="invalid_token"` when a token was sent). Resolution order: (1) OAuth access token (prefix `emcp_at_`; refresh tokens are `emcp_rt_`, 256 random bits, base64url,
only SHA-256 hashes are stored) via `EmpireMcp\OAuth\TokenResolver::resolve(string $bearer): ?ResolvedAccess` (static);
(2) if `accept_api_keys` and the bearer matches `ptlc_[A-Za-z0-9]{20,64}`, use it directly as the Client API key and resolve
the user with `GET /api/client/account` (result cached 60 s per key).
Then policy checks (§6.4). Origin header, if present and not same-origin with APP_URL, → 403 (DNS-rebinding guard).

`ResolvedAccess` (oauth defines in `src/OAuth/ResolvedAccess.php`, readonly): `int $userId`, `string $apiKey`
(plaintext `ptlc_` used for loopback), `?int $connectionId`, `string $clientName`. `Authenticator` turns either path into an
`McpSession` (readonly: `User $user`, `string $apiKey`, `?int $connectionId`, `string $clientName`, `string $locale`,
`Policy $policy`). `AuthException(bool $tokenSent, bool $unavailable)`: `tokenSent` adds `error="invalid_token"`; `unavailable`
(the panel could not be reached to validate a raw key) is answered with 503.

### 5.2 OAuth (oauth) — `routes/root.php`
Issuer = resource = `{APP_URL}/mcp`.
| Method | Path | |
|---|---|---|
| GET | `/mcp/.well-known/oauth-protected-resource` | RFC 9728: `resource`, `authorization_servers: [issuer]`, `bearer_methods_supported: ["header"]`, `scopes_supported: ["mcp"]`. |
| GET | `/mcp/.well-known/oauth-authorization-server` and `/mcp/.well-known/openid-configuration` | RFC 8414 metadata: endpoints below, `response_types_supported:["code"]`, `grant_types_supported:["authorization_code","refresh_token"]`, `code_challenge_methods_supported:["S256"]`, `token_endpoint_auth_methods_supported:["none"]`, `registration_endpoint`, `revocation_endpoint`, `scopes_supported:["mcp"]`. |
| POST | `/mcp/oauth/register` | RFC 7591 dynamic client registration, public clients only. Validates `redirect_uris` (https, or http only for `localhost`/`127.0.0.1`/`[::1]`; custom schemes like `cursor://`, `vscode://` allowed; `javascript`, `data`, `file`, `ws` and similar schemes and fragments refused), `client_name` ≤ 100 chars. Rate limited. |
| GET | `/mcp/oauth/authorize` | Validates `response_type=code`, `client_id`, `redirect_uri` (exact match against the registration, except loopback: see deviations), `code_challenge` + `S256`, optional `state` (≤ 1024 chars, echoed back when given), optional `resource` (must equal the issuer). Stores a pending request (cache, 10 min, random id) and **302 to the SPA screen** `/account/mcp/authorize/{id}`. Errors before redirect_uri is trusted → plain error page/JSON; after → redirect with `error=`. |
| POST | `/mcp/oauth/token` | `authorization_code` (PKCE verify, single use, 60 s) and `refresh_token` (rotating; reuse of a rotated refresh token revokes the whole connection, except within a 10 s grace window that treats a retry as harmless). Returns `access_token`, `token_type: "Bearer"`, `expires_in`, `refresh_token`, `scope`. |
| POST | `/mcp/oauth/revoke` | RFC 7009. |

Proxy note for docs: strict clients look for `/.well-known/oauth-authorization-server/mcp` and
`/.well-known/oauth-protected-resource/mcp` at the site root (and some, `/.well-known/openid-configuration/mcp`), which
extensions cannot claim; `docs/reverse-proxy.md` gives nginx/Traefik/Caddy/Apache snippets rewriting these (with or without
the `/mcp` suffix) to `/mcp/.well-known/...`. The extension itself only registers the paths under `/mcp`.

**What was built, where it differs from the first plan**
- Discovery, `register`, `token` and `revoke` run through `src/Http/Middleware/OAuthCors.php` (`Access-Control-Allow-Origin: *`,
  OPTIONS answered with 204): they carry no cookies, so browser based clients (MCP Inspector) can use them. The POST routes
  are exempt from CSRF; `authorize` is a plain browser navigation.
- **Loopback redirects are port-insensitive** (RFC 8252 §7.3): a client registered with `http://127.0.0.1:5555/cb` may use any
  port with the same host and path. Every other redirect URI must match exactly.
- `state` is optional (clients such as some CLIs omit it).
- A refresh token presented again within 10 s of its rotation is refused without revoking the connection (network retry).
- **The panel API key is created at token redemption**, not at approval: `authorization_code` → `ConnectionManager::findOrCreate()`
  creates (or reuses, per user and client) the connection and its Client API key (memo `MCP — {client_name}`). The panel allows
  at most **25 account API keys per user**; the consent screen reports `can_approve: false` with a reason when that or
  `max_connections_per_user` would be exceeded.
- Approve/deny need a browser **session** (a `TransientToken`); a Client API key gets 403 — an agent can never grant itself access.

### 5.3 Client API (session or key) — `routes/client.php` → `/api/client/extensions/empire-mcp/...`
Errors use the panel's format (`{"errors":[{"code","status","detail"}]}`; validation errors are 422).

| Method | Path | Owner | Response |
|---|---|---|---|
| GET | `/state` | core | `{ allowed, reason (string\|null), admin: {max_level, enabled_groups[], server_name, accept_api_keys}, prefs, effective: {level, groups[]}, servers: [{identifier, name, owner}], mcp_url, prompt }`. `prompt` is localized; `reason` is set when `allowed` is false (admin switch or access mode — not the user's own switch). |
| PUT | `/prefs` | core | Accepts a **partial** change (`enabled`, `all_servers`, `servers[]` of 8-hex identifiers the user can access, `level`, `groups[]`); returns `{ prefs, effective }`. |
| GET | `/audit` | core | `{ data: [{id, tool, server, success, error, created_at}] }` — latest 50 actions of the user. |
| GET | `/connections` | oauth | Bare array `[{id, client_name, created_at, last_used_at, last_ip}]` (ISO 8601 times). |
| DELETE | `/connections/{id}` | oauth | 204. Revokes the connection and deletes the linked panel API key. |
| GET | `/oauth/requests/{id}` | oauth | `{ client_name, redirect_uri, redirect_host, redirect_kind: 'web'\|'loopback'\|'app', scope, expires_at, allowed, can_approve, reason, connections: {used, max}, reconnect }`. |
| POST | `/oauth/requests/{id}/approve` | oauth | `{ redirect_to }`. **Session auth only** (403 with an API key). 403 when the access gate refuses, 409 when a limit is reached. |
| POST | `/oauth/requests/{id}/deny` | oauth | `{ redirect_to }` with `error=access_denied`. |

`client_name` is chosen by the unauthenticated client, so the consent screen shows `redirect_host` and `redirect_kind`
prominently, says the name is unverified, disables Approve when `can_approve` is false and shows `reason`.
`reconnect: true` means the user already has a live connection for this client (it is reused).

### 5.4 Admin API — `routes/admin.php` → `/api/admin/extensions/empire-mcp/...` (root administrators)
| Method | Path | Owner | Response |
|---|---|---|---|
| GET/PUT | `/config` | core | `{ settings: {…the 20 keys of §4.1}, groups[], levels[], access_modes[] }`. PUT takes the settings flat or wrapped in `settings`, partial, validated (422 on errors, including unknown groups). |
| GET | `/overview` | core | `{ days: 30, totals: {calls, errors, active_users}, per_day: [{date, total, errors}], per_tool: [{tool, total, errors}], per_user: [{user_id, username, total, last_used_at}] }` |
| GET | `/connections?user=&page=&per_page=` | oauth | `{ data: [{id, user: {id, username, email}, client_name, created_at, last_used_at, last_ip}], meta: {page, per_page, total, last_page} }`; `user` filters by id, username or e-mail (substring). |
| DELETE | `/connections/{id}` | oauth | 204. |

## 6. MCP core

### 6.1 Tool contract (core defines, tools implements)
```php
namespace EmpireMcp\Mcp;
abstract class Tool {
    abstract public function name(): string;          // snake_case English, e.g. 'list_servers'
    abstract public function group(): string;         // §6.2
    abstract public function level(): string;         // 'read' | 'standard' | 'full'
    public function usesServer(): bool { return true; } // adds required "server" (8-char identifier) param
    public function mutates(): bool { return false; }   // adds required "confirm" boolean param; destructiveHint
    abstract public function properties(): array;     // JSON-schema properties WITHOUT server/confirm; descriptions via trans
    public function required(): array { return []; }
    abstract public function handle(array $args, ToolContext $ctx): string; // returns text for the agent
}
```
Descriptions: `trans('ext-empire-mcp::tools.<name>.description')`, param descriptions
`tools.<name>.params.<param>`, confirmation summary `tools.<name>.confirm` (with `:placeholders`). Tool output strings
also go through `tools.*`/`errors.*`.

`EmpireMcp\Mcp\ToolContext` (core, `final`): constructor `(PanelClient $api, Policy $policy, string $locale, ?string $server,
array $limits, User $user)`, all public readonly. `$api` is bound to the user's key; `$server` is the validated 8-character
identifier, already checked against the allow-list (null for tools without a server); `$limits` = `read_bytes`, `write_bytes`,
`download_domains` (list, empty = `pull_url` disabled), `sftp_host`, `database_host_note`. Helpers (rules ported from the stdio
MCP): `t(key, replace)` and `error(key, replace): ToolException` (translated, namespace-relative keys such as
`tools.read_file.too_big`), `requireServer()`, `serverPath(suffix)`, `enc()`, validation `path()`, `simpleName()`, `names()`,
`int()`, `uuid()`, `text()`, `cron()`, `clamp()`, and output helpers `untrusted(string): string`, `bytes()`, `date()`.
`ToolException` carries a user-facing message (already translated) and the HTTP status of the failed panel call when there was one. `PanelClient` throws `ToolException` with the
localized hint table of the stdio MCP (`errors.http.<status>`).

`PanelClient` (core): `get/post/put/delete(string $path, array $query = [], $json = null, ?string $rawBody = null)`
against `{internal_api_url}/api/client/{path}` with `Authorization: Bearer <ptlc>`, `Accept:
application/vnd.pterodactyl.v1+json`, 30 s timeout, no redirects, refuses any path leaving `/api/client/`.

Console logs: `read_console` calls the panel's own Client API `GET servers/{id}/logs?lines=N` (it enforces
`websocket.connect`; Wings returns at most 100 lines, so N is clamped to 1–100, default 100; no WebSocket is used) and returns the lines ANSI-stripped and
wrapped in `untrusted()`.

### 6.2 Groups and tools (52; port 1:1 from the stdio MCP, renamed)

| Group | Tools (level) |
|---|---|
| `servers` | list_servers (read, no server), server_details (read), server_status (read), server_activity (read), rename_server (standard, mutates) |
| `power` | power (standard, mutates; `action` start/stop/restart/kill — `kill` requires level full) |
| `console` | send_command (standard, mutates), read_console (read) |
| `startup` | list_startup (read), set_startup_variable (standard, mutates), set_docker_image (standard, mutates) |
| `files` | list_files, read_file (read); write_file, create_folder, move, copy_file, compress, decompress, chmod (standard; mutating ones mutate); delete_files (full, mutates); file_download_link (read) |
| `mods` | pull_url (standard, mutates) |
| `backups` | list_backups (read), create_backup (standard), backup_download_link (read), lock_backup (standard, mutates), restore_backup (full, mutates), delete_backup (full, mutates) |
| `databases` | list_databases (read; `show_password` needs standard), create_database (standard, mutates), rotate_database_password (standard, mutates), delete_database (full, mutates) |
| `schedules` | list_schedules (read), create_schedule, update_schedule, run_schedule, create_task, update_task (standard, mutate), delete_schedule, delete_task (full, mutate) |
| `network` | list_allocations (read), add_allocation (standard, mutates), set_allocation_note (standard), set_primary_allocation (standard, mutates), remove_allocation (full, mutates) |
| `users` | list_permissions (read, no server), list_subusers (read), create_subuser, update_subuser (standard, mutate), remove_subuser (full, mutates) |
| `reinstall` | reinstall_server (full, mutates) |

`server_details` shows SFTP as `sftp://{sftp_host or panel value}:{port}`, username `{username}.{identifier}`.
`list_databases`/`create_database` append `database_host_note` when set. `pull_url` resolves redirects with HEAD
(max 6 hops, every hop must match `download_domains`, https only, no userinfo) before calling `files/pull`.

### 6.3 JSON-RPC methods
`initialize` (serverInfo `{name: server_name, version: extension version}`, capabilities `{tools: {listChanged: false}}`,
localized `instructions` + `extra_instructions`), `notifications/*` (202), `ping`, `tools/list` (only tools allowed by
policy for this user), `tools/call` (re-check policy; mutating tool without `confirm: true` → `isError` with the localized
confirmation summary; tool errors → `isError: true`, never JSON-RPC errors; unknown tool → `-32602`). Anything else →
`-32601`. Max request body 1 MB.

### 6.4 Policy (core)
Order: admin `enabled` → user allowed by `access_mode` (**root administrators always pass every mode**, `listed` included; only `enabled` can lock them out) → user prefs `enabled` →
group enabled (admin ∩ user) → level ≤ effective level → server in allow-list (when `all_servers` false; for
`list_servers`, filter the output) → rate limit (`RateLimiter`, key per user). Denials return localized reasons. The rule has one implementation, `Policy::adminDenial()`; the OAuth side (`OAuth\AccessGate::denial()`) delegates to it, so grants, refreshes and tool calls agree.

### 6.5 Audit (core)
Table `ext_empire_mcp_audit`: id, user_id (FK cascade), connection_id nullable, tool, server (8 chars, nullable),
success bool, error (≤255, nullable), created_at. Write one row per `tools/call`. Prune rows older than
`audit_retention_days` (1 % chance per write, or a scheduled command if the provider supports `registerSchedule`).
Never store arguments or file contents.

### 6.6 Locale
User locale = the panel user's `language` attribute (from `GET /api/client/account`, cache 5 min per key) mapped to
a lang directory (`pt_BR`, `en`, …); fallback `en`. Use `trans(..., [], $locale)`.

## 7. OAuth storage (oauth)
- `ext_empire_mcp_clients`: id (string, random 32), client_name, redirect_uris (json), created_at, last_used_at.
  Prune unused clients after 30 days.
- `ext_empire_mcp_connections`: id, user_id (FK cascade), client_id, api_key_id (panel `api_keys.id`, FK cascade or
  nullable+check), api_key_secret (encrypted plaintext `ptlc_` token), created_at, last_used_at, last_ip, revoked_at.
  On approve: create a **panel Client API key** for the user (find the panel's own creation path, e.g. `HasAccessTokens`
  / `ApiKey::generateTokenIdentifier`; memo `MCP — {client_name}`), so it is visible/revocable in API Credentials.
  Enforce `max_connections_per_user` (oldest revoked first or refuse — refuse with a clear message).
- `ext_empire_mcp_tokens`: id, connection_id (FK cascade), type (`access`|`refresh`), token_hash (sha256, unique),
  expires_at, revoked_at, created_at.
- Authorization codes and pending requests live in the cache (single use).
- If the panel API key is deleted or loopback returns 401, mark the connection revoked.
- Never log tokens. Compare hashes with `hash_equals`.

## 8. Frontend (frontend)
- Screens in `extension.json` `ui.screens`:
  - `account-mcp`: area `account`, path `mcp`, nav `{label: "AI Agent", icon: "bot"}` (label must be translatable if
    the manifest allows; otherwise English label — check the SDK).
  - `account-mcp-authorize`: area `account`, path `mcp/authorize/$request`, no nav (consent screen).
  - `admin-mcp`: area `admin`, path `mcp`, nav `{label: "MCP", icon: "bot"}`.
- Account screen (mock-up approved by the owner): "Connect your agent" card (big **Copy prompt** button; per-client
  instructions for Claude Code, Claude Desktop/claude.ai, Cursor, VS Code, Codex, Other — each with a copy button;
  "Advanced details" dialog with server name and HTTP URL), "What the agent can do" card (enable toggle; **Allowed
  servers** with an **"All servers (includes new ones)"** checkbox: checking it checks every server and saves
  `all_servers: true`; unchecking any server unchecks "All"; checking every server one by one does NOT re-enable "All";
  level select; tool group toggles limited to what the admin enabled), "Connected agents" list with Disconnect, and
  "Recent agent actions". If the user is not allowed, show the reason instead of the controls.
- Consent screen: client name, redirect host, what the agent will be able to do (current prefs summary), Approve / Deny.
- Admin screen: settings form (§4.1) grouped as General, Security and limits, Addresses shown to users, Advanced;
  Overview (usage); all connections with revoke.
- Use only `@pterodactyl/sdk` components/hooks and Tailwind with the `emcp` prefix. Strings via
  `useExtensionTranslation('messages')`; `resources/lang/en/messages.php` is the source, `pt_BR/messages.php` the
  translation. Language follows the panel locale; English is the fallback.
- Copy prompt (en): `Add a Streamable HTTP MCP server named "{server_name}" at {mcp_url} to my user-level MCP
  configuration on this PC. It uses OAuth browser sign-in: the first time it is used, a browser window opens the panel
  so I can approve access. If you cannot configure MCP servers directly, show me where to add it manually.`
  (pt_BR equivalent in the translations; the backend `/state` returns it already localized.)

## 9. Security rules (everyone)
- Validate every input; encode every path segment; reject `..`, control chars, absolute URLs in paths.
- Never expose secrets to frontend config. Never log tokens, keys or file contents.
- Tool outputs that contain server data (files, logs, console, activity) are wrapped in `untrusted()`.
- No network calls except the panel loopback, the daemon via the panel's own client, and `pull_url` HEAD checks.
- No new Composer or npm runtime dependencies without the orchestrator's approval.

## 10. Testing
- PHP: lint and tests run inside the official panel image (`ghcr.io/pterodactyl/panel:v2.0.0-beta.4`, use `--entrypoint php`):
  `php -l` on every file, `tests/smoke.php` (core), `tests/Tools/run.php` (tools), `tests/OAuth/oauth-flow.php` (OAuth),
  `tests/lang.php` (translation parity and frontend keys), `tests/Integration/boot.php` (boots the panel, loads the extension
  through the panel's own provider loader, checks routes and API shapes). See `docs/DEVELOPMENT.md`.
- Frontend: `npm run typecheck`, `npm test`, `npm run build` (Node ≥ 22.12).
- Never test against a production panel without the maintainer's explicit approval.
