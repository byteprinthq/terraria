<?php

declare(strict_types=1);

namespace Terraria;

/** tshock/whitelist.txt: one address or range in each line, "#" before a remark. The remark lines stay as they are. */
final class Whitelist
{
    public const string FILE = 'tshock/whitelist.txt';

    /** @return list<string> */
    public static function read(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $line): string => trim(explode('#', $line)[0]), preg_split('/\R/', $text) ?: []))));
    }

    /** @param list<string> $all */
    public static function write(string $text, array $all): string
    {
        $remarks = array_filter(preg_split('/\R/', $text) ?: [], fn (string $line): bool => str_starts_with(ltrim($line), '#'));

        return implode("\n", [...$remarks, ...$all])."\n";
    }

    public static function good(string $one): bool
    {
        [$address, $size] = [...explode('/', $one, 2), null];
        $four = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;

        return ($four || filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) && ($size === null || preg_match('/^\d{1,3}$/D', $size) === 1 && (int) $size <= ($four ? 32 : 128));
    }
}
