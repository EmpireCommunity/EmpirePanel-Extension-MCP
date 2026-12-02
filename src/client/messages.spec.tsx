import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import { FALLBACK_MESSAGES, format, translate, useMessages } from './messages';

let respond: () => Promise<{ locale: string; messages: Record<string, string> }>;
vi.mock('./api', async (importOriginal) => ({
    ...(await importOriginal<typeof import('./api')>()),
    getMessages: () => respond(),
}));

const host = createExtensionTestHost();
afterEach(cleanup);

function Probe() {
    const { t, ready, locale } = useMessages();
    if (!ready) return <p>loading</p>;
    return (
        <p>
            {locale}|{t('account.title')}|{t('account.tools.show', { count: 3 })}
        </p>
    );
}

it('format fills :name, :Name, :NAME and {{name}} and leaves unknown placeholders alone', () => {
    expect(format('Hi :name', { name: 'ana' })).toBe('Hi ana');
    expect(format(':Name and :NAME', { name: 'ana' })).toBe('Ana and ANA');
    expect(format('{{ count }} items, {{other}}', { count: 2 })).toBe('2 items, {{other}}');
    expect(format('Open :page at 10:30 via https://x', { page: 'p' })).toBe('Open p at 10:30 via https://x');
    expect(format('Keep :this', {})).toBe('Keep :this');
    expect(format('No vars :x')).toBe('No vars :x');
});

it('translate prefers the loaded message, then the bundled English, then the key', () => {
    expect(translate({ 'account.title': 'Meu título' }, 'account.title')).toBe('Meu título');
    expect(translate({}, 'account.title')).toBe(FALLBACK_MESSAGES['account.title']);
    expect(translate({}, 'does.not.exist')).toBe('does.not.exist');
});

it('shows the spinner state first, then the loaded translation with placeholders filled', async () => {
    respond = async () => (await new Promise((r) => setTimeout(r, 50)), { locale: 'pt', messages: { 'account.title': 'Agente de IA', 'account.tools.show': 'Mostrar :count ferramentas' } });
    render(<Probe />, { wrapper: host.Wrapper });
    expect(await screen.findByText('loading')).toBeTruthy();
    expect(await screen.findByText('pt|Agente de IA|Mostrar 3 ferramentas')).toBeTruthy();
});

it('falls back to the bundled English (never raw keys) when the request fails', async () => {
    host.queryClient.clear();
    respond = async () => {
        throw new Error('network down');
    };
    render(<Probe />, { wrapper: host.Wrapper });
    const english = `en|${FALLBACK_MESSAGES['account.title']}|`;
    expect(await screen.findByText((text) => text.startsWith(english), {}, { timeout: 4000 })).toBeTruthy();
    expect(screen.queryByText(/account\.title/)).toBeNull();
});
