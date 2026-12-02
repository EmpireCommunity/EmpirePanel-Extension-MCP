<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\Support\Info;
use EmpireMcp\Support\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;

/**
 * Client API: `GET /api/client/extensions/empire-mcp/messages` — the frontend strings (`messages` lang group) for the
 * signed-in user's language, merged over English and flattened to dotted keys (`account.title`).
 *
 * The panel's own extension translation loader is not used: Pterodactyl v2.0.0-beta.4 asks for several locales at
 * once (`locale=pt+en`) and rejects that with a redirect, so non-English users would see raw keys (docs/SPEC.md §8).
 */
class AccountMessagesController extends ClientApiController
{
    public function index(Request $request): JsonResponse|Response
    {
        $user = $this->authenticatedUser($request);
        $locale = Locale::resolve($user->language);

        $messages = $this->group(Locale::FALLBACK);
        if ($locale !== Locale::FALLBACK) {
            $messages = array_replace($messages, $this->group($locale));
        }

        $body = ['locale' => $locale, 'messages' => $messages];
        $etag = '"'.sha1((string) json_encode($body, JSON_UNESCAPED_UNICODE)).'"';
        $headers = ['Cache-Control' => 'private, max-age=300', 'ETag' => $etag, 'Vary' => 'Cookie, Authorization'];

        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return new Response('', 304, $headers);
        }

        return new JsonResponse($body, 200, $headers);
    }

    /** @return array<string, string> */
    private function group(string $locale): array
    {
        $lines = app('translator')->getLoader()->load($locale, 'messages', Info::NAMESPACE);

        return $this->flatten($lines);
    }

    /** @return array<string, string> */
    private function flatten(array $lines, string $prefix = ''): array
    {
        $out = [];
        foreach ($lines as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $out += $this->flatten($value, $path);
            } elseif (is_string($value)) {
                $out[$path] = $value;
            }
        }

        return $out;
    }
}
