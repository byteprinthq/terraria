<?php

declare(strict_types=1);

namespace Terraria;

/** banlist.txt of the plain server and of tModLoader: "//Name", then the address on the next line. The address stays here. */
final class Bans
{
    /** @return list<array{id: string, name: string}> */
    public static function read(string $text): array
    {
        $all = [];
        foreach (self::pairs($text) as [$name, $address]) {
            $all[] = ['id' => self::id($name, $address), 'name' => $name];
        }

        return $all;
    }

    public static function without(string $text, string $id): ?string
    {
        $kept = [];
        $found = false;
        foreach (self::pairs($text) as [$name, $address]) {
            if (self::id($name, $address) === $id) {
                $found = true;

                continue;
            }
            $name === '' || $kept[] = "//$name";
            $kept[] = $address;
        }

        return $found ? implode("\n", $kept).($kept === [] ? '' : "\n") : null;
    }

    /** @return list<array{string, string}> */
    private static function pairs(string $text): array
    {
        $all = [];
        $name = '';
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            if (str_starts_with($line, '//')) {
                $name = mb_substr(mb_scrub(substr($line, 2)), 0, 60);
            } elseif (trim($line) !== '') {
                $all[] = [$name, trim($line)];
                $name = '';
            }
        }

        return $all;
    }

    private static function id(string $name, string $address): string
    {
        return substr(hash('sha256', "$name\0$address"), 0, 16);
    }
}
