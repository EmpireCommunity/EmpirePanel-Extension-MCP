# EmpirePanel MCP — Technical specification (shared contract)

This file is the single contract every contributor (human or agent) follows. If something here is wrong or missing,
report it instead of silently diverging. Code, identifiers, comments and English strings are in English; Portuguese
(`pt_BR`) is the additional language.

## 1. What it is

A Pterodactyl **2.0** panel extension (target: `v2.0.0-beta.2`, SDK `@pterodactyl/sdk` shipped in that tag) that makes
the panel itself a **remote MCP server** (Streamable HTTP) at `{APP_URL}/mcp`. Users connect AI agents with **OAuth 2.1
browser sign-in**; the agent then manages the game servers the user can access, using the panel's own Client API, so
every panel permission and activity log still applies. It is **generic**: nothing specific to any community is
hard-coded; everything site-specific is an admin setting.

Reference material:
- Panel source, tag `v2.0.0-beta.2` (https://github.com/pterodactyl/panel). Extension system: `app/Extensions`,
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
| `enabled_groups` | string (CSV) | all groups | Tool groups available at all (see §6.2). |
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
`GET/PUT /api/admin/extensions/empire-mcp/config` (never `/settings`, it is reserved).

### 4.2 Per-user preferences — `settings()->forUser($user)` key `prefs` (core)

```json
{ "enabled": true, "all_servers": true, "servers": ["1a2b3c4d"], "level": "standard", "groups": ["servers","power", "..."] }
```
Defaults: enabled true, all_servers true, servers [], level `standard`, groups = all admin-enabled groups.
`all_servers: true` means every current **and future** server; `servers` is used only when `all_servers` is false.
Effective level = min(user level, admin `max_level`); effective groups = user groups ∩ admin `enabled_groups`.

## 5. HTTP surface

All root routes are in the `web` group with `throttle:extensions.root`; POST routes must be CSRF-exempt
(`->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)` — verify the exact class in
`bootstrap/app.php` of the panel source). Responses are JSON, `Cache-Control: no-store`.

### 5.1 MCP (core) — `routes/root.php`
| Method | Path | |
|---|---|---|
| POST | `/mcp` | JSON-RPC 2.0 (single message or batch). Protocol versions `2025-06-18` and `2025-03-26`; echo the client's if supported, else `2025-06-18`. Responses are plain `application/json` (no SSE). Notifications → HTTP 202 empty body. |
| GET, DELETE | `/mcp` | 405 with `Allow: POST`. |

Auth: `Authorization: Bearer <token>`. Missing/invalid → 401 with
`WWW-Authenticate: Bearer resource_metadata="{APP_URL}/mcp/.well-known/oauth-protected-resource"` (plus
`error="invalid_token"` when a token was sent). Resolution order: (1) OAuth access token via
`EmpireMcp\OAuth\TokenResolver::resolve(string $bearer): ?ResolvedAccess` (oauth implements); (2) if `accept_api_keys`
and bearer starts with `ptlc_`, use it directly as the Client API key and resolve the user with `GET /api/client/account`.
Then policy checks (§6.4). Origin header, if present and not same-origin with APP_URL, → 403 (DNS-rebinding guard).

`ResolvedAccess` (oauth defines in `src/OAuth/ResolvedAccess.php`, readonly): `int $userId`, `string $apiKey`
(plaintext `ptlc_` used for loopback), `?int $connectionId`, `string $clientName`.

### 5.2 OAuth (oauth) — `routes/root.php`
Issuer = resource = `{APP_URL}/mcp`.
| Method | Path | |
|---|---|---|
| GET | `/mcp/.well-known/oauth-protected-resource` | RFC 9728: `resource`, `authorization_servers: [issuer]`, `bearer_methods_supported: ["header"]`, `scopes_supported: ["mcp"]`. |
| GET | `/mcp/.well-known/oauth-authorization-server` and `/mcp/.well-known/openid-configuration` | RFC 8414 metadata: endpoints below, `response_types_supported:["code"]`, `grant_types_supported:["authorization_code","refresh_token"]`, `code_challenge_methods_supported:["S256"]`, `token_endpoint_auth_methods_supported:["none"]`, `registration_endpoint`, `revocation_endpoint`, `scopes_supported:["mcp"]`. |
| POST | `/mcp/oauth/register` | RFC 7591 dynamic client registration, public clients only. Validate `redirect_uris` (https, or http only for `localhost`/`127.0.0.1`/`[::1]`; custom schemes like `cursor://`, `vscode://` allowed; no fragments), `client_name` ≤ 100 chars. Rate limited. |
| GET | `/mcp/oauth/authorize` | Validates `response_type=code`, `client_id`, exact `redirect_uri`, `code_challenge` + `S256`, `state`, optional `resource` (must equal issuer). Stores a pending request (cache, 10 min, random id) and **302 to the SPA screen** `/account/mcp/authorize/{id}`. Errors before redirect_uri is trusted → plain error page/JSON; after → redirect with `error=`. |
| POST | `/mcp/oauth/token` | `authorization_code` (PKCE verify, single use, 60 s) and `refresh_token` (rotating; reuse of a rotated refresh token revokes the whole connection). Returns `access_token`, `token_type: "Bearer"`, `expires_in`, `refresh_token`, `scope`. |
| POST | `/mcp/oauth/revoke` | RFC 7009. |

Proxy note for docs: strict clients look for `/.well-known/oauth-authorization-server/mcp` and
`/.well-known/oauth-protected-resource/mcp` at the site root, which extensions cannot claim; the docs must give
nginx/Traefik/Caddy snippets rewriting those two to `/mcp/.well-known/...`.

### 5.3 Client API (session or key) — `routes/client.php` → `/api/client/extensions/empire-mcp/...`
| Method | Path | Owner | |
|---|---|---|---|
| GET | `/state` | core | `{ allowed: bool, reason?: string, admin: {max_level, enabled_groups, server_name, accept_api_keys}, prefs, servers: [{identifier, name, owner: bool}], mcp_url, prompt: string }` (prompt localized). |
| PUT | `/prefs` | core | Validates and saves prefs (§4.2). |
| GET | `/audit` | core | Latest 50 MCP actions of the user. |
| GET | `/connections` | oauth | `[{id, client_name, created_at, last_used_at, last_ip}]`. |
| DELETE | `/connections/{id}` | oauth | Revoke (also deletes the linked panel API key). |
| GET | `/oauth/requests/{id}` | oauth | Pending authorize request details for the consent screen. |
| POST | `/oauth/requests/{id}/approve` | oauth | Returns `{redirect_to}`. **Session auth only** (reject if authenticated by an API key). |
| POST | `/oauth/requests/{id}/deny` | oauth | Returns `{redirect_to}` with `error=access_denied`. |

### 5.4 Admin API — `routes/admin.php` → `/api/admin/extensions/empire-mcp/...`
| Method | Path | Owner |
|---|---|---|
| GET/PUT | `/config` | core |
| GET | `/overview` | core (usage: calls per day/tool/user, last 30 days) |
| GET | `/connections` | oauth (all users, paginated, filter by user) |
| DELETE | `/connections/{id}` | oauth |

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

`ToolContext` (core): `PanelClient $api` (already bound to the user's key), `Policy $policy`, `string $locale`,
`?string $server` (validated identifier, already checked against the allow-list), `array $limits` (read/write bytes,
download domains, sftp_host, database_host_note), `Validator` helpers (`path()`, `simpleName()`, `names()`, `int()`,
`uuid()`, `text()`, `cron()` — port the rules of the stdio MCP exactly), `untrusted(string $text): string` wrapper.
`ToolException` carries a user-facing message (already translated). `PanelClient` throws `ToolException` with the
localized hint table of the stdio MCP (`errors.http.<status>`).

`PanelClient` (core): `get/post/put/delete(string $path, array $query = [], $json = null, ?string $rawBody = null)`
against `{internal_api_url}/api/client/{path}` with `Authorization: Bearer <ptlc>`, `Accept:
application/vnd.pterodactyl.v1+json`, 30 s timeout, no redirects, refuses any path leaving `/api/client/`.

Console logs: `read_console` checks `meta.user_permissions` of `GET servers/{id}` for `websocket.connect` (or owner /
`*`), then calls the panel's `Pterodactyl\Services\Daemon\ServerClient::logs()` for the server model (verify exact API
in the panel source) and returns the last N lines (ANSI stripped) wrapped in `untrusted()`.

### 6.2 Groups and tools (52; port 1:1 from the stdio MCP, renamed)

| Group | Tools (level) |
|---|---|
| `servers` | list_servers (read, no server), server_details (read), server_status (read), server_activity (read), rename_server (standard, mutates) |
| `power` | power (standard; `action` start/stop/restart/kill — `kill` requires level full) |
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
Order: admin `enabled` → user allowed by `access_mode` (root admins always pass `admins` mode) → user prefs `enabled` →
group enabled (admin ∩ user) → level ≤ effective level → server in allow-list (when `all_servers` false; for
`list_servers`, filter the output) → rate limit (`RateLimiter`, key per user). Denials return localized reasons.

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
- PHP: lint and tests run inside the official panel image (`ghcr.io/pterodactyl/panel:v2.0.0-beta.2`), e.g.
  `docker run --rm -v <dir>:/ext -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.2 php -l <file>`.
- Frontend: `npm run typecheck`, `npm test`, `npm run build` (Node ≥ 22.12).
- Never test against a production panel without the maintainer's explicit approval.
