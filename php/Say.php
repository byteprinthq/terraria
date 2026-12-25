<?php

declare(strict_types=1);

namespace Terraria;

/** Puts words of a person into a command so that they stay words. */
final class Say
{
    /** One word of a TShock command, in quotes. A backslash and a quote inside are marked, as TShock reads them. */
    public static function quoted(string $text): string
    {
        return '"'.strtr($text, ['\\' => '\\\\', '"' => '\\"']).'"';
    }

    /** One line without signs that steer; what is said in the game may be this long. */
    public static function line(string $text, int $most = 200): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', mb_scrub($text))), 0, $most);
    }

    public static function broadcast(Kind $kind, string $text): string
    {
        $text = self::line($text);
        throw_if($text === '', new Refused('value', 422));

        return $kind === Kind::TShock ? 'broadcast '.self::quoted($text) : "say $text";
    }
}
