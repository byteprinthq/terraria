<?php

declare(strict_types=1);

namespace Terraria;

/**
 * What can be done in a running game with one press. Only what stands here is ever sent, with choices from fixed lists and numbers within limits,
 * so nothing a person types becomes a command.
 */
final class Acts
{
    /** name => [group, kinds (v, t, m), command, choices|limits|null, asks before, copies the world before] */
    private const array ALL = [
        'dawn' => ['time', 'vm', 'dawn'], 'noon' => ['time', 'vm', 'noon'], 'dusk' => ['time', 'vm', 'dusk'], 'midnight' => ['time', 'vm', 'midnight'],
        't_dawn' => ['time', 't', 'time 4:30'], 't_noon' => ['time', 't', 'time 12:00'], 't_dusk' => ['time', 't', 'time 19:30'], 't_midnight' => ['time', 't', 'time 0:00'],
        'bloodmoon' => ['events', 't', 'worldevent bloodmoon', null, true], 'eclipse' => ['events', 't', 'worldevent eclipse', null, true], 'fullmoon' => ['events', 't', 'worldevent fullmoon'],
        'invasion' => ['events', 't', 'worldevent invasion %s', ['goblins', 'snowmen', 'pirates', 'pumpkinmoon', 'frostmoon', 'martians'], true],
        'meteor' => ['events', 't', 'worldevent meteor', null, true, true], 'lanterns' => ['events', 't', 'worldevent lanternsnight'], 'stars' => ['events', 't', 'worldevent meteorshower'],
        'rain' => ['weather', 't', 'worldevent rain'], 'slimerain' => ['weather', 't', 'worldevent rain slime', null, true], 'sandstorm' => ['weather', 't', 'worldevent sandstorm'],
        'wind' => ['weather', 't', 'wind %s', [-40, 40]],
        'save' => ['care', 'vtm', 'save'], 'settle' => ['care', 'vtm', 'settle'], 'butcher' => ['care', 't', 'butcher', null, true], 'items' => ['care', 't', 'clear item 30000', null, true],
        'projectiles' => ['care', 't', 'clear projectile 30000', null, true], 'reload' => ['care', 't', 'reload'],
        'spawnmost' => ['rules', 't', 'maxspawns %s', [0, 200]], 'spawnrate' => ['rules', 't', 'spawnrate %s', [1, 6000]], 'spawnnormal' => ['rules', 't', 'maxspawns default'], 'ratenormal' => ['rules', 't', 'spawnrate default'],
        'mode' => ['rules', 't', 'worldmode %s', ['normal', 'expert', 'master'], true, true], 'hardmode' => ['rules', 't', 'hardmode', null, true, true], 'antibuild' => ['rules', 't', 'antibuild', null, true],
    ];

    /** @return list<array<string, mixed>> */
    public static function all(Kind $kind): array
    {
        $all = [];
        foreach (self::ALL as $id => $act) {
            if (self::fits($kind, $act)) {
                $choice = $act[3] ?? null;
                $numbers = $choice !== null && is_int($choice[0]);
                $all[] = ['id' => $id, 'group' => $act[0], 'choices' => $numbers ? null : $choice, 'min' => $numbers ? $choice[0] : null, 'max' => $numbers ? $choice[1] : null, 'ask' => $act[4] ?? false, 'copy' => $act[5] ?? false];
            }
        }

        return $all;
    }

    /** @return array{command: string, copy: bool} */
    public static function command(Kind $kind, string $id, string|int|null $value): array
    {
        $act = self::ALL[$id] ?? null;
        throw_unless($act !== null && self::fits($kind, $act), new Refused('not_this_kind', 404));
        $choice = $act[3] ?? null;
        if ($choice !== null) {
            $right = is_int($choice[0]) ? is_int($value) && $value >= $choice[0] && $value <= $choice[1] : in_array($value, $choice, true);
            throw_unless($right, new Refused('value', 422, ['name' => (string) $value]));
        }

        return ['command' => sprintf($act[2], (string) $value), 'copy' => $act[5] ?? false];
    }

    /** @param array<int, mixed> $act */
    private static function fits(Kind $kind, array $act): bool
    {
        return str_contains($act[1], ['vanilla' => 'v', 'tshock' => 't', 'tmodloader' => 'm'][$kind->value]);
    }
}
