<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * One row per `tools/call` (SPEC §6.5). Never stores arguments or file contents.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $connection_id
 * @property string $tool
 * @property string|null $server
 * @property bool $success
 * @property string|null $error
 * @property \Illuminate\Support\Carbon $created_at
 */
class Audit extends Model
{
    public $timestamps = false;

    protected $table = 'ext_empire_mcp_audit';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'connection_id' => 'integer',
            'success' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** Write one audit row. A failing audit write never breaks the tool call. */
    public static function record(int $userId, ?int $connectionId, string $tool, ?string $server, bool $success, ?string $error = null): void
    {
        try {
            static::query()->create([
                'user_id' => $userId,
                'connection_id' => $connectionId,
                'tool' => mb_substr($tool, 0, 64),
                'server' => $server !== null ? substr($server, 0, 8) : null,
                'success' => $success,
                'error' => $error !== null ? mb_substr($error, 0, 255) : null,
                'created_at' => now(),
            ]);

            if (random_int(1, 100) === 1) {
                static::prune();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Delete rows older than `audit_retention_days`. @return int rows deleted */
    public static function prune(?int $days = null): int
    {
        $days ??= app(Settings::class)->int('audit_retention_days');

        return static::query()->where('created_at', '<', now()->subDays(max(1, $days)))->delete();
    }
}
