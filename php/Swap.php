<?php

declare(strict_types=1);

namespace Terraria;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Puts another version of the program on a server: fetch, unpack, check, copy the world, exchange. Nothing of the program that runs now is touched
 * before the new one was found whole, and what is taken out is kept for the way back. What is left to do is read from the folders each time, so a
 * step that broke off can simply be done again.
 */
final class Swap
{
    private const int STALL = 240;

    private ServerFiles $files;

    private Place $place;

    public function __construct(private readonly Change $change)
    {
        $server = Server::query()->findOrFail($change->server_id);
        $this->files = new ServerFiles($server);
        $this->place = Place::of($server, $this->files);
    }

    /** Does the step the change is at. @return int|null seconds until the next look; null: nothing more to do */
    public function step(): ?int
    {
        $console = new Console($this->place->server);
        // Somebody started the server meanwhile: its files stay as they are.
        throw_if(in_array($this->change->step, ['swap', 'back'], true) && $console->state() !== 'offline', new Refused('running'));
        if ($this->change->step === 'fetch' && ! $this->fetch()) {
            return 4;
        }

        return match ($this->change->step) {
            'fetch' => $this->next('unpack'),
            'unpack' => $this->unpack(),
            'check' => $this->check(),
            'keep' => $this->keep(),
            'swap' => $this->swap(),
            default => $this->back(),
        };
    }

    private function next(string $step): int
    {
        $this->change->forceFill(['step' => $step, 'tries' => 0, 'beat' => time()])->save();

        return 0;
    }

    private function fetch(): bool
    {
        $data = $this->change->data ?? [];
        if (! isset($data['size'])) {
            $file = Releases::file($this->place->kind, $this->change->version, self::arm($this->place->server));
            isset($this->files->in(ServerFiles::OURS)['new']) && $this->files->remove(Program::ARRIVAL);
            $this->files->folder(Program::ARRIVAL);
            $this->change->remember(['size' => $file['size'], 'got' => 0, 'moved' => time()]);
            try {
                $this->files->pull($file['url'], Program::ARRIVAL, $file['name']);
            } catch (DaemonConnectionException $problem) {
                // The owner of the node can switch downloads off.
                throw str_contains($problem->getMessage(), 'not currently enabled') ? new Refused('no_pull') : $problem;
            }

            return false;
        }
        $got = $this->files->size(Program::ARRIVAL.'/program.zip') ?? 0;
        if ($got >= $data['size']) {
            throw_if($got > $data['size'], new Refused('program_damaged'));

            return true;
        }
        if ($got > $data['got']) {
            $this->change->remember(['got' => $got, 'moved' => time()]);
        } elseif (time() - $data['moved'] > self::STALL) {
            throw new Refused('not_fetched');
        }

        return false;
    }

    private function unpack(): int
    {
        $this->files->unpack(Program::ARRIVAL, 'program.zip');
        // TShock packs a tar into its zip.
        foreach ($this->files->in(Program::ARRIVAL) as $name => $entry) {
            if (! $entry['folder'] && str_ends_with((string) $name, '.tar')) {
                $this->files->unpack(Program::ARRIVAL, (string) $name);
                break;
            }
        }

        return $this->next('check');
    }

    private function check(): int
    {
        $main = Program::main($this->place->kind);
        $from = Program::ARRIVAL;
        if ($this->place->kind === Kind::Vanilla) {
            // "1462/Linux": beside it lie the servers for other systems.
            $number = array_find(array_keys($this->files->in($from)), fn (int|string $name): bool => preg_match('/^\d{4,5}$/D', (string) $name) === 1);
            $from .= "/$number/Linux";
        }
        throw_unless(($this->files->size("$from/$main") ?? 0) > 1000, new Refused('program_damaged'));
        if ($this->place->kind === Kind::TShock) {
            preg_match('#"TShockAPI/(\d+(?:\.\d+)+)"#', (string) $this->files->head("$from/ServerPlugins/TShockAPI.deps.json", 4096), $part);
            throw_unless(Program::same($part[1] ?? null, $this->change->version), new Refused('program_damaged'));
        }
        $names = [];
        foreach ($this->files->in($from) as $name => $entry) {
            $name = (string) $name;
            if (Program::theirs($name) || Program::needless($name)) {
                continue;
            }
            // In this folder lie the plugins of the person, too: only its files are exchanged, never the folder.
            if ($name === 'ServerPlugins' && $entry['folder']) {
                foreach (array_keys($this->files->in("$from/$name")) as $inner) {
                    $names[] = "$name/$inner";
                }
            } else {
                $names[] = $name;
            }
        }
        $this->files->fresh();
        $old = array_values(array_filter($names, fn (string $name): bool => $this->has('', $name)));
        $this->change->remember(['from' => $from, 'names' => $names, 'old' => $old]);

        return $this->next('keep');
    }

