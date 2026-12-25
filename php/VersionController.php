<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class VersionController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'version', ...self::READ);
        $files = new ServerFiles($server);
        $all = Releases::all($place->kind);
        $last = Change::query()->where('server_id', $server->id)->latest('id')->first();
        $mine = $files->in(ServerFiles::OURS);

        return new JsonResponse(['kind' => $place->kind->value, 'state' => (new Console($server))->state(), 'now' => Program::version($place, $files), 'newest' => Releases::newest($place->kind), 'all' => $all === null ? null : array_slice($all, 0, 30),
            'open' => Allowed::limit($server, 'version', true) !== false, 'change' => $last?->shown(), 'back' => $last !== null && $last->state === 'done' && isset($mine["program-$last->id"])]);
    }

    /** Asked every few seconds while it works: only our own table. */
    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'version');

        return new JsonResponse(['change' => Change::query()->where('server_id', $server->id)->latest('id')->first()?->shown()]);
    }

    public function change(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'version', 'file.delete', ...self::WRITE);
        $version = (string) $request->validate(['version' => ['required', 'string', 'max:60']])['version'];
        throw_if(Allowed::limit($server, 'version', true) === false, new Refused('plan', 403));
        throw_unless(in_array($version, array_column(Releases::all($place->kind) ?? [], 'version'), true), new Refused('no_version', 404));
        $this->off($server);
        $files = new ServerFiles($server);
        $change = $this->alone($server, function () use ($request, $server, $place, $version, $files): Change {
            throw_if(Change::query()->where('server_id', $server->id)->where('state', 'halted')->exists(), new Refused('halted'));

            return Change::query()->create(['server_id' => $server->id, 'user_id' => $request->user()->id, 'kind' => $place->kind->value, 'was' => Program::version($place, $files), 'version' => $version, 'step' => 'fetch', 'state' => 'running', 'beat' => time(), 'made' => time()]);
        });
        Work::dispatch($change->id);
        $this->log($server, 'version_begun', ['version' => $version]);

        return $this->index($request, $server);
    }

    /** The version before, or a change that stopped half way goes on from where it stood. */
    public function back(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'version', 'file.delete', ...self::WRITE);
        $this->off($server);
        $change = $this->alone($server, function () use ($server): Change {
            $last = Change::query()->where('server_id', $server->id)->latest('id')->first() ?? throw new Refused('no_version', 404);
            if ($last->state === 'halted') {
                $last->forceFill(['state' => 'running', 'tries' => 0, 'beat' => time(), 'why' => $last->step === 'back' && $last->why !== 'running' ? $last->why : null])->save();

                return $last;
            }
            throw_unless($last->state === 'done' && isset((new ServerFiles($server))->in(ServerFiles::OURS)["program-$last->id"]), new Refused('no_version', 404));
            $last->forceFill(['state' => 'running', 'step' => 'back', 'tries' => 0, 'beat' => time(), 'why' => null])->save();

            return $last;
        });
        Work::dispatch($change->id);

        return $this->index($request, $server);
    }

    private function off(Server $server): void
    {
        throw_unless((new Console($server))->state() === 'offline', new Refused('running'));
    }
}
