<?php

// Everything that reads and writes files or commands, without a panel: php tests/units.php
declare(strict_types=1);

use Terraria\Acts;
use Terraria\Bans;
use Terraria\Bound;
use Terraria\Console;
use Terraria\Game;
use Terraria\Worlds;
use Terraria\Kind;
use Terraria\Lines;
use Terraria\Online;
use Terraria\Place;
use Terraria\Plan;
use Terraria\Program;
use Terraria\Refused;
use Terraria\Say;
use Terraria\Tmod;
use Terraria\Whitelist;
use Terraria\WorldFile;

// The panel's vendor folder gives the helpers of the framework; nothing else of the panel is used.
require (getenv('PANEL') ?: '/app').'/vendor/autoload.php';
foreach (['Kind', 'Refused', 'Say', 'Lines', 'Bound', 'Place', 'Online', 'Bans', 'Whitelist', 'WorldFile', 'Tmod', 'Acts', 'Plan', 'Program', 'Console', 'Game', 'ServerFiles', 'Worlds'] as $one) {
    require_once __DIR__."/../php/$one.php";
}
require __DIR__.'/made.php';

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".var_export($want, true).', got '.var_export($got, true)."\n";
    }
};
$stops = function (callable $work): ?string {
    try {
        $work();
    } catch (Refused $no) {
        return $no->getMessage();
    }

    return null;
};

// Which server it is
$is('tshock', Kind::TShock, Kind::read('./TShock.Server -port 1', 'whatever'));
$is('tmodloader', Kind::TModLoader, Kind::read('./tModLoaderServer -config x', 'Terraria'));
$is('vanilla by egg', Kind::Vanilla, Kind::read('./start', 'Terraria Vanilla'));
$is('another game', null, Kind::read('./srcds', 'Rust'));

// Where things lie, and no way out of the server
foreach (['/home/container/saves/Worlds/a.wld' => 'saves/Worlds/a.wld', '~/a.wld' => 'a.wld', './a.wld' => 'a.wld', 'a//b/./c' => 'a/b/c', '~' => '', '../a' => null, '/etc/x' => null, '/home/container/../x' => null, '/home/containers/x' => null, "a\nb" => null, 'a\\b' => null, '' => null] as $said => $want) {
    $is("path $said", $want, Place::path((string) $said));
}

// What the command line gives
$is('command', ['maxplayers' => '{{MAX}}', 'world' => '/x/{{W}}.wld', 'config' => 'serverconfig.txt'], (function (): array {
    $all = Bound::inCommand('./T -maxplayers {{MAX}} -world "/x/{{W}}.wld" -config serverconfig.txt');
    ksort($all);

    return ['maxplayers' => $all['maxplayers'] ?? null, 'world' => $all['world'] ?? null, 'config' => $all['config'] ?? null];
})());
$is('a flag without a value', false, isset(Bound::inCommand('./T -password -port 5')['password']));
$is('broken rules of an egg', [], Bound::inFile('{nonsense'));
$is('another file', [], Bound::inFile('{"server.properties":{"parser":"file","find":{"motd":"motd=x"}}}'));

// serverconfig.txt
$text = "\xEF\xBB\xBF# maxplayers=1\r\nworld=a.wld\r\nmotd=x\r\nMOTD=y=z\r\n";
$is('last line counts', ['world' => 'a.wld', 'motd' => 'y=z'], Lines::read($text));
$is('one line is changed, doubles go', "# maxplayers=1\r\nworld=a.wld\r\nmotd=\$1 \\2\r\n", Lines::write($text, ['motd' => '$1 \\2']));
$is('new and gone', "world=a.wld\nseed=5\n", Lines::write("world=a.wld\npassword=x\n", ['password' => null, 'seed' => '5']));
$is('from nothing', "a=1\n", Lines::write('', ['a' => '1']));
$is('no second line through a value', 'value', $stops(fn () => Lines::write('', ['motd' => "x\npassword=y"])));

// Words of people in commands
$is('quoted', '"a \\"b\\" \\\\ /off"', Say::quoted('a "b" \\ /off'));
$is('line', 'a b c', Say::line(" a\n\tb\u{202E}\u{0007} c "));
$is('broadcast', ['broadcast "x"', 'say x "y"'], [Say::broadcast(Kind::TShock, 'x'), Say::broadcast(Kind::Vanilla, 'x "y"')]);
$is('nothing to say', 'value', $stops(fn () => Say::broadcast(Kind::Vanilla, " \n ")));
$is('act', 'wind 25', Acts::command(Kind::TShock, 'wind', 25)['command']);
foreach ([['wind', '25; off'], ['wind', 400], ['invasion', 'goblins; off'], ['wind', null]] as [$id, $value]) {
    $is("act $id ".json_encode($value), 'value', $stops(fn () => Acts::command(Kind::TShock, $id, $value)));
}
$is('not on this server', 'not_this_kind', $stops(fn () => Acts::command(Kind::Vanilla, 'bloodmoon', null)));
$is('not at all', 'not_this_kind', $stops(fn () => Acts::command(Kind::TShock, 'off', null)));

