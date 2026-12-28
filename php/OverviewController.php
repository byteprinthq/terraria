<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    public function here(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $files = new ServerFiles($server);
        $console = new Console($server);
        $state = $console->state();
        $data = ['kind' => $place->kind->value, 'state' => $state, 'reads' => $user->can('file.read', $server) && $user->can('file.read-content', $server), 'asks' => $user->can('control.console', $server),
            'most' => (int) $place->bound->value('maxplayers') ?: null, 'world' => null, 'file' => null, 'version' => null, 'newer' => null, 'problems' => [], 'plan' => Plan::of($server)->shown(),
            // The last day, where the extension Insights is there and this person may see it.
            'day' => event('insights.figures', [$user, $server, 'day'])[0] ?? null, 'count' => Count::shown($server),
            'change' => Change::query()->where('server_id', $server->id)->whereIn('state', ['running', 'halted'])->first()?->shown()];
        if ($data['reads']) {
            $data['most'] ??= (int) ($place->config()['maxplayers'] ?? 0) ?: null;
            $path = $place->world();
            $data['file'] = $path === null ? null : substr(basename($path), 0, -4);
            $data['world'] = $path === null ? null : (new Worlds($files, $place, $console))->about($path);
            $data['version'] = Program::version($place, $files);
            $newest = Releases::newest($place->kind);
            $data['newer'] = Program::newer($newest, $data['version']) ? $newest : null;
            $data['problems'] = Checks::find($place, $files, $state, $data['world'], $data['asks'] && $state !== 'offline' ? $console->shown() : []);
        }

        return new JsonResponse($data);
    }

    /** Apart from the rest, because the game itself is asked, which takes a moment. */
    public function online(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view', 'control.console');
        $console = new Console($server);
        if ($console->state() !== 'running') {
            return new JsonResponse(['count' => null, 'players' => [], 'sure' => false]);
        }

        $found = $console->ask(Online::command($place->kind), fn (array $new): ?array => Online::read($place->kind, $new));
        Count::hand($server, $found['count'] ?? null);

        return new JsonResponse($found ?? ['count' => null, 'players' => [], 'sure' => false]);
    }

    /** Whether the game is asked every five minutes how many play. */
    public function count(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'act', 'control.console');
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        throw_unless(Count::heard(), new Refused('gone', 404));
        Count::set($request->user(), $server, $on);
        $this->log($server, $on ? 'count_on' : 'count_off');

        return new JsonResponse(Count::shown($server));
    }

    public function acts(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'act');

        return new JsonResponse(['acts' => Acts::all($place->kind), 'state' => (new Console($server))->state(), 'kind' => $place->kind->value]);
    }

    public function act(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'act', 'control.console');
        $data = $request->validate(['act' => ['required', 'string', 'max:20'], 'value' => ['nullable']]);
        $value = $data['value'] ?? null;
        throw_unless($value === null || is_string($value) || is_int($value), new Refused('value', 422));
        $act = Acts::command($place->kind, $data['act'], $value);
        $console = new Console($server);
        throw_unless($console->state() === 'running', new Refused('offline'));
        // A world that is changed for good is copied first, if this person may do that; otherwise it is not changed.
        if ($act['copy']) {
            $this->may($request, $server, 'worlds', ...self::WRITE);
            $path = $place->world() ?? throw new Refused('no_world', 404);
            $this->alone($server, fn (): string => (new Worlds(new ServerFiles($server), $place, $console))->keep(substr(basename($path), 0, -4), 'hand', $request->user()->username));
        }
        $answer = $data['act'] === 'save' ? $console->ask('save', fn (array $new): ?array => array_any($new, fn (string $line): bool => str_contains($line, 'Backing up world file')) ? [] : null, 20) : $console->tell($act['command']);
        throw_if($answer === null, new Refused('no_answer'));
        // The first line only repeats the command.
        $answer = array_values(array_filter($answer, fn (string $line): bool => ! str_contains($line, $act['command']) && ! str_contains($line, '%')));
        $this->log($server, 'act', ['act' => $data['act'].($value === null ? '' : " $value")]);

        return new JsonResponse(['answer' => array_slice(array_map(fn (string $line): string => mb_substr($line, 0, 300), $answer), -5)]);
    }

    public function say(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $data = $request->validate(['text' => ['required', 'string', 'max:200']]);
        (new Console($server))->say(Say::broadcast($place->kind, $data['text']));
        $this->log($server, 'said', ['text' => Say::line($data['text'])]);

        return new JsonResponse(null, 204);
    }

    public function plan(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart');
        $data = $request->validate(['what' => ['required', 'in:restart,save'], 'minutes' => ['nullable', 'integer', 'in:1,5,10,15,30,60'], 'daily' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/D'],
            'zone' => ['required_with:daily', 'nullable', 'timezone:all_with_bc'], 'message' => ['nullable', 'string', 'max:200']]);
        abort_unless(Watch::may($request->user(), $server, $data['what']), 403);
        $daily = $data['daily'] ?? null;
        throw_if($daily === null && ! isset($data['minutes']), new Refused('value', 422));
        throw_if($daily === null && (new Console($server))->state() !== 'running', new Refused('offline'));
        $at = $daily === null ? time() + 60 * (int) $data['minutes'] : Plan::next($daily, $data['zone'], time());
        $plan = Plan::of($server);
        $plan->forceFill(['user_id' => $request->user()->id, 'at' => $at, 'what' => $data['what'], 'daily' => $daily, 'zone' => $daily === null ? null : $data['zone'], 'message' => $data['message'] ?? null, 'said' => Plan::past($at), 'note' => null])->save();
        if ($daily === null) {
            $data['what'] === 'restart' && Zrzur::event('restart_coming', $server, ['server' => $server->name, 'minutes' => (int) $data['minutes']], url("/server/$server->uuidShort/terraria"));
            // The first warning at once, not at the next full minute.
            Watch::one($plan);
        }
        $this->log($server, 'planned', ['what' => $data['what'], 'when' => $daily ?? gmdate('Y-m-d H:i', $at).' UTC']);

        return new JsonResponse($plan->refresh()->shown());
    }

    public function calm(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'restart', 'control.console');
        $plan = Plan::of($server);
        // Half an hour before, the first warning was given: then it is also said that it does not come.
        $told = $plan->at !== null && $plan->what === 'restart' && $plan->at - time() <= 60 * max(Plan::WARNINGS);
        // In one step, so that the worker about to restart sees it or has already claimed it.
        if ($plan->exists && Plan::query()->whereKey($plan->id)->whereNotNull('at')->update(['at' => null, 'daily' => null, 'said' => null, 'note' => null]) === 1) {
            $console = new Console($server);
            $told && $console->state() === 'running' && $console->say(Say::broadcast($place->kind, Watch::words('game.called_off', $request->user()->language)));
            $this->log($server, 'planned_off');
        }

        return new JsonResponse(Plan::of($server)->shown());
    }
}
