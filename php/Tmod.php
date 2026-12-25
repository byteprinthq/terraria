<?php

declare(strict_types=1);

namespace Terraria;

/** What a mod file of tModLoader (.tmod) says about itself: a head, a table of its files, then the files. Only read, never run. */
final class Tmod
{
    public const int HEAD = 1_048_576;

    private int $at = 0;

    private function __construct(private readonly string $bytes) {}

    /** @return array{name: string, version: string, loader: string, title: string, author: string, needs: list<string>, side: string}|null */
    public static function read(string $head): ?array
    {
        try {
            return (new self($head))->all();
        } catch (\RangeException) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        $this->sure($this->take(4) === 'TMOD');
        $loader = $this->text();
        $this->at += 20 + 256 + 4;
        [$name, $version] = [$this->text(), $this->text()];
        // The file is named like the mod inside; everything else would not be loaded.
        $this->sure(preg_match('/^\w{1,100}$/D', $name) === 1 && preg_match('/^[\d.]{1,40}$/D', $loader) === 1 && preg_match('/^[\w.+-]{1,40}$/D', $version) === 1);
        $mod = ['name' => $name, 'version' => $version, 'loader' => $loader, 'title' => $name, 'author' => '', 'needs' => [], 'side' => ''];
        try {
            return array_replace($mod, $this->info());
        } catch (\RangeException) {
            return $mod;
        }
    }

    /** @return array<string, mixed> */
    private function info(): array
    {
        $count = $this->int();
        $this->sure($count > 0 && $count < 50_000);
        $offset = 0;
        $found = null;
        for ($n = 0; $n < $count; $n++) {
            [$name, $length, $packed] = [$this->text(), $this->int(), $this->int()];
            $this->sure($length >= 0 && $packed >= 0);
            $name === 'Info' && $found = [$offset, $length, $packed];
            $offset += $packed;
        }
        $this->sure($found !== null && $found[1] < 200_000);
        $this->at += $found[0];
        $raw = $this->take($found[2]);
        $raw = $found[1] === $found[2] ? $raw : @gzinflate($raw, 200_000);
        $this->sure(is_string($raw));
        $in = new self($raw);
        $about = [];
        // A name, then its value: a text, a list of texts that ends with an empty one, or for some only the name.
        for ($name = $in->text(); $name !== ''; $name = $in->text()) {
            if (in_array($name, ['dllReferences', 'modReferences', 'weakReferences', 'sortAfter', 'sortBefore'], true)) {
                $list = [];
                for ($one = $in->text(); $one !== ''; $one = $in->text()) {
                    $list[] = $one;
                }
                $name === 'modReferences' && $about['needs'] = array_values(array_filter(array_map(fn (string $one): string => explode('@', $one)[0], $list), fn (string $one): bool => preg_match('/^\w{1,100}$/D', $one) === 1));
            } elseif ($name === 'side') {
                $about['side'] = ['both', 'client', 'server', 'either'][ord($in->take(1))] ?? '';
            } elseif (in_array($name, ['displayName', 'author'], true)) {
                $about[$name === 'author' ? 'author' : 'title'] = mb_substr((string) preg_replace('/\[c\/[0-9a-f]+:([^\]]*)\]|\p{C}+/iu', '$1', mb_scrub($in->text(4000))), 0, 120);
            } elseif (in_array($name, ['version', 'homepage', 'description', 'eacPath', 'buildVersion', 'modSource', 'languageVersion'], true)) {
                $in->text(200_000);
            } elseif (! in_array($name, ['noCompile', '!playableOnPreview', 'translationMod', '!hideCode', '!hideResources', 'includeSource', 'includePDB', 'beta'], true)) {
                break;
            }
        }

        return $about;
    }

    private function int(): int
    {
        return unpack('V', $this->take(4))[1];
    }

    private function text(int $most = 1000): string
    {
        $size = $shift = 0;
        do {
            $byte = ord($this->take(1));
            $size |= ($byte & 127) << $shift;
            $shift += 7;
        } while ($byte > 127 && $shift < 28);
        $this->sure($size <= $most);

        return $this->take($size);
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
        $right || throw new \RangeException('This is not a mod file as we know it.');
    }
}
