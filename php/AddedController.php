<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

/** Mods of tModLoader and plugins of TShock. The plain server takes neither. */
final class AddedController extends Controller
{
    use Guards;
    use Hands;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $this->only($place, Kind::TShock, Kind::TModLoader);

        return new JsonResponse((new Added(new ServerFiles($server), $place))->all() + ['kind' => $place->kind->value, 'state' => (new Console($server))->state(), 'open' => $this->open($server), 'upload' => $server->node->upload_size * 1024 * 1024]);
    }

    public function turn(Request $request, Server $server): JsonResponse
    {
        // The right first, here and below: what a request lacks is nobody else's business.
        $this->may($request, $server, 'mods', ...self::WRITE);
        $data = $request->validate(['id' => ['required', 'string', 'max:120'], 'on' => ['required', 'boolean']]);

        $data['on'] && $this->allowed($server);

        return $this->change($request, $server, $data['on'] ? 'added_on' : 'added_off', $data['id'], fn (Added $added) => $added->turn($data['id'], (bool) $data['on']));
    }

    public function take(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'mods', ...self::WRITE);
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:125']])['file'];
        $this->allowed($server);

        return $this->change($request, $server, 'added', $file, fn (Added $added) => $added->take($file));
    }

    public function drop(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'mods', 'file.delete', ...self::WRITE);
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:120']])['id'];

        return $this->change($request, $server, 'added_gone', $id, fn (Added $added) => $added->drop($id), 'file.delete');
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->only($this->may($request, $server, 'mods', ...self::WRITE), Kind::TShock, Kind::TModLoader);
        $this->allowed($server);

        return new JsonResponse($this->uploading($request, $server));
    }

    private function open(Server $server): bool
    {
        return Allowed::limit($server, 'mods', true) !== false;
    }

    /** Whether the plan lets anything be added. Switching off and removing stay possible. */
    private function allowed(Server $server): void
    {
        throw_unless($this->open($server), new Refused('plan', 403));
    }

    /** The program holds these files open while it runs, so on a running server the change counts from the next start on. */
    private function change(Request $request, Server $server, string $log, string $name, \Closure $work, string ...$more): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::WRITE, ...$more);
        $this->only($place, Kind::TShock, Kind::TModLoader);
        $this->alone($server, fn () => $work(new Added(new ServerFiles($server), $place)));
        $this->log($server, $log, ['name' => $name]);

        return $this->index($request, $server);
    }
}
