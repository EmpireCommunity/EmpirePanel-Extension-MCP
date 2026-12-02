import type { Prefs } from './api';

export interface SelectionState {
    all_servers: boolean;
    servers: string[];
}

/** Which identifiers show as checked: everything while `all_servers` is on. */
export function checkedSet(sel: SelectionState, all: readonly string[]): Set<string> {
    return new Set(sel.all_servers ? all : sel.servers.filter((id) => all.includes(id)));
}

/** Toggling "All servers (includes new ones)": on checks every server, off clears to none. */
export function toggleAll(checked: boolean, all: readonly string[]): SelectionState {
    return checked ? { all_servers: true, servers: [...all] } : { all_servers: false, servers: [] };
}

/**
 * Toggling one server. Unchecking anything while "All" is on turns "All" off and keeps the rest checked.
 * Checking servers one by one up to the full list never turns "All" back on.
 */
export function toggleServer(sel: SelectionState, all: readonly string[], id: string, checked: boolean): SelectionState {
    const current = checkedSet(sel, all);
    if (checked) current.add(id);
    else current.delete(id);
    return { all_servers: false, servers: all.filter((s) => current.has(s)) };
}

export function withSelection(prefs: Prefs, sel: SelectionState): Prefs {
    return { ...prefs, ...sel };
}
