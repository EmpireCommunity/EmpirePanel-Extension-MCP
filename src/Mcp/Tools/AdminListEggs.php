<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;

/** Application API: GET eggs (v2 has tags instead of nests). Scripts and egg configs are never shown. */
class AdminListEggs extends AdminTool
{
    public function name(): string
    {
        return 'admin_list_eggs';
    }

    public function properties(): array
    {
        return [
            'tag' => $this->pStr('tag'),
            'search' => $this->pStr('search'),
            'variables' => $this->pBool('variables'),
            'page' => $this->pInt('page'),
        ];
    }

    public function handle(array $args, ToolContext $ctx): string
    {
        $tag = $this->optText($ctx, $args, 'tag', 100);
        if ($tag !== null && preg_match('/^[A-Za-z0-9_,\-]+$/', $tag) !== 1) {
            throw $this->err($ctx, 'tag');
        }
        $search = $this->optText($ctx, $args, 'search', 100);
        $vars = $this->optBool($args, 'variables') === true;
        $page = $this->optInt($ctx, $args, 'page', 1, 100000) ?? 1;

        $r = $ctx->application()->get('eggs', [
            'filter[tag]' => $tag,
            'filter[name]' => $search,
            'include' => $vars ? 'tags,variables' : 'tags',
            'per_page' => $vars ? 25 : 100,
            'page' => $page,
            'sort' => 'name',
        ]);
        $items = (array) ($r['data'] ?? []);
        if ($items === []) {
            return $this->out($ctx, 'none');
        }

        $lines = [];
        foreach ($items as $item) {
            $e = $item['attributes'] ?? [];
            $tags = [];
            foreach ((array) ($e['relationships']['tags']['data'] ?? []) as $t) {
                $tags[] = (string) ($t['attributes']['slug'] ?? '');
            }
            $images = [];
            foreach ((array) ($e['docker_images'] ?? []) as $label => $img) {
                $images[] = (is_string($label) ? $label.' = ' : '').$img;
            }
            $lines[] = $this->out($ctx, 'line', [
                'id' => $e['id'] ?? '-',
                'name' => $e['name'] ?? '-',
                'tags' => implode(', ', array_filter($tags)) ?: '-',
            ]);
            $lines[] = '  '.$this->out($ctx, 'images', ['v' => implode('; ', $images) ?: '-']);
            $lines[] = '  '.$this->out($ctx, 'startup', ['v' => (string) ($e['startup'] ?? '-')]);
            if ($vars) {
                foreach ((array) ($e['relationships']['variables']['data'] ?? []) as $v) {
                    $a = $v['attributes'] ?? [];
                    $lines[] = '  - '.$this->out($ctx, 'variable', [
                        'env' => $a['env_variable'] ?? '-',
                        'default' => ($a['default_value'] ?? '') === '' ? '-' : (string) $a['default_value'],
                        'rules' => (string) ($a['rules'] ?? ''),
                    ]);
                }
            }
        }

        return trim(implode("\n", $lines)."\n".$this->pagination($ctx, $r));
    }
}
