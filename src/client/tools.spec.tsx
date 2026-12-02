import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import ToolsCard from './components/ToolsCard';
import { preloadIdentityMessages } from './testMessages';
import type { McpState, ToolInfo } from './api';

vi.mock('./api', async (importOriginal) => ({
    ...(await importOriginal<typeof import('./api')>()),
    getMessages: async () => (await import('./testMessages')).identityMessages(),
}));

const tools: ToolInfo[] = [
    { name: 'list_servers', group: 'servers', level: 'read', mutates: false, root_only: false, description: 'List your servers' },
    { name: 'delete_backup', group: 'backups', level: 'full', mutates: true, root_only: false, description: 'Delete a backup' },
    { name: 'admin_create_server', group: 'admin', level: 'full', mutates: true, root_only: true, description: 'Create a server' },
];

const base = {
    allowed: true,
    admin: { max_level: 'full', enabled_groups: [], server_name: 'x', accept_api_keys: false, allow_admin_tools: false },
    prefs: { enabled: true, all_servers: true, servers: [], level: 'full', groups: [] },
    effective: { level: 'full', groups: [] },
    servers: [],
    mcp_url: 'https://x/mcp',
    prompt: '',
} as unknown as McpState;

const host = createExtensionTestHost();
afterEach(cleanup);

it('lists tools grouped, with confirmation mark, after expanding', async () => {
    await preloadIdentityMessages(host.queryClient);
    render(<ToolsCard state={{ ...base, tools }} />, { wrapper: host.Wrapper });
    expect(screen.queryByText('list_servers')).toBeNull();
    fireEvent.click(await screen.findByRole('button', { expanded: false }));
    expect(screen.getByText('list_servers')).toBeTruthy();
    expect(screen.getByText('Delete a backup')).toBeTruthy();
    expect(screen.getAllByText(/asks_confirm/).length).toBeGreaterThan(0);
    expect(screen.getByText('admin_create_server')).toBeTruthy();
});

it('hides root-only tools from a viewer known not to be root', async () => {
    await preloadIdentityMessages(host.queryClient);
    render(<ToolsCard state={{ ...base, tools, is_root_admin: false }} />, { wrapper: host.Wrapper });
    fireEvent.click(await screen.findByRole('button', { expanded: false }));
    expect(screen.queryByText('admin_create_server')).toBeNull();
    expect(screen.getByText('list_servers')).toBeTruthy();
});

it('renders nothing when the backend sends no tool list', async () => {
    await preloadIdentityMessages(host.queryClient);
    const { container } = render(<ToolsCard state={base} />, { wrapper: host.Wrapper });
    expect(container.textContent ?? '').not.toMatch(/account.tools/);
});
