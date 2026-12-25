<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class SettingsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);

        return new JsonResponse(['sheets' => (new Sheets(new ServerFiles($server), $place, $request->user()))->all(), 'state' => (new Console($server))->state(), 'kind' => $place->kind->value]);
    }

    public function show(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);

        return new JsonResponse((new Sheets(new ServerFiles($server), $place, $request->user()))->show(self::sheet($request)));
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $data = $request->validate(['values' => ['required', 'array', 'max:200'], 'sum' => ['required', 'string', 'size:40']]);
        // The panel turns an empty text into nothing at all; here nothing at all means "take the line out".
        $values = array_map(fn (mixed $value): mixed => $value ?? '', $data['values']);

        return $this->write($request, $server, $place, fn (Sheets $sheets, string $id): array => $sheets->save($id, $values, $data['sum']), 'settings');
    }

    public function undo(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);

        return $this->write($request, $server, $place, function (Sheets $sheets, string $id) use ($server): array {
            $history = new History(new ServerFiles($server));
            $names = $sheets->save($id, $history->values($id), null, true);
            $history->used($id);

            return $names;
        }, 'settings_back');
    }

    private function write(Request $request, Server $server, Place $place, \Closure $work, string $log): JsonResponse
    {
        $id = self::sheet($request);
        $names = $this->alone($server, fn (): array => $work(new Sheets(new ServerFiles($server), $place, $request->user()), $id));
        $names === [] || $this->log($server, $log, ['file' => $id, 'names' => implode(', ', array_slice($names, 0, 20))]);
        // TShock reads its settings anew on request; the others only at a start.
        $console = new Console($server);
        $live = false;
        if ($names !== [] && $id === 'tshock' && $request->user()->can('control.console', $server) && $console->state() === 'running') {
            $live = $console->ask('reload', fn (array $new): ?bool => array_any($new, fn (string $line): bool => str_contains(strtolower($line), 'reload complete')) ? true : null, 5) === true;
        }

        $sheet = (new Sheets(new ServerFiles($server), Place::of($server->refresh()), $request->user()))->show($id);
        // What stands on the command line is only read at a start.
        $live = $live && ! array_any($sheet['fields'], fn (array $one): bool => $one['from'] !== 'file' && in_array($one['key'], $names, true));

        return new JsonResponse(['sheet' => $sheet, 'names' => $names, 'live' => $live, 'restart' => ! $live && $names !== [] && $console->state() !== 'offline']);
    }

    private static function sheet(Request $request): string
    {
        return (string) $request->validate(['sheet' => ['required', 'string', 'max:160', 'regex:/^[\w:. -]+$/D']])['sheet'];
    }
}
