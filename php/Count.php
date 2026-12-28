<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * How many play, every five minutes, for the servers where somebody switched that on. Terraria answers no question from outside, so it is asked in the console,
 * and each question leaves lines there. The number goes to the extension Insights, which draws it; without Insights nobody is asked.
 */
final class Count implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    /** A little less than five minutes: the minute it falls into does not wander. */
    private const int EVERY = 290;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'standard';

    public int $uniqueFor = 120;

    public function __construct(private readonly int $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server;
    }

    /** Whether anybody listens: Insights 1.1 or newer. */
    public static function heard(): bool
    {
        return Event::hasListeners('insights.keep');
    }

    public static function waits(): bool
    {
        return self::heard() && DB::table('terraria_counts')->where('due', '<=', time())->exists();
    }

    /** Inside the schedule: the next time is written before the question, so a queue that is behind does not ask twice. */
    public static function tick(): void
    {
        $due = self::heard() ? DB::table('terraria_counts')->where('due', '<=', time())->orderBy('due')->limit(200)->pluck('server_id')->all() : [];
        $due === [] || DB::table('terraria_counts')->whereIn('server_id', $due)->update(['due' => time() + self::EVERY]);
        foreach ($due as $server) {
            self::dispatch((int) $server);
        }
    }

    /** What the page learned anyway is handed on, and the game is then not asked again so soon. */
    public static function hand(Server $server, ?int $count): void
    {
        if ($count !== null && self::heard()) {
            event('insights.keep', [$server, ['people' => $count]]);
            DB::table('terraria_counts')->where('server_id', $server->id)->update(['due' => time() + self::EVERY]);
        }
    }

    /** @return array{on: bool}|null null: nobody would draw it */
    public static function shown(Server $server): ?array
    {
        return self::heard() ? ['on' => DB::table('terraria_counts')->where('server_id', $server->id)->exists()] : null;
    }

    public static function may(?User $user, Server $server): bool
    {
        return $user !== null && $user->can('ext.terraria.act', $server) && $user->can('control.console', $server);
    }

    public static function set(User $user, Server $server, bool $on): void
    {
        $on ? DB::table('terraria_counts')->upsert([['server_id' => $server->id, 'user_id' => $user->id, 'due' => time()]], ['server_id'], ['user_id', 'due']) : DB::table('terraria_counts')->where('server_id', $server->id)->delete();
    }

    public function handle(): void
    {
        $one = DB::table('terraria_counts')->where('server_id', $this->server)->first();
        $server = Server::query()->find($this->server);
        if ($one === null || $server === null || $server->isSuspended() || $server->status !== null || $server->transfer !== null || ! Place::fits($server) || Cache::has("terraria:silent:$server->node_id")) {
            return;
        }
        // What the person may no longer do by hand does not happen for them by itself either.
        if (! self::may(User::query()->find($one->user_id), $server)) {
            DB::table('terraria_counts')->where('server_id', $server->id)->delete();

            return;
        }
        try {
            $console = new Console($server);
            if (Allowed::open($server) && $console->state() === 'running') {
                $kind = Place::of($server)->kind;
                self::hand($server, $console->ask(Online::command($kind), fn (array $new): ?array => Online::read($kind, $new))['count'] ?? null);
            }
        } catch (Throwable $problem) {
            Check::silent($server->node_id, $problem);
            logger()->info('terraria: the players could not be counted', ['server' => $server->uuid, 'problem' => $problem->getMessage()]);
        }
    }
}
