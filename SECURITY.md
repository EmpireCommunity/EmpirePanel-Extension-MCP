# Security policy

## Reporting a vulnerability

Please report security problems **privately**, not in public issues:

- Use GitHub's private vulnerability reporting: the **Security → Report a vulnerability** tab of
  <https://github.com/EmpireCommunity/EmpirePanel-Extension-MCP>, or
- email `contact@empirecommunity.org`.

Include the extension and panel versions, what you did, what happened, and (if you can) a minimal way to reproduce
it. Do not include real tokens or keys. We aim to acknowledge reports within 7 days and to fix confirmed issues
before disclosing them; we will credit you unless you prefer otherwise.

This is a volunteer project: there is no bug bounty.

## Supported versions

| Version | Supported |
|---|---|
| Latest release (and `main`) | Yes |
| Older releases | No, please update |

The project is pre-1.0 and targets Pterodactyl 2.0 (beta); only the latest release receives fixes.

## Scope

In scope: authentication and OAuth flow, token handling, permission checks, tool input validation, anything that lets
an agent or user exceed their panel permissions or the admin's limits, and data leaks. Out of scope: vulnerabilities
in the Pterodactyl panel or Wings themselves (report those to the Pterodactyl project), and attacks needing an admin
account or an already compromised host.

## Hardening tips for admins

Keep `access_mode` as narrow as you can, lower `max_level`, turn off `accept_api_keys` if you do not need it, keep
`download_domains` short, and review **Admin → MCP → Connections** from time to time.
