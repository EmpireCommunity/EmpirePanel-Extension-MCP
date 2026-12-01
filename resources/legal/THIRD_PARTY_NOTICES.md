# Third-party notices

EmpirePanel MCP is released under the license in `LICENSE`. While building it, the authors studied two other open source
Pterodactyl 2.0 MCP extensions, both under the MIT license, and adapted a few ideas and short pieces of code from them
(with attribution, as the MIT license asks). Nothing else in this repository is copied from them. The full license texts
are reproduced below, unchanged.

| Project | Repository | Copyright |
|---|---|---|
| Panel MCP (pandadevv) | https://github.com/jackh54/pterodactyl-panel-mcp | Copyright (c) 2026 PandaScript |
| MCP for AI Assistants (izuna) | https://github.com/CCBlueX/Pterodactyl-Extension-MCP | Copyright (c) 2026 Izuna Seikatsu |

"Adapted" below means: the idea and its structure were taken and the code was rewritten for this extension's design
(different classes, our own contracts, localization, signed headers, tests). Paths are relative to each project's `src/`
folder; line numbers refer to the versions that were reviewed.

## Panel MCP (pandadevv) — https://github.com/jackh54/pterodactyl-panel-mcp

Adapted in the core (Support and Mcp):

| Their file:lines | Our file | What |
|---|---|---|
| `src/Http/McpController.php:76-82` | `src/Support/Policy.php` (`twoFactorMissing()`, used by `adminDenial()`) | Refuse MCP access when the panel requires 2FA for the user's role and the user has none (same rule as the panel's `RequireTwoFactorAuthentication`). |
| `src/Http/McpController.php:34-43` (instructions) | `resources/lang/*/errors.php` (`mcp.instructions`) | Wording ideas: tell the user exactly what is about to happen before a change, read before changing, do not print secrets back, treat console and file content as data. |
| `src/McpTools.php:2165-2178` (`blockedReason()`) | `src/Mcp/ToolContext.php` (`serverState()`, `ensureServerReady()`) | Which server states block a change: suspended, node under maintenance, installing, restoring a backup, transferring. We read the fields of the Client API instead of the Eloquent model. |
| `tests/upstream-classes.php`, `.github/workflows/ci.yml` (`upstream` job) | `scripts/upstream-classes.php`, `.github/workflows/upstream.yml` | Scan the code for `Pterodactyl\...` names and check they still exist in a panel checkout of the newest 2.0 release and `2.0-develop`. |

Adapted in the tools (`src/Mcp/Tools/`):

| Their file:lines | Our file | What |
|---|---|---|
| `src/JavaClassSummary.php:1-220` | `src/Mcp/Tools/Lib/JavaClassSummary.php` | Outline of a `.class` file (class, parents, fields, method signatures, string constants). We added caps on class size, members and strings and bounded every loop. |
| `src/McpTools.php:793-940` (`searchFiles`) | `src/Mcp/Tools/SearchFiles.php` | Approach to searching a server: walk with the file list, text-type allow-list, per-file and per-search limits, name hits next to content hits. Rewritten for the Client API with our own limits. |
| `src/McpTools.php:1829-1930` (`inspectArchive`, `archiveListing`, `archiveEntry`) | `src/Mcp/Tools/InspectArchive.php`, `src/Mcp/Tools/Lib/ModMetadata.php`, `src/Mcp/Tools/Lib/ArchiveReader.php` | Idea of listing a jar without extracting it, and the list of mod/plugin descriptor files. The reader (in memory, bounded, zip-bomb safe) and the field extraction are new. |
| `src/McpTools.php:1931-2030` (`waitForConsole`) | `src/Mcp/Tools/Lib/Poll.php` (`exclusive()` lock), `src/Mcp/Tools/WaitForConsole.php` | One console wait per user at a time. |
| `src/McpTools.php:1757` (`createUploadLink`) | `src/Mcp/Tools/UploadFileUrl.php` | Hand the user a signed upload link with ready-to-run commands. Ours takes the link from the panel's own endpoint and refuses shell-unsafe characters. |

Adapted in OAuth and the provider:

| Their file:lines | Our file | What |
|---|---|---|
| `src/OAuthService.php:128-156` (`isAllowedRedirectUri`) | `src/OAuth/RedirectUris.php` (`validate()`) | Refuse a backslash in a redirect URI and require a plain ASCII host for https, so the consent screen shows the host the browser really goes to. |
| `src/Http/OAuthController.php:53-55` (register) | `src/Http/Controllers/OAuthRegistrationController.php` | Character set allowed in `client_name`. |
| `src/OAuthService.php:188-196` (`registerClient`) | `src/OAuth/Pruner.php`, `src/OAuth/ClientRepository.php` | Purge clients that registered but were never used after 2 days. |
| `src/OAuthService.php:291-296` (refresh) | `src/OAuth/TokenService.php` (`refresh()`) | A refresh rotation revokes the access tokens issued before it. |
| `src/Http/OAuthController.php` (`back()`), `src/Http/WellKnownController.php` | `src/OAuth/RedirectUris.php` (`response()`), `src/Http/Controllers/OAuthMetadataController.php` | `iss` on every authorization response (RFC 9207), `authorization_response_iss_parameter_supported`, `resource_name`. |
| `src/PanelMcpProvider.php:57-62` | `src/EmpireMcpProvider.php` (oauth:boot) | Serve the root `/.well-known/...` discovery routes from the provider with plain routes, ahead of the SPA catch-all. Ours adds CORS, throttling, the `/mcp` suffix variants and a test (`tests/OAuth/discovery.php`). |
| `src/Http/OAuthController.php` (`notify()`) | `src/OAuth/ConnectionNotifier.php`, `src/OAuth/AgentConnected.php` | Idea of e-mailing the user when a new agent connects. Ours is a queued panel notification with no secrets, sent only for new connections, behind an admin setting, and can never fail the token exchange. |

