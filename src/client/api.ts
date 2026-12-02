import { http } from '@pterodactyl/sdk';

export type Level = 'read' | 'standard' | 'full';
export type AccessMode = 'all' | 'listed' | 'admins';

/** Tool groups, SPEC §6.2. */
export const GROUPS = [
    'servers',
    'power',
    'console',
    'startup',
    'files',
    'mods',
    'backups',
    'databases',
    'schedules',
    'network',
    'users',
    'reinstall',
    'admin',
] as const;
export type Group = (typeof GROUPS)[number];

export const LEVELS: readonly Level[] = ['read', 'standard', 'full'];

export interface Prefs {
    enabled: boolean;
    all_servers: boolean;
    servers: string[];
    level: Level;
    groups: string[];
}

export interface StateServer {
    identifier: string;
    name: string;
    owner: boolean;
}

/** SPEC §5.3 GET /state */
export interface Effective {
    level: Level;
    groups: string[];
}

/** One tool the user can see right now (after admin and user policy); `description` is already localized. */
export interface ToolInfo {
    name: string;
    group: string;
    level: Level;
    mutates: boolean;
    root_only: boolean;
    description: string;
}

export interface McpState {
    allowed: boolean;
    reason?: string | null;
    admin: {
        max_level: Level;
        enabled_groups: string[];
        server_name: string;
        accept_api_keys: boolean;
        /** True only for a root administrator while the admin setting `allow_admin_tools` is on. */
        allow_admin_tools: boolean;
    };
    prefs: Prefs;
    effective: Effective;
    servers: StateServer[];
    mcp_url: string;
    prompt: string;
    /** The tools this user can use right now; always sent by the backend (optional only so old fixtures still type). */
    tools?: ToolInfo[];
    /** True when the viewer is a root admin (the "admin" group is shown to nobody else); always sent. */
    is_root_admin?: boolean;
}

export interface Connection {
    id: number | string;
    client_name: string;
    created_at: string;
    last_used_at: string | null;
    last_ip: string | null;
}

/** GET /audit returns `{ data: AuditEntry[] }`. */
export interface AuditEntry {
    id: number | string;
    tool: string;
    server: string | null;
    success: boolean;
    error: string | null;
    created_at: string;
}

/** GET /oauth/requests/{id}. `client_name` is chosen by the (unauthenticated) client: show `redirect_host` prominently. */
export interface AuthorizeRequest {
    client_name: string;
    redirect_uri: string;
    redirect_host: string;
    redirect_kind: 'web' | 'loopback' | 'app';
    scope: string;
    expires_at: string;
    allowed: boolean;
    can_approve: boolean;
    reason: string | null;
    connections: { used: number; max: number };
    reconnect: boolean;
}

export interface RedirectResponse {
    redirect_to: string;
}

/** SPEC §4.1: the `settings` object of `GET/PUT /config`. */
export interface AdminConfig {
    enabled: boolean;
    access_mode: AccessMode;
    allowed_users: string;
    max_level: Level;
    enabled_groups: string[];
    accept_api_keys: boolean;
    allow_admin_tools: boolean;
    notify_on_connect: boolean;
    access_token_ttl: number;
    refresh_token_ttl_days: number;
    max_connections_per_user: number;
    rate_limit_per_minute: number;
    max_read_kb: number;
    max_write_kb: number;
    download_domains: string;
    sftp_host: string;
    database_host_note: string;
    server_name: string;
    extra_instructions: string;
    internal_api_url: string;
    internal_api_host: string;
    audit_retention_days: number;
}

/** GET /config and PUT /config response. */
export interface AdminConfigResponse {
    settings: AdminConfig;
    groups: string[];
    levels: Level[];
    access_modes: AccessMode[];
}

/** GET /overview. */
export interface Overview {
    days: number;
    totals: { calls: number; errors: number; active_users: number };
    per_day: { date: string; total: number; errors: number }[];
    per_tool: { tool: string; total: number; errors: number }[];
    per_user: { user_id: number; username: string; total: number; last_used_at: string | null }[];
}

export interface AdminConnection {
    id: number | string;
    user: { id: number; username: string; email: string };
    client_name: string;
    created_at: string;
    last_used_at: string | null;
    last_ip: string | null;
}

