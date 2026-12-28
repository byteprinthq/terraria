<?php

// What runs on the schedule of the panel, and when: nothing while nothing is set up, the right job at the right minute once something is.
// Everything happens inside one database transaction that is taken back at the end, on a test panel with the extension installed.
// Never point it at a panel people use.
declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as Job;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Terraria\Check;
use Terraria\Count;

const PREFIX = 'terraria:';
const TABLES = ['terraria_plans', 'terraria_changes', 'terraria_counts'];

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Starts the console of the panel, which is where extensions hand in their jobs.
$app->make(Kernel::class)->all();
Queue::fake();

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$mine = fn () => collect($app->make(Schedule::class)->events())->filter(fn (Job $one): bool => str_starts_with((string) $one->description, PREFIX));
// What the schedule would do at this time: the jobs whose minute it is and whose question is answered with yes.
$runs = function (string $time) use ($app, $mine): array {
    Carbon::setTestNow(Carbon::parse($time, 'UTC'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'UTC'));
    $names = $mine()->filter(fn (Job $one): bool => $one->isDue($app) && $one->filtersPass($app))->map(fn (Job $one): string => substr((string) $one->description, strlen(PREFIX)))->sort()->values()->all();
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();

    return $names;
};
// A row with only what the question looks at; the rest may stay empty.
$row = fn (string $table, array $with) => DB::table($table)->insert($with);
$times = ['00:00', '00:23', '00:37', '00:53', '04:50', '12:00', '12:01', '12:05', '12:37', '12:47', '12:53'];
$server = (int) DB::table('servers')->min('id');
$clear = function (): void {
    foreach (TABLES as $table) {
        DB::table($table)->delete();
    }
};

DB::statement("SET SESSION sql_mode = ''");
DB::statement('SET SESSION foreign_key_checks = 0');
DB::beginTransaction();
try {
    $clear();
    foreach ($times as $time) {
        $is("nothing set up, $time", [], $runs("2026-12-27 $time"));
    }

    $row('terraria_plans', ['server_id' => $server, 'what' => 'restart', 'at' => time() + 86400]);
    $is('planned for tomorrow: not yet', [], $runs('2026-12-27 12:01'));
    $clear();
    $row('terraria_plans', ['server_id' => $server, 'what' => 'restart', 'at' => time() + 60]);
    $is('planned soon: every minute', [['watch'], ['watch']], [$runs('2026-12-27 12:01'), $runs('2026-12-27 12:00')]);
    $mine()->first()->run($app);
    $mine()->first()->run($app);
    $is('one question in the queue for the plan', 1, Queue::pushed(Check::class)->count());
    $clear();
    $row('terraria_changes', ['server_id' => $server, 'state' => 'running', 'beat' => time()]);
    $is('work that goes on by itself is left alone', [], $runs('2026-12-27 12:01'));
    DB::table('terraria_changes')->update(['beat' => 0]);
    $is('work that lost its worker is picked up', ['watch'], $runs('2026-12-27 12:01'));
    $clear();
    $row('terraria_counts', ['server_id' => $server, 'user_id' => 1, 'due' => time() - 5]);
    Event::forget('insights.keep');
    $is('players are not counted for nobody', [], $runs('2026-12-27 12:01'));
    Event::listen('insights.keep', fn () => 1);
    $is('with Insights they are', ['watch'], $runs('2026-12-27 12:01'));
    $mine()->first()->run($app);
    $is('one question, and none before five minutes', [1, []], [Queue::pushed(Count::class)->count(), $runs('2026-12-27 12:02')]);
} finally {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}
echo "$asked checked, ", $wrong === 0 ? 'all right' : "$wrong wrong", "\n";
exit($wrong === 0 ? 0 : 1);
