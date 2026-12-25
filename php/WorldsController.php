<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettings;

final class WorldsController extends Controller
{
    use Guards;
    use Hands;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $worlds = $this->worlds($server, $place);
        $path = $place->world();
        $user = $request->user();

        return new JsonResponse(['kind' => $place->kind->value, 'state' => (new Console($server))->state(), 'folder' => $place->worlds(), 'worlds' => $worlds->all(), 'copies' => $worlds->copies(),
            'next' => $path === null ? null : substr(basename($path), 0, -4), 'most' => $this->most($server), 'upload' => $server->node->upload_size * 1024 * 1024,
            'why' => $place->bound->refusal('world', $user), 'can' => ['switch' => $path !== null && $place->bound->open('world', $user), 'size' => $this->settable($place, 'autocreate', $user), 'difficulty' => $this->settable($place, 'difficulty', $user), 'seed' => $this->settable($place, 'seed', $user)]]);
    }

    /** Nothing is made yet: the game makes the world itself at the next start, because its file is not there. */
    public function create(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $data = $request->validate(['name' => ['required', 'string', 'max:40'], 'size' => ['required', 'integer', 'in:1,2,3'], 'difficulty' => ['required', 'integer', 'in:0,1,2,3'], 'evil' => ['required', 'integer', 'in:0,1,2'],
            'seed' => ['nullable', 'string', 'max:40', 'regex:/^[\p{L}\p{N} _.\'!-]*$/Du']]);
        $user = $request->user();
        $worlds = $this->worlds($server, $place);
        $worlds->name($data['name']);
        throw_if($worlds->has($data['name']), new Refused('name_taken', 409, ['name' => $data['name']]));
        $this->alone($server, function () use ($server, $place, $user, $data): void {
            $seed = trim((string) ($data['seed'] ?? ''));
            $values = $this->pointing($place, $data['name']);
            $evil = (int) $data['evil'];
            if ($this->settable($place, 'seed', $user)) {
                // "size.difficulty.evil.seed" says all four at once and is stronger than the other lines.
                $values['seed'] = $evil === 0 && $seed === '' ? '' : ($evil === 0 && ! preg_match('/^\d+$/D', $seed) ? $seed
                    : sprintf('%d.%d.%d.%s', $data['size'], $data['difficulty'] + 1, $evil ?: random_int(1, 2), $seed === '' ? (string) random_int(1, 2_147_483_646) : $seed));
            } else {
                throw_if($evil !== 0 || $seed !== '', new Refused('no_seed', 422));
            }
            foreach (['autocreate' => (string) $data['size'], 'difficulty' => (string) $data['difficulty']] as $key => $value) {
                if ($this->settable($place, $key, $user)) {
                    $values[$key] = $value;
                } elseif ($key === 'autocreate' && ($place->value($key) ?? '1') !== $value) {
                    throw new Refused('no_size', 422);
                }
            }
            $this->set($server, $place, $user, $values);
        });
        $this->log($server, 'world_made', ['world' => $data['name']]);

        return $this->index($request, $server->refresh());
    }

    public function choose(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $file = $this->file($request);
        $worlds = $this->worlds($server, $place);
        throw_unless($worlds->has($file), new Refused('no_world', 404));
        $about = $worlds->about($worlds->path($file));
        throw_if($about === null || ! $about['whole'], new Refused('half_a_world'));
        throw_if(Game::cannotRead($place, new ServerFiles($server), $about), new Refused('world_newer'));
        $this->alone($server, fn () => $this->set($server, $place, $request->user(), $this->pointing($place, $file)));
        $this->log($server, 'world_chosen', ['world' => $file]);

        return $this->index($request, $server->refresh());
    }

    public function keep(Request $request, Server $server): JsonResponse
    {
        return $this->change($request, $server, 'world_kept', function (Worlds $worlds, string $file, string $by) use ($server): void {
            $most = $this->most($server);
            throw_if($most > 0 && count(array_filter($worlds->copies(), fn (array $one): bool => $one['why'] === 'hand')) >= $most, new Refused('copies_full', 409, ['most' => $most]));
            $worlds->keep($file, 'hand', $by);
        });
    }

    public function double(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'worlds', ...self::WRITE);
        $to = (string) $request->validate(['to' => ['required', 'string', 'max:40']])['to'];

        return $this->change($request, $server, 'world_doubled', fn (Worlds $worlds, string $file) => $worlds->double($file, $to));
    }

    public function away(Request $request, Server $server): JsonResponse
    {
        return $this->change($request, $server, 'world_away', fn (Worlds $worlds, string $file, string $by) => $worlds->away($file, 'removed', $by), 'file.delete');
    }

    public function repair(Request $request, Server $server): JsonResponse
    {
        return $this->change($request, $server, 'world_repaired', fn (Worlds $worlds, string $file, string $by) => $worlds->repair($file, $by), 'file.delete');
    }

    public function back(Request $request, Server $server, string $copy): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', 'file.delete', ...self::WRITE);
        $worlds = $this->worlds($server, $place);
        $file = $this->alone($server, fn (): string => $worlds->back($copy, $request->user()->username));
        $this->log($server, 'world_back', ['world' => $file]);

        return $this->index($request, $server);
    }

    public function forget(Request $request, Server $server, string $copy): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', 'file.delete', ...self::READ);
        $worlds = $this->worlds($server, $place);
        $about = $worlds->copy($copy);
        $this->alone($server, fn () => $worlds->forget($copy));
        $this->log($server, 'copy_deleted', ['world' => $about['world']]);

        return $this->index($request, $server);
    }

    /** What was uploaded is looked at before it lies among the worlds. */
    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $data = $request->validate(['file' => ['required', 'string', 'max:125'], 'to' => ['required', 'string', 'max:40']]);
        $worlds = $this->worlds($server, $place);
        $this->alone($server, fn (): array => $worlds->take($data['file'], $data['to']));
        $this->log($server, 'world_taken', ['world' => $data['to']]);

        return $this->index($request, $server);
    }

    /** For the browser, straight from the node. A world that is being played is saved first. */
    public function link(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $data = $request->validate(['file' => ['nullable', 'string', 'max:120'], 'copy' => ['nullable', 'string', 'max:30'], 'mods' => ['boolean']]);
        $worlds = $this->worlds($server, $place);
        if (isset($data['copy'])) {
            $copy = $worlds->copy($data['copy']);
            throw_if($copy['world'] === '', new Refused('copy_damaged'));
            $path = Worlds::COPIES."/$data[copy]/$copy[world].wld";
        } else {
            $path = $worlds->path((string) ($data['file'] ?? ''));
            throw_unless($worlds->has((string) $data['file']), new Refused('no_world', 404));
            $request->user()->can('control.console', $server) && $worlds->saved($path);
        }
        // The part of the mods is a file of its own.
        if ($data['mods'] ?? false) {
            $path = substr($path, 0, -4).'.twld';
            throw_if((new ServerFiles($server))->size($path) === null, new Refused('no_world', 404));
        }

        return new JsonResponse(['url' => $this->download($request, $server, $path)]);
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'worlds', ...self::WRITE);

        return new JsonResponse($this->uploading($request, $server));
    }

    private function change(Request $request, Server $server, string $log, \Closure $work, string ...$more): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE, ...$more);
        $file = $this->file($request);
        $worlds = $this->worlds($server, $place);
        $this->alone($server, function () use ($work, $worlds, $file, $request): void {
            $work($worlds, $file, $request->user()->username);
            $worlds->tidy((int) (new ExtensionSettings('terraria')->get('copies') ?? 20));
        });
        $this->log($server, $log, ['world' => $file]);

        return $this->index($request, $server);
    }

    /** @return array<string, string> the settings that make the game load this file */
    private function pointing(Place $place, string $file): array
    {
        $now = (string) $place->value('world');
        // Written like the path that stands there now: "~/x", "./x" and "/home/container/x" all stay as they were.
        $folder = $now === '' ? Place::HOME.'/'.$place->worlds() : (str_contains($now, '/') ? dirname($now) : '');
        $values = ['world' => $folder === '' ? "$file.wld" : rtrim($folder, '/')."/$file.wld"];

        return $place->value('worldname') === null ? $values : $values + ['worldname' => $file];
    }

    /**
     * Checked as a whole before the first is written.
     *
     * @param  array<string, string>  $values
     */
    private function set(Server $server, Place $place, User $user, array $values): void
    {
        $bound = array_filter($values, fn (string $key): bool => $place->bound->has($key), ARRAY_FILTER_USE_KEY);
        foreach ($bound as $key => $value) {
            if ($place->bound->value($key) === $value) {
                unset($bound[$key]);

                continue;
            }
            $why = $place->bound->refusal($key, $user);
            throw_if($why !== null, new Refused($why ?? 'fixed', 403, ['name' => $key]));
            throw_unless($place->bound->takes($key, $value), new Refused('rule', 422, ['name' => $key]));
        }
        $lines = array_diff_key($values, array_filter($values, fn (string $key): bool => $place->bound->has($key), ARRAY_FILTER_USE_KEY));
        if ($lines !== []) {
            $path = $place->configFile() ?? throw new Refused('no_file');
            $files = new ServerFiles($server);
            $files->write($path, Lines::write($files->text($path) ?? '', $lines));
        }
        foreach ($bound as $key => $value) {
            $place->bound->set($key, $value);
        }
    }

    private function settable(Place $place, string $key, User $user): bool
    {
        return $place->settable($key) && $place->bound->open($key, $user);
    }

    private function file(Request $request): string
    {
        return (string) $request->validate(['file' => ['required', 'string', 'max:120']])['file'];
    }

    private function most(Server $server): int
    {
        return (int) Allowed::limit($server, 'copies', 0);
    }

    private function worlds(Server $server, Place $place): Worlds
    {
        return new Worlds(new ServerFiles($server), $place, new Console($server));
    }
}