/** GET /connections?user=&page=&per_page= */
export interface AdminConnectionsPage {
    data: AdminConnection[];
    meta: { page: number; per_page: number; total: number; last_page: number };
}

const base = '/api/client/extensions/empire-mcp';
const admin = '/api/admin/extensions/empire-mcp';

export const keys = {
    state: ['empire-mcp', 'state'] as const,
    connections: ['empire-mcp', 'connections'] as const,
    audit: ['empire-mcp', 'audit'] as const,
    messages: ['empire-mcp', 'messages'] as const,
    request: (id: string) => ['empire-mcp', 'request', id] as const,
    adminConfig: ['empire-mcp', 'admin', 'config'] as const,
    adminOverview: ['empire-mcp', 'admin', 'overview'] as const,
    adminConnections: (page: number, user: string) => ['empire-mcp', 'admin', 'connections', page, user] as const,
};

/** Accepts a bare array or a `{ data: [...] }` envelope. */
export function unwrapList<T>(body: unknown): T[] {
    if (Array.isArray(body)) return body as T[];
    if (body && typeof body === 'object' && Array.isArray((body as { data?: unknown }).data)) {
        return (body as { data: T[] }).data;
    }
    return [];
}

/** GET /messages: the `messages` lang group for the user's language over English, flat dotted keys. */
export interface MessagesResponse {
    locale: string;
    messages: Record<string, string>;
}

export async function getMessages(): Promise<MessagesResponse> {
    return (await http.get<MessagesResponse>(`${base}/messages`)).data;
}

export async function getState(): Promise<McpState> {
    return (await http.get<McpState>(`${base}/state`)).data;
}

export interface PrefsResponse {
    prefs: Prefs;
    effective: Effective;
}

/** PUT /prefs accepts partial changes and returns the saved prefs plus the effective level and groups. */
export async function savePrefs(prefs: Partial<Prefs>): Promise<PrefsResponse> {
    return (await http.put<PrefsResponse>(`${base}/prefs`, prefs)).data;
}

export async function getConnections(): Promise<Connection[]> {
    return unwrapList<Connection>((await http.get(`${base}/connections`)).data);
}

export async function deleteConnection(id: Connection['id']): Promise<void> {
    await http.delete(`${base}/connections/${encodeURIComponent(String(id))}`);
}

export async function getAudit(): Promise<AuditEntry[]> {
    return unwrapList<AuditEntry>((await http.get(`${base}/audit`)).data);
}

export async function getAuthorizeRequest(id: string): Promise<AuthorizeRequest> {
    return (await http.get<AuthorizeRequest>(`${base}/oauth/requests/${encodeURIComponent(id)}`)).data;
}

export async function answerRequest(id: string, action: 'approve' | 'deny'): Promise<RedirectResponse> {
    return (await http.post<RedirectResponse>(`${base}/oauth/requests/${encodeURIComponent(id)}/${action}`)).data;
}

export async function getAdminConfig(): Promise<AdminConfig> {
    return (await http.get<AdminConfigResponse>(`${admin}/config`)).data.settings;
}

export async function saveAdminConfig(config: AdminConfig): Promise<AdminConfig> {
    return (await http.put<AdminConfigResponse>(`${admin}/config`, config)).data.settings;
}

export async function getOverview(): Promise<Overview> {
    return (await http.get<Overview>(`${admin}/overview`)).data;
}

export async function getAdminConnections(page: number, user: string): Promise<AdminConnectionsPage> {
    const { data } = await http.get<AdminConnectionsPage>(`${admin}/connections`, {
        params: { page, ...(user ? { user } : {}) },
    });
    return data;
}

export async function deleteAdminConnection(id: AdminConnection['id']): Promise<void> {
    await http.delete(`${admin}/connections/${encodeURIComponent(String(id))}`);
}

/** Only absolute http(s) or app-scheme URLs (cursor://, vscode://) are followed after consent. */
export function isAbsoluteUrl(value: unknown): value is string {
    return typeof value === 'string' && /^[a-z][a-z0-9+.-]*:\/\//i.test(value) && !/^(javascript|data|vbscript):/i.test(value);
}
