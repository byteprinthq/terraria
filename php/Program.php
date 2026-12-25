<?php

declare(strict_types=1);

namespace Terraria;

/** Which version lies on the server, read from its own files, and which files belong to the program and not to the person. */
final class Program
{
    public const string ARRIVAL = ServerFiles::OURS.'/new';

    /** Never touched by another version: what people made or set. */
    private const array THEIRS = ['serverconfig.txt', 'banlist.txt', 'saves', 'mods', 'Mods', 'tshock', 'Worlds', '.local', '.net', 'favorites.json', 'tModLoader-Logs', 'ServerLog.txt'];

    public static function version(Place $place, ServerFiles $files): ?string
    {
        [$file, $sign] = match ($place->kind) {
            Kind::Vanilla => ['changelog.txt', '/^\W*Version (\d+(?:\.\d+)+)/i'],
            Kind::TShock => ['ServerPlugins/TShockAPI.deps.json', '#"TShockAPI/(\d+(?:\.\d+)+)"#'],
            Kind::TModLoader => ['tModLoader-Logs/server.log', '/Starting tModLoader server [\d.]+\+(\d+(?:\.\d+)+)/'],
        };

        $version = preg_match($sign, (string) $files->head($file, 4096), $part) === 1 ? $part[1] : null;
        if ($place->kind === Kind::TModLoader) {
            // Its files do not say which version they are, only the log of the last start does. A version put in after that start counts.
            $last = Change::query()->where('server_id', $place->server->id)->whereIn('state', ['done', 'undone'])->latest('id')->first();
            $started = strtotime($files->in('tModLoader-Logs')['server.log']['changed'] ?? '') ?: 0;
            if ($last !== null && $last->beat > $started) {
                return ltrim((string) ($last->state === 'done' ? $last->version : $last->was), 'v') ?: null;
            }
        }

        return $version;
    }

    /** "v6.2.1" and "6.2.1.0" are the same. */
    public static function same(?string $a, ?string $b): bool
    {
        $plain = fn (string $version): string => (string) preg_replace('/(?:\.0)+$/', '', ltrim($version, 'vV'));

        return $a !== null && $b !== null && $plain($a) === $plain($b);
    }

    public static function newer(?string $there, ?string $here): bool
    {
        return $there !== null && $here !== null && ! self::same($there, $here) && version_compare(ltrim($there, 'vV'), ltrim($here, 'vV'), '>');
    }

    /** The one file without which it is not this program. */
    public static function main(Kind $kind): string
    {
        return ['vanilla' => 'TerrariaServer.bin.x86_64', 'tshock' => 'TShock.Server', 'tmodloader' => 'tModLoader.dll'][$kind->value];
    }

    /** What the package holds beside the server: only for a computer with a screen. */
    public static function needless(string $name): bool
    {
        return preg_match('/\.(?:zip|tar|bat|sh)$|^(?:DedicatedServerUtils|LaunchUtils|PlatformVariantLibs|tModPorter|RecentGitHubCommits\.txt|serverconfig\.txt)$/i', $name) === 1;
    }

    public static function theirs(string $name): bool
    {
        return in_array($name, self::THEIRS, true) || str_starts_with($name, '.') || preg_match('/\.t?wld(\.bak\d*)?$/i', $name) === 1;
    }
}
