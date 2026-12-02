import { useMemo } from 'react';
import { useMessages } from './messages';

/**
 * Dates follow the extension's resolved locale (the one the backend reports with the messages), not the panel's
 * `fromNow` helper (dayjs, always English). `pt` is shown as Brazilian Portuguese; anything the browser does not know
 * falls back to English.
 */
export function intlLocale(locale: string): string {
    const wanted = locale === 'pt' ? 'pt-BR' : locale;
    try {
        return Intl.getCanonicalLocales(wanted)[0] ?? 'en';
    } catch {
        return 'en';
    }
}

const UNITS: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 365 * 24 * 3600],
    ['month', 30 * 24 * 3600],
    ['week', 7 * 24 * 3600],
    ['day', 24 * 3600],
    ['hour', 3600],
    ['minute', 60],
    ['second', 1],
];

/** "2 minutes ago" / "há 2 minutos". `now` is injectable for tests. */
export function relativeTime(date: string | Date, locale: string, now: number = Date.now()): string {
    const time = new Date(date).getTime();
    if (Number.isNaN(time)) return '';
    const seconds = Math.round((time - now) / 1000);
    const abs = Math.abs(seconds);
    const [unit, size] = UNITS.find(([, size]) => abs >= size) ?? ['second', 1];
    const value = abs < 5 ? 0 : Math.round(seconds / size);
    const tag = intlLocale(locale);
    try {
        return new Intl.RelativeTimeFormat(tag, { numeric: 'auto' }).format(value, abs < 5 ? 'second' : unit);
    } catch {
        return new Intl.RelativeTimeFormat('en', { numeric: 'auto' }).format(value, abs < 5 ? 'second' : unit);
    }
}

/** Absolute date and time for a tooltip, such as "1 de dez. de 2026 14:30". */
export function absoluteTime(date: string | Date, locale: string): string {
    const d = new Date(date);
    if (Number.isNaN(d.getTime())) return '';
    try {
        return new Intl.DateTimeFormat(intlLocale(locale), { dateStyle: 'medium', timeStyle: 'short' }).format(d);
    } catch {
        return new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }).format(d);
    }
}

export function useDates(): { ago: (date: string | Date) => string; abs: (date: string | Date) => string } {
    const { locale } = useMessages();
    return useMemo(
        () => ({ ago: (date) => relativeTime(date, locale), abs: (date) => absoluteTime(date, locale) }),
        [locale]
    );
}
