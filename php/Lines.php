<?php

declare(strict_types=1);

namespace Terraria;

/** serverconfig.txt: "name=value" lines. Whatever is not changed stays as it was, with comments and order. */
final class Lines
{
    /** @return array<string, string> the last line of a name counts, as in the game */
    public static function read(string $text): array
    {
        $all = [];
        foreach (preg_split('/\r\n|\n|\r/', self::plain($text)) ?: [] as $line) {
            if (preg_match('/^\s*([A-Za-z_]+)\s*=(.*)$/', $line, $part) === 1) {
                $all[strtolower($part[1])] = trim($part[2]);
            }
        }

        return $all;
    }

    /** @param array<string, string|null> $values null takes a line out */
    public static function write(string $text, array $values): string
    {
        $end = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $lines = $text === '' ? [] : explode("\n", rtrim(strtr(self::plain($text), ["\r\n" => "\n", "\r" => "\n"]), "\n"));
        foreach ($values as $key => $value) {
            $value === null || throw_if(preg_match('/[\x00-\x1f\x7f]/', $value) === 1, new Refused('value', 422));
            $at = [];
            foreach ($lines as $n => $line) {
                if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=/i', $line) === 1) {
                    $at[] = $n;
                }
            }
            $last = array_pop($at);
            foreach ($at as $n) {
                unset($lines[$n]);
            }
            if ($last !== null && $value === null) {
                unset($lines[$last]);
            } elseif ($last !== null) {
                $lines[$last] = "$key=$value";
            } elseif ($value !== null) {
                $lines[] = "$key=$value";
            }
        }

        return implode($end, $lines).$end;
    }

    private static function plain(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }
}
