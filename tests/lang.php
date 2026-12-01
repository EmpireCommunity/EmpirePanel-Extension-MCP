<?php

/*
 * Translation consistency (no Laravel needed):
 *   1. every group (errors, tools, oauth, messages) has the same key set in `en` and `pt_BR`;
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
foreach (['errors', 'tools', 'oauth', 'messages'] as $group) {
    $en = flatten(require "$root/resources/lang/en/$group.php");
    $pt = flatten(require "$root/resources/lang/pt_BR/$group.php");
    $checks++;
    foreach (array_diff_key($en, $pt) as $k => $_) {
        fail("$group: key '$k' is missing in pt_BR");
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

$messages = $all['messages'];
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
