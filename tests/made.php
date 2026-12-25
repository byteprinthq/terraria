<?php

// Files made for the tests, after docs/facts.md: a world file with a true header and nothing in it, and a mod file.
declare(strict_types=1);

/** @param array<string, mixed> $with */
function world(array $with = []): string
{
    $a = $with + ['version' => 326, 'name' => 'Test', 'seed' => '777', 'mode' => 0, 'time' => 27000.0, 'day' => true, 'blood' => false, 'evil' => true, 'eye' => true, 'hard' => false, 'army' => [0, 0], 'height' => 1200, 'width' => 4200];
    $text = fn (string $one): string => chr(strlen($one)).$one;
    $yes = fn (bool ...$all): string => implode('', array_map(fn (bool $one): string => chr((int) $one), $all));
    $head = $text($a['name']).$text($a['seed']).str_repeat("\0", 24).pack('V', 42).str_repeat("\0", 16).pack('VV', $a['height'], $a['width']).pack('V', $a['mode']);
    foreach ([222, 227, 238, 239, 241, 249, 266, 267, 302] as $since) {
        $head .= $a['version'] >= $since ? "\0" : '';
    }
    $head .= pack('P', 639_000_000_000_000_000).($a['version'] >= 299 ? pack('P', 0) : '').str_repeat("\0", 93).pack('e', $a['time']).$yes($a['day']).pack('V', 3).$yes($a['blood'], false).str_repeat("\0", 8).$yes($a['evil']);
    $head .= $yes($a['eye'], ...array_fill(0, 10, false)).str_repeat("\0", 9).str_repeat("\0", 5).$yes($a['hard']).($a['version'] >= 257 ? "\0" : '').str_repeat("\0", 4).pack('VV', ...$a['army']).str_repeat("\0", 8).pack('e', 0.0)."\0".$yes(false);
    $front = pack('V', $a['version']).'relogic'.chr(2).str_repeat("\0", 12);
    $start = 24 + 2 + 5 * 4 + 2 + 1;
    $end = $start + strlen($head);

    return $front.pack('v', 5).pack('V5', $start, $end, $end + 100, $end + 200, $end + 300).pack('v', 8)."\0".$head.str_repeat('x', 400);
}
