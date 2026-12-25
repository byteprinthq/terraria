<?php

declare(strict_types=1);

namespace Terraria;

/** What is added to the game: mods of tModLoader (.tmod, with the list enabled.json) and plugins of TShock (.dll). */
final readonly class Added
{
    /** What TShock brings itself; without it the server is not TShock any more. */
    private const string OWN = '/^TShockAPI\./i';

    /** Where plugins that are switched off wait: the server loads every .dll it finds in its own folder. */
    public const string OFF = ServerFiles::OURS.'/plugins-off';

    public const string BIN = ServerFiles::OURS.'/removed';

    public function __construct(private ServerFiles $files, private Place $place) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->place->kind === Kind::TShock ? ['list' => $this->plugins(), 'readable' => true] : $this->mods();
    }

    /** @return array{list: list<array<string, mixed>>, readable: bool} */
    private function mods(): array
    {
        $folder = $this->place->mods();
        $on = $this->enabled();
        $list = [];
        foreach ($this->files->in($folder) as $name => $entry) {
            if ($entry['folder'] || preg_match('/^(.{1,120})\.tmod$/D', (string) $name, $part) !== 1 || count($list) >= 200) {
                continue;
            }
            $about = $this->about("$folder/$name", $entry);
            // tModLoader goes by the name inside; a file that is called otherwise is not loaded.
            $list[] = ['id' => $part[1], 'title' => $about['title'] ?? $part[1], 'version' => $about['version'] ?? null, 'loader' => $about['loader'] ?? null, 'author' => $about['author'] ?? '', 'needs' => $about['needs'] ?? [],
                'on' => in_array($part[1], $on ?? [], true), 'size' => $entry['size'], 'good' => $about !== null && $about['name'] === $part[1]];
        }
        $names = array_column($list, 'id');
        foreach ($list as &$mod) {
            $mod['missing'] = array_values(array_diff($mod['needs'], $names));
        }
        unset($mod);
        foreach (array_diff($on ?? [], $names) as $name) {
            $list[] = ['id' => $name, 'title' => $name, 'version' => null, 'loader' => null, 'author' => '', 'needs' => [], 'missing' => [], 'on' => true, 'size' => null, 'good' => false];
        }
        usort($list, fn (array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));

        return ['list' => $list, 'readable' => $on !== null];
    }

    /** @return list<array<string, mixed>> */
    private function plugins(): array
    {
        $list = [];
        foreach (['ServerPlugins' => true, self::OFF => false] as $folder => $on) {
            foreach ($this->files->in($folder) as $name => $entry) {
                if (! $entry['folder'] && preg_match('/^(.{1,120})\.dll$/Di', (string) $name, $part) === 1 && preg_match(self::OWN, (string) $name) !== 1) {
                    $list[] = ['id' => $part[1], 'title' => $part[1], 'version' => null, 'loader' => null, 'author' => '', 'needs' => [], 'missing' => [], 'on' => $on, 'size' => $entry['size'],
                        'good' => $entry['size'] > 0];
                }
            }
        }
        usort($list, fn (array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));

        return $list;
    }

    public function turn(string $id, bool $on): void
    {
        self::word($id);
        if ($this->place->kind === Kind::TShock) {
            [$from, $to] = $on ? [self::OFF, 'ServerPlugins'] : ['ServerPlugins', self::OFF];
            throw_if(preg_match(self::OWN, "$id.dll") === 1 || $this->files->size("$from/$id.dll") === null, new Refused('no_added', 404));
            throw_if($this->files->size("$to/$id.dll") !== null, new Refused('name_taken', 409, ['name' => $id]));
            $this->files->folder($to);
            $this->files->move([['from' => "$from/$id.dll", 'to' => "$to/$id.dll"]]);

            return;
        }
        $list = $this->enabled() ?? throw new Refused('unreadable');
        throw_if($on && $this->files->size($this->place->mods()."/$id.tmod") === null, new Refused('no_added', 404));
        $this->write($on ? [...array_diff($list, [$id]), $id] : array_values(array_diff($list, [$id])));
    }

    /** Checked, then put where the server looks for it. An older one of the same name goes into the bin. @return array{id: string, version: string|null} */
    public function take(string $name): array
    {
        $end = $this->place->kind === Kind::TShock ? 'dll' : 'tmod';
        throw_unless(preg_match('#^[^/\x00-\x1f\\\\]{1,120}\.'.$end.'$#Diu', $name) === 1 && preg_match(self::OWN, $name) !== 1, new Refused("not_$end", 422));
        $from = Worlds::ARRIVALS."/$name";
        $entry = $this->files->in(Worlds::ARRIVALS)[$name] ?? null;
        throw_if($entry === null || $entry['folder'], new Refused('no_added', 404));
        $about = null;
        if ($end === 'tmod') {
            $about = $this->about($from, $entry);
            $good = $about !== null && $entry['size'] > 300;
        } else {
            $good = self::managed((string) $this->files->head($from, 4096));
        }
        if (! $good) {
            $this->files->remove($from);
            throw new Refused("not_$end", 422);
        }
        $id = $about['name'] ?? substr($name, 0, -4);
        $folder = $end === 'dll' ? 'ServerPlugins' : $this->place->mods();
        $this->files->folder($folder);
        foreach ($end === 'dll' ? [$folder, self::OFF] : [$folder] as $place) {
            $this->files->size("$place/$id.$end") !== null && $this->bin("$place/$id.$end");
        }
        $this->files->move([['from' => $from, 'to' => "$folder/$id.$end"]]);

        return ['id' => $id, 'version' => $about['version'] ?? null];
    }

    public function drop(string $id): void
    {
        self::word($id);
        if ($this->place->kind === Kind::TShock) {
            $path = array_find(["ServerPlugins/$id.dll", self::OFF."/$id.dll"], fn (string $path): bool => $this->files->size($path) !== null);
            throw_if($path === null || preg_match(self::OWN, "$id.dll") === 1, new Refused('no_added', 404));
            $this->bin($path);

            return;
        }
        $list = $this->enabled();
        $there = $this->files->size($this->place->mods()."/$id.tmod") !== null;
        throw_unless($there || in_array($id, $list ?? [], true), new Refused('no_added', 404));
        $list !== null && in_array($id, $list, true) && $this->write(array_values(array_diff($list, [$id])));
        $there && $this->bin($this->place->mods()."/$id.tmod");
    }

    /** @return list<string>|null null: the list is there but cannot be read */
    private function enabled(): ?array
    {
        $text = $this->files->text($this->place->mods().'/enabled.json', 200_000);
        if ($text === null || trim($text) === '') {
            return [];
        }
        $list = json_decode(str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text, true, 4);

        return is_array($list) && array_is_list($list) && array_all($list, fn (mixed $one): bool => is_string($one)) ? array_values(array_unique($list)) : null;
    }

    /** @param list<string> $list */
    private function write(array $list): void
    {
        $this->files->folder($this->place->mods());
        $this->files->write($this->place->mods().'/enabled.json', $list === [] ? '[]' : (string) json_encode(array_values($list), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** The last one of each name is kept, so that a mistake can be put right by hand. */
    private function bin(string $path): void
    {
        $this->files->folder(self::BIN);
        $this->files->size(self::BIN.'/'.basename($path)) !== null && $this->files->remove(self::BIN.'/'.basename($path));
        $this->files->move([['from' => $path, 'to' => self::BIN.'/'.basename($path)]]);
    }

    /** @param array{size: int, changed: string} $entry */
    private function about(string $path, array $entry): ?array
    {
        $key = 'terraria:mod:'.sha1($this->place->server->uuid."\0$path\0{$entry['size']}\0{$entry['changed']}");
        $found = \Illuminate\Support\Facades\Cache::get($key);
        if ($found === null) {
            $found = ['is' => Tmod::read($this->files->head($path, Tmod::HEAD) ?? '')];
            \Illuminate\Support\Facades\Cache::put($key, $found, 604_800);
        }

        return $found['is'];
    }

    /** A program for .NET: "MZ", then "PE", and in its table the entry for .NET is filled. */
    public static function managed(string $head): bool
    {
        if (strlen($head) < 512 || ! str_starts_with($head, 'MZ')) {
            return false;
        }
        $at = unpack('V', $head, 60)[1];
        if ($at + 24 + 232 > strlen($head) || substr($head, $at, 4) !== "PE\0\0") {
            return false;
        }
        $table = $at + 24 + (unpack('v', $head, $at + 24)[1] === 0x20B ? 112 : 96) + 14 * 8;

        return unpack('V', $head, $table)[1] > 0;
    }

    private static function word(string $id): void
    {
        throw_unless(preg_match('#^[^/\x00-\x1f\\\\]{1,120}$#Du', $id) === 1 && ! str_starts_with($id, '.'), new Refused('value', 422, ['name' => $id]));
    }
}
