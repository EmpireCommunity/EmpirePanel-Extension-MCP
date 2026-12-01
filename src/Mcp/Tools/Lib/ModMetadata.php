<?php

declare(strict_types=1);

namespace EmpireMcp\Mcp\Tools\Lib;

/**
 * Finds the mod/plugin descriptor files inside a jar and pulls the headline fields out of them. Nothing is executed
 * and nothing is parsed with a full TOML/YAML parser: small, bounded regular expressions over text cut to 64 KB.
 *
 * The list of descriptor files follows the MIT-licensed pandadevv "Panel MCP" extension (src/McpTools.php,
 * archiveListing); the field extraction is new.
 */
final class ModMetadata
{
    public const int MAX_DESCRIPTOR_BYTES = 65536;

    /** Descriptor path inside the archive => loader label. */
    public const array DESCRIPTORS = [
        'META-INF/neoforge.mods.toml' => 'NeoForge',
        'META-INF/mods.toml' => 'Forge',
        'fabric.mod.json' => 'Fabric',
        'quilt.mod.json' => 'Quilt',
        'plugin.yml' => 'Bukkit/Spigot/Paper',
        'paper-plugin.yml' => 'Paper',
        'bungee.yml' => 'BungeeCord',
        'velocity-plugin.json' => 'Velocity',
        'mcmod.info' => 'Forge (legacy)',
    ];

    /** @return string one line `key=value, ...` (empty when nothing could be read) */
    public static function summarize(string $descriptor, string $text): string
    {
        $text = mb_scrub($text);
        $pairs = match (true) {
            str_ends_with($descriptor, 'fabric.mod.json') => self::fabric($text),
            str_ends_with($descriptor, 'quilt.mod.json') => self::quilt($text),
            str_ends_with($descriptor, 'velocity-plugin.json') => self::json($text, ['id', 'name', 'version', 'main']),
            str_ends_with($descriptor, 'mcmod.info') => self::mcmod($text),
            str_ends_with($descriptor, '.toml') => self::toml($text),
            default => self::yaml($text),
        };

        $out = [];
        foreach ($pairs as $key => $value) {
            $value = is_array($value) ? implode('|', array_map('strval', array_slice($value, 0, 20))) : (string) $value;
            $value = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value));
            if ($value !== '') {
                $out[] = $key.'='.mb_substr($value, 0, 160);
            }
        }

        return implode(', ', $out);
    }

    /** @return array<string, mixed> */
    private static function decode(string $text): array
    {
        $data = json_decode($text, true, 32);

        return is_array($data) ? $data : [];
    }

    /** @return array<string, mixed> */
    private static function json(string $text, array $keys): array
    {
        $data = self::decode($text);
        $out = [];
        foreach ($keys as $k) {
            if (isset($data[$k]) && is_scalar($data[$k])) {
                $out[$k] = $data[$k];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function fabric(string $text): array
    {
        $d = self::decode($text);

        return [
            'id' => is_scalar($d['id'] ?? null) ? $d['id'] : '',
            'name' => is_scalar($d['name'] ?? null) ? $d['name'] : '',
            'version' => is_scalar($d['version'] ?? null) ? $d['version'] : '',
            'environment' => is_scalar($d['environment'] ?? null) ? $d['environment'] : '',
            'depends' => is_array($d['depends'] ?? null) ? array_keys($d['depends']) : [],
        ];
    }

    /** @return array<string, mixed> */
    private static function quilt(string $text): array
    {
        $q = self::decode($text)['quilt_loader'] ?? [];
        $q = is_array($q) ? $q : [];
        $meta = is_array($q['metadata'] ?? null) ? $q['metadata'] : [];
        $depends = [];
        foreach (is_array($q['depends'] ?? null) ? $q['depends'] : [] as $dep) {
            $id = is_array($dep) ? ($dep['id'] ?? '') : $dep;
            if (is_string($id) && $id !== '') {
                $depends[] = $id;
            }
        }

        return [
            'id' => is_scalar($q['id'] ?? null) ? $q['id'] : '',
            'name' => is_scalar($meta['name'] ?? null) ? $meta['name'] : '',
            'version' => is_scalar($q['version'] ?? null) ? $q['version'] : '',
            'depends' => $depends,
        ];
    }

    /** @return array<string, mixed> */
    private static function mcmod(string $text): array
    {
        $d = self::decode($text);
        $first = isset($d['modList'][0]) ? $d['modList'][0] : ($d[0] ?? []);
        $first = is_array($first) ? $first : [];
        $out = [];
        foreach (['modid', 'name', 'version', 'mcversion'] as $k) {
            if (isset($first[$k]) && is_scalar($first[$k])) {
                $out[$k] = $first[$k];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function toml(string $text): array
    {
        $out = [];
        if (preg_match('/^\s*loaderVersion\s*=\s*"([^"\r\n]{1,80})"/m', $text, $m) === 1) {
            $out['loaderVersion'] = $m[1];
        }
        if (preg_match('/^\s*license\s*=\s*"([^"\r\n]{1,80})"/m', $text, $m) === 1) {
            $out['license'] = $m[1];
        }
        // Only the [[mods]] tables: the fields of the first one, and every modId of the file for the list.
        if (preg_match('/\[\[mods\]\](.{0,4000})/s', $text, $m) === 1) {
            foreach (['modId', 'version', 'displayName'] as $k) {
                if (preg_match('/^\s*'.$k.'\s*=\s*"([^"\r\n]{1,120})"/m', $m[1], $f) === 1) {
                    $out[$k] = $f[1];
                }
            }
        }
        if (preg_match_all('/^\s*modId\s*=\s*"([^"\r\n]{1,80})"/m', $text, $all) > 0) {
            $out['all_modIds'] = array_values(array_unique($all[1]));
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function yaml(string $text): array
    {
        $out = [];
        foreach (['name', 'version', 'main', 'api-version', 'author', 'authors', 'depend', 'softdepend', 'description'] as $k) {
            if (preg_match('/^'.preg_quote($k, '/').':[ \t]*(.{1,200})$/mi', $text, $m) === 1) {
                $out[$k] = trim($m[1], " \t\"'");
            }
        }

        return $out;
    }
}
