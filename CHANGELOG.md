# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [0.1.3] - 2026-12-01

### Changed

- "Connected agents" and "Recent agent actions" now have real column headers (like the panel's API keys list) instead
  of an empty header row.
- "Recent agent actions" shows the latest 10 and a "Show more" button adds 10 more (newest first).
- Relative times ("2 minutes ago") and the absolute-date tooltips now follow the extension's resolved language
  (`Intl`, Portuguese as pt-BR) instead of always being English. The agent's IP is its own line instead of being
  glued to the last-used text.

## [0.1.2] - 2026-12-01

### Changed

- Screens match the panel's native account/admin styling: section titles sit above the boxes (the SDK `ContentBox`,
  like `/account/api`), body text is 14 px, help text uses the panel's `input-help`, buttons use the default size,
  lists use the SDK `Table`, and the AI Agent page lays its sections out in a responsive grid. Behaviour, strings and
  permissions are unchanged.

## [0.1.1] - 2026-12-01

### Fixed

- **Screens showed raw keys (`account.title`) for every non-English user.** Pterodactyl v2.0.0-beta.4 requests
  `locale=pt+en` (the user's language plus the `en` fallback) from its translation endpoint, which only accepts one
  two-letter code, so the request fails. The frontend no longer uses the panel's loader: it reads the new
  `GET /api/client/extensions/empire-mcp/messages` (user's language merged over English, `private, max-age=300` and
  ETag), shows the panel's spinner while loading and falls back to the bundled English if the request fails.
- Lang directory renamed `pt_BR` to `pt` (the panel only accepts two-letter locales); `pt_BR`, `pt-BR` and `pt_PT`
  users map to `pt`, any `xx_YY` to `xx`, unknown languages to `en`.
- `list_servers` hid servers a root admin reaches only as administrator: new `scope` (`mine` default, `all` for root
  admins, via `type=admin-all`); every server is marked owner / subuser / administrator access. `server_details` says
  "administrator access" instead of "you are a subuser" for a non-owner holding `*`.
- `list_backups` showed FAILED while a backup was still running: FAILED only once `completed_at` is set.
- `server_activity` returned the oldest records first: now newest first (`sort=-timestamp`).
- `power` with `wait_for` no longer says "check server_status in a few seconds" after it already waited.
- `list_files` (and every size shown) prints sizes under 1 KB in bytes (`512 B`, not `0.5 KB`).
- `create_database` and `rotate_database_password` warn not to paste the password elsewhere.
- `upload_file_url` explains that a proxy in front of the node may cap each file (for example 100 MB behind
  Cloudflare) and suggests SFTP for bigger files.

## [0.1.0] - 2026-12-01

### Added

- Remote MCP server (Streamable HTTP) at `{APP_URL}/mcp` with JSON-RPC 2.0, protocol versions 2025-06-18 and
  2025-03-26.
- OAuth 2.1 with PKCE: protected-resource and authorization-server metadata, dynamic client registration, authorize
  with consent screen, token (rotating refresh tokens), revoke. One panel Client API key per connection.
- **Discovery served by the extension itself**: `/.well-known/oauth-protected-resource[/mcp]`,
  `/.well-known/oauth-authorization-server[/mcp]` and `/.well-known/openid-configuration/mcp` are plain routes added
  from the provider (they win over the panel's SPA catch-all and survive `route:cache`). Rewrites in an outer reverse
  proxy are optional (fallback only).
- **Required install step, found on the first real install (Pterodactyl 2.0.0-beta.4, official Docker image):** the
  panel's own nginx has `location ~ /\. { deny all; }`, which returns 403 for `/.well-known/...` and
  `/mcp/.well-known/...`, so OAuth discovery fails. Three `^~` locations before `location ~ \.php$` fix it; documented in
  `docs/reverse-proxy.md` (new top section), both READMEs and `docs/clients.md` troubleshooting, with a `curl` check.
- OAuth hardening: RFC 9207 `iss` on every authorization response and in the metadata, strict RFC 8707 `resource`
  (`invalid_target`), backslash and non-ASCII-host redirect URIs refused, `client_name` charset, never-used clients
  purged after 2 days, refresh rotation kills older access tokens.
- 57 user tools in 12 groups (servers, power, console, startup, files, mods, backups, databases, schedules, network,
  users, reinstall) at levels `read`, `standard` and `full`, with confirmation for mutating tools. New in this
  release: `wait_for_console`, `edit_file`, `search_files`, `inspect_archive` (`.jar`/`.zip`/`.mrpack`/`.litemod`: mod and plugin
  metadata, `.class` outline, 16 MB cap) and `upload_file_url`; `read_console` filters, `power` and `send_command` can wait,
  `read_file` pages, greps and reads `.gz`, `read_file`/`write_file`/`edit_file` use a sha256 to refuse stale writes.
- 12 **administrator tools** (group `admin`: list nodes, eggs, users and all servers; server info; create, update build,
  update startup, suspend, unsuspend, reinstall, delete) on the Application API with the root admin's own key. Off by
  default: admin setting `allow_admin_tools`, root administrators only, opt-in per user; deleting needs the exact server name.
- Mutating tools refuse servers that are suspended, installing, restoring a backup, being transferred or on a node
  under maintenance (`ensureServerReady`).
- Panel activity-log entries created by an agent are tagged `via: mcp` (signed loopback headers, forgery-proof without `APP_KEY`).
- The panel's two-factor requirement is honored (`/mcp` and OAuth grants refuse an account that needs 2FA and has none).
- New admin settings: `allow_admin_tools` (off) and `notify_on_connect` (on, e-mails the user when a new agent connects).
  22 settings in total.
- `GET /state` also returns `tools` (what the user can use now, localized), `is_root_admin` and `admin.allow_admin_tools`.
- Per-user preferences: enable, allowed servers (including "all servers, includes new ones"), level, tool groups.
- Account screen: copy-prompt, per-client instructions, tools by group, connected agents with disconnect, recent agent
  actions. Admin screen: kill switch, access mode, limits, download domains, addresses shown to users, admin-tools
  switch with a warning, usage overview, all connections.
- Audit log of tool calls (no arguments or file contents) with retention.
- English and Brazilian Portuguese translations.
- Documentation: README (en, pt-BR), technical spec, reverse-proxy guide (optional), client setup guide, security policy,
  third-party notices (two MIT extensions studied; borrowings credited).
- Tests that run in the panel image (core, user tools, admin tools, OAuth flow, discovery with and without route cache,
  translations, panel boot) and a script that checks every `Pterodactyl\...` class the code uses against a panel checkout
  (also a scheduled upstream workflow).

[0.1.0]: https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP/releases
