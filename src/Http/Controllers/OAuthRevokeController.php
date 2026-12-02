<?php

declare(strict_types=1);

namespace EmpireMcp\Http\Controllers;

use EmpireMcp\OAuth\ConnectionManager;
use EmpireMcp\OAuth\RespondsWithOAuth;
use EmpireMcp\OAuth\TokenService;
use EmpireMcp\OAuth\Tokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * RFC 7009 token revocation. Revoking an access token invalidates only that token; revoking a
 * refresh token disconnects the agent (the whole connection and its panel API key). Unknown tokens
 * still answer 200, as the RFC requires.
 */
final class OAuthRevokeController extends Controller
{
    use RespondsWithOAuth;

    public function __invoke(Request $request): JsonResponse
    {
        if (($limited = $this->throttled($request, 'revoke', 60)) !== null) {
            return $limited;
        }

        $input = $this->oauthInput($request);
        $token = is_string($input['token'] ?? null) ? $input['token'] : '';
        $clientId = is_string($input['client_id'] ?? null) ? $input['client_id'] : '';

        if ($token !== '' && strlen($token) <= 200) {
            $row = DB::table(TokenService::TABLE.' as t')
                ->join(ConnectionManager::TABLE.' as c', 'c.id', '=', 't.connection_id')
                ->where('t.token_hash', Tokens::hash($token))
                ->first(['t.id', 't.type', 't.connection_id', 'c.client_id']);

            // A client may only revoke its own tokens (when it says who it is).
            if ($row !== null && ($clientId === '' || $clientId === $row->client_id)) {
                if ($row->type === 'refresh') {
                    ConnectionManager::revoke((int) $row->connection_id);
                } else {
                    DB::table(TokenService::TABLE)->where('id', $row->id)->update(['revoked_at' => now()]);
                }
            }
        }

        return $this->oauthJson((object) []);
    }
}
