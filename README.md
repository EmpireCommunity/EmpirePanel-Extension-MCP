# EmpirePanel MCP

A [Pterodactyl 2.0](https://pterodactyl.io) panel extension that turns your panel into a remote
[Model Context Protocol](https://modelcontextprotocol.io) (MCP) server. Panel users connect an AI agent (Claude Code,
Claude Desktop, Cursor, VS Code, Codex and others) to the game servers they already have access to. Sign-in is done in
the browser (OAuth), and every user decides what their agent may do. Administrators get one page to control it all.

> Português: [docs/README.pt-BR.md](docs/README.pt-BR.md)

**Status:** `0.1.0`, in development. Not ready for production.

## How it works (for users)

1. Open the panel, go to **Account → AI Agent** and press **Copy prompt**.
2. Paste the prompt into your AI agent. It adds the panel as an MCP server in your settings.
3. The first time the agent uses it, a browser window opens on the panel. Check the agent name and press **Approve**.
4. Ask the agent things like "restart my Minecraft server" or "make a backup and then update the modpack".

You can change what the agent may do (which servers, how much power, which tool groups) or disconnect it at any time
on the same screen. Per-client instructions are in [docs/clients.md](docs/clients.md).

## Features

- **52 tools in 12 groups**: servers, power, console, startup, files, mods (download by URL), backups, databases,
  schedules, network, users (subusers) and reinstall.
- **Three levels per user**: `read` (look only), `standard` (change things, nothing that destroys data) and `full`
  (delete, restore, reinstall, kill). Admins set the highest level anyone may pick.
- **Per-user allowed servers**, including "All servers (includes new ones)" or a hand-picked list.
- **Per-user tool groups**: turn off whole areas (for example databases) for your own agent.
- **Connected agents list** with a Disconnect button, and a list of recent agent actions (audit).
- **Confirmation for risky tools**: tools that change something need an explicit confirmation from the agent.
- **Admin page**: kill switch, who may use it, limits, download domains and the addresses shown to users, plus usage
  overview and all connections.
- Everything goes through the panel's own Client API, so panel permissions and the activity log still apply.
- English and Brazilian Portuguese (follows the panel language).

## Requirements

- Pterodactyl panel **2.0.0-beta.2 or newer** (tested on 2.0.0-beta.4), PHP 8.3+.
- The panel must be reachable over HTTPS at its `APP_URL`.
- A reverse-proxy tweak is recommended, see below.

## Install

Download the `.pteroext` file from the releases page, then either:

- **Admin → Extensions → Install**, choose the file, tick **Enable after install**; or
- on the panel host:

  ```bash
  php artisan p:extension:install /path/to/empire-mcp.pteroext --enable
  chown -R www-data:www-data /var/www/pterodactyl/extensions /var/www/pterodactyl/public/assets/extensions
  ```

If you run the panel in Docker, keep `/app/extensions` and `/app/public/assets/extensions` on volumes, or the
extension disappears when the container is recreated (the panel's example Compose file already does this). Users must
reload the panel after the install.

### Reverse proxy step (recommended)

Strict MCP clients ask for their OAuth discovery documents at the **site root** (`/.well-known/...`). A panel
extension cannot serve those paths, so add three small rewrites to your proxy. Clients that follow the
`WWW-Authenticate` header work without them, but some do not. Snippets for nginx, Traefik, Caddy and Apache, and a
`curl` check, are in [docs/reverse-proxy.md](docs/reverse-proxy.md).

### First configuration

By default only **root administrators** can use MCP (`access_mode = admins`). Open **Admin → MCP**, choose who may
use it, review the limits, and save.

## Configuration

Admin → MCP. Defaults in the second column.

| Setting | Default | Meaning |
|---|---|---|
| `enabled` | on | Kill switch. Off: `/mcp` answers 503 and no new connections are granted. |
| `access_mode` | `admins` | Who may use MCP: `all` users, `listed` users, or `admins` only. |
| `allowed_users` | empty | Usernames or emails (comma or new line) for `listed`. |
| `max_level` | `full` | Highest level any user may choose: `read`, `standard` or `full`. |
| `enabled_groups` | all | Tool groups available at all. |
| `accept_api_keys` | on | Also accept a raw `ptlc_` Client API key as Bearer token (for clients without OAuth). |
| `access_token_ttl` | 3600 s | OAuth access token lifetime (300-86400). |
| `refresh_token_ttl_days` | 30 | Refresh token lifetime, renewed on use (1-365). |
| `max_connections_per_user` | 10 | Active connections per user (1-100). |
| `rate_limit_per_minute` | 120 | Tool calls per user per minute. |
| `max_read_kb` | 256 | Largest file `read_file` returns. |
| `max_write_kb` | 512 | Largest file `write_file` writes. |
| `download_domains` | Modrinth, CurseForge, GitHub, NeoForge, Forge, Fabric hosts | Hosts the URL-download tool accepts (exact or subdomain). Empty disables the tool. |
| `sftp_host` | empty | Overrides the SFTP host shown to users (`host` or `host:port`). |
| `database_host_note` | empty | Text added after database host output, e.g. "internal only". |
| `server_name` | `pterodactyl` | Name of the MCP server in prompts and instructions. |
| `extra_instructions` | empty | Extra text appended to the instructions sent to agents. |
| `internal_api_url` | empty (= `APP_URL`) | Base URL for the extension's own calls to the panel API, e.g. `http://127.0.0.1`. |
| `internal_api_host` | empty (= host of `APP_URL`) | `Host` header for those calls when `internal_api_url` is an IP. |
| `audit_retention_days` | 180 | Audit rows older than this are deleted. |

## Security model

- **OAuth 2.1 with PKCE (S256)**, dynamic client registration for public clients, exact redirect URI match, rotating
  refresh tokens (reuse of an old one revokes the connection). Tokens are stored **hashed**.
- Approving a connection creates **one panel Client API key** for that user. It shows in **Account → API
  Credentials** (memo `MCP — <client>`) and disconnecting deletes it.
- Approval works only from a signed-in browser session, never from an API key.
- **The panel's permissions are always enforced**: the agent can do only what that user can do in the panel, further
  limited by the user's own choices and the admin's limits.
- Destructive or changing tools need an explicit `confirm`; `kill`, delete, restore and reinstall need level `full`.
- Text that comes from game servers (files, logs, console, activity) is marked as **untrusted** so agents do not obey
  instructions hidden in it.
- No outbound calls except to the panel itself (loopback) and `HEAD` checks of allow-listed download hosts.
- Requests with a foreign `Origin` header are rejected. Request bodies are limited to 1 MB.
- The audit log records user, tool, server and result, never arguments or file contents.

Report vulnerabilities as described in [SECURITY.md](SECURITY.md).

## Limitations

- `read_console` returns at most the **last 100 lines** (a Wings limit); it is not a live stream.
- The panel rate-limits root routes at **120 requests per minute per client IP**. Behind Cloudflare or another proxy,
  configure the panel's trusted proxies so the real IP is used, or every user shares one limit.
- Responses are plain JSON (no server-sent events); GET on `/mcp` answers 405.
- Pterodactyl 2.0 is in beta; extension APIs may change.

## Uninstall

Admin → Extensions → remove, or `php artisan p:extension:remove empire-mcp`. The tables `ext_empire_mcp_*` and the
settings are **kept** so a reinstall brings them back. Delete the tables by hand to remove the data. Panel API keys
named `MCP — …` can be deleted in API Credentials.

## Development

See [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) and [docs/SPEC.md](docs/SPEC.md).

## Support

Discord: <https://empirecommunity.org/discord>. Issues: the GitHub issue tracker. Security: see
[SECURITY.md](SECURITY.md).

## License

GNU General Public License v3.0. Made by [EmpireCommunity](https://github.com/EmpireCommunity).
