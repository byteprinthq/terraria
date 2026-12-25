<?php

declare(strict_types=1);

namespace Terraria;

/**
 * Whether the game of a server can read a world. A newer game writes the world in a newer format, and an older one then stops at the start
 * ("File is from a later version of Terraria", docs/facts.md). Said only where it is certain; where nobody knows, nothing is refused.
 */
final class Game
{
    /** The format that a release writes, only for releases that were seen (docs/facts.md), the oldest first. */
    private const array WRITES = ['1.4.4.9' => 279, '1.4.5.8' => 326, '1.4.6.2' => 329];

    /** The language in serverconfig.txt, or the number on the command line of tModLoader: is it another one than English? */
    public static function speaksAnother(?string $language): bool
    {
        return ! in_array($language, [null, '', 'en-US', '1'], true);
    }

    /** A game reads no newer format than the first seen release that is not older than it writes. */
    public static function tooNew(?string $game, int $format): bool
    {
        foreach (self::WRITES as $release => $writes) {
            if ($game !== null && version_compare($game, $release, '<=')) {
                return $format > $writes;
            }
        }

        return false;
    }

    /** @param array<string, mixed>|null $world what the file of the world says */
    public static function cannotRead(Place $place, ServerFiles $files, ?array $world): bool
    {
        // Every game read this format, so nobody has to be asked which game runs.
        if ($world === null || $world['version'] <= min(self::WRITES)) {
            return false;
        }

        return self::tooNew(self::of($place, $files), $world['version']);
    }

    /** The release of Terraria that runs here. */
    private static function of(Place $place, ServerFiles $files): ?string
    {
        if ($place->kind === Kind::Vanilla) {
            return Program::version($place, $files);
        }
        if ($place->kind === Kind::TModLoader) {
            return preg_match('/Starting tModLoader server (\d+(?:\.\d+)+)\+/', (string) $files->head('tModLoader-Logs/server.log', 4096), $part) === 1 ? $part[1] : null;
        }
        // TShock's files only say its own version; the list of releases says which game each one is for.
        $here = Program::version($place, $files);

        return array_find(Releases::all(Kind::TShock) ?? [], fn (array $one): bool => Program::same($one['version'], $here))['game'] ?? null;
    }
}
