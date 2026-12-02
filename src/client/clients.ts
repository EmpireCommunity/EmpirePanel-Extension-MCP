export type ClientId = 'claude-code' | 'claude-desktop' | 'cursor' | 'vscode' | 'codex' | 'other';

export const CLIENT_IDS: readonly ClientId[] = ['claude-code', 'claude-desktop', 'cursor', 'vscode', 'codex', 'other'];

export interface ClientInfo {
    /** Text to copy (command or JSON), if any. */
    snippet?: string;
    /** Where the snippet goes, when it is a file. */
    file?: string;
}

/** Shell-quote a value for the commands below (names and URLs are validated server side, this is a safety net). */
function q(value: string): string {
    return /^[A-Za-z0-9_.:/@%+=,-]+$/.test(value) ? value : `'${value.replace(/'/g, `'\''`)}'`;
}

/*
 * Syntax verified against vendor docs on 2026-12-01 (sources in docs/clients.md):
 *  - Claude Code:  claude mcp add --transport http --scope user <name> <url>, then /mcp (or `claude mcp login <name>`)
 *  - Codex CLI:    codex mcp add <name> --url <url>, then `codex mcp login <name>`
 *  - Cursor:       ~/.cursor/mcp.json  { "mcpServers": { "<name>": { "url": "<url>" } } }
 *  - VS Code:      user mcp.json (command "MCP: Open User Configuration")  { "servers": { "<name>": { "type": "http", "url": "<url>" } } }
 *  - Claude Desktop / claude.ai: Customize -> Connectors -> Add custom connector (no snippet)
 */
export function clientInfo(id: ClientId, name: string, url: string): ClientInfo {
    switch (id) {
        case 'claude-code':
            return { snippet: `claude mcp add --transport http --scope user ${q(name)} ${q(url)}` };
        case 'codex':
            return { snippet: `codex mcp add ${q(name)} --url ${q(url)}` };
        case 'cursor':
            return {
                file: '~/.cursor/mcp.json',
                snippet: JSON.stringify({ mcpServers: { [name]: { url } } }, null, 2),
            };
        case 'vscode':
            return {
                file: 'mcp.json (MCP: Open User Configuration)',
                snippet: JSON.stringify({ servers: { [name]: { type: 'http', url } } }, null, 2),
            };
        default:
            return {};
    }
}
