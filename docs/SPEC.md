# EmpirePanel MCP — Technical specification (shared contract)

This file is the single contract every contributor (human or agent) follows. If something here is wrong or missing,
report it instead of silently diverging. Code, identifiers, comments and English strings are in English; Portuguese
(`pt`) is the additional language.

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
resources/lang/{en,pt}/          tools.php (tools), errors.php (core), oauth.php (oauth), messages.php (frontend)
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
| `allow_admin_tools` | bool | `false` | Lets **root administrators** (and only them) use the 12 `admin` tools (§6.2). Off = those tools are hidden from `tools/list` and refused on `tools/call` for everybody. |
| `notify_on_connect` | bool | `true` | E-mail the user when a **new** agent connects (not on a reconnect), through the panel's own mail system. Skipped silently when mail is not configured; a mail failure never breaks the token exchange. |

That makes **22 settings**. None are `frontend()` except `enabled` and `server_name` (needed by the UI). Admin screen reads/writes them through
`GET/PUT /api/admin/extensions/empire-mcp/config` (never `/settings`, it is reserved); see §5.4 for the shape.

### 4.2 Per-user preferences — `settings()->forUser($user)` key `prefs` (core)

```json
{ "enabled": true, "all_servers": true, "servers": ["1a2b3c4d"], "level": "standard", "groups": ["servers","power", "..."] }
```
Defaults: enabled true, all_servers true, servers [], level `standard`, groups = all admin-enabled groups **except `admin`**
(the `admin` group is opt-in per user, only a root administrator can switch it on, and `PUT /prefs` silently drops it for
anyone else; it is effective only while the admin setting `allow_admin_tools` is on).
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
Then policy checks (§6.4), which include the panel's own **two-factor requirement**: when `pterodactyl.auth.2fa_required`
applies to the user's role and the user has no 2FA, `/mcp` answers 403 and OAuth grants/refreshes are refused with a localized
reason (`Policy::twoFactorMissing()`, same rule as the panel's `RequireTwoFactorAuthentication`). Origin header, if present and not same-origin with APP_URL, → 403 (DNS-rebinding guard).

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

**Discovery at the site root is served by the extension itself.** Strict clients look for
`/.well-known/oauth-protected-resource[/mcp]`, `/.well-known/oauth-authorization-server[/mcp]` and
`/.well-known/openid-configuration/mcp` at the site root. A manifest cannot claim `/.well-known` (a route prefix must start
with a letter), so `EmpireMcpProvider::boot()` adds these five as plain `Route::match(['GET','OPTIONS'], …)` routes (CORS
middleware, `throttle:120,1`, no session, no CSRF). The panel's SPA catch-all is a fallback route, so they win; they survive
`php artisan route:cache`; `tests/OAuth/discovery.php` proves both on beta.4. The `/mcp/.well-known/...` copies above stay
valid. **An outer reverse-proxy rewrite is therefore optional**: `docs/reverse-proxy.md` keeps Traefik/Caddy/Apache/nginx
snippets only as a fallback for setups where a proxy answers `/.well-known/` itself (for example from a static directory).
**Caveat (found on the first real install, beta.4, official Docker image):** the panel's own nginx config
(`/etc/nginx/http.d/panel.conf`, from `.github/docker/default.conf`; the documented native config is the same) has
`location ~ /\. { deny all; }`, which returns 403 for `/.well-known/...` and `/mcp/.well-known/...` before PHP runs, so
discovery fails even though the routes exist (`/mcp` itself works). Three `^~` prefix locations that `try_files` to
`/index.php` fix it (verified live: discovery 200 JSON, `/.env` still 403, `/mcp/.env` falls through to the SPA page); they
are a required install step, documented in `docs/reverse-proxy.md`.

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
- **Hardening added in wave 2.** Every authorization response, errors included, carries `iss` (RFC 9207) and the metadata says
  `authorization_response_iss_parameter_supported: true`; the protected-resource document adds `resource_name`. `resource`
  (RFC 8707) is strict: one value equal to the issuer, or none; an array or foreign value is `invalid_target`. Redirect URIs
  may not contain a backslash and an https host must be plain ASCII (punycode). `client_name` is limited to
  `[\p{L}\p{N} ._()\-]`. Clients that were registered but never used are purged after **2 days** (used ones after 30). A
  refresh rotation revokes the access tokens issued before it. A first connection of an agent (not a reconnect) e-mails the
  user when `notify_on_connect` is on (queued `AgentConnected` notification: app name and a link to the account screen, no tokens).
- Approve/deny need a browser **session** (a `TransientToken`); a Client API key gets 403 — an agent can never grant itself access.

### 5.3 Client API (session or key) — `routes/client.php` → `/api/client/extensions/empire-mcp/...`
Errors use the panel's format (`{"errors":[{"code","status","detail"}]}`; validation errors are 422).

| Method | Path | Owner | Response |
|---|---|---|---|
| GET | `/state` | core | `{ allowed, reason (string\|null), is_root_admin, admin: {max_level, enabled_groups[], server_name, accept_api_keys, allow_admin_tools}, prefs, effective: {level, groups[]}, servers: [{identifier, name, owner}], mcp_url, prompt, tools: [{name, group, level, mutates, root_only, description}] }`. `prompt` and tool `description`s are localized; `reason` is set when `allowed` is false (admin switch, access mode or missing 2FA — not the user's own switch). `tools` is exactly what `tools/list` would return for this user now (admin and user policy applied: groups, level, root-only), in registry order. `admin.allow_admin_tools` is true only for a root administrator while the admin setting is on; the `admin` group appears in `admin.enabled_groups`, `prefs.groups` and `effective.groups` only for root administrators (and in `effective` only while the setting is on). |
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
| GET/PUT | `/config` | core | `{ settings: {…the 22 keys of §4.1}, groups[], levels[], access_modes[] }`. PUT takes the settings flat or wrapped in `settings`, partial, validated (422 on errors, including unknown groups). |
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
    public function rootOnly(): bool { return false; }  // true = hidden and refused unless root admin AND allow_admin_tools
    public function langKey(): string { return 'tools.'.$this->name(); } // lang group/prefix of this tool's texts
    abstract public function properties(): array;     // JSON-schema properties WITHOUT server/confirm; descriptions via trans
    public function required(): array { return []; }
    abstract public function handle(array $args, ToolContext $ctx): string; // returns text for the agent
}
```
Descriptions: `trans('ext-empire-mcp::<langKey>.description')`, param descriptions `<langKey>.params.<param>`,
confirmation summary `<langKey>.confirm` (with `:placeholders`). For user tools `langKey()` is `tools.<name>` (file
`resources/lang/*/tools.php`); the admin tools override it to `tools_admin.<name>` (file `tools_admin.php`). Tool output
strings also go through `<langKey>.out.*` / `errors.*`. Tools live in `src/Mcp/Tools/` (helpers in `Tools/Lib/`: `Pattern`,
`TextView`, `TextEdits`, `ConsoleDiff`, `ConsoleWatch`, `Poll`, `ArchiveReader`, `ModMetadata`, `JavaClassSummary`).

`EmpireMcp\Mcp\ToolContext` (core, `final`): constructor `(PanelClient $api, Policy $policy, string $locale, ?string $server,
array $limits, User $user, ?PanelClient $applicationApi = null)`, all public readonly except the last. Wave-2 additions:
`application(): PanelClient` (same user key against `/api/application/`, which accepts a root administrator's Client key;
throws a localized `ToolException` for anyone else; same path guards), `serverState(): array{suspended, status,
is_node_under_maintenance, is_transferring}` (from `GET servers/{id}`, once per call) and `ensureServerReady(): void`, which
throws a localized `ToolException` when the server is suspended, installing, install/reinstall failed, restoring a backup,
transferring or on a node under maintenance. Every mutating tool calls it first, **except `reinstall_server`** (it is the
way out of `install_failed`). `$api` is bound to the user's key; `$server` is the validated 8-character
identifier, already checked against the allow-list (null for tools without a server); `$limits` = `read_bytes`, `write_bytes`,
`download_domains` (list, empty = `pull_url` disabled), `sftp_host`, `database_host_note`. Helpers (rules ported from the stdio
MCP): `t(key, replace)` and `error(key, replace): ToolException` (translated, namespace-relative keys such as
`tools.read_file.too_big`), `requireServer()`, `serverPath(suffix)`, `enc()`, validation `path()`, `simpleName()`, `names()`,
`int()`, `uuid()`, `text()`, `cron()`, `clamp()`, and output helpers `untrusted(string): string`, `bytes()`, `date()`.
`ToolException` carries a user-facing message (already translated) and the HTTP status of the failed panel call when there was one. `PanelClient` throws `ToolException` with the
localized hint table of the stdio MCP (`errors.http.<status>`).

`PanelClient` (core): `get/post/put/delete(string $path, array $query = [], $json = null, ?string $rawBody = null)`
against `{internal_api_url}/api/client/{path}` with `Authorization: Bearer <ptlc>`, `Accept:
application/vnd.pterodactyl.v1+json`, 30 s timeout, no redirects, refuses any path leaving `/api/client/`. It also has `patch()`,
`asApplication()` (a copy bound to `/api/application/`, same key, host, locale, same path guards) and sends the signed activity-tag
headers (§6.7) on every request.

Console logs: `read_console` calls the panel's own Client API `GET servers/{id}/logs?lines=N` (it enforces
`websocket.connect`; Wings returns at most 100 lines, so N is clamped to 1–100, default 100; no WebSocket is used) and returns the lines ANSI-stripped and
wrapped in `untrusted()`.

### 6.2 Groups and tools (57 user tools + 12 admin tools)

The registry is the source of truth (`GET /state` `tools` lists what a user can see); this table is generated from it.
"Mutates" means the tool needs `confirm: true`; the additive tools (`compress`, `copy_file`, `create_folder`,
`create_backup`, `set_allocation_note`, `upload_file_url`) do not. `list_servers` and `list_permissions` take no `server`. Group
`admin` (12 tools, level `full`, `rootOnly()`) is described below the table.

| Group | Tool | Level | Mutates |
|---|---|---|---|
| `servers` | list_servers | read | no |
| `servers` | rename_server | standard | yes |
| `servers` | server_activity | read | no |
| `servers` | server_details | read | no |
| `servers` | server_status | read | no |
| `power` | power | standard | yes |
| `console` | read_console | read | no |
| `console` | send_command | standard | yes |
| `console` | wait_for_console | read | no |
| `startup` | list_startup | read | no |
| `startup` | set_docker_image | standard | yes |
| `startup` | set_startup_variable | standard | yes |
| `files` | chmod | standard | yes |
| `files` | compress | standard | no |
| `files` | copy_file | standard | no |
| `files` | create_folder | standard | no |
| `files` | decompress | standard | yes |
| `files` | delete_files | full | yes |
| `files` | edit_file | standard | yes |
| `files` | file_download_link | read | no |
| `files` | inspect_archive | read | no |
| `files` | list_files | read | no |
| `files` | move | standard | yes |
| `files` | read_file | read | no |
| `files` | search_files | read | no |
| `files` | upload_file_url | standard | no |
| `files` | write_file | standard | yes |
| `mods` | pull_url | standard | yes |
| `backups` | backup_download_link | read | no |
| `backups` | create_backup | standard | no |
| `backups` | delete_backup | full | yes |
| `backups` | list_backups | read | no |
| `backups` | lock_backup | standard | yes |
| `backups` | restore_backup | full | yes |
| `databases` | create_database | standard | yes |
| `databases` | delete_database | full | yes |
| `databases` | list_databases | read | no |
| `databases` | rotate_database_password | standard | yes |
| `schedules` | create_schedule | standard | yes |
| `schedules` | create_task | standard | yes |
| `schedules` | delete_schedule | full | yes |
| `schedules` | delete_task | full | yes |
| `schedules` | list_schedules | read | no |
| `schedules` | run_schedule | standard | yes |
| `schedules` | update_schedule | standard | yes |
| `schedules` | update_task | standard | yes |
| `network` | add_allocation | standard | yes |
| `network` | list_allocations | read | no |
| `network` | remove_allocation | full | yes |
| `network` | set_allocation_note | standard | no |
| `network` | set_primary_allocation | standard | yes |
| `users` | create_subuser | standard | yes |
| `users` | list_permissions | read | no |
| `users` | list_subusers | read | no |
| `users` | remove_subuser | full | yes |
| `users` | update_subuser | standard | yes |
| `reinstall` | reinstall_server | full | yes |
| `admin` | admin_create_server | full | yes |
| `admin` | admin_delete_server | full | yes |
| `admin` | admin_list_all_servers | full | no |
| `admin` | admin_list_eggs | full | no |
| `admin` | admin_list_nodes | full | no |
| `admin` | admin_list_users | full | no |
| `admin` | admin_reinstall_server | full | yes |
| `admin` | admin_server_info | full | no |
| `admin` | admin_suspend_server | full | yes |
| `admin` | admin_unsuspend_server | full | yes |
| `admin` | admin_update_build | full | yes |
| `admin` | admin_update_startup | full | yes |

Notes on the wave-2 tools:
- `read_file`: `offset`/`lines`/`tail`, `grep` (+ `ignore`, `context`), `.gz` files (decompression bounded to 8 MB), and a `sha256` header; `write_file` takes `expected_sha256` to refuse a stale overwrite; `edit_file` replaces exact text (up to 50 ordered edits, all or nothing) with the same check.
- `read_console` filters lines (`grep`, `ignore`); `send_command` can wait for a console line (`wait_for` regex, `timeout_seconds`), `power` can wait for the state (`running`/`offline`) or a console line (`wait_for`, `timeout_seconds`); `wait_for_console` waits for a console line (`pattern`, `ignore`, `include_existing`). A user can run **one wait at a time** (cache lock).
- `search_files`: bounded walk with `files/list` + `files/contents` (content or name, optional regex; limits on folders, files, bytes, depth, results and 40 s; symlinks and binary files skipped).
- `inspect_archive`: `.jar`/`.zip`/`.mrpack`/`.litemod` on the server: entry list, mod/plugin descriptors with a summary (NeoForge, Forge, Fabric, Quilt, Bukkit/Paper, Bungee, Velocity, mcmod.info), one text entry, or a `.class` outline. Never extracts to disk; 16 MB cap (optional `limits.archive_bytes`); see §9 for the network exception.
- `upload_file_url` returns the panel's signed Wings upload link (15 minutes) with ready-to-run `curl`/PowerShell commands so large files bypass the agent.
- **Admin tools** (`group: admin`, `rootOnly()`, texts in `tools_admin.php`): `admin_list_nodes`, `admin_list_eggs`, `admin_list_users`, `admin_list_all_servers`, `admin_server_info` (read-only) and `admin_create_server`, `admin_update_build`, `admin_update_startup`, `admin_suspend_server`, `admin_unsuspend_server`, `admin_reinstall_server`, `admin_delete_server` (mutating; the delete needs the exact current `server_name`). They use the **Application API** with the root admin's own Client key (`ToolContext::application()`), never panel models, and never print node tokens or passwords. They are visible and callable only by a root administrator who switched on the `admin` group while the admin setting `allow_admin_tools` is on (default off); the per-user server allow-list does not apply to them.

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
`adminDenial()` also refuses when the panel requires 2FA for the user and they have none (`twoFactorMissing()`).
**Root-only tools** (`Tool::rootOnly()`): `Policy::toolDenial()` refuses them unless the user is a root administrator **and** the admin
setting `allow_admin_tools` is on (and the `admin` group is among the user's effective groups). `tools/list` (`definitionsFor`),
`GET /state` (`visibleFor`) and `tools/call` all go through `toolDenial()`, so a hidden tool cannot be called by name;
`ToolContext::application()` checks `root_admin` again as a second lock.

### 6.5 Audit (core)
Table `ext_empire_mcp_audit`: id, user_id (FK cascade), connection_id nullable, tool, server (8 chars, nullable),
success bool, error (≤255, nullable), created_at. Write one row per `tools/call`. Prune rows older than
`audit_retention_days` (1 % chance per write, or a scheduled command if the provider supports `registerSchedule`).
Never store arguments or file contents.

### 6.7 Activity tagging (core, `src/Support/ActivityTag.php`)
Loopback requests carry `X-Empire-Mcp: 1`, `X-Empire-Mcp-Connection: <id or 0>` and `X-Empire-Mcp-Signature` (HMAC-SHA256 with the
panel `APP_KEY` over the connection id and the SHA-256 of the bearer key). A listener on `ActivityLog::creating` adds the property
`via: "mcp"` to entries created while serving a request whose signature verifies (`hash_equals`); without a valid signature nothing
is added, so another client cannot make its actions look like MCP actions. No second log line is written: the panel's own activity
log shows which actions an agent caused. (Idea adapted from izuna; see `THIRD_PARTY_NOTICES.md`.)

### 6.6 Locale
User locale = the panel user's `language` attribute (from `GET /api/client/account`, cache 5 min per key) mapped to
a lang directory (`pt`, `en`, …); fallback `en`. Use `trans(..., [], $locale)`. Lang directories are **two-letter**
(`en`, `pt`) because the panel only accepts two-letter locales (`LocaleRequest`: `/^[a-z][a-z]$/`): `Locale::resolve()`
maps `pt_BR`, `pt-BR`, `pt_PT` to `pt`, any `xx_YY`/`xx-YY` to `xx`, and anything without a directory to `en`.

## 7. OAuth storage (oauth)
- `ext_empire_mcp_clients`: id (string, random 32), client_name, redirect_uris (json), created_at, last_used_at.
  Prune clients that were never used after 2 days, and unused ones after 30 days.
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
  `useMessages()` (`src/client/messages.ts`), **not** the panel's `useExtensionTranslation`: Pterodactyl
  v2.0.0-beta.4 (still on `2.0-develop`) builds its i18next request as `locale=pt+en` because of `fallbackLng: 'en'`, while
  `LocaleRequest` only accepts one two-letter code, so every non-English user gets a redirect and raw keys. The hook
  reads `GET /api/client/extensions/empire-mcp/messages` (`{locale, messages}`: the `messages` group for the user's
  language merged over English, flat dotted keys, `Cache-Control: private, max-age=300` + ETag), supports `:name` and
  `{{name}}` placeholders, and screens show the panel spinner until it settles. If the request fails, the bundled
  `src/client/fallback.en.json` is used (regenerate with `php tests/lang.php --write-fallback`; `tests/lang.php` fails
  when it drifts). `resources/lang/en/messages.php` is the source, `pt/messages.php` the translation. Language follows
  the panel user's language; English is the fallback.
- Copy prompt (en): `Add a Streamable HTTP MCP server named "{server_name}" at {mcp_url} to my user-level MCP
  configuration on this PC. It uses OAuth browser sign-in: the first time it is used, a browser window opens the panel
  so I can approve access. If you cannot configure MCP servers directly, show me where to add it manually.`
  (pt equivalent in the translations; the backend `/state` returns it already localized.)

## 9. Security rules (everyone)
- Validate every input; encode every path segment; reject `..`, control chars, absolute URLs in paths.
- Never expose secrets to frontend config. Never log tokens, keys or file contents.
- Tool outputs that contain server data (files, logs, console, activity) are wrapped in `untrusted()`.
- No network calls except the panel loopback, the daemon via the panel's own client, and `pull_url` HEAD checks.
  **One exception (wave 2):** `inspect_archive` downloads the archive once from the signed Wings link the panel itself returns for that
  file (`GET servers/{id}/files/download`). The link must be `http(s)`, without userinfo, with path `/download/file`; redirects are not
  followed; connect timeout 5 s, total 90 s; the transfer is aborted past the archive cap (16 MB); the bytes stay in memory and are
  never written to disk or executed. Nothing else is fetched from a URL the panel or a server supplied. `upload_file_url` only
  returns the signed upload link to the user (shell-unsafe characters in the URL are refused), it never calls it.
- Regular expressions written by the agent go through `Lib\Pattern` (length and control-character limits, safe delimiter, subjects cut to
  8 KB, PCRE errors count as "no match"); archive reads are bounded (zip-bomb safe); paths are validated like every other path.
- No new Composer or npm runtime dependencies without the orchestrator's approval.

## 10. Testing
- PHP: lint and tests run inside the official panel image (`ghcr.io/pterodactyl/panel:v2.0.0-beta.4`, use `--entrypoint php`):
  `php -l` on every file, `tests/smoke.php` (core; it includes `tests/smoke-wave2.php`), `tests/Tools/run.php` (user tools),
  `tests/Tools/admin.php` (admin tools), `tests/OAuth/oauth-flow.php` (OAuth), `tests/OAuth/discovery.php` (root discovery routes,
  with and without `route:cache`), `tests/lang.php` (translation parity and frontend keys), `tests/Integration/boot.php` (boots the
  panel, loads the extension through the panel's own provider loader, checks routes and API shapes) and `scripts/upstream-classes.php`
  (every `Pterodactyl\...` name the code uses still exists in a panel checkout). See `docs/DEVELOPMENT.md`.
- Frontend: `npm run typecheck`, `npm test`, `npm run build` (Node ≥ 22.12).
- Never test against a production panel without the maintainer's explicit approval.
