import { expect, it } from 'vitest';
import { checkedSet, toggleAll, toggleServer } from './serverSelection';

const all = ['aaaa1111', 'bbbb2222', 'cccc3333'];

it('checking "All" checks every server and saves all_servers true', () => {
    expect(toggleAll(true, all)).toEqual({ all_servers: true, servers: all });
});

it('unchecking "All" clears the servers', () => {
    expect(toggleAll(false, all)).toEqual({ all_servers: false, servers: [] });
});

it('unchecking one server while "All" is on turns All off and keeps the others', () => {
    const next = toggleServer({ all_servers: true, servers: all }, all, 'bbbb2222', false);
    expect(next).toEqual({ all_servers: false, servers: ['aaaa1111', 'cccc3333'] });
});

it('checking every server one by one never re-enables "All"', () => {
    let sel = { all_servers: false, servers: [] as string[] };
    for (const id of all) sel = toggleServer(sel, all, id, true);
    expect(sel.all_servers).toBe(false);
    expect([...checkedSet(sel, all)]).toEqual(all);
});

it('ignores servers that no longer exist', () => {
    expect([...checkedSet({ all_servers: false, servers: ['gone0000', 'aaaa1111'] }, all)]).toEqual(['aaaa1111']);
});
