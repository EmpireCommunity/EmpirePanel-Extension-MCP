import { useCallback, useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import { getMessages, keys } from './api';
import fallbackMessages from './fallback.en.json';

/**
 * Frontend strings. The panel's own `useExtensionTranslation` loader is not used: Pterodactyl v2.0.0-beta.4 asks for
 * `locale=pt+en` (language plus English fallback), which its own locale validation rejects, so non-English users got
 * raw keys. The backend serves the `messages` group for the user's language at `GET /messages` instead, and the English
 * strings are bundled (`fallback.en.json`, generated from `resources/lang/en/messages.php` by `php tests/lang.php
 * --write-fallback`) so a screen never shows keys, not even when that request fails.
 */
export type MessageVars = Record<string, string | number>;

export const FALLBACK_MESSAGES: Record<string, string> = fallbackMessages;

/** Replaces Laravel `:name` (also `:Name` and `:NAME`) and `{{name}}` placeholders; unknown ones stay as written. */
export function format(template: string, vars?: MessageVars): string {
    if (!vars) return template;
    const lookup = new Map(Object.entries(vars).map(([k, v]) => [k.toLowerCase(), String(v)]));
    return template
        .replace(/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/g, (whole, name: string) => vars[name] !== undefined ? String(vars[name]) : whole)
        .replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (whole, name: string) => {
            const value = lookup.get(name.toLowerCase());
            if (value === undefined) return whole;
            if (name === name.toUpperCase() && name.length > 1) return value.toUpperCase();
            if (name[0] === name[0].toUpperCase() && name[0] !== name[0].toLowerCase()) return value.charAt(0).toUpperCase() + value.slice(1);
            return value;
        });
}

/** Looks a key up in `messages`, then in the bundled English; the key itself only when both miss (a developer error). */
export function translate(messages: Record<string, string>, key: string, vars?: MessageVars): string {
    return format(messages[key] ?? FALLBACK_MESSAGES[key] ?? key, vars);
}

export interface UseMessages {
    /** `t('account.title')` or `t('account.tools.show', { count: 3 })`. */
    t: (key: string, vars?: MessageVars) => string;
    /** False only while the strings are loading: screens show the panel's spinner then. True after a failure (English). */
    ready: boolean;
    locale: string;
}

export function useMessages(): UseMessages {
    const query = useQuery({
        queryKey: keys.messages,
        queryFn: getMessages,
        staleTime: 5 * 60_000,
        retry: 1,
    });

    const messages = query.data?.messages;
    const t = useCallback((key: string, vars?: MessageVars) => translate(messages ?? FALLBACK_MESSAGES, key, vars), [messages]);
    const locale = query.data?.locale ?? 'en';

    return useMemo(() => ({ t, ready: !query.isPending, locale }), [t, query.isPending, locale]);
}
