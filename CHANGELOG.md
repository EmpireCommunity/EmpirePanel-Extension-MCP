# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [0.1.0] - unreleased

### Added

- Remote MCP server (Streamable HTTP) at `{APP_URL}/mcp` with JSON-RPC 2.0, protocol versions 2025-06-18 and
  2025-03-26.
- OAuth 2.1 with PKCE: protected-resource and authorization-server metadata, dynamic client registration, authorize
  with consent screen, token (rotating refresh tokens), revoke. One panel Client API key per connection.
- 52 tools in 12 groups (servers, power, console, startup, files, mods, backups, databases, schedules, network,
  users, reinstall) at levels `read`, `standard` and `full`, with confirmation for mutating tools.
- Per-user preferences: enable, allowed servers (including "all servers, includes new ones"), level, tool groups.
- Account screen: copy-prompt, per-client instructions, connected agents with disconnect, recent agent actions.
- Admin screen: kill switch, access mode, limits, download domains, addresses shown to users, usage overview,
  all connections.
- Audit log of tool calls (no arguments or file contents) with retention.
- English and Brazilian Portuguese translations.
- Documentation: README (en, pt-BR), reverse-proxy guide, client setup guide, security policy.

[0.1.0]: https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP/releases
