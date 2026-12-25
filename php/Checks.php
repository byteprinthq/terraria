<?php

declare(strict_types=1);

namespace Terraria;

/** What is wrong now, or soon will be. Each finding is a word with a sentence in every language, and the page where it can be put right. */
final class Checks
{
    /**
     * @param  array<string, mixed>|null  $world  what the file of the world says
     * @param  list<string>  $shown  the console
     * @return list<array{id: string, bad: bool, part: string|null, about: array<string, string|int>}>
     */
    public static function find(Place $place, ServerFiles $files, string $state, ?array $world, array $shown): array
    {
        $all = [];
        $add = function (string $id, bool $bad, ?string $part, array $about = []) use (&$all): void {
            $all[] = ['id' => $id, 'bad' => $bad, 'part' => $part, 'about' => $about];
        };
        $path = $place->world();
        $file = $path === null ? null : substr(basename($path), 0, -4);
        $size = $path === null ? null : $files->size($path);
        if ($state === 'starting' && array_any($shown, fn (string $line): bool => str_contains($line, 'Load failed!'))) {
            $add('stuck', true, 'worlds', ['name' => (string) $file]);
        } elseif ($path !== null && $size !== null && ($world === null || ! $world['whole'])) {
            $add('world_broken', true, 'worlds', ['name' => (string) $file]);
        } elseif ($path !== null && $size === null) {
            $add($state === 'offline' ? 'world_new' : 'world_making', false, 'worlds', ['name' => (string) $file]);
        } elseif ($path === null) {
            $add('world_none', true, 'worlds');
        }
        if ($world !== null && $world['whole'] && Game::cannotRead($place, $files, $world)) {
            $add('world_newer', true, 'worlds', ['name' => (string) $file]);
        }
        if ($place->kind !== Kind::TShock && Game::speaksAnother($place->value('language'))) {
            $add('language', true, $place->bound->has('language') ? null : 'settings');
        }
        if (($world['mode'] ?? null) === 3) {
            $add('journey', false, 'worlds');
        }
        if ($place->kind === Kind::TShock) {
            $text = $files->text('tshock/config.json');
            $data = $text === null ? null : json_decode(str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text, true, 64);
            if ($text !== null && ! is_array($data)) {
                $add('settings_broken', true, 'settings', ['name' => 'tshock/config.json']);
            }
            $set = is_array($data) ? $data['Settings'] ?? $data : [];
            ($set['RestApiEnabled'] ?? false) === true && $add('rest_on', false, null);
            // The code in it makes whoever types it in the game the first administrator.
            $files->size('tshock/setup-code.txt') !== null && $files->size('tshock/setup.lock') === null && $add('no_owner', false, 'players');
        }
        if ($place->kind === Kind::TModLoader && $state !== 'offline') {
            // The console only keeps its last lines; the log has everything since the start.
            foreach ([...$shown, ...explode("\n", (string) $files->head('tModLoader-Logs/server.log', 262_144))] as $line) {
                if (preg_match('/Missing mod: (\w{1,100}) required by (\w{1,100})/', $line, $part) === 1) {
                    $add('mod_missing', true, 'mods', ['name' => $part[2], 'other' => $part[1]]);
                } elseif (preg_match('/An error occurred while loading (\w{1,100}) v/', $line, $part) === 1) {
                    $add('mod_failed', true, 'mods', ['name' => $part[1]]);
                }
            }
        }

        return array_slice(array_values(array_unique($all, SORT_REGULAR)), 0, 12);
    }
}
