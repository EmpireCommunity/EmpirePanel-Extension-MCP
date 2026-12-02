import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import AuditCard from './components/AuditCard';
import ConnectionsCard from './components/ConnectionsCard';
import { absoluteTime, intlLocale, relativeTime } from './dates';
import { FALLBACK_MESSAGES } from './messages';

let locale = 'en';
const NOW = Date.now();
const iso = (secondsAgo: number) => new Date(NOW - secondsAgo * 1000).toISOString();

vi.mock('./api', async (importOriginal) => ({
    ...(await importOriginal<typeof import('./api')>()),
    getMessages: async () => ({ locale, messages: { ...FALLBACK_MESSAGES } }),
    getAudit: async () =>
        Array.from({ length: 25 }, (_, i) => ({
            id: 100 - i,
            tool: `tool_${i}`,
            server: null,
            success: true,
            error: null,
            created_at: iso(120 + i),
        })),
    getConnections: async () => [
        { id: 1, client_name: 'Claude Code', created_at: iso(3600), last_used_at: iso(120), last_ip: '1.2.3.4' },
    ],
}));

const host = createExtensionTestHost();
afterEach(() => {
    cleanup();
    host.queryClient.clear();
});

it('shows the latest 10 actions first and 10 more per "Show more", newest first, until the list ends', async () => {
    locale = 'en';
    render(<AuditCard />, { wrapper: host.Wrapper });
    expect(await screen.findByText('tool_0')).toBeTruthy();
    expect(screen.getByText('tool_9')).toBeTruthy();
    expect(screen.queryByText('tool_10')).toBeNull();
    const order = screen.getAllByText(/^tool_\d+$/).map((el) => el.textContent);
    expect(order).toEqual(Array.from({ length: 10 }, (_, i) => `tool_${i}`));

    fireEvent.click(screen.getByRole('button', { name: FALLBACK_MESSAGES['account.audit.show_more'] }));
    expect(await screen.findByText('tool_19')).toBeTruthy();
    expect(screen.queryByText('tool_20')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: FALLBACK_MESSAGES['account.audit.show_more'] }));
    expect(await screen.findByText('tool_24')).toBeTruthy();
    expect(screen.queryByRole('button', { name: FALLBACK_MESSAGES['account.audit.show_more'] })).toBeNull();
});

it('gives the lists real column headers and Portuguese relative times with an absolute tooltip', async () => {
    locale = 'pt';
    render(
        <>
            <ConnectionsCard />
            <AuditCard />
        </>,
        { wrapper: host.Wrapper }
    );
    expect(await screen.findByText('Claude Code')).toBeTruthy();
    expect(screen.getAllByRole('columnheader', { name: FALLBACK_MESSAGES['account.connections.col_agent'] }).length).toBe(1);
    expect(screen.getAllByRole('columnheader', { name: FALLBACK_MESSAGES['account.audit.col_when'] }).length).toBe(1);
    const times = screen.getAllByText(/^há \d+ minutos?$/);
    expect(times.length).toBeGreaterThan(0);
    expect(times[0].getAttribute('title')).toBeTruthy();
    expect(screen.queryByText(/ago/)).toBeNull();
});

it('relativeTime follows the locale with an English fallback', () => {
    const now = Date.UTC(2026, 11, 1, 12, 0, 0);
    expect(relativeTime(new Date(now - 120_000), 'pt', now)).toBe('há 2 minutos');
    expect(relativeTime(new Date(now - 3 * 3600_000), 'pt', now)).toBe('há 3 horas');
    expect(relativeTime(new Date(now - 2 * 86_400_000), 'pt', now)).toBe('anteontem');
    expect(relativeTime(new Date(now - 120_000), 'en', now)).toBe('2 minutes ago');
    expect(relativeTime(new Date(now - 120_000), 'test', now)).toBe('2 minutes ago');
    expect(relativeTime(new Date(now - 1000), 'pt', now)).toBe('agora');
    expect(relativeTime('not a date', 'pt', now)).toBe('');
    expect(intlLocale('pt')).toBe('pt-BR');
    expect(absoluteTime(new Date(Date.UTC(2026, 11, 1, 15, 30)), 'pt')).toMatch(/dez\.? de 2026/);
});
