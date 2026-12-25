<?php

declare(strict_types=1);

namespace Terraria;

/** Who is in the game, out of what the console says. The addresses that some servers print beside the names are left out here and go nowhere. */
final class Online
{
    public static function command(Kind $kind): string
    {
        // TShock numbers the players on request: a name can hold spaces, quotes and pictures, a number cannot.
        return $kind === Kind::TShock ? 'who -i' : 'playing';
    }

    /**
     * @param  list<string>  $lines
     * @return array{count: int, players: list<array{name: string, slot: int|null}>, sure: bool}|null null: this is not the answer yet
     */
    public static function read(Kind $kind, array $lines): ?array
    {
        return $kind === Kind::TShock ? self::numbered($lines) : self::plain($lines);
    }

    /**
     * "Online Players (3/8)", then "Bo (Index: 0), Ann (Index: 2)" over one or several lines.
     *
     * @param  list<string>  $lines
     */
    private static function numbered(array $lines): ?array
    {
        for ($at = count($lines) - 1; $at >= 0; $at--) {
            if (str_contains($lines[$at], 'There are currently no players online.')) {
                return ['count' => 0, 'players' => [], 'sure' => true];
            }
            if (preg_match('/^(?:: )?Online Players \((\d+)\/\d+\)\s*$/', $lines[$at], $head) !== 1) {
                continue;
            }
            $count = (int) $head[1];
            $text = '';
            for ($next = $at + 1; isset($lines[$next]); $next++) {
                $text .= $lines[$next];
                $players = self::split($text);
                // One name that looks like a number of its own would give one player too many. Then nobody is offered to be kicked.
                if (count($players) >= $count) {
                    $slots = array_column($players, 'slot');

                    return ['count' => $count, 'players' => $players, 'sure' => count($players) === $count && count(array_unique($slots)) === $count];
                }
            }

            return null;
        }

        return null;
    }

    /** @return list<array{name: string, slot: int}> */
    private static function split(string $text): array
    {
        preg_match_all('/(?:^|, ?)(.+?) \(Index: (\d{1,3})\)(?=, ?|\s*$)/u', $text, $all, PREG_SET_ORDER);

        return array_map(fn (array $one): array => ['name' => $one[1], 'slot' => (int) $one[2]], $all);
    }

    /**
     * "Ann (203.0.113.5:46926)" for each, then "2 players connected."
     *
     * @param  list<string>  $lines
     */
    private static function plain(array $lines): ?array
    {
        for ($at = count($lines) - 1; $at >= 0; $at--) {
            if (preg_match('/^(?:: )?No players connected\.\s*$/', $lines[$at]) === 1) {
                return ['count' => 0, 'players' => [], 'sure' => true];
            }
            if (preg_match('/^(?:: )?(\d+) players? connected\.\s*$/', $lines[$at], $end) !== 1) {
                continue;
            }
            $count = (int) $end[1];
            $players = [];
            for ($back = $at - 1; $back >= 0 && count($players) < $count; $back--) {
                if (preg_match('/^(?:: )?(.+) \([0-9a-fA-F.:\[\]%]+:\d{1,5}\)\s*$/u', $lines[$back], $one) === 1) {
                    array_unshift($players, ['name' => $one[1], 'slot' => null]);
                }
            }

            return ['count' => $count, 'players' => $players, 'sure' => count($players) === $count];
        }

        return null;
    }
}
