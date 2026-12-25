<?php

declare(strict_types=1);

namespace Terraria;

/** The three servers this game has. What one of them cannot do is not offered on its pages. */
enum Kind: string
{
    case Vanilla = 'vanilla';
    case TShock = 'tshock';
    case TModLoader = 'tmodloader';

    /** From the words of the egg and its command. Null: another game. */
    public static function read(string $startup, string $egg): ?self
    {
        foreach ([$startup, $egg] as $text) {
            $kind = match (true) {
                preg_match('/tshock/i', $text) === 1 => self::TShock,
                preg_match('/tmodloader|tml(?:server)?\b/i', $text) === 1 => self::TModLoader,
                preg_match('/terraria/i', $text) === 1 => self::Vanilla,
                default => null,
            };
            if ($kind !== null) {
                return $kind;
            }
        }

        return null;
    }
}
