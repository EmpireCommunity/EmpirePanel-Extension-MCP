import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import AdminForm from './components/AdminForm';
import type { AdminConfig } from './api';

const config = {
    enabled: true,
    access_mode: 'all',
    allowed_users: '',
    max_level: 'full',
    enabled_groups: ['servers'],
    accept_api_keys: false,
    allow_admin_tools: false,
    notify_on_connect: true,
    access_token_ttl: 3600,
    refresh_token_ttl_days: 30,
    max_connections_per_user: 5,
    rate_limit_per_minute: 60,
    max_read_kb: 256,
    max_write_kb: 256,
    download_domains: '',
    sftp_host: '',
    database_host_note: '',
    server_name: 'pterodactyl',
    extra_instructions: '',
    internal_api_url: '',
    internal_api_host: '',
    audit_retention_days: 90,
} satisfies AdminConfig;

const saved: AdminConfig[] = [];
vi.mock('./api', async (importOriginal) => ({
    ...(await importOriginal<typeof import('./api')>()),
    getMessages: async () => (await import('./testMessages')).identityMessages(),
    getAdminConfig: async () => config,
    saveAdminConfig: async (value: AdminConfig) => {
        saved.push(value);
        return value;
    },
}));

const host = createExtensionTestHost();
afterEach(cleanup);

const box = (re: RegExp) => screen.getByRole('switch', { name: re });
const on = (re: RegExp) => box(re).getAttribute('aria-checked') === 'true';

it('toggles allow_admin_tools (with a warning) and notify_on_connect and saves them', async () => {
    render(<AdminForm />, { wrapper: host.Wrapper });
    await screen.findByRole('switch', { name: /^admin.general.allow_admin_tools/ });
    expect(on(/^admin.general.allow_admin_tools/)).toBe(false);
    expect(on(/^admin.security.notify_on_connect/)).toBe(true);
    expect(screen.queryByText(/allow_admin_tools_warning/)).toBeNull();

    fireEvent.click(box(/^admin.general.allow_admin_tools/));
    fireEvent.click(box(/^admin.security.notify_on_connect/));
    expect(screen.getByText(/allow_admin_tools_warning/)).toBeTruthy();
    // group "admin" is offered among the tool groups
    fireEvent.click(box(/^groups.admin/));

    fireEvent.click(screen.getByRole('button', { name: /^admin.save$/ }));
    await waitFor(() => expect(saved.length).toBe(1));
    expect(saved[0]).toMatchObject({ allow_admin_tools: true, notify_on_connect: false });
    expect(saved[0].enabled_groups).toContain('admin');
});
