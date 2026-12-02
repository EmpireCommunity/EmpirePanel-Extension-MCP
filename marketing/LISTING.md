# BuiltByBit listing — EmpirePanel MCP

## Title (BuiltByBit limit is under 40 characters)
`EmpirePanel MCP - AI Assistant`  (30 characters)

## Short tagline
Your game servers, run by your AI assistant — with your permissions. Open source (GPL-3.0).

## Category / tags
- Category: Pterodactyl (Extensions / Addons for Pterodactyl panel); fallback: Software > Panels / Tools.
- Tags: pterodactyl, pterodactyl 2.0, extension, mcp, model context protocol, ai, ai assistant, claude, cursor, codex, game server, automation, oauth, open source

## Price
US$ 5.00 (the code itself stays free on GitHub under GPL-3.0)

## Description (BBCode)
```bbcode
[CENTER][SIZE=6][B]EmpirePanel MCP[/B][/SIZE]
[SIZE=4]Your game servers, run by your AI assistant — with your permissions.[/SIZE][/CENTER]

[B]EmpirePanel MCP[/B] turns your Pterodactyl 2.0 panel into a remote [URL='https://modelcontextprotocol.io']Model Context Protocol[/URL] (MCP) server. Your users connect an AI assistant (Claude Code, Claude Desktop / claude.ai, Cursor, VS Code, Codex, Gemini CLI or any MCP client) to the game servers they already have, sign in from the browser, and ask things like [I]"Start the CS server and tell me when it's ready"[/I] or [I]"Make a backup, then update the modpack"[/I].

[B]Open source (GPL-3.0): the full source is free on GitHub; this listing gives you the ready-to-install package, updates here and support, and funds development.[/B] English and Brazilian Portuguese.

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
1. `out/cover-2000x1000.png` (cover, 2:1) 2. `out/icon.png` (icon) 3. gallery `out/slide-01.png` ... `slide-08.png`. Optional wide banner: `out/banner-1024x350.png`.

## Form fields (BuiltByBit Pterodactyl v2 extension form) — suggested answers
- **summary**: Connect Claude, Cursor or any AI assistant to your game servers, with browser sign-in and your own permissions.
- **dependencies**: Pterodactyl Panel 2.0.0-beta.2+ (tested on beta.4), PHP 8.3+, an MCP client with remote server + OAuth support (Claude Code, Claude Desktop/claude.ai, Cursor, VS Code, Codex, Gemini CLI)
- **languages**: English, Portuguese (Brazilian)
- **ptero_addons_type**: Extension (panel extension)
- **ptero_v2_version**: 2.0 (2.0.0-beta.2 or newer; tested on beta.4)
- **source**: Yes — full source on GitHub (https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP), GPL-3.0
- **unobfuscated**: Yes
- **drm_free**: Yes (no license checks, no phone-home)
- **websites_supported_games**: Any game server managed by the panel (game-agnostic: it uses the panel's own API; tested live with Minecraft (NeoForge) and Counter-Strike 1.6). If the form forces a list, tick the games you want to list — every egg works the same way.
- **credit_original**: Yes. Parts were adapted, with attribution, from two MIT-licensed projects: "Panel MCP" by PandaScript (https://github.com/jackh54/pterodactyl-panel-mcp) and "MCP for AI Assistants" by Izuna Seikatsu (https://github.com/CCBlueX/Pterodactyl-Extension-MCP). Licenses and credits are in THIRD_PARTY_NOTICES.md in the repository.
- **ai_use_product** (owner decides the checkbox; suggested explanation if "yes"): The code, tests and docs were written with AI coding agents (Claude), directed and reviewed by the owner and tested live on a production panel.
- **ai_use_marketing** (owner decides the checkbox; suggested explanation if "yes"): The listing text and images (cover, icon, gallery) were produced with AI coding agents (Claude) from the real product and real screenshots of the panel, and reviewed by the owner. Screenshots are unedited.
