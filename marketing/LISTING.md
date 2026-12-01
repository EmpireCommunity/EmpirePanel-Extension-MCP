# BuiltByBit listing — EmpirePanel MCP

## Title (BuiltByBit limit is under 40 characters)
`EmpirePanel MCP - AI Assistant`  (30 characters)

## Short tagline
Your game servers, run by your AI assistant — with your permissions. Free and open source.

## Category / tags
- Category: Pterodactyl (Extensions / Addons for Pterodactyl panel); fallback: Software > Panels / Tools.
- Tags: pterodactyl, pterodactyl 2.0, extension, mcp, model context protocol, ai, ai assistant, claude, cursor, codex, game server, automation, oauth, open source, free

## Price
Free (GPL-3.0)

## Description (BBCode)
```bbcode
[CENTER][SIZE=6][B]EmpirePanel MCP[/B][/SIZE]
[SIZE=4]Your game servers, run by your AI assistant — with your permissions.[/SIZE][/CENTER]

[B]EmpirePanel MCP[/B] turns your Pterodactyl 2.0 panel into a remote [URL='https://modelcontextprotocol.io']Model Context Protocol[/URL] (MCP) server. Your users connect an AI assistant (Claude Code, Claude Desktop / claude.ai, Cursor, VS Code, Codex, Gemini CLI or any MCP client) to the game servers they already have, sign in from the browser, and ask things like [I]"Start the CS server and tell me when it's ready"[/I] or [I]"Make a backup, then update the modpack"[/I].

[B]Free and open source (GPL-3.0). English and Brazilian Portuguese.[/B]

[SIZE=5][B]Highlights[/B][/SIZE]
[LIST]
[*][B]Connect in one paste[/B]: Account > AI Agent > Copy prompt. Browser sign-in with OAuth 2.1 + PKCE. Nothing to install, no API key pasting.
[*][B]57 tools for users + 12 opt-in admin tools[/B]: power with wait-for-state, console with wait-for-line, files (read in pages, search, safe edit, inspect .jar mods), backups, databases, schedules, ports, subusers, startup settings, reinstall.
[*][B]Your real panel permissions always apply[/B]: everything goes through the panel's own Client API.
[*][B]Per-user controls[/B]: allowed servers (including "All servers (includes new ones)"), level (Read only / Standard / Full) and tool groups.
[*][B]Safe by design[/B]: confirmation required for risky actions, untrusted console/file text is marked against prompt injection, suspended or installing servers are left alone.
[*][B]Every action logged[/B]: panel activity entries tagged "via MCP" plus an in-panel list of connected agents and recent actions, with one-click Disconnect.
[*][B]Admin control center[/B]: kill switch, who may use it, highest level anyone can pick, tool groups, rate and size limits, download allow-list, usage overview and all connections.
[*]E-mail notice when a new agent connects. Honors the panel's two-factor requirement.
[/LIST]

[SIZE=5][B]Requirements[/B][/SIZE]
[LIST]
[*]Pterodactyl panel [B]2.0.0-beta.2 or newer[/B] (tested on 2.0.0-beta.4)
[*]PHP 8.3+
[*]Panel reachable over HTTPS at its APP_URL
[*]One small block in the panel's own nginx config (see below)
[/LIST]

[SIZE=5][B]Install[/B][/SIZE]
[LIST=1]
[*]Download the [ICODE].pteroext[/ICODE] file from the GitHub releases page.
[*]Admin > Extensions > Install, pick the file and tick [I]Enable after install[/I]. (Or: [ICODE]php artisan p:extension:install /path/to/empire-mcp.pteroext --enable[/ICODE].)
[*][B]Required:[/B] add the documented nginx location blocks to the panel's own nginx config, then test and reload nginx. Exact blocks: [URL='https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP#required-the-panels-own-nginx']README > Required: the panel's own nginx[/URL] and [URL='https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP/blob/main/docs/reverse-proxy.md']docs/reverse-proxy.md[/URL] if you also use a reverse proxy.
[*]Open Account > AI Agent, press [I]Copy prompt[/I], paste it into your AI assistant and approve in the browser.
[/LIST]
Per-client instructions: [URL='https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP/blob/main/docs/clients.md']docs/clients.md[/URL]. Update with [ICODE]--replace[/ICODE] (settings and connections are kept).

[SIZE=5][B]Security[/B][/SIZE]
Users approve each agent in their browser and can change or revoke its access at any time. Administrator tools act on the whole panel, so they stay hidden and refused unless the admin setting is on (off by default), the user is a root administrator and that user turned the group on. Details and reporting: [URL='https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP/blob/main/SECURITY.md']SECURITY.md[/URL].

[SIZE=5][B]Support[/B][/SIZE]
[LIST]
[*]Discord: [URL]https://empirecommunity.org/discord[/URL]
[*]Bugs and requests: [URL='https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP/issues']GitHub issues[/URL]
[/LIST]

[SIZE=5][B]License[/B][/SIZE]
GPL-3.0. Source: [URL]https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP[/URL]

[SIZE=2]Status: 0.1.x, in development — try it on a test panel first. Pterodactyl and the AI clients named are trademarks of their owners; this project is not affiliated with them.[/SIZE]
```

## Image order for upload
1. `out/cover.png` (cover) 2. `out/icon.png` (icon) 3. gallery `out/slide-01.png` ... `slide-08.png`. Optional wide banner: `out/banner-1024x350.png`.
