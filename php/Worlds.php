<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Support\Facades\Cache;

/**
 * The worlds of a server and the copies this extension keeps of them. A world is "name.wld", with tModLoader also "name.twld", and the game's own
 * last copies beside it (".bak"). Nothing is ever written over or thrown away here: what goes, goes into a copy first.
 */
final class Worlds
{
    public const string COPIES = ServerFiles::OURS.'/worlds';

    /** Where the browser puts a world before it was looked at. */
    public const string ARRIVALS = ServerFiles::OURS.'/arrivals';

    /** So many worlds are opened to say what is in them; the rest is shown with name and size. */
    private const int LOOK = 40;

    public const string NAME = '/^(?=.{1,40}$)(?!.*(?:  | -))[A-Za-z0-9_](?:[A-Za-z0-9 _.-]*[A-Za-z0-9_-])?$/D';

    public function __construct(private readonly ServerFiles $files, private readonly Place $place, private readonly Console $console) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $active = $this->place->world();
        $folder = $this->place->worlds();
        $inside = $this->files->in($folder);
        $all = [];
        foreach ($inside as $entry) {
            if ($entry['folder'] || preg_match('/^(.+)\.wld$/iD', $entry['name'], $part) !== 1) {
                continue;
            }
            $path = self::join($folder, $entry['name']);
            $about = count($all) < self::LOOK ? $this->about($path) : null;
            $back = $inside["{$entry['name']}.bak"] ?? null;
            $all[] = ['file' => $part[1], 'size' => $entry['size'], 'changed' => $entry['changed'], 'active' => $path === $active, 'looked' => count($all) < self::LOOK, 'about' => $about,
                'mods' => isset($inside["{$part[1]}.twld"]), 'back' => ($about === null || ! $about['whole']) && $back !== null && ($this->about("$path.bak")['whole'] ?? false) ? $back['changed'] : null];
        }
        usort($all, fn (array $a, array $b): int => $b['active'] <=> $a['active'] ?: strnatcasecmp($a['file'], $b['file']));

