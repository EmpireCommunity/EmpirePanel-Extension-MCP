<?php

/*
 * Checks that every `Pterodactyl\...` class, interface, trait or enum this extension names still exists in a panel
 * checkout, so an upstream rename or removal fails CI instead of a live MCP call. Pure text scan, no panel boot.
 *
 *   php scripts/upstream-classes.php /path/to/panel      (the folder that contains `app/`)
 *
 * Exit code 0 = all found, 1 = something is missing, 2 = usage error.
 *
 * Adapted from tests/upstream-classes.php of jackh54/pterodactyl-panel-mcp (MIT); see THIRD_PARTY_NOTICES.md.
 */

declare(strict_types=1);

$panel = rtrim(str_replace('\\', '/', $argv[1] ?? ''), '/');
if ($panel === '' || ! is_dir("{$panel}/app")) {
    fwrite(STDERR, "usage: php scripts/upstream-classes.php <panel checkout>\n");
    exit(2);
}

$root = dirname(__DIR__);
$names = [];
foreach (['src', 'routes', 'database', 'resources', 'tests'] as $dir) {
    if (! is_dir("{$root}/{$dir}")) {
        continue;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! str_ends_with($file->getFilename(), '.php')) {
            continue;
        }
        // "use Pterodactyl\X\Y;", "\Pterodactyl\X\Y::class" and 'Pterodactyl\\X\\Y' written in strings.
        preg_match_all('/Pterodactyl(?:\\\\{1,2}[A-Za-z_][A-Za-z0-9_]*)+/', (string) file_get_contents($file->getPathname()), $m);
        foreach ($m[0] as $name) {
            $names[(string) preg_replace('/\\\\+/', '\\', $name)][] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        }
    }
}

$missing = [];
foreach ($names as $name => $where) {
    $path = "{$panel}/app/".str_replace('\\', '/', substr($name, strlen('Pterodactyl\\')));
    // A namespace prefix (for example in a comment) is a folder, not a file.
    if (is_file("{$path}.php") || is_dir($path)) {
        continue;
    }
    $missing[] = "{$name}  (".implode(', ', array_unique($where)).')';
}

echo count($names)." Pterodactyl names checked against {$panel}\n";
if ($missing !== []) {
    echo "Missing upstream:\n  ".implode("\n  ", $missing)."\n";
    exit(1);
}