    /** A newer game writes the world in a new way, and the older one can then no longer read it. */
    private function keep(): int
    {
        $world = $this->place->world();
        if ($world !== null && $this->files->size($world) !== null && ! isset($this->change->data['copy'])) {
            $worlds = new Worlds($this->files, $this->place, new Console($this->place->server));
            $this->change->remember(['copy' => $worlds->keep(substr(basename($world), 0, -4), 'version', User::query()->find($this->change->user_id)?->username ?? '')]);
        }

        return $this->next('swap');
    }

    private function swap(): ?int
    {
        $data = $this->change->data;
        $old = $this->change->old();
        $this->files->folder($old);
        array_any($data['names'], fn (string $name): bool => str_contains($name, '/')) && $this->files->folder("$old/ServerPlugins");
        $this->move($data['names'], '', $old, $data['from']);
        array_any($data['names'], fn (string $name): bool => str_contains($name, '/')) && $this->files->folder('ServerPlugins');
        $this->move($data['names'], $data['from'], '', null);
        foreach ([Program::main($this->place->kind), 'TerrariaServer', 'TShock.Installer'] as $name) {
            $this->has('', $name) && $this->files->runnable($name);
        }
        throw_unless(array_all($data['names'], fn (string $name): bool => $this->has('', $name)), new Refused('program_damaged'));
        $this->files->remove(Program::ARRIVAL);
        // One way back is enough: each of these is some hundred megabytes.
        foreach (array_keys($this->files->in(ServerFiles::OURS)) as $name) {
            preg_match('/^program-(\d+)$/D', (string) $name, $part) === 1 && (int) $part[1] !== $this->change->id && $this->files->remove(ServerFiles::OURS."/$name");
        }
        $this->end('done', 'version');

        return null;
    }

    private function back(): ?int
    {
        $data = $this->change->data;
        $old = $this->change->old();
        $bin = ServerFiles::OURS.'/gone';
        if ($data !== null && isset($data['names'])) {
            $this->files->folder("$bin/ServerPlugins");
            // What the new version brought goes: where the old file still waits, or where there was none.
            $brought = array_values(array_filter($data['names'], fn (string $name): bool => $this->has($old, $name) || ! in_array($name, $data['old'], true) && $this->has('', $name)));
            $this->move($brought, '', $bin, null);
            $this->move($data['old'], $old, '', null);
            $this->files->remove($bin);
        }
        foreach ([Program::ARRIVAL, $old] as $folder) {
            isset($this->files->in(ServerFiles::OURS)[basename($folder)]) && $this->files->remove($folder);
        }
        $this->end($this->change->why === null ? 'undone' : 'failed', $this->change->why === null ? 'version_back' : null);

        return null;
    }

    private function end(string $state, ?string $log): void
    {
        $this->change->forceFill(['state' => $state, 'beat' => time()])->save();
        $log === null || Activity::event("server:terraria.$log")->subject($this->place->server)->actor(User::query()->find($this->change->user_id) ?? $this->place->server->user)
            ->property(['version' => $log === 'version' ? $this->change->version : (string) $this->change->was])->log();
    }

    /**
     * Moves what is in $from and not yet in $to.
     *
     * @param  list<string>  $names
     * @param  string|null  $only  move only what is also in here
     */
    private function move(array $names, string $from, string $to, ?string $only): void
    {
        $moves = [];
        foreach ($names as $name) {
            if ($this->has($from, $name) && ! $this->has($to, $name) && ($only === null || $this->has($only, $name))) {
                $moves[] = ['from' => Worlds::join($from, $name), 'to' => Worlds::join($to, $name)];
            }
        }
        $moves === [] || $this->files->move($moves);
    }

    private function has(string $folder, string $name): bool
    {
        $path = Worlds::join($folder, $name);

        return isset($this->files->in(ServerFiles::above($path))[basename($path)]);
    }

    private static function arm(Server $server): bool
    {
        $about = rescue(fn (): array => (array) json_decode((string) json_encode(\Pterodactyl\Facades\Daemon::node($server->node)->systemInformation()), true), [], false);

        return str_contains(strtolower((string) ($about['architecture'] ?? '')), 'arm');
    }
}