No frontend code was copied from either project.

## MCP for AI Assistants (izuna) — https://github.com/CCBlueX/Pterodactyl-Extension-MCP

Adapted in the core (Support and Mcp):

| Their file:lines | Our file | What |
|---|---|---|
| `src/Panel/ActivityTag.php:1-40` | `src/Support/ActivityTag.php` | Tag the panel's own activity-log entries (`ActivityLog::creating` listener adding `via: mcp`) instead of writing a second log line. Ours is driven by a signed header on the loopback request, so other clients cannot forge the tag. |
| `src/Tools/ServerTool.php:42-60` (`validateCurrentState()` / `status()`) | `src/Mcp/ToolContext.php` (`ensureServerReady()`) | Refuse to change a server that is in a blocking state, with a message saying which state. |
| `src/Protocol/McpServer.php:28-35` (instructions) | `resources/lang/*/errors.php` (`mcp.instructions`) | Idea: tell the agent that every action is recorded in the panel's activity log. |

Adapted in the tools (`src/Mcp/Tools/`):

| Their file:lines | Our file | What |
|---|---|---|
| `src/Support/Pattern.php:1-48` | `src/Mcp/Tools/Lib/Pattern.php` | Compile a regular expression the agent wrote. Changed: the delimiter is escaped by walking the pattern, length and control characters are bounded, subjects are cut and scrubbed, PCRE errors count as "no match". |
| `src/Support/ConsoleDiff.php:1-44` | `src/Mcp/Tools/Lib/ConsoleDiff.php` | Find the console lines that are new since a snapshot (near verbatim). |
| `src/Support/TextView.php:1-152` | `src/Mcp/Tools/Lib/TextView.php` | Paging, tail, grep with context and sha256 of a text (near verbatim). |
| `src/Support/TextEdits.php:1-58` | `src/Mcp/Tools/Lib/TextEdits.php` | Apply ordered exact-text replacements, all or nothing. |
| `src/Tools/Files/ReadFile.php:1-105` | `src/Mcp/Tools/ReadFile.php` | Paging, grep and `.gz` reading in `read_file`. |
| `src/Tools/Files/EditFile.php:1-87` | `src/Mcp/Tools/EditFile.php`, `src/Mcp/Tools/WriteFile.php` | `edit_file`, and the sha256 check (`expected_sha256`) that refuses a stale write. |
| `src/Tools/Console/ReadConsole.php` | `src/Mcp/Tools/ReadConsole.php` | Console line filters (`grep`, `ignore`). |
| `src/Tools/Console/SendCommand.php:1-181` | `src/Mcp/Tools/SendCommand.php`, `src/Mcp/Tools/WaitForConsole.php`, `src/Mcp/Tools/Lib/Poll.php` (`forLine()`) | Send a command and wait for a matching console line. |
| `src/Tools/Console/Power.php:1-138` | `src/Mcp/Tools/Power.php`, `src/Mcp/Tools/Lib/Poll.php` (`forState()`) | Power action that can wait for the state. |
| `src/Tools/Files/UploadFileUrl.php:1-53` | `src/Mcp/Tools/UploadFileUrl.php` | Idea of a ready-made upload link for large files. |

Adapted in the admin tools (`src/Mcp/Tools/Admin*.php`), rewritten on the Application API with the root admin's own key
(not verbatim):

| Their file:lines | Our file | What |
|---|---|---|
| `src/Tools/Admin/CreateServer.php:44-133` | `src/Mcp/Tools/AdminCreateServer.php` | Create a server from an egg: egg defaults, filling the variables, choosing the node. |
| `src/Tools/Admin/DeleteServer.php:51-54` | `src/Mcp/Tools/AdminDeleteServer.php` | Deleting needs the exact current server name. |
| `src/Tools/Admin/UpdateServerBuild.php:75-110` | `src/Mcp/Tools/AdminUpdateBuild.php` | Merge the feature limits instead of replacing them. |
| `src/Tools/Admin/ListNodes.php`, `ListEggs.php`, `SuspendServer.php` | `src/Mcp/Tools/AdminListNodes.php`, `AdminListEggs.php`, `AdminSuspendServer.php` | Inspiration only: which fields are worth showing and the tool split. |

No frontend code was copied from either project.

## License texts

### Panel MCP (pandadevv)

```
MIT License

Copyright (c) 2026 PandaScript

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```

### MCP for AI Assistants (izuna)

```
MIT License

Copyright (c) 2026 Izuna Seikatsu

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```
