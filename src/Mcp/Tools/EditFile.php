<?php

namespace EmpireMcp\Mcp\Tools;

use EmpireMcp\Mcp\ToolContext;
use EmpireMcp\Mcp\Tools\Lib\LibException;
use EmpireMcp\Mcp\Tools\Lib\TextEdits;

/**
 * Exact search-and-replace edits on a server text file, all or nothing, with optional optimistic concurrency.
 * Ported from the MIT-licensed "MCP for AI Assistants" extension (izuna), src/Tools/Files/EditFile.php (the flow:
 * read, compare sha256, apply edits in order, write only when something changed) and src/Support/TextEdits.php.
 */
class EditFile extends BaseTool
{
    private const MAX_EDITS = 50;

    public function name(): string { return 'edit_file'; }
    public function group(): string { return 'files'; }
    public function level(): string { return 'standard'; }
    public function mutates(): bool { return true; }
    public function properties(): array
    {
        return [
            'file' => $this->pStr('file'),
            'edits' => $this->pObjects('edits', [
                'type' => 'object',
                'properties' => [
                    'old_text' => ['type' => 'string', 'description' => (string) trans('ext-empire-mcp::' . $this->langKey() . '.params.old_text')],
                    'new_text' => ['type' => 'string', 'description' => (string) trans('ext-empire-mcp::' . $this->langKey() . '.params.new_text')],
                    'replace_all' => ['type' => 'boolean', 'description' => (string) trans('ext-empire-mcp::' . $this->langKey() . '.params.replace_all')],
                ],
                'required' => ['old_text', 'new_text'],
                'additionalProperties' => false,
            ]),
            'expected_sha256' => $this->pStr('expected_sha256'),
        ];
    }
    public function required(): array { return ['file', 'edits']; }

    public function handle(array $args, ToolContext $ctx): string
    {
        $ctx->ensureServerReady();
        $file = $this->vFile($ctx, $args['file'] ?? null);
        if (str_ends_with($file, '/')) {
            throw $this->fail($ctx, 'not_a_file');
        }
        $edits = $this->edits($ctx, $args['edits'] ?? null);
        $expected = $this->vSha($ctx, $args['expected_sha256'] ?? null);
        $max = (int) $this->limit($ctx, 'write_bytes', 512 * 1024);

        $current = $this->fetchFile($ctx, $file);
        if (strlen($current) > $max) {
            throw $this->fail($ctx, 'too_big', ['kb' => (int) floor($max / 1024)]);
        }
        if (! $this->isText($current)) {
            throw $this->fail($ctx, 'not_text');
        }
        $sha = hash('sha256', $current);
        if ($expected !== null && $expected !== $sha) {
            throw $this->fail($ctx, 'sha_mismatch', ['file' => $file, 'sha' => $sha]);
        }

        try {
            $result = TextEdits::apply($current, $edits);
        } catch (LibException $e) {
            throw $this->libError($ctx, $e);
        }
        if (strlen($result['text']) > $max) {
            throw $this->fail($ctx, 'too_big', ['kb' => (int) floor($max / 1024)]);
        }
        if ($result['text'] !== $current) {
            $ctx->api->post($this->sv($ctx) . '/files/write', ['file' => $file], null, $result['text']);
        }

        return $this->out($ctx, 'done', [
            'file' => $file,
            'count' => $result['replacements'],
            'bytes' => strlen($result['text']),
            'sha' => hash('sha256', $result['text']),
        ]);
    }

    /** @return list<array{old_text: string, new_text: string, replace_all: bool}> */
    private function edits(ToolContext $ctx, mixed $raw): array
    {
        if (! is_array($raw) || ! array_is_list($raw) || $raw === [] || count($raw) > self::MAX_EDITS) {
            throw $this->fail($ctx, 'edits_count', ['max' => self::MAX_EDITS]);
        }
        $out = [];
        foreach ($raw as $edit) {
            if (! is_array($edit) || ! is_string($edit['old_text'] ?? null) || ! is_string($edit['new_text'] ?? null)
                || (isset($edit['replace_all']) && ! is_bool($edit['replace_all']))) {
                throw $this->fail($ctx, 'edits_shape');
            }
            $out[] = ['old_text' => $edit['old_text'], 'new_text' => $edit['new_text'], 'replace_all' => ($edit['replace_all'] ?? false) === true];
        }

        return $out;
    }
}
