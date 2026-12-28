<?php

// The extension on a real panel and node with a pretended TShock (game.py): tests/run.sh <panel>
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Subuser;
use Terraria\Count;
use Terraria\Plan;
use Terraria\Watch;

require __DIR__.'/setup.php';
try {
    $ask($viewer, 'GET', '/overview');
    if ($json('errors.0.code') === 'PagesAgreementRequired') {
        throw new RuntimeException('Not tried: Pages holds everybody on this panel until they agree to a page. Try again without such a page.');
    }
    // Who gets in, on every route. A viewer has only "view" and may list files.
    $sum = str_repeat('a', 40);
    $routes = [['GET', '/here', [], 200], ['GET', '/overview', [], 200], ['GET', '/online', [], 403], ['GET', '/acts', [], 403], ['POST', '/acts', ['act' => 'rain'], 403], ['POST', '/say', ['text' => 'x'], 403], ['POST', '/plan', ['what' => 'save', 'minutes' => 5], 403], ['DELETE', '/plan', [], 403], ['PUT', '/count', ['on' => true], 403],
        ['GET', '/settings', [], 403], ['GET', '/settings/sheet', ['sheet' => 'tshock'], 403], ['PUT', '/settings/sheet?sheet=tshock', ['values' => ['MaxSlots' => 3], 'sum' => $sum], 403], ['POST', '/settings/undo?sheet=tshock', [], 403],
        ['GET', '/players', [], 403], ['POST', '/players/kick', ['name' => 'x', 'slot' => 0], 403], ['POST', '/players/ban', ['name' => 'x', 'slot' => 0], 403], ['POST', '/bans', ['name' => 'x'], 403], ['DELETE', '/bans/1', [], 403], ['PUT', '/whitelist', ['on' => false, 'list' => []], 403],
        ['GET', '/accounts', [], 403], ['POST', '/accounts', ['name' => 'x', 'group' => 'owner'], 403], ['POST', '/accounts/delete', ['name' => 'Mara'], 403], ['POST', '/groups', ['name' => 'x', 'parent' => 'default'], 403], ['POST', '/groups/delete', ['name' => 'guest'], 403], ['PUT', '/groups/right', ['group' => 'guest', 'right' => 'x', 'on' => true], 403],
        ['GET', '/worlds', [], 403], ['GET', '/worlds/link', ['file' => 'world'], 403], ['POST', '/worlds', ['name' => 'x', 'size' => 1, 'difficulty' => 0, 'evil' => 0], 403], ['POST', '/worlds/choose', ['file' => 'world'], 403], ['POST', '/worlds/keep', ['file' => 'world'], 403], ['POST', '/worlds/double', ['file' => 'world', 'to' => 'x'], 403],
        ['POST', '/worlds/away', ['file' => 'world'], 403], ['POST', '/worlds/repair', ['file' => 'world'], 403], ['POST', '/worlds/upload', [], 403], ['POST', '/worlds/take', ['file' => 'a.wld', 'to' => 'a'], 403], ['POST', '/copies/20260101-000000-abcd', [], 403], ['DELETE', '/copies/20260101-000000-abcd', [], 403],
        ['GET', '/added', [], 403], ['PUT', '/added', ['id' => 'x', 'on' => true], 403], ['POST', '/added/upload', [], 403], ['POST', '/added/take', ['file' => 'x.dll'], 403], ['POST', '/added/drop', ['id' => 'x'], 403],
        ['GET', '/version', [], 403], ['GET', '/version/now', [], 403], ['POST', '/version', ['version' => '6.0.0'], 403], ['POST', '/version/back', [], 403]];
    foreach ($routes as [$method, $path, $body, $want]) {
        $is("viewer $method $path", $want, $ask($viewer, $method, $path, $body));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, $body));
        $is("nobody $method $path", 401, $ask(null, $method, $path, $body));
        // Closed by the owner of the panel: refused here, too, for somebody with every right.
        if ($want === 403) {
            \Plans\Plans::$open = false;
            $is("closed $method $path", 403, $ask($full, $method, $path, $body));
            \Plans\Plans::$open = true;
        }
    }

    // Whoever may not do it is told so, whatever is sent: what a request lacks is nobody else's business.
    foreach ($routes as [$method, $path, , $want]) {
        $method !== 'GET' && $want === 403 && $is("viewer, nothing sent: $method $path", 403, $ask($viewer, $method, $path, []));
    }

    // Off, and the first look
    $is('overview', [200, 'tshock', 'offline', 'Test', 8], [$ask($full, 'GET', '/overview'), $json('kind'), $json('state'), $json('world.name'), $json('most')]);
    foreach ([['POST', '/acts', ['act' => 'rain']], ['POST', '/say', ['text' => 'x']], ['POST', '/players/kick', ['name' => 'x', 'slot' => 0]], ['POST', '/plan', ['what' => 'restart', 'minutes' => 1]]] as [$method, $path, $body]) {
        $is("off: $path", [409, 'offline'], [$ask($full, $method, $path, $body), $json('stop')]);
    }
    // No refusal: the page asks this by itself, and "nobody knows" is the answer while it is off.
    $is('off: nobody knows who is on', [200, null, false], [$ask($full, 'GET', '/online'), $json('count'), $json('sure')]);
    $is('no accounts yet', [200, false], [$ask($full, 'GET', '/accounts'), $json('found')]);
    $power('start');
    $is('runs', 'running', $state());

    // Counting players, with an Insights that is only pretended
    foreach (['insights.keep', 'insights.figures'] as $name) {
        Event::forget($name);
    }
    $is('without Insights there is nothing to switch', [null, null, 404], [$ask($full, 'GET', '/overview') === 200 ? $json('count') : 'x', $json('day'), $ask($full, 'PUT', '/count', ['on' => true])]);
    $kept = [];
    Event::listen('insights.keep', function (mixed $of, array $figures) use (&$kept): int {
        $kept[] = $figures;

        return 1;
    });
    Event::listen('insights.figures', fn (mixed $user, mixed $of, string $range): array => ['range' => $range]);
    $is('off at first', [200, false, 'day'], [$ask($full, 'GET', '/overview'), $json('count.on'), $json('day.range')]);
    $is('on', [200, true], [$ask($full, 'PUT', '/count', ['on' => true]), $json('on')]);
    $one = (int) DB::table('terraria_counts')->value('server_id');
    new Count($one)->handle();
    $is('counted', [['people' => 2]], $kept);
    $is('and not again before five minutes', [true, false], [DB::table('terraria_counts')->value('due') > time() + 200, Count::waits()]);
    DB::table('terraria_counts')->update(['user_id' => $viewer->id]);
    new Count($one)->handle();
    $is('not in the name of somebody who may not', [1, 0], [count($kept), DB::table('terraria_counts')->count()]);
    $ask($full, 'PUT', '/count', ['on' => true]);
    $is('off again', [200, false, 0], [$ask($full, 'PUT', '/count', ['on' => false]), $json('on'), DB::table('terraria_counts')->count()]);

    // Players with names that look like commands
    $is('online', [200, 2, 'Al "x" /off'], [$ask($full, 'GET', '/online'), $json('count'), $json('players.0.name')]);
    $is('somebody else sits there now', [404, 'no_player'], [$ask($full, 'POST', '/players/kick', ['slot' => 0, 'name' => 'Bo, <b>B</b>']), $json('stop')]);
    $is('kick', [200, 1], [$ask($full, 'POST', '/players/kick', ['slot' => 0, 'name' => 'Al "x" /off', 'reason' => "x\"\noff"]), $json('count')]);
    $is('the reason stays one word', true, in_array('kick tsi:0 "x\\" off"', $told(), true));
    $is('twice', [404, 'no_player'], [$ask($full, 'POST', '/players/kick', ['slot' => 0, 'name' => 'Al "x" /off']), $json('stop')]);
    $is('ban', 200, $ask($full, 'POST', '/players/ban', ['slot' => 1, 'name' => 'Bo, <b>B</b>', 'reason' => 'why', 'minutes' => 60, 'address' => false]));
    $is('without the address', true, in_array('ban add tsi:1 "why" 60m -u -a', $told(), true));
    $is('the ban knows the name', [200, 'uuid', 'Bo, <b>B</b>'], [$ask($full, 'GET', '/players'), $json('bans.0.kind'), $json('bans.0.name')]);
    $is('nothing that belongs to a person', false, str_contains((string) $last->getContent(), 'uuid:'));
    $ban = $json('bans.0.id');
    $is('pardon', [200, []], [$ask($full, 'DELETE', "/bans/$ban"), $json('bans')]);
    $is('no such ban', [404, 'no_ban'], [$ask($full, 'DELETE', '/bans/999'), $json('stop')]);
    $is('by name', 200, $ask($full, 'POST', '/bans', ['name' => 'x" 0 -e; off', 'reason' => '']));
    $is('say', 204, $ask($full, 'POST', '/say', ['text' => "Hi \"all\"\noff"]));
    $is('one line', true, in_array('broadcast "Hi \\"all\\" off"', $told(), true));
    foreach ([['act' => 'off'], ['act' => 'wind', 'value' => '1; off'], ['act' => 'wind', 'value' => ['x']]] as $n => $bad) {
        $is("bad act $n", true, in_array($ask($full, 'POST', '/acts', $bad), [404, 422], true));
    }
    $is('act', 200, $ask($full, 'POST', '/acts', ['act' => 'wind', 'value' => 20]));
    $is('never switched off by words', false, in_array('off', $told(), true));

    // Settings
    $is('sheet', 200, $ask($full, 'GET', '/settings/sheet', ['sheet' => 'tshock']));
    $first = $json('sum');
    $is('no secrets go out', [false, false], [str_contains((string) $last->getContent(), 'never-shown'), in_array('MySqlPassword', array_column($json('fields'), 'key'), true)]);
    $is('save', [200, true, ['DefaultSpawnRate', 'PvPMode']], [$ask($full, 'PUT', '/settings/sheet?sheet=tshock', ['sum' => $first, 'values' => ['DefaultSpawnRate' => 500, 'PvPMode' => 'always']]), $json('live'), $json('names')]);
    $now = json_decode($files->getContent('/tshock/config.json'), true)['Settings'];
    $is('in the file, the rest untouched', [500, 'always', 'never-shown', 8], [$now['DefaultSpawnRate'], $now['PvPMode'], $now['MySqlPassword'], $now['MaxSlots']]);
    $is('somebody was faster', [409, 'changed'], [$ask($full, 'PUT', '/settings/sheet?sheet=tshock', ['sum' => $first, 'values' => ['DefaultSpawnRate' => 1]]), $json('stop')]);
    $ask($full, 'GET', '/settings/sheet', ['sheet' => 'tshock']);
    foreach ([['DefaultSpawnRate' => 'x'], ['MySqlPassword' => 'x'], ['Nope' => 1], ['PvPMode' => 'maybe'], ['RestApiEnabled' => true]] as $n => $bad) {
        $is("bad setting $n", 422, $ask($full, 'PUT', '/settings/sheet?sheet=tshock', ['sum' => $json('sum') ?? $first, 'values' => $bad]));
        $ask($full, 'GET', '/settings/sheet', ['sheet' => 'tshock']);
    }
    $ask($full, 'PUT', '/settings/sheet?sheet=tshock', ['sum' => $json('sum'), 'values' => ['MaxSlots' => 12]]);
    $is('a variable that is closed', ['fixed', '8'], [$json('stop'), (string) DB::table('server_variables')->where('server_id', $server->id)->where('variable_id', DB::table('egg_variables')->where('egg_id', $egg->id)->where('env_variable', 'MAX_SLOTS')->value('id'))->value('variable_value')]);
    $is('take back', [200, 600], [$ask($full, 'POST', '/settings/undo?sheet=tshock'), json_decode($files->getContent('/tshock/config.json'), true)['Settings']['DefaultSpawnRate']]);
    foreach (['../x', 'mod:../../x', 'mod:x.json', 'server/../..'] as $bad) {
        $is("sheet $bad", true, in_array($ask($full, 'GET', '/settings/sheet', ['sheet' => $bad]), [404, 422], true));
    }

    // Accounts while it runs, on the console
    $is('accounts', [200, ['Mara'], false], [$ask($full, 'GET', '/accounts'), array_column($json('accounts'), 'name'), preg_match('/HASHED|UUID-OF|203\.0/', (string) $last->getContent()) === 1]);
    $is('group', 200, $ask($full, 'POST', '/groups', ['name' => 'builders', 'parent' => 'default']));
    $is('right', 200, $ask($full, 'PUT', '/groups/right', ['group' => 'builders', 'right' => 'tshock.tp.self', 'on' => true]));
    $is('into it', 200, $ask($full, 'POST', '/accounts', ['name' => 'Mara', 'group' => 'builders']));
    $is('in use', [409, 'group_used'], [$ask($full, 'POST', '/groups/delete', ['name' => 'builders']), $json('stop')]);
    $is('no password on the console', [409, 'password_off'], [$ask($full, 'POST', '/accounts', ['name' => 'Neu', 'password' => 'S3cret-pw', 'group' => 'builders']), $json('stop')]);

    // Worlds while it runs
    foreach (['away', 'repair'] as $what) {
        $is("not while it runs: $what", [409, 'running'], [$ask($full, 'POST', "/worlds/$what", ['file' => 'world']), $json('stop')]);
    }
    $is('double', 200, $ask($full, 'POST', '/worlds/double', ['file' => 'world', 'to' => 'second one']));
    $is('saved first', true, in_array('save', $told(), true));
    // Which world is loaded stands in a value of the start here: the panel's own right for these is asked, too, and the answer says so.
    $is('choose without the right of the panel', [403, 'startup', 'world'], [$ask($some, 'POST', '/worlds/choose', ['file' => 'second one']), $json('stop'), $json('about.name')]);
    $is('new world without it', [403, 'startup'], [$ask($some, 'POST', '/worlds', ['name' => 'mine', 'size' => 1, 'difficulty' => 0, 'evil' => 0]), $json('stop')]);
    $is('the page knows', [200, false, 'startup'], [$ask($some, 'GET', '/worlds'), $json('can.switch'), $json('why')]);
    $is('nothing was changed', 'world', $json('next'));
    foreach (['owner' => $owner, 'administrator' => $admin] as $who => $one) {
        $is("$who chooses", [200, 'second one'], [$ask($one, 'POST', '/worlds/choose', ['file' => 'second one']), $json('next')]);
        $is("$who chooses back", [200, 'world'], [$ask($one, 'POST', '/worlds/choose', ['file' => 'world']), $json('next')]);
    }
    $is('choose', [200, 'second one'], [$ask($full, 'POST', '/worlds/choose', ['file' => 'second one']), $json('next')]);
    $is('the one that is played stays', [409, 'running'], [$ask($full, 'POST', '/worlds/away', ['file' => 'world']), $json('stop')]);
    foreach (['../x' => 422, 'a/b' => 422, "a\nb" => 422, 'world' => 409, '..' => 422] as $name => $code) {
        $is('name '.json_encode($name), $code, $ask($full, 'POST', '/worlds/double', ['file' => 'world', 'to' => (string) $name]));
    }
    \Plans\Plans::$limits = ['copies' => 1];
    $is('one copy', 200, $ask($full, 'POST', '/worlds/keep', ['file' => 'world']));
    $is('no more than the plan', [409, 'copies_full'], [$ask($full, 'POST', '/worlds/keep', ['file' => 'world']), $json('stop')]);
    \Plans\Plans::$limits = [];

    // A world that a newer game saved: the server cannot load it, so it is not let in and not chosen.
    $files->createDirectory('ServerPlugins', '/');
    $files->putContent('/ServerPlugins/TShockAPI.deps.json', '{"libraries": {"TShockAPI/6.2.1": {}}}');
    Cache::put('terraria:releases:tshock', [['version' => 'v6.2.1', 'title' => 'TShock 6.2.1 for Terraria 1.4.5.8', 'preview' => false, 'game' => '1.4.5.8']], 600);
    $files->putContent('/later.wld', world(['version' => 329]));
    $is('newer is not chosen', [409, 'world_newer'], [$ask($full, 'POST', '/worlds/choose', ['file' => 'later']), $json('stop')]);
    $ask($full, 'POST', '/worlds/upload');
    $files->putContent('/.terraria/arrivals/later.wld', world(['version' => 329]));
    $is('newer is not let in', [422, 'world_newer', false], [$ask($full, 'POST', '/worlds/take', ['file' => 'later.wld', 'to' => 'brought']), $json('stop'), in_array('brought.wld', array_column($files->getDirectory('/'), 'name'), true)]);
    // "second one" is the chosen world here.
    $loaded = $files->getContent('/second one.wld');
    $files->putContent('/second one.wld', world(['version' => 329]));
    $is('the loaded one is newer: said', true, in_array('world_newer', array_column($ask($full, 'GET', '/overview') === 200 ? $json('problems') : [], 'id'), true));
    $files->putContent('/second one.wld', $loaded);
    $files->deleteFiles('/', ['later.wld', 'ServerPlugins']);
    Cache::forget('terraria:releases:tshock');

    // While it stops, the game is writing its world: no copy of half a file.
    $files->putContent('/slow-stop', 'x');
    Daemon::server($server)->power('stop');
    $is('stopping', true, $until(fn (): bool => $state() === 'stopping', 15));
    $is('no copy while it stops', [409, 'stopping'], [$ask($full, 'POST', '/worlds/keep', ['file' => 'world']), $json('stop')]);
    $until(fn (): bool => $state() === 'offline', 60);
    $files->deleteFiles('/', ['slow-stop']);
    $power('start');

    // Restart by plan
    $is('plan', 200, $ask($full, 'POST', '/plan', ['what' => 'restart', 'minutes' => 5, 'message' => 'Back "soon"']));
    $is('warned at once', 1, count(array_filter($told(), fn (string $line): bool => str_starts_with($line, 'broadcast ') && str_contains($line, 'Back \\"soon\\"'))));
    Watch::one(Plan::of($server));
    $is('not twice', 1, count(array_filter($told(), fn (string $line): bool => str_contains($line, 'Back \\"soon\\"'))));
    $is('called off', [200, null], [$ask($full, 'DELETE', '/plan'), $json('at')]);
    $due = function (array $with = []) use ($server, $full): Plan {
        $plan = Plan::of($server);
        $plan->forceFill($with + ['user_id' => $full->id, 'at' => time() - 1, 'what' => 'save', 'daily' => null, 'zone' => null, 'message' => null, 'said' => [], 'note' => null])->save();

        return $plan->refresh();
    };
    $saves = fn (): int => count(array_keys($told(), 'save', true));
    $before = $saves();
    $plan = $due();
    $copy = Plan::query()->find($plan->id);
    Watch::one($plan);
    Watch::one($copy);
    sleep(1);
    $is('two workers, one save', $before + 1, $saves());
    \Plans\Plans::$open = false;
    Watch::one($due(['daily' => '04:00', 'zone' => 'UTC']));
    \Plans\Plans::$open = true;
    $is('closed: nothing happens, tomorrow again', [$before + 1, 'closed', true], [$saves(), Plan::of($server)->note, Plan::of($server)->at > time()]);
    Watch::one($due(['at' => time() - 4000]));
    $is('far too late', [$before + 1, 'skipped'], [$saves(), Plan::of($server)->note]);
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => array_values(array_diff(['websocket.connect', ...$all], ['ext.terraria.restart']))]);
    Watch::one($due());
    $is('the right is gone', [$before + 1, 'rights', null], [$saves(), Plan::of($server)->note, Plan::of($server)->at]);
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => ['websocket.connect', ...$all]]);

    // Off: worlds, accounts, plugins
    $power('stop');
    $is('away', 200, $ask($full, 'POST', '/worlds/away', ['file' => 'world']));
    $gone = collect($json('copies'))->firstWhere('why', 'removed')['id'];
    $is('back', [200, true], [$ask($full, 'POST', "/copies/$gone"), in_array('world', array_column($json('worlds'), 'file'), true)]);
    // Two names that differ only in their capitals are two worlds.
    $files->putContent('/World.wld', $files->getContent('/world.wld'));
    $ask($full, 'POST', '/worlds/away', ['file' => 'world']);
    $is('the other one stays', true, in_array('World.wld', array_column($files->getDirectory('/'), 'name'), true));
    $ask($full, 'POST', '/copies/'.collect($json('copies'))->firstWhere('why', 'removed')['id']);
    $files->deleteFiles('/', ['World.wld']);

    // A full disk: nothing is half done, and no world goes missing.
    $small = $files->getContent('/world.wld');
    $big = $small.str_repeat('x', 8 * 1048576);
    $files->putContent('/world.wld', $big);
    $ask($full, 'POST', '/worlds/keep', ['file' => 'world']);
    $kept = collect($json('copies'))->firstWhere('why', 'hand')['id'];
    $files->putContent('/world.wld.bak', $big);
    $used = json_decode((string) json_encode(Daemon::server($server)->details()), true)['utilization']['disk_bytes'];
    $limit = function (int $mib) use (&$server): void {
        $server->forceFill(['disk' => $mib])->saveQuietly();
        // A busy node sometimes does not answer in time; the next try does.
        retry(3, fn () => Daemon::server($server)->sync(), 2000);
    };
    $limit(intdiv($used, 1048576) + 3);
    $listed = fn (): array => [count($ask($full, 'GET', '/worlds') === 200 ? $json('copies') : []), array_column($json('worlds'), 'file')];
    $before = $listed();
    foreach (['copy' => ['/worlds/keep', ['file' => 'world']], 'second world' => ['/worlds/double', ['file' => 'world', 'to' => 'twice']], 'put back' => ["/copies/$kept", []]] as $what => [$path, $body]) {
        $is("full disk, $what", [409, 'disk_full'], [$ask($full, 'POST', $path, $body), $json('stop')]);
        $is("full disk, $what: as before", [$before, strlen($big)], [$listed(), strlen($files->getContent('/world.wld'))]);
    }
    $files->putContent('/world.wld', substr($small, 0, 300));
    // The broken world is small, so the room is measured again: less than the game's own copy needs.
    $limit(intdiv(json_decode((string) json_encode(Daemon::server($server)->details()), true)['utilization']['disk_bytes'], 1048576) + 3);
    $is('full disk, repair', [409, 'disk_full', 300], [$ask($full, 'POST', '/worlds/repair', ['file' => 'world']), $json('stop'), strlen($files->getContent('/world.wld'))]);
    $limit(500);
    $files->deleteFiles('/', ['world.wld.bak']);
    $files->putContent('/world.wld', $small);
    $ask($full, 'DELETE', "/copies/$kept");

    $good = $files->getContent('/world.wld');
    $files->putContent('/world.wld.bak', $good);
    $files->putContent('/world.wld', substr($good, 0, 300));
    $is('half a world is not chosen', [409, 'half_a_world'], [$ask($full, 'POST', '/worlds/choose', ['file' => 'world']), $json('stop')]);
    $is('repair', [200, true], [$ask($full, 'POST', '/worlds/repair', ['file' => 'world']), $files->getContent('/world.wld') === $good]);
    $files->putContent('/world.wld', '');
    $is('an empty file is shown as broken', false, (bool) (collect($ask($full, 'GET', '/worlds') === 200 ? $json('worlds') : [])->firstWhere('file', 'world')['about'] ?? false));
    $files->putContent('/world.wld', $good);
    foreach (['bad.wld' => ['hello', 'not_a_world'], 'half.wld' => [substr($good, 0, -120), 'half_a_world'], 'fine.wld' => [$good, null]] as $name => [$bytes, $stop]) {
        $ask($full, 'POST', '/worlds/upload');
        $files->putContent("/.terraria/arrivals/$name", $bytes);
        $is("upload $name", [$stop === null ? 200 : 422, $stop], [$ask($full, 'POST', '/worlds/take', ['file' => $name, 'to' => 'arrived']), $json('stop')]);
    }
    $is('not over another one', 404, $ask($full, 'POST', '/worlds/take', ['file' => 'fine.wld', 'to' => 'arrived']));
    $is('a new world', [200, 'fresh'], [$ask($full, 'POST', '/worlds', ['name' => 'fresh', 'size' => 2, 'difficulty' => 1, 'evil' => 2, 'seed' => 'abc']), $json('next')]);
    $is('its seed in the file', true, str_contains($files->getContent('/serverconfig.txt'), 'seed=2.2.2.abc'));
    $is('bad seed', 422, $ask($full, 'POST', '/worlds', ['name' => 'fresher', 'size' => 2, 'difficulty' => 1, 'evil' => 2, 'seed' => "x\npassword=1"]));
    $is('choose the old', 200, $ask($full, 'POST', '/worlds/choose', ['file' => 'world']));

    // The plain server in another language: the panel no longer sees it run, and its answers cannot be read. Said, and only the way back is offered.
    $command = $server->startup;
    $server->forceFill(['startup' => 'python game.py TerrariaServer -port {{SERVER_PORT}} -config serverconfig.txt'])->saveQuietly();
    $config = $files->getContent('/serverconfig.txt');
    $files->putContent('/serverconfig.txt', "language=fr-FR\nmotd=x\n");
    $language = fn (): ?array => collect($ask($full, 'GET', '/settings/sheet', ['sheet' => 'server']) === 200 ? $json('fields') : [])->firstWhere('key', 'language');
    $is('another language: said', true, in_array('language', array_column($ask($full, 'GET', '/overview') === 200 ? $json('problems') : [], 'id'), true));
    $is('another language: only the way back', ['en-US', 'fr-FR'], $language()['choices'] ?? null);
    $is('back to English', [200, false], [$ask($full, 'PUT', '/settings/sheet?sheet=server', ['sum' => $json('sum'), 'values' => ['language' => 'en-US']]), str_contains($files->getContent('/serverconfig.txt'), 'fr-FR')]);
    $is('in English no language is offered', [null, false], [$language(), in_array('language', array_column($ask($full, 'GET', '/overview') === 200 ? $json('problems') : [], 'id'), true)]);
    $is('taking it back does not bring the other one', [200, false], [$ask($full, 'POST', '/settings/undo?sheet=server'), str_contains($files->getContent('/serverconfig.txt'), 'fr-FR')]);
    $files->putContent('/serverconfig.txt', $config);
    $server->forceFill(['startup' => $command])->saveQuietly();

    $is('account', [200, true, false], [$ask($full, 'POST', '/accounts', ['name' => "x'); DROP TABLE Users;--", 'password' => 'S3cret-pw', 'group' => 'default']), count($json('accounts')) === 2, str_contains((string) $last->getContent(), 'S3cret')]);
    $is('no such group', [404, 'no_group'], [$ask($full, 'POST', '/accounts', ['name' => 'y', 'password' => 'S3cret-pw', 'group' => 'nope']), $json('stop')]);
    $is('delete', [200, 1], [$ask($full, 'POST', '/accounts/delete', ['name' => "x'); DROP TABLE Users;--"]), count($json('accounts'))]);
    $is('not in the activity', 0, DB::table('activity_logs')->where('properties', 'like', '%S3cret%')->count());
    $db = $files->getContent('/tshock/tshock.sqlite');
    $files->putContent('/tshock/tshock.sqlite', 'broken '.substr($db, 7, 3000));
    $is('a broken list of accounts', [409, 'accounts_unreadable'], [$ask($full, 'GET', '/accounts'), $json('stop')]);
    $is('players without it', [200, false], [$ask($full, 'GET', '/players'), $json('readable')]);
    $files->putContent('/tshock/tshock.sqlite', $db);
    $files->putContent('/tshock/config.json', '{"Settings": {');
    $is('broken settings', [200, false], [$ask($full, 'GET', '/settings/sheet', ['sheet' => 'tshock']), $json('readable')]);
    $is('are not written', [409, 'unreadable'], [$ask($full, 'PUT', '/settings/sheet?sheet=tshock', ['sum' => $json('sum') ?: $sum, 'values' => ['DefaultSpawnRate' => 5]]), $json('stop')]);
    $is('and are named', true, in_array('settings_broken', array_column($ask($full, 'GET', '/overview') === 200 ? $json('problems') : [], 'id'), true));

    $ask($full, 'POST', '/added/upload');
    $files->putContent('/.terraria/arrivals/Bad.dll', 'MZ no');
    $is('not a plugin', [422, 'not_dll'], [$ask($full, 'POST', '/added/take', ['file' => 'Bad.dll']), $json('stop')]);
    $is('not the program itself', 422, $ask($full, 'POST', '/added/take', ['file' => 'TShockAPI.dll']));
    $files->createDirectory('ServerPlugins', '/');
    $files->putContent('/ServerPlugins/Mine.dll', 'MZ');
    $is('plugin off', [200, false], [$ask($full, 'PUT', '/added', ['id' => 'Mine', 'on' => false]), $json('list.0.on')]);
    \Plans\Plans::$limits = ['mods' => false];
    $is('not in the plan', [403, 'plan'], [$ask($full, 'PUT', '/added', ['id' => 'Mine', 'on' => true]), $json('stop')]);
    $is('no upload either', [403, 403], [$ask($full, 'POST', '/added/upload'), $ask($full, 'POST', '/added/take', ['file' => 'x.dll'])]);
    $is('removing stays', [200, []], [$ask($full, 'POST', '/added/drop', ['id' => 'Mine']), $json('list')]);
    \Plans\Plans::$limits = ['version' => false];
    $is('no version in the plan', [403, 'plan'], [$ask($full, 'POST', '/version', ['version' => '6.0.0']), $json('stop')]);
    \Plans\Plans::$limits = [];
    $is('no such version', true, in_array($ask($full, 'POST', '/version', ['version' => '0.0.1; rm']), [404, 409, 422, 503], true));
    $is('no way back without a change', true, in_array($ask($full, 'POST', '/version/back'), [404, 409], true));

    // A change of the version that waited: who lost the right meanwhile, or was closed out, gets nothing done.
    $waiting = function () use ($server, $full): \Terraria\Change {
        $change = \Terraria\Change::query()->create(['server_id' => $server->id, 'user_id' => $full->id, 'kind' => 'tshock', 'was' => '6.0.0', 'version' => '6.1.0', 'step' => 'fetch', 'state' => 'running', 'beat' => time(), 'made' => time()]);
        \Terraria\Work::dispatchSync($change->id);

        return $change->refresh();
    };
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => array_values(array_diff(['websocket.connect', ...$all], ['ext.terraria.version']))]);
    $change = $waiting();
    $is('version job, the right is gone', ['failed', 'rights'], [$change->state, $change->why]);
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => ['websocket.connect', ...$all]]);
    \Plans\Plans::$open = false;
    $change = $waiting();
    \Plans\Plans::$open = true;
    $is('version job, closed meanwhile', ['failed', 'rights'], [$change->state, $change->why]);
    \Terraria\Change::query()->where('server_id', $server->id)->delete();

    // While something else is being changed
    $lock = Illuminate\Support\Facades\Cache::lock('terraria:files:'.$server->id, 20);
    $lock->get();
    $is('pressed twice', [409, 'busy'], [$ask($full, 'POST', '/worlds/keep', ['file' => 'world']), $json('stop')]);
    $lock->release();
    $lines = [];
    foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as $language) {
        $lines[] = Watch::words('game.restart', $language, ['minutes' => 5]);
    }
    $is('warnings in seven languages', 7, count(array_unique($lines)));
} catch (Throwable $problem) {
    $wrong++;
    echo $problem, "\n";
}
if (($argv[1] ?? '') !== 'keep') {
    $clean();
}
echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
exit($wrong === 0 ? 0 : 1);
