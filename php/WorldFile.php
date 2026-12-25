<?php

declare(strict_types=1);

namespace Terraria;

/**
 * The first part of a world file (.wld), as docs/facts.md describes it: the name, how it was made, the time and what was beaten. Only the first
 * piece of the file is needed. A file that is not what it should be gives null, never a guess: every field is checked while it is read.
 */
final class WorldFile
{
    /** Enough for the header of the largest world; the tiles behind it are not read. */
    public const int HEAD = 262_144;

    private const int OLDEST = 225;

    private int $at = 0;

    private function __construct(private readonly string $bytes) {}

    /**
     * Is the whole file there? The table in front says where its last part begins, and the size of the file is known from its folder.
     *
     * @return array<string, mixed>|null
     */
    public static function read(string $head, int $size): ?array
    {
        try {
            return (new self($head))->all($size);
        } catch (\RangeException|\ErrorException|\ValueError) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function all(int $size): array
    {
        $version = $this->int();
        $this->sure($version >= self::OLDEST && $version < 1000 && $this->take(7) === 'relogic' && ord($this->take(1)) === 2);
        $this->at = 24;
        $count = $this->number('v', 2);
        $this->sure($count >= 5 && $count < 40);
        $places = [];
        for ($n = 0; $n < $count; $n++) {
            $places[] = $this->int();
        }
        $kinds = $this->number('v', 2);
        $this->at += intdiv($kinds + 7, 8);
        $this->sure($this->at === $places[0] && $places[1] > $places[0]);
        $filled = array_filter($places);
        $sorted = $filled;
        sort($sorted);
        // The parts follow each other, and the last of them still lies inside the file.
        $this->sure(array_values($filled) === $sorted);
        $whole = max($places) < $size;

        $world = ['version' => $version, 'whole' => $whole, 'name' => $this->text(), 'seed' => $this->text()];
        $this->at += 8 + 16;
        $world['id'] = $this->int();
        $this->at += 16;
        [$world['height'], $world['width']] = [$this->int(), $this->int()];
        $this->sure($world['width'] > 0 && $world['width'] <= 20_000 && $world['height'] > 0 && $world['height'] <= 10_000);
        $world['mode'] = $this->int();
        $this->sure($world['mode'] >= 0 && $world['mode'] <= 3);
        $special = ['drunk' => 222, 'worthy' => 227, 'celebration' => 238, 'constant' => 239, 'bees' => 241, 'remix' => 249, 'traps' => 266, 'zenith' => 267, 'sky' => 302];
        $world['special'] = array_keys(array_filter($special, fn (int $since): bool => $version >= $since && $this->yes()));
        $world['made'] = $this->date();
        $version >= 299 && $this->date();
        $this->at += 1 + 7 * 4 + 7 * 4 + 3 * 4 + 2 * 4 + 2 * 8;
        $time = $this->number('e', 8);
        $day = $this->yes();
        $this->sure($time >= 0 && $time <= 54_000);
        $world['clock'] = self::clock($time, $day);
        $world['day'] = $day;
        $world['moon'] = $this->int();
        $this->sure($world['moon'] >= 0 && $world['moon'] < 8);
        $events = ['bloodmoon' => $this->yes(), 'eclipse' => $this->yes()];
        $this->at += 8;
        $world['evil'] = $this->yes() ? 'crimson' : 'corruption';
        $beaten = [];
        foreach (['eye', 'evil', 'skeletron', 'bee', 'destroyer', 'twins', 'prime', '', 'plantera', 'golem', 'slime'] as $boss) {
            $this->yes() && $boss !== '' && $beaten[] = $boss;
        }
        // People who were freed (3), the armies (4), the orb, a meteor to come.
        for ($n = 0; $n < 9; $n++) {
            $this->yes();
        }
        $this->at += 1 + 4;
        $world['hard'] = $this->yes();
        $version >= 257 && $this->yes();
        $this->at += 4;
        [$left, $type] = [$this->int(), $this->int()];
        $this->at += 8;
        $events['slime'] = $this->number('e', 8) > 0;
        $this->at += 1;
        $events['rain'] = $this->yes();
        if ($left > 0 && $type > 0) {
            $events['invasion'] = true;
            $world['army'] = [1 => 'goblins', 2 => 'snowmen', 3 => 'pirates', 4 => 'martians'][$type] ?? 'other';
        }
        $world['events'] = array_keys(array_filter($events));
        $world['beaten'] = $beaten;

        return $world;
    }

    /** Seconds since 4:30 in the morning, or since 19:30 in the evening. */
    private static function clock(float $time, bool $day): string
    {
        $minutes = (int) floor($time / 60) + ($day ? 270 : 1170);

        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    private function date(): ?int
    {
        // Ticks of .NET, a tenth of a millionth of a second since the year 1; the two highest bits say which clock.
        $ticks = $this->number('P', 8) & 0x3FFFFFFFFFFFFFFF;
        $seconds = intdiv($ticks, 10_000_000) - 62_135_596_800;

        return $seconds > 946_684_800 && $seconds < 7_258_118_400 ? $seconds : null;
    }

    private function int(): int
    {
        $value = $this->number('V', 4);

        return $value > 0x7FFFFFFF ? $value - 0x100000000 : $value;
    }

    private function number(string $as, int $size): int|float
    {
        return unpack($as, $this->take($size))[1];
    }

    private function yes(): bool
    {
        $byte = ord($this->take(1));
        $this->sure($byte < 2);

        return $byte === 1;
    }

    private function text(): string
    {
        $size = $shift = 0;
        do {
            $byte = ord($this->take(1));
            $size |= ($byte & 127) << $shift;
            $shift += 7;
        } while ($byte > 127 && $shift < 21);
        $this->sure($size <= 1000);

        return mb_substr(mb_scrub($this->take($size)), 0, 200);
    }

    private function take(int $size): string
    {
        $this->sure($this->at + $size <= strlen($this->bytes));
        $piece = substr($this->bytes, $this->at, $size);
        $this->at += $size;

        return $piece;
    }

    private function sure(bool $right): void
    {
        $right || throw new \RangeException('This is not a world file as we know it.');
    }
}
