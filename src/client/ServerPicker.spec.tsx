import { useState } from 'react';
import { afterEach, expect, it } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import ServerPicker from './components/ServerPicker';
import type { SelectionState } from './serverSelection';

const servers = [
    { identifier: 'aaaa1111', name: 'Survival', owner: true },
    { identifier: 'bbbb2222', name: 'Creative', owner: false },
];
const labels = { all: 'All servers (includes new ones)', allHint: 'hint', owner: 'yours', none: 'none' };

let last: SelectionState;

function Harness({ initial }: { initial: SelectionState }) {
    const [value, setValue] = useState(initial);
    last = value;
    return <ServerPicker servers={servers} value={value} onChange={setValue} labels={labels} />;
}

const host = createExtensionTestHost();
afterEach(cleanup);

const box = (name: string) => screen.getByRole('checkbox', { name });
const on = (name: string) => box(name).getAttribute('aria-checked') === 'true';

async function mount(initial: SelectionState) {
    render(<Harness initial={initial} />, { wrapper: host.Wrapper });
    await screen.findByRole('checkbox', { name: labels.all });
}

it('shows every server checked while All is on', async () => {
    await mount({ all_servers: true, servers: [] });
    expect(on(labels.all)).toBe(true);
    expect(on('Survival')).toBe(true);
    expect(on('Creative')).toBe(true);
});

it('unchecking one server unchecks All and keeps the other', async () => {
    await mount({ all_servers: true, servers: [] });
    fireEvent.click(box('Creative'));
    expect(last).toEqual({ all_servers: false, servers: ['aaaa1111'] });
    expect(on(labels.all)).toBe(false);
});

it('checking servers one by one does not re-check All', async () => {
    await mount({ all_servers: false, servers: [] });
    fireEvent.click(box('Survival'));
    fireEvent.click(box('Creative'));
    expect(on('Survival') && on('Creative')).toBe(true);
    expect(on(labels.all)).toBe(false);
    expect(last.all_servers).toBe(false);
});

it('checking All checks every server and saves all_servers true', async () => {
    await mount({ all_servers: false, servers: ['aaaa1111'] });
    fireEvent.click(box(labels.all));
    expect(last.all_servers).toBe(true);
    expect(on('Survival') && on('Creative')).toBe(true);
});