        return $all;
    }

    /** What a world file says about itself; remembered until the file changes. @return array<string, mixed>|null */
    public function about(string $path): ?array
    {
        $entry = $this->files->in(ServerFiles::above($path))[basename($path)] ?? null;
        if ($entry === null || $entry['folder'] || $entry['size'] === 0) {
            return null;
        }
        $key = 'terraria:world:'.sha1($this->place->server->uuid."\0$path\0{$entry['size']}\0{$entry['changed']}");
        $found = Cache::get($key);
        if ($found === null) {
            $found = ['is' => WorldFile::read($this->files->head($path, WorldFile::HEAD) ?? '', $entry['size'])];
            Cache::put($key, $found, 86_400);
        }

        return $found['is'];
    }

    public function path(string $file): string
    {
        throw_unless(preg_match('#^[^/\x00-\x1f\\\\]{1,120}$#Du', $file) === 1 && trim($file, '. ') !== '', new Refused('value', 422));

        return self::join($this->place->worlds(), "$file.wld");
    }

    public function has(string $file): bool
    {
        return $this->files->size($this->path($file)) !== null;
    }

    private function real(string $file): string
    {
        $path = $this->path($file);
        throw_if($this->files->size($path) === null, new Refused('no_world', 404));

        return $path;
    }

    /** Before a copy: the game writes its world down now, and is done with it. Which one it holds nobody can tell, once another one was chosen for the next start. */
    public function saved(string $path): void
    {
        $state = $this->console->state();
        // While it stops, the game writes its world: a copy made now could be half a file.
        throw_if($state === 'stopping', new Refused('stopping'));
        if ($state !== 'running') {
            return;
        }
        $done = $this->console->ask('save', fn (array $new): ?true => array_any($new, fn (string $line): bool => str_contains($line, 'Backing up world file')) ? true : null, 25);
        throw_if($done === null, new Refused('not_saved'));
        // The mods write their part right after it. Two looks that are the same: nobody writes any more.
        for ($before = null, $try = 0; $try < 6; $try++) {
            $this->files->fresh();
            $now = [$this->files->size($path), $this->files->size($this->twin($path)), $this->files->in(ServerFiles::above($path))[basename($path)]['changed'] ?? ''];
            if ($now === $before) {
                return;
            }
            $before = $now;
            usleep(700_000);
        }
        throw new Refused('not_saved');
    }

    /** @return string the id of the copy */
    public function keep(string $file, string $why, string $by): string
    {
        $path = $this->real($file);
        $this->saved($path);
        $id = self::id();
        $to = self::COPIES."/$id";
        $this->files->folder($to);
        try {
            // The note comes first: a copy that broke off half way is seen as one.
            $this->note($id, ['world' => $file, 'at' => time(), 'why' => $why, 'by' => $by, 'done' => false]);
            foreach ($this->parts($path) as $part) {
                $this->files->copy($part, "$to/".basename($part));
            }
            $this->note($id, ['world' => $file, 'at' => time(), 'why' => $why, 'by' => $by, 'done' => true]);
        } catch (\Throwable $problem) {
            // What did not fit or broke off is not left behind as a copy.
            rescue(fn () => $this->files->remove($to));
            throw $problem;
        }

        return $id;
    }

    /** Takes a world away, into a copy. */
    public function away(string $file, string $why, string $by): string
    {
        $path = $this->real($file);
        $this->idle();
        $id = self::id();
        $to = self::COPIES."/$id";
        $this->files->folder($to);
        try {
            $this->note($id, ['world' => $file, 'at' => time(), 'why' => $why, 'by' => $by, 'done' => true]);
        } catch (Refused $full) {
            $this->files->remove($to);
            throw $full;
        }
        // The name in its own capitals: "World" beside "world" is another world.
        $names = array_filter(array_keys($this->files->in(ServerFiles::above($path))), fn (int|string $name): bool => preg_match('/^'.preg_quote($file, '/').'\.(?i:t?wld(\.bak\d*)?)$/D', (string) $name) === 1);
        $this->files->move(array_values(array_map(fn (int|string $name): array => ['from' => self::join(ServerFiles::above($path), (string) $name), 'to' => "$to/$name"], $names)));

        return $id;
    }

    /** Puts a copy back. What stands there now becomes a copy of its own; the copy that is used stays. */
    public function back(string $id, string $by): string
    {
        $copy = $this->copy($id);
        throw_unless($copy['good'], new Refused('copy_damaged'));
        $file = $copy['world'];
        $path = $this->path($file);
        $this->idle();
        $from = [];
        foreach (['wld', 'twld'] as $end) {
            $one = self::COPIES."/$id/$file.$end";
            $this->files->size($one) === null || $from["$file.$end"] = $one;
        }
        $this->replace($path, $from, fn (): ?string => $this->files->size($path) === null ? null : $this->away($file, 'restore', $by));

        return $file;
    }

    /** The game's own last copy takes the place of a world that cannot be read. */
    public function repair(string $file, string $by): void
    {
        $path = $this->real($file);
        $this->idle();
        $about = $this->about("$path.bak");
        throw_unless($about !== null && $about['whole'], new Refused('no_copy', 404));
        $from = ["$file.wld" => "$path.bak"];
        $twin = array_find([$this->twin($path).'.bak', $this->twin($path)], fn (string $one): bool => $this->files->size($one) !== null);
        $twin === null || $from["$file.twld"] = $twin;
        $this->replace($path, $from, fn (): string => $this->away($file, 'broken', $by));
    }

    /**
     * Puts new files where a world lies. They are all copied first, and only then what lies there goes away: moving needs no room on the disk,
     * so a full disk never leaves the server without its world.
     *
     * @param  array<string, string>  $from  name in the folder of the world => file to copy
     * @param  \Closure(): mixed  $away
     */
    private function replace(string $path, array $from, \Closure $away): void
    {
        $ready = ServerFiles::OURS.'/coming/'.self::id();
        $folder = ServerFiles::above($path);
        $this->files->folder($ready);
        try {
            foreach ($from as $name => $one) {
                $this->files->copy($one, "$ready/$name");
            }
            $away();
            $folder === '' || $this->files->folder($folder);
            $this->files->move(array_map(fn (string $name): array => ['from' => "$ready/$name", 'to' => self::join($folder, $name)], array_keys($from)));
        } finally {
            rescue(fn () => $this->files->remove($ready));
        }
    }

    public function double(string $file, string $to): void
    {
        $path = $this->real($file);
        $this->name($to);
        throw_if($this->has($to), new Refused('name_taken', 409, ['name' => $to]));
        $this->saved($path);
        $made = [];
        try {
            foreach ($this->parts($path) as $part) {
                $copy = self::join($this->place->worlds(), "$to.".pathinfo($part, PATHINFO_EXTENSION));
                $this->files->copy($part, $copy);
                $made[] = $copy;
            }
        } catch (\Throwable $problem) {
            // A world with half its parts would be taken for a whole one.
            $made === [] || rescue(fn () => $this->files->remove(...$made));
            throw $problem;
        }
    }

    /**
     * Takes in what the browser uploaded, if it is a world and all of it is there.
     *
     * @return array<string, mixed> what the world says about itself
     */
    public function take(string $name, string $to): array
    {
        $this->name($to);
        throw_unless(preg_match('#^[^/\x00-\x1f\\\\]{1,120}\.wld$#Diu', $name) === 1, new Refused('not_a_world', 422));
        $from = self::ARRIVALS."/$name";
        $about = $this->files->size($from) === null ? throw new Refused('no_world', 404) : $this->about($from);
        if ($about === null || ! $about['whole']) {
            $this->files->remove($from);
            throw new Refused($about === null ? 'not_a_world' : 'half_a_world', 422);
        }
        if (Game::cannotRead($this->place, $this->files, $about)) {
            $this->files->remove($from);
            throw new Refused('world_newer', 422);
        }
        throw_if($this->has($to), new Refused('name_taken', 409, ['name' => $to]));
        $folder = $this->place->worlds();
        $folder === '' || $this->files->folder($folder);
        $moves = [['from' => $from, 'to' => self::join($folder, "$to.wld")]];
        $twin = $this->twin($from);
        $this->files->size($twin) === null || $moves[] = ['from' => $twin, 'to' => self::join($folder, "$to.twld")];
        $this->files->move($moves);

        return $about;
    }

    public function forget(string $id): void
    {
        $this->copy($id);
        $this->files->remove(self::COPIES."/$id");
    }

    /** @return list<array{id: string, world: string, at: int, why: string, by: string, size: int, good: bool, about: array<string, mixed>|null}> the newest first */
    public function copies(int $most = 100): array
    {
        $ids = array_filter(array_map(strval(...), array_keys($this->files->in(self::COPIES))), fn (string $id): bool => self::isId($id));
        rsort($ids);

        return array_map($this->copy(...), array_slice($ids, 0, $most));
    }

    /** @return array{id: string, world: string, at: int, why: string, by: string, size: int, good: bool, about: array<string, mixed>|null} */
    public function copy(string $id): array
    {
        throw_unless(self::isId($id) && isset($this->files->in(self::COPIES)[$id]), new Refused('no_copy', 404));
        $inside = $this->files->in(self::COPIES."/$id");
        $note = isset($inside['note.json']) && $inside['note.json']['size'] < 4000 ? json_decode((string) $this->files->text(self::COPIES."/$id/note.json", 4000), true) : null;
        $note = is_array($note) ? $note : [];
        // The file itself says which world it is; the note only when and why.
        $names = array_values(array_filter(array_map(strval(...), array_keys($inside)), fn (string $name): bool => preg_match('/\.wld$/iD', $name) === 1));
        $file = count($names) === 1 ? substr($names[0], 0, -4) : '';
        $about = $file === '' ? null : $this->about(self::COPIES."/$id/$names[0]");
        $why = $note['why'] ?? '';

        return ['id' => $id, 'world' => $file, 'at' => (int) \DateTimeImmutable::createFromFormat('Ymd-His', substr($id, 0, 15), new \DateTimeZone('UTC'))->getTimestamp(),
            'why' => in_array($why, ['hand', 'removed', 'restore', 'broken', 'version', 'mods', 'create'], true) ? $why : 'hand', 'by' => mb_substr(is_string($note['by'] ?? null) ? $note['by'] : '', 0, 60),
            'size' => array_sum(array_column($inside, 'size')), 'good' => $about !== null && $about['whole'] && ($note['done'] ?? true) !== false, 'about' => $about];
    }

    /** Only copies that were made by themselves are ever cleared away, the oldest first. */
    public function tidy(int $most): void
    {
        $own = array_values(array_filter($this->copies(), fn (array $copy): bool => in_array($copy['why'], ['restore', 'version', 'mods'], true)));
        $old = array_slice($own, max(1, $most));
        $old === [] || $this->files->remove(...array_map(fn (array $copy): string => self::COPIES."/{$copy['id']}", $old));
    }

    public function name(string $name): void
    {
        throw_unless(preg_match(self::NAME, $name) === 1, new Refused('bad_name', 422));
    }

    /** The world that is loaded moves only while the server is off. */
    private function idle(): void
    {
        throw_if($this->console->state() !== 'offline', new Refused('running'));
    }

    /** @return list<string> */
    private function parts(string $path): array
    {
        return array_values(array_filter([$path, $this->twin($path)], fn (string $part): bool => $this->files->size($part) !== null));
    }

    private function twin(string $path): string
    {
        return substr($path, 0, -4).'.twld';
    }

    /** @param array<string, mixed> $note */
    private function note(string $id, array $note): void
    {
        $this->files->write(self::COPIES."/$id/note.json", (string) json_encode($note));
    }

    private static function id(): string
    {
        return gmdate('Ymd-His').'-'.bin2hex(random_bytes(2));
    }

    public static function isId(string $id): bool
    {
        return preg_match('/^\d{8}-\d{6}-[0-9a-f]{4}$/D', $id) === 1;
    }

    public static function join(string $folder, string $name): string
    {
        return ltrim("$folder/$name", '/');
    }
}