// Who is there
$who = fn (string ...$lines): ?array => Online::read(Kind::TShock, array_values($lines));
$is('nobody', ['count' => 0, 'players' => [], 'sure' => true], $who('x', 'There are currently no players online.'));
$is('strange names', [['name' => 'Al "x" /off', 'slot' => 0], ['name' => 'Bo, <b>B</b>', 'slot' => 2]], $who('Online Players (2/8)', 'Al "x" /off (Index: 0), Bo, <b>B</b> (Index: 2)')['players']);
$is('a name that lies', false, $who('Online Players (1/8)', 'A (Index: 3), B (Index: 0)')['sure']);
$is('not all there yet', null, $who('Online Players (3/8)', 'A (Index: 0), B (Index: 1)'));
$is('chat is no answer', null, $who('<x> Online Players (1/8)'));
$plain = Online::read(Kind::Vanilla, ['Ann (203.0.113.5:46926)', '1 player connected.']);
$is('plain', [1, 'Ann'], [$plain['count'] ?? null, $plain['players'][0]['name'] ?? null]);
$is('no address goes out', false, str_contains((string) json_encode($plain), '203.0'));

// Lists
$list = "//Ann\n203.0.113.5\n//Bo\n203.0.113.6\n";
$bans = Bans::read($list);
$is('bans', ['Ann', 'Bo'], array_column($bans, 'name'));
$is('ban lifted', "//Bo\n203.0.113.6\n", Bans::without($list, $bans[0]['id']));
$is('unknown ban', null, Bans::without($list, 'ffff'));
$is('whitelist', "# x\n1.2.3.4\n", Whitelist::write("# x\n9.9.9.9\n", ['1.2.3.4']));
foreach (['1.2.3.4' => true, '10.0.0.0/8' => true, '::1' => true, '1.2.3.4/33' => false, '1.2.3' => false, "1.2.3.4\n5.6.7.8" => false, '1.2.3.4 #x' => false, '' => false] as $one => $good) {
    $is('address '.json_encode($one), $good, Whitelist::good((string) $one));
}

// Worlds
$file = world(['name' => 'Ñu <b>', 'mode' => 2, 'blood' => true, 'hard' => true, 'army' => [80, 3]]);
$world = WorldFile::read($file, strlen($file));
$is('world', ['Ñu <b>', '777', 2, '12:00', true, 'crimson', ['bloodmoon', 'invasion'], ['eye'], true, true], $world === null ? null : [$world['name'], $world['seed'], $world['mode'], $world['clock'], $world['day'], $world['evil'], $world['events'], $world['beaten'], $world['hard'], $world['whole']]);
foreach ([225, 279, 329] as $version) {
    $file = world(['version' => $version]);
    $is("world of $version", [$version, 'Test'], [($one = WorldFile::read($file, strlen($file)))['version'] ?? null, $one['name'] ?? null]);
}
$file = world();
// A world from a newer game: only said where it is certain.
foreach ([['1.4.6.2', 329, false], ['1.4.6.2', 330, true], ['1.4.6.5', 330, false], ['1.4.5.8', 329, true], ['1.4.5.6', 329, true], ['1.4.5.8', 326, false], ['1.4.4.9', 279, false], ['1.4.4.9', 326, true], ['1.4.3.6', 326, true], ['1.4.3.6', 279, false], [null, 329, false]] as [$game, $format, $newer]) {
    $is('format '.$format.' on '.json_encode($game), $newer, Game::tooNew($game, $format));
}
// The game puts its arguments together with one space, and takes a dash after a space for an option.
foreach (['my world' => true, 'a-b' => true, 'a  b' => false, 'w -config' => false] as $name => $good) {
    $is("name $name", $good, preg_match(Worlds::NAME, $name) === 1);
}
$is('cut off', false, WorldFile::read($file, strlen($file) - 150)['whole'] ?? null);
$is('night', '19:30', WorldFile::read(world(['day' => false, 'time' => 0.0]), 9999)['clock'] ?? null);
foreach (['nothing' => '', 'words' => 'hello world', 'zeros' => str_repeat("\0", 5000), 'half a head' => substr($file, 0, 90), 'far too wide' => world(['width' => 2_000_000]), 'no such difficulty' => world(['mode' => 9]), 'a program' => "\x7fELF".str_repeat('a', 400)] as $what => $bytes) {
    $is("not a world: $what", null, WorldFile::read($bytes, 100_000));
}
mt_srand(5);
for ($n = 0, $calm = 0; $n < 400; $n++) {
    $torn = $file;
    for ($i = 0; $i < 6; $i++) {
        $torn[mt_rand(0, strlen($torn) - 1)] = chr(mt_rand(0, 255));
    }
    WorldFile::read($torn, strlen($torn));
    Tmod::read($torn);
    $calm++;
}
$is('torn files break nothing', 400, $calm);
$is('not a mod', [null, null], [Tmod::read(''), Tmod::read("TMOD\xff\xff\xff\xff")]);

// Versions, times and the console
$is('versions', [true, false, true], [Program::newer('1.4.6.2', '1.4.5.8'), Program::newer('6.2.1', '6.2.1'), Program::same('v6.2.1', '6.2.1')]);
$is('tomorrow', '2026-03-29 10:00', gmdate('Y-m-d H:i', Plan::next('12:00', 'Europe/Vienna', gmmktime(13, 0, 0, 3, 28, 2026))));
$is('today', '2026-03-28 11:00', gmdate('Y-m-d H:i', Plan::next('12:00', 'Europe/Vienna', gmmktime(9, 0, 0, 3, 28, 2026))));
$is('what is new on the console', ['c'], Console::fresh(['a', 'b'], ['b', 'c']));
$is('nothing new', [], Console::fresh(['a', 'b'], ['a', 'b']));

echo "$asked asked, $wrong wrong\n";
exit($wrong === 0 ? 0 : 1);
