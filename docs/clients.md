# Connecting AI clients

The panel screen **Account → AI Agent** has a **Copy prompt** button that asks your agent to set everything up. If your
agent cannot do that, use the steps below. In every example, `pterodactyl` is the server name (the admin may have
changed it) and `https://panel.example.com/mcp` is your panel's MCP address (shown in **Advanced details**).

All clients use the **Streamable HTTP** transport with **OAuth browser sign-in**. The first time, a browser window
opens on the panel; check the agent name and press **Approve**.

Verified on 2026-12-01 against the vendor documentation linked in each section.

## Claude Code

```bash
claude mcp add --transport http --scope user pterodactyl https://panel.example.com/mcp
```

`--scope` is `local` (default, this project only, private), `project` (shared through `.mcp.json`) or `user` (all your
projects). Then start `claude`, run `/mcp`, pick the server and follow the browser login. From a shell:
`claude mcp login pterodactyl` (add `--no-browser` over SSH). Check with `claude mcp list`.

Source: <https://code.claude.com/docs/en/mcp>

## Claude Desktop and claude.ai

Custom connectors: go to **Customize → Connectors**, click **+ Add → Add custom connector**, enter a name and the MCP
URL, then **Continue** and finish the sign-in. Available on Free (one connector), Pro, Max, Ultra, Team and Enterprise
plans; on Team/Enterprise an Owner adds it under **Organization settings → Connectors** and members then click
**Connect**. To use it in a chat, click **+** and enable it under **Connectors**.

Note: claude.ai connects from Anthropic's cloud, so the panel must be reachable from the internet. Source:
<https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp>

## Cursor

Edit `~/.cursor/mcp.json` (all projects) or `.cursor/mcp.json` (one project):

```json
{
  "mcpServers": {
    "pterodactyl": { "url": "https://panel.example.com/mcp" }
  }
}
```

Cursor starts the OAuth sign-in when the server is first used. Source (the docs page currently redirects to
`https://docs.grok.com/build/agents-window/mcp`, which shows the same file locations and `url` format):
<https://cursor.com/docs/mcp>. OAuth behavior for Cursor specifically could not be confirmed from that page.

## VS Code

Run **MCP: Open User Configuration** from the Command Palette (**MCP: Open Remote User Configuration** in a remote
window) and add:

```json
{
  "servers": {
    "pterodactyl": { "type": "http", "url": "https://panel.example.com/mcp" }
  }
}
```

You can also use **MCP: Add Server** and choose HTTP. VS Code opens a browser for authorization on the first
connection. Source: <https://code.visualstudio.com/docs/agents/reference/mcp-configuration>

## OpenAI Codex CLI

```bash
codex mcp add pterodactyl --url https://panel.example.com/mcp
codex mcp login pterodactyl
```

`codex mcp login <name> --no-browser` prints a URL to open elsewhere; then paste the full redirect URL back. The same
server in `~/.codex/config.toml` is `[mcp_servers.pterodactyl]` with `url = "https://panel.example.com/mcp"`.
Check with `codex mcp list`. Source (the developers.openai.com page redirects to this address):
<https://learn.chatgpt.com/docs/extend/mcp?surface=cli>

## Gemini CLI

```bash
gemini mcp add --transport http pterodactyl https://panel.example.com/mcp
```

This writes the project's `.gemini/settings.json` by default (`-s user` for the user file). The JSON equivalent uses
`httpUrl` for Streamable HTTP:

```json
{ "mcpServers": { "pterodactyl": { "httpUrl": "https://panel.example.com/mcp" } } }
```

The CLI discovers OAuth on a 401 and opens a browser; run `/mcp auth pterodactyl` to (re)authenticate. It needs a local
browser (no headless/SSH). Source: <https://github.com/google-gemini/gemini-cli/blob/main/docs/tools/mcp-server.md>
(the `-s user` value is from memory of `--scope`, not verified).

## Windsurf

Not verified. Windsurf's docs moved (to `https://docs.devin.ai/desktop/cascade/mcp`), and the page we could read
confirms Streamable HTTP + OAuth support and the config files (`.devin/mcp_config.json`,
`~/.config/devin/mcp_config.json`) but not the JSON key for a remote URL. Check the vendor page and use the MCP URL
above.

## Other clients

Any client that supports Streamable HTTP MCP servers with OAuth 2.1 (dynamic client registration, PKCE) can connect.
Give it the MCP URL. If a client has no OAuth support and the admin allows it, you can create an API key in **Account →
API Credentials** and send it as `Authorization: Bearer ptlc_...`; treat it like a password.

## Troubleshooting

- *403 on `/.well-known/...`, or the client says "discovery failed"*: the panel's own nginx denies dotfile paths
  (`location ~ /\. { deny all; }`), which blocks OAuth discovery. Ask your admin to add the required blocks from
  [reverse-proxy.md](reverse-proxy.md) ("Required: the panel's own nginx") and reload nginx. The admin can check with
  `curl -s https://panel.example.com/.well-known/oauth-authorization-server/mcp` (must return JSON with the issuer).
  If it returns HTML or a 404 instead, a proxy or web server in front of the panel is answering `/.well-known/`
  (see the optional rewrites in the same file).
- *"Two-factor authentication required"*: the panel requires 2FA for your account; turn it on in your account settings
  and connect again.
- *"Not allowed"*: the admin has not enabled MCP for your account (Admin → MCP).
- *The agent cannot see a server*: check **Allowed servers** on the AI Agent screen.
- *Reset a connection*: press **Disconnect** on the AI Agent screen and add the server again.
