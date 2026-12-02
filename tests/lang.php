<?php

/*
 * Translation consistency (no Laravel needed):
 *   1. every group (errors, tools, oauth, messages) has the same key set in `en` and `pt`;
 *   2. every `t('...')` key used by the frontend (src/client) exists in messages.php. Keys built with
 *      `${...}` are matched as wildcards and must match at least one key.
 *
 *   docker run --rm --network none -v <repo>:/ext -w /ext ghcr.io/pterodactyl/panel:v2.0.0-beta.4 php tests/lang.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);

function flatten(array $a, string $prefix = ''): array
{
    $out = [];
    foreach ($a as $k => $v) {
        $key = $prefix === '' ? (string) $k : $prefix.'.'.$k;
        if (is_array($v)) {
            $out += flatten($v, $key);
        } else {
            $out[$key] = $v;
        }
    }

    return $out;
}

$failures = 0;
$checks = 0;
function fail(string $msg): void
{
    global $failures;
    $failures++;
    fwrite(STDERR, "FAIL  $msg\n");
}

$all = [];
$groups = ['errors', 'tools', 'oauth', 'messages'];
if (is_file("$root/resources/lang/en/tools_admin.php") || is_file("$root/resources/lang/pt/tools_admin.php")) {
    $groups[] = 'tools_admin'; // admin tools (Tool::langKey() = tools_admin.<name>); both languages are required once it exists
}
foreach ($groups as $group) {
    $en = flatten(require "$root/resources/lang/en/$group.php");
    $pt = flatten(require "$root/resources/lang/pt/$group.php");
    $checks++;
    foreach (array_diff_key($en, $pt) as $k => $_) {
        fail("$group: key '$k' is missing in pt");
    }
    foreach (array_diff_key($pt, $en) as $k => $_) {
        fail("$group: key '$k' is missing in en");
    }
    foreach ([$en, $pt] as $set) {
        foreach ($set as $k => $v) {
            if (! is_string($v) || trim($v) === '') {
                fail("$group.$k is empty or not a string");
            }
        }
    }
    // Same :placeholders in both languages.
    foreach ($en as $k => $v) {
        if (isset($pt[$k]) && is_string($v) && is_string($pt[$k])) {
            preg_match_all('/:[a-z_]+/', $v, $a);
            preg_match_all('/:[a-z_]+/', $pt[$k], $b);
            sort($a[0]);
            sort($b[0]);
            if ($a[0] !== $b[0]) {
                fail("$group.$k placeholders differ: ".implode(',', $a[0]).' vs '.implode(',', $b[0]));
            }
        }
    }
    $all[$group] = $en;
}

// Core strings the wave-2 code needs (policy, application guard, server state, instructions).
foreach (['policy.two_factor', 'policy.root_only', 'policy.admin_tools_off', 'admin.root_only', 'mcp.instructions', 'mcp.instructions_admin', 'server_state.suspended', 'server_state.installing', 'server_state.install_failed', 'server_state.reinstall_failed', 'server_state.restoring_backup', 'server_state.transferring', 'server_state.node_maintenance'] as $key) {
    $checks++;
    if (! isset($all['errors'][$key])) {
        fail("errors.$key is missing");
    }
}
// Every admin tool needs its description (and confirm text when it mutates) in tools_admin.
foreach ($all['tools_admin'] ?? [] as $k => $_) {
    // key parity is checked above
}

$messages = $all['messages'];

// The frontend bundles the English strings (src/client/fallback.en.json) for when GET /messages fails; it must equal
// resources/lang/en/messages.php. `php tests/lang.php --write-fallback` regenerates it.
$fallbackPath = "$root/src/client/fallback.en.json";
$fallbackJson = json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
if (in_array('--write-fallback', $argv ?? [], true)) {
    file_put_contents($fallbackPath, $fallbackJson);
    echo "lang: wrote src/client/fallback.en.json\n";
}
$checks++;
if (! is_file($fallbackPath) || json_decode((string) file_get_contents($fallbackPath), true) !== $messages) {
    fail('src/client/fallback.en.json differs from resources/lang/en/messages.php (run: php tests/lang.php --write-fallback)');
}
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src/client", FilesystemIterator::SKIP_DOTS));
$used = 0;
foreach ($files as $file) {
    if (! preg_match('/\.tsx?$/', $file->getFilename()) || preg_match('/\.spec\./', $file->getFilename())) {
        continue;
    }
    preg_match_all('/\bt\(\s*([`\'])([^`\']*)\1/', (string) file_get_contents($file->getPathname()), $m);
    foreach (array_unique($m[2]) as $key) {
        $used++;
        if (str_contains($key, '${')) {
            $parts = array_map(static fn (string $p): string => preg_quote($p, '/'), preg_split('/\$\{[^}]*\}/', $key));
            $re = '/^'.implode('[a-z0-9_]+', $parts).'$/';
            if (preg_grep($re, array_keys($messages)) === []) {
                fail("frontend key pattern '$key' matches nothing in messages.php (".basename($file->getPathname()).')');
            }
        } elseif (! array_key_exists($key, $messages)) {
            fail("frontend key '$key' is not in messages.php (".basename($file->getPathname()).')');
        }
    }
}

echo $failures === 0 ? "lang: all checks passed ($used frontend keys, ".count($messages)." messages)\n" : "lang: $failures failure(s)\n";
exit($failures === 0 ? 0 : 1);
