<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    private const string NAMES = ServerFiles::OURS.'/banned.json';

    /** Bans and the list of who may join. Who is in the game is asked apart (OverviewController::online). */
    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::READ);
        $files = new ServerFiles($server);
        $data = ['kind' => $place->kind->value, 'state' => (new Console($server))->state(), 'bans' => [], 'readable' => true, 'whitelist' => null];
        if ($place->kind === Kind::TShock) {
            try {
                $data['bans'] = $this->bans($files);
            } catch (Refused) {
                $data['readable'] = false;
            }
            $settings = json_decode((string) $files->text('tshock/config.json'), true, 64);
            $data['whitelist'] = ['on' => ($settings['Settings']['EnableWhitelist'] ?? false) === true, 'list' => Whitelist::read($files->text(Whitelist::FILE) ?? '')];
        } else {
            $data['bans'] = array_map(fn (array $ban): array => $ban + ['kind' => 'ip', 'reason' => '', 'by' => '', 'at' => null, 'until' => null], Bans::read($files->text(self::list($place)) ?? ''));
        }

        return new JsonResponse($data);
    }

    public function kick(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $data = $request->validate($this->who() + ['reason' => ['nullable', 'string', 'max:100']]);
        $console = new Console($server);
        $target = $this->target($place, $console, $data);
        $console->say($place->kind === Kind::TShock ? "kick $target ".Say::quoted(Say::line($data['reason'] ?? '', 100)) : "kick $target");
        $this->log($server, 'kick', ['player' => $data['name'], 'reason' => Say::line($data['reason'] ?? '', 100)]);

        return $this->gone($place, $console, $data['name'], $data['slot'] ?? null);
    }

    public function ban(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $data = $request->validate($this->who() + ['reason' => ['nullable', 'string', 'max:100'], 'minutes' => ['nullable', 'integer', 'between:1,5256000'], 'address' => ['boolean']]);
        $console = new Console($server);
        $target = $this->target($place, $console, $data);
        $known = $place->kind === Kind::TShock ? rescue(fn (): array => array_column((new Accounts(new ServerFiles($server)))->read()['bans'], 'id'), null, false) : null;
        if ($place->kind === Kind::TShock) {
            // Without a word more TShock bans the address, too, and with it everybody who shares it.
            $console->say("ban add $target ".Say::quoted(Say::line($data['reason'] ?? '', 100) ?: '-').' '.self::span($data['minutes'] ?? null).(($data['address'] ?? false) ? '' : ' -u -a'));
        } else {
            throw_if(isset($data['minutes']), new Refused('not_this_kind', 422));
            $console->say("ban $target");
        }
        $this->log($server, 'ban', ['player' => $data['name'], 'reason' => Say::line($data['reason'] ?? '', 100)]);
        $answer = $this->gone($place, $console, $data['name'], $data['slot'] ?? null);
        $known === null || rescue(fn () => $this->remember(new ServerFiles($server), $known, $data['name']));

        return $answer;
    }

    /**
     * TShock notes a computer or an address, not who it was. The name is kept beside it, so that the ban can be found again.
     *
     * @param  list<int>  $known  the bans from before
     */
    private function remember(ServerFiles $files, array $known, string $name): void
    {
        $now = array_column((new Accounts($files))->read()['bans'], 'id');
        $new = array_diff($now, $known);
        if ($new === []) {
            return;
        }
        $files->folder(ServerFiles::OURS);
        $files->write(self::NAMES, (string) json_encode(array_intersect_key(self::names($files), array_flip($now)) + array_fill_keys($new, $name), JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT));
    }

    /** @return array<int, string> */
    private static function names(ServerFiles $files): array
    {
        $all = json_decode((string) $files->text(self::NAMES), true, 3);

        return array_filter(is_array($all) ? $all : [], fn (mixed $name): bool => is_string($name));
    }

    /** @return list<array<string, mixed>> */
    private function bans(ServerFiles $files): array
    {
        $names = self::names($files);

        return array_map(fn (array $ban): array => $ban['name'] === '' ? ['name' => mb_substr($names[$ban['id']] ?? '', 0, 100)] + $ban : $ban, (new Accounts($files))->read()['bans']);
    }

    /** Somebody who is not in the game, by name: only TShock can do that. */
    public function banName(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console', ...self::READ);
        $this->only($place, Kind::TShock);
        $data = $request->validate(['name' => ['required', 'string', 'max:40', 'not_regex:/[\x00-\x1f\x7f]/'], 'reason' => ['nullable', 'string', 'max:100'], 'minutes' => ['nullable', 'integer', 'between:1,5256000']]);
        $answer = (new Console($server))->ask('ban add '.Say::quoted("name:$data[name]").' '.Say::quoted(Say::line($data['reason'] ?? '', 100) ?: '-').' '.self::span($data['minutes'] ?? null).' -e',
            fn (array $new): ?bool => array_any($new, fn (string $line): bool => str_starts_with($line, 'Ban added.')) ? true : null, 5);
        throw_if($answer === null, new Refused('no_answer'));
        $this->log($server, 'ban', ['player' => $data['name'], 'reason' => Say::line($data['reason'] ?? '', 100)]);

        return $this->index($request, $server);
    }

    public function pardon(Request $request, Server $server, string $ban): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::WRITE);
        $files = new ServerFiles($server);
        if ($place->kind === Kind::TShock) {
            $this->may($request, $server, 'players', 'control.console');
            $found = array_find((new Accounts($files))->read()['bans'], fn (array $one): bool => (string) $one['id'] === $ban) ?? throw new Refused('no_ban', 404);
            $answer = (new Console($server))->ask('ban del '.$found['id'], fn (array $new): ?bool => array_any($new, fn (string $line): bool => str_contains($line, 'marked as expired')) ? true : null, 5);
            throw_if($answer === null, new Refused('no_answer'));
        } else {
            $this->alone($server, function () use ($files, $place, $ban, &$found): void {
                $text = $files->text(self::list($place)) ?? '';
                $found = array_find(Bans::read($text), fn (array $one): bool => $one['id'] === $ban) ?? throw new Refused('no_ban', 404);
                // The game reads the list whenever somebody joins, so this counts at once.
                $files->write(self::list($place), (string) Bans::without($text, $ban));
            });
        }
        $this->log($server, 'pardon', ['player' => $found['name'] === '' ? '#'.$ban : $found['name']]);

        return $this->index($request, $server);
    }

    public function whitelist(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::WRITE);
        $this->only($place, Kind::TShock);
        $data = $request->validate(['on' => ['required', 'boolean'], 'list' => ['present', 'array', 'max:500'], 'list.*' => ['required', 'string', 'max:50']]);
        foreach ($data['list'] as $one) {
            throw_unless(Whitelist::good($one), new Refused('bad_address', 422, ['name' => $one]));
        }
        $list = array_values(array_unique($data['list']));
        // Switched on without a line it would lock out everybody.
        throw_if($data['on'] && $list === [], new Refused('whitelist_empty', 422));
        $this->alone($server, function () use ($request, $server, $place, $data, $list): void {
            $files = new ServerFiles($server);
            $files->write(Whitelist::FILE, Whitelist::write($files->text(Whitelist::FILE) ?? '', $list));
            (new Sheets($files, $place, $request->user()))->save('tshock', ['EnableWhitelist' => (bool) $data['on']], null);
        });
        $console = new Console($server);
        $request->user()->can('control.console', $server) && $console->state() === 'running' && $console->say('reload');
        $this->log($server, 'whitelist', ['count' => count($list), 'on' => $data['on'] ? 'on' : 'off']);

        return $this->index($request, $server);
    }

    /** @return array<string, mixed> */
    private function who(): array
    {
        return ['name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1f\x7f]/'], 'slot' => ['nullable', 'integer', 'between:0,255']];
    }

    /**
     * Looks who is there now: between the list on the screen and the click somebody else may sit on that number.
     *
     * @param  array<string, mixed>  $data
     */
    private function target(Place $place, Console $console, array $data): string
    {
        throw_unless($console->state() === 'running', new Refused('offline'));
        $now = $console->ask(Online::command($place->kind), fn (array $new): ?array => Online::read($place->kind, $new)) ?? throw new Refused('no_answer');
        $same = array_filter($now['players'], fn (array $one): bool => $one['name'] === $data['name'] && $one['slot'] === ($data['slot'] ?? null));
        throw_unless($now['sure'] && count($same) === 1, new Refused('no_player', 404, ['name' => $data['name']]));

        return $place->kind === Kind::TShock ? "tsi:$data[slot]" : $data['name'];
    }

    /** What counts is whether the person is really out. */
    private function gone(Place $place, Console $console, string $name, ?int $slot): JsonResponse
    {
        usleep(800_000);
        $now = $console->ask(Online::command($place->kind), fn (array $new): ?array => Online::read($place->kind, $new)) ?? throw new Refused('no_answer');
        throw_if(array_any($now['players'], fn (array $one): bool => $one['name'] === $name && $one['slot'] === $slot), new Refused('still_there', 409, ['name' => $name]));

        return new JsonResponse($now);
    }

    private static function list(Place $place): string
    {
        return Place::path((string) $place->value('banlist')) ?: 'banlist.txt';
    }

    private static function span(?int $minutes): string
    {
        return $minutes === null ? '0' : "{$minutes}m";
    }

    // Accounts and groups of TShock

    public function accounts(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'accounts', ...self::READ);
        $this->only($place, Kind::TShock);
        $all = (new Accounts(new ServerFiles($server)))->read();
        unset($all['bans']);

        return new JsonResponse($all + ['state' => (new Console($server))->state()]);
    }

    /** With a password: a new account, or a new password for one that is there. Without: another group. */
    public function account(Request $request, Server $server): JsonResponse
    {
        // The right first, here and below: what a request lacks is nobody else's business.
        $this->may($request, $server, 'accounts', ...self::WRITE);
        $data = $request->validate(['name' => $this->named(), 'password' => ['nullable', 'string', 'min:4', 'max:72', 'not_regex:/[\x00-\x1f\x7f]/'], 'group' => $this->named()]);
        $password = $data['password'] ?? null;

        return $this->edit($request, $server, 'account', ['name' => $data['name'], 'group' => $data['group']], $password !== null, fn (Accounts $accounts) => $accounts->set($data['name'], $password, $data['group']),
            'user group '.Say::quoted($data['name']).' '.Say::quoted($data['group']),
            fn (array $now): bool => array_any($now['accounts'], fn (array $one): bool => $one['name'] === $data['name'] && $one['group'] === $data['group']));
    }

    public function dropAccount(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'accounts', ...self::WRITE);
        $data = $request->validate(['name' => $this->named()]);

        return $this->edit($request, $server, 'account_deleted', $data, false, fn (Accounts $accounts) => $accounts->drop($data['name']), 'user del '.Say::quoted($data['name']),
            fn (array $now): bool => ! in_array($data['name'], array_column($now['accounts'], 'name'), true));
    }

    public function group(Request $request, Server $server): JsonResponse
    {
        // The right first: what is asked next would already tell which groups there are.
        $this->may($request, $server, 'accounts', ...self::READ);
        $data = $request->validate(['name' => $this->named(), 'parent' => $this->named()]);
        $all = (new Accounts(new ServerFiles($server)))->read()['groups'];
        throw_unless(in_array($data['parent'], array_column($all, 'name'), true), new Refused('no_group', 404));

        return $this->edit($request, $server, 'group', ['name' => $data['name']], false, fn (Accounts $accounts) => $accounts->group($data['name'], $data['parent']),
            ['group add '.Say::quoted($data['name']), 'group parent '.Say::quoted($data['name']).' '.Say::quoted($data['parent'])],
            fn (array $now): bool => array_any($now['groups'], fn (array $one): bool => $one['name'] === $data['name'] && $one['parent'] === $data['parent']));
    }

    public function dropGroup(Request $request, Server $server): JsonResponse
    {
        // The right first: what is asked next would already tell which groups there are.
        $this->may($request, $server, 'accounts', ...self::READ);
        $data = $request->validate(['name' => $this->named()]);
        $files = new ServerFiles($server);
        $all = (new Accounts($files))->read();
        $settings = (string) $files->text('tshock/config.json');
        // Without the groups for new people and guests nobody could join any more.
        $used = array_any($all['accounts'], fn (array $one): bool => $one['group'] === $data['name']) || array_any($all['groups'], fn (array $one): bool => $one['parent'] === $data['name'])
            || preg_match('/"Default\w*Group\w*"\s*:\s*'.preg_quote((string) json_encode($data['name']), '/').'/', $settings) === 1 || in_array($data['name'], ['guest', 'default', 'superadmin'], true);
        throw_if($used, new Refused('group_used', 409, ['name' => $data['name']]));

        return $this->edit($request, $server, 'group_deleted', $data, false, fn (Accounts $accounts) => $accounts->group($data['name'], null), 'group del '.Say::quoted($data['name']),
            fn (array $now): bool => ! in_array($data['name'], array_column($now['groups'], 'name'), true));
    }

    public function right(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'accounts', ...self::WRITE);
        $data = $request->validate(['group' => $this->named(), 'right' => ['required', 'string', 'max:100', 'regex:/^!?(?:[\w-]+\.)*(?:[\w-]+|\*)$/D'], 'on' => ['required', 'boolean']]);

        return $this->edit($request, $server, 'group_right', ['name' => $data['group'], 'right' => ($data['on'] ? '+' : '-').$data['right']], false,
            fn (Accounts $accounts) => $accounts->right($data['group'], $data['right'], (bool) $data['on']), 'group '.($data['on'] ? 'addperm ' : 'delperm ').Say::quoted($data['group'])." $data[right]",
            fn (array $now): bool => array_any($now['groups'], fn (array $one): bool => $one['name'] === $data['group'] && in_array($data['right'], $one['rights'], true) === (bool) $data['on']));
    }

    /** @return list<string> */
    private function named(): array
    {
        return ['required', 'string', 'max:32', 'not_regex:/[\x00-\x1f\x7f"\\\\,]/', 'not_regex:/^\s|\s$/'];
    }

    /**
     * On a running server its own command does it, otherwise its database; afterwards the database says whether it happened.
     *
     * @param  array<string, string>  $about
     * @param  string|list<string>  $commands
     */
    private function edit(Request $request, Server $server, string $log, array $about, bool $secret, \Closure $offline, string|array $commands, \Closure $done): JsonResponse
    {
        $place = $this->may($request, $server, 'accounts', ...self::WRITE);
        $this->only($place, Kind::TShock);
        $console = new Console($server);
        $state = $console->state();
        throw_unless($state === 'offline' || $state === 'running' && ! $secret, new Refused($secret ? 'password_off' : 'busy'));
        $files = new ServerFiles($server);
        if ($state === 'offline') {
            $this->alone($server, fn () => $offline(new Accounts($files)));
        } else {
            $this->may($request, $server, 'accounts', 'control.console');
            foreach ((array) $commands as $command) {
                $console->tell($command, 3);
            }
        }
        $files->fresh();
        $now = (new Accounts($files))->read();
        throw_unless($done($now), new Refused('not_done'));
        unset($now['bans']);
        $this->log($server, $log, $about);

        return new JsonResponse($now + ['state' => $state]);
    }
}
