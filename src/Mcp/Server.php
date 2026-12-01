<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp;

use EmpireMcp\Support\Info;
use EmpireMcp\Support\Locale;
use EmpireMcp\Support\Settings;
use Throwable;

/**
 * The JSON-RPC 2.0 dispatcher of the MCP endpoint (SPEC §6.3). Stateless: every request carries its own
 * credentials, so there are no MCP sessions.
 */
class Server
{
    public const array PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26'];

    /** Tool output above this many bytes is cut. */
    private const int MAX_OUTPUT_BYTES = 1048576;

    public function __construct(
        private readonly Settings $settings,
        private readonly ToolRegistry $tools,
    ) {}

    /**
     * Handle one JSON-RPC message.
     *
     * @return array<string, mixed>|null the response, or null for notifications
     */
    public function handle(mixed $message, McpSession $session): ?array
    {
        if (! is_array($message) || array_is_list($message)) {
            return JsonRpc::error(null, JsonRpc::INVALID_REQUEST, 'Invalid Request');
        }

        $isRequest = array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        $method = $message['method'] ?? null;

        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($method) || ($isRequest && ! is_string($id) && ! is_int($id))) {
            return JsonRpc::error(is_string($id) || is_int($id) ? $id : null, JsonRpc::INVALID_REQUEST, 'Invalid Request');
        }

        $params = $message['params'] ?? [];
        if (! is_array($params)) {
            return $isRequest ? JsonRpc::error($id, JsonRpc::INVALID_PARAMS, 'Invalid params') : null;
        }

        if (! $isRequest) {
            return null; // notifications (notifications/initialized, notifications/cancelled, ...)
        }

        try {
            $result = match ($method) {
                'initialize' => $this->initialize($params, $session),
                'ping' => new \stdClass,
                'tools/list' => ['tools' => $this->tools->definitionsFor($session->policy)],
                'tools/call' => $this->callTool($params, $session),
                default => throw new RpcException(JsonRpc::METHOD_NOT_FOUND, 'Method not found: '.mb_substr($method, 0, 100)),
            };
        } catch (RpcException $e) {
            return JsonRpc::error($id, $e->rpcCode, $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return JsonRpc::error($id, JsonRpc::INTERNAL_ERROR, 'Internal error');
        }

        return JsonRpc::result($id, $result);
    }

    private function initialize(array $params, McpSession $session): array
    {
        $requested = $params['protocolVersion'] ?? null;
        $instructions = Locale::t('mcp.instructions', [
            'server_name' => $this->settings->string('server_name'),
            'begin' => Locale::t('mcp.untrusted_begin', [], $session->locale),
            'end' => Locale::t('mcp.untrusted_end', [], $session->locale),
        ], $session->locale);
        if ($session->policy->adminToolsAvailable() && $session->policy->allowsGroup(Settings::ADMIN_GROUP)) {
            $instructions .= "\n\n".Locale::t('mcp.instructions_admin', [], $session->locale);
        }
        $extra = trim($this->settings->string('extra_instructions'));
        if ($extra !== '') {
            $instructions .= "\n\n".$extra;
        }

        return [
            'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => $this->settings->string('server_name'), 'version' => Info::version()],
            'instructions' => $instructions,
        ];
    }

    private function callTool(array $params, McpSession $session): array
    {
        $name = $params['name'] ?? null;
        if (! is_string($name) || $name === '') {
            throw new RpcException(JsonRpc::INVALID_PARAMS, 'Missing tool name');
        }
        $tool = $this->tools->get($name);
        if ($tool === null) {
            throw new RpcException(JsonRpc::INVALID_PARAMS, Locale::t('mcp.tool_unknown', ['name' => mb_substr($name, 0, 100)], $session->locale));
        }

        $policy = $session->policy;
        $locale = $session->locale;
        $serverId = null;

        try {
            // 1. global switch, access mode, user switch, group, level (re-checked on every call).
            $denied = $policy->denial() ?? $policy->toolDenial($tool);
            if ($denied !== null) {
                throw new ToolException($denied);
            }

            // 2. arguments and server allow-list.
            $args = $params['arguments'] ?? [];
            if (! is_array($args) || ($args !== [] && array_is_list($args))) {
                throw new ToolException(Locale::t('mcp.bad_arguments', [], $locale));
            }
            if ($tool->usesServer()) {
                $serverId = $this->serverId($args['server'] ?? null, $session);
            }

            // 3. rate limit.
            $retry = $policy->hit();
            if ($retry !== null) {
                throw new ToolException($policy->rateLimitedMessage($retry));
            }
        } catch (ToolException $e) {
            Audit::record($session->user->id, $session->connectionId, $name, $serverId, false, $e->getMessage());

            return JsonRpc::text($e->getMessage(), true);
        }

        // 4. confirmation handshake: not audited, nothing was attempted.
        if ($tool->mutates() && ($args['confirm'] ?? null) !== true) {
            $summary = $this->tools->confirmSummary($tool, $args, $locale);

            return JsonRpc::text(Locale::t('mcp.confirm_required', ['summary' => $summary], $locale), true);
        }

        // 5. run.
        try {
            $ctx = new ToolContext(
                PanelClient::for($session->apiKey, $this->settings, $locale, $session->connectionId),
                $policy,
                $locale,
                $serverId,
                $this->settings->limits(),
                $session->user,
            );
            $text = (string) $this->tools->withLocale($locale, fn () => $tool->handle($args, $ctx));
            Audit::record($session->user->id, $session->connectionId, $name, $serverId, true);
        } catch (ToolException $e) {
            Audit::record($session->user->id, $session->connectionId, $name, $serverId, false, $e->getMessage());

            return JsonRpc::text($e->getMessage(), true);
        } catch (Throwable $e) {
            // Never expose internals or echo arguments; the exception class and message go to the panel log only.
            report($e);
            Audit::record($session->user->id, $session->connectionId, $name, $serverId, false, 'internal error');

            return JsonRpc::text(Locale::t('mcp.unexpected', [], $locale), true);
        }

        if (strlen($text) > self::MAX_OUTPUT_BYTES) {
            $text = mb_strcut($text, 0, self::MAX_OUTPUT_BYTES)."\n".Locale::t('mcp.truncated', [], $locale);
        }

        return JsonRpc::text($text);
    }

    /** Validate the "server" argument (8-character short ID or a full UUID) and check the allow-list. */
    private function serverId(mixed $value, McpSession $session): string
    {
        $locale = $session->locale;
        if ($value === null || $value === '') {
            throw new ToolException(Locale::t('mcp.server_required', [], $locale));
        }

        $s = is_string($value) ? strtolower(trim($value)) : '';
        if (preg_match('/^([a-f0-9]{8}|[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})$/', $s) !== 1) {
            throw new ToolException(Locale::t('mcp.server_invalid', [], $locale));
        }
        $id = substr($s, 0, 8);

        $denied = $session->policy->serverDenial($id);
        if ($denied !== null) {
            throw new ToolException($denied);
        }

        return $id;
    }
}
