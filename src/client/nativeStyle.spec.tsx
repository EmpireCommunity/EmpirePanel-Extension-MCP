import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import ConnectCard from './components/ConnectCard';
import ConnectionsCard from './components/ConnectionsCard';
import { preloadIdentityMessages } from './testMessages';
import type { McpState } from './api';

vi.mock('./api', async (importOriginal) => ({
    ...(await importOriginal<typeof import('./api')>()),
    getMessages: async () => (await import('./testMessages')).identityMessages(),
    getConnections: async () => [
        { id: 1, client_name: 'Claude Code', created_at: '2026-12-01T10:00:00Z', last_used_at: null, last_ip: '203.0.113.9' },
    ],
}));

const state = {
    allowed: true,
    admin: { max_level: 'full', enabled_groups: [], server_name: 'srv', accept_api_keys: false, allow_admin_tools: false },
    prefs: { enabled: true, all_servers: true, servers: [], level: 'full', groups: [] },
    effective: { level: 'full', groups: [] },
    servers: [],
    mcp_url: 'https://x/mcp',
    prompt: 'prompt text',
} as unknown as McpState;

const host = createExtensionTestHost();
afterEach(cleanup);

it('puts the section title in an h2 outside the box, like the panel ContentBox', async () => {
    await preloadIdentityMessages(host.queryClient);
    render(<ConnectCard state={state} />, { wrapper: host.Wrapper });
    const heading = await screen.findByRole('heading', { level: 2, name: 'account.connect.title' });
    expect(heading.className).toMatch(/font-semibold/);
    expect(heading.className).not.toMatch(/uppercase/);
});

it('uses the default (small) button size for the copy-prompt button, not the large one', async () => {
    await preloadIdentityMessages(host.queryClient);
    render(<ConnectCard state={state} />, { wrapper: host.Wrapper });
    const button = await screen.findByRole('button', { name: 'account.connect.copy_prompt' });
    expect(button.className).not.toMatch(/\bp-4\b/);
});

it('lists connected agents in a table with a disconnect action', async () => {
    await preloadIdentityMessages(host.queryClient);
    render(<ConnectionsCard />, { wrapper: host.Wrapper });
    expect(await screen.findByText('Claude Code')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'account.connections.disconnect' }));
    expect(await screen.findByText('account.connections.confirm_title')).toBeTruthy();
});
