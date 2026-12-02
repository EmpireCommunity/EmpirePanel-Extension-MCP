<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/**
 * Application API: GET servers. The API filters by name/description/uuid only, so `owner` and `node` are applied
 * here while scanning up to 20 pages of 100 servers.
 */
class AdminListAllServers extends AdminTool
{
    private const SCAN_PAGES = 20;

    public function name(): string
    {
        return 'admin_list_all_servers';
    }

    public function properties(): array
    {
        return [
            'search' => $this->pStr('search'),
            'name' => $this->pStr('name'),
            'owner' => $this->pStr('owner'),
            'node' => $this->pInt('node'),
            'page' => $this->pInt('page'),
        ];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $query = ['search' => $this->optText($ctx, $args, 'search', 100), 'filter[name]' => $this->optText($ctx, $args, 'name', 191), 'sort' => 'id'];
        $owner = isset($args['owner']) && $args['owner'] !== '' ? (int) $this->user($ctx, $args['owner'])['id'] : null;
        $node = isset($args['node']) ? $this->id($ctx, $args['node'], 'node') : null;
        $page = $this->optInt($ctx, $args, 'page', 1, 100000) ?? 1;
        $api = $ctx->application();

        if ($owner === null && $node === null) {
            $r = $api->get('servers', $query + ['per_page' => 50, 'page' => $page]);
            $lines = array_map(fn ($i): string => $this->serverLine($ctx, (array) ($i['attributes'] ?? [])), (array) ($r['data'] ?? []));

            return $lines === [] ? $this->out($ctx, 'none') : implode("\n", $lines)."\n".$this->pagination($ctx, $r);
        }

        $lines = [];
        $truncated = false;
        for ($p = 1; $p <= self::SCAN_PAGES; $p++) {
            $r = $api->get('servers', $query + ['per_page' => 100, 'page' => $p]);
            foreach ((array) ($r['data'] ?? []) as $i) {
                $a = (array) ($i['attributes'] ?? []);
                if (($owner !== null && (int) ($a['user'] ?? 0) !== $owner) || ($node !== null && (int) ($a['node'] ?? 0) !== $node)) {
                    continue;
                }
                $lines[] = $this->serverLine($ctx, $a);
            }
            if ($p >= (int) ($r['meta']['pagination']['total_pages'] ?? 1)) {
                break;
            }
            $truncated = $p === self::SCAN_PAGES;
        }
        if ($lines === []) {
            return $this->out($ctx, 'none');
        }

        return implode("\n", $lines).($truncated ? "\n".$this->out($ctx, 'truncated', ['pages' => self::SCAN_PAGES]) : '');
    }
}
