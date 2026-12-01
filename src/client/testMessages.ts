import type { QueryClient } from '@tanstack/react-query';
import { keys } from './api';
import { FALLBACK_MESSAGES } from './messages';
import type { MessagesResponse } from './api';

/**
 * Test helper: a fake `GET /messages` whose every string is its own key, so specs can match on keys
 * (`vi.mock('./api', ... getMessages: identityMessages)`).
 */
export async function identityMessages(): Promise<MessagesResponse> {
    return { locale: 'test', messages: Object.fromEntries(Object.keys(FALLBACK_MESSAGES).map((key) => [key, key])) };
}

/** Test helper: puts the identity messages in the query cache so the first render already has them. */
export async function preloadIdentityMessages(queryClient: QueryClient): Promise<void> {
    await queryClient.prefetchQuery({ queryKey: keys.messages, queryFn: identityMessages });
}
