<?php

declare(strict_types=1);

namespace EmpireMcp\Support;

use Illuminate\Http\Request;
use Pterodactyl\Models\ActivityLog;

/**
 * Marks panel activity-log entries that an MCP tool caused (the "via MCP" tag). The idea (a model listener that tags
 * entries instead of writing a second log line) is adapted from izuna's `Panel/ActivityTag.php`; see THIRD_PARTY_NOTICES.md.
 *
 * The extension calls the panel's own Client API over loopback (so permissions and the activity log apply). Each such
 * request carries three headers:
 *
 *   X-Empire-Mcp: 1
 *   X-Empire-Mcp-Connection: <connection id, 0 = none>
 *   X-Empire-Mcp-Signature: HMAC-SHA256 (APP_KEY) over the connection id and the SHA-256 of the Bearer key
 *
 * A listener on `ActivityLog::creating` adds the property `via: "mcp"` to every entry created while serving a request
 * whose signature verifies. The signature means no other client can make its actions look like MCP actions (it could
 * only ever add that one harmless property, but the log should not lie). Nothing else is read from the headers.
 */
final class ActivityTag
{
    public const string HEADER = 'X-Empire-Mcp';

    public const string HEADER_CONNECTION = 'X-Empire-Mcp-Connection';

    public const string HEADER_SIGNATURE = 'X-Empire-Mcp-Signature';

    private static bool $listening = false;

    /**
     * Headers for one loopback request made with $apiKey.
     *
     * @return array<string, string>
     */
    public static function headers(string $apiKey, ?int $connectionId): array
    {
        $connection = max(0, (int) $connectionId);
        $headers = [self::HEADER => '1', self::HEADER_CONNECTION => (string) $connection];
        $signature = self::sign($apiKey, $connection);
        if ($signature !== '') {
            $headers[self::HEADER_SIGNATURE] = $signature;
        }

        return $headers;
    }

    /** The signature for a key and connection, or '' when the panel has no APP_KEY (nothing can be verified then). */
    public static function sign(string $apiKey, int $connectionId): string
    {
        $secret = (string) config('app.key');
        if ($secret === '' || $apiKey === '') {
            return '';
        }

        return hash_hmac('sha256', 'empire-mcp-activity|'.$connectionId.'|'.hash('sha256', $apiKey), $secret);
    }

    /**
     * The properties to add to activity entries created while serving $request: `['via' => 'mcp']` when the request
     * carries a valid tag, otherwise `[]`.
     *
     * @return array<string, string>
     */
    public static function properties(?Request $request): array
    {
        if ($request === null || $request->headers->get(self::HEADER) !== '1') {
            return [];
        }
        $connection = (string) $request->headers->get(self::HEADER_CONNECTION, '');
        $given = (string) $request->headers->get(self::HEADER_SIGNATURE, '');
        $key = (string) $request->bearerToken();
        if (preg_match('/^\d{1,18}$/', $connection) !== 1 || $given === '' || $key === '') {
            return [];
        }
        $expected = self::sign($key, (int) $connection);

        return $expected !== '' && hash_equals($expected, $given) ? ['via' => 'mcp'] : [];
    }

    /** Register the model listener (once per process). Safe to call from the provider's boot(). */
    public static function listen(): void
    {
        if (self::$listening) {
            return;
        }
        self::$listening = true;

        ActivityLog::creating(static function (ActivityLog $log): void {
            $request = app()->bound('request') ? app('request') : null;
            $tag = self::properties($request instanceof Request ? $request : null);
            if ($tag === []) {
                return;
            }
            $properties = $log->properties;
            $log->properties = ($properties instanceof \Illuminate\Support\Collection ? $properties : collect($properties ?? []))->merge($tag);
        });
    }
}
