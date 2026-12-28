<?php

declare(strict_types=1);

namespace Terraria;

use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Every minute: counts players where that is switched on, warns in the game, saves and restarts when it is time, and picks up a change of the version that lost its worker. */
final class Watch
{
    /** Asked before anything runs: is something planned soon, or did a piece of work lose its worker? */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => Plan::query()->where('at', '<=', time() + 60 * (max(Plan::WARNINGS) + 1))->exists()
            || Change::query()->where('state', 'running')->where('beat', '<', time() - Change::QUIET)->exists() || Count::waits(), false, false);
    }

    /** Runs inside the scheduler: only asks what there is to do and hands it to the queue. */
    public static function tick(): void
    {
        try {
            foreach (Plan::query()->where('at', '<=', time() + 60 * (max(Plan::WARNINGS) + 1))->orderBy('at')->limit(200)->pluck('id') as $id) {
                Check::dispatch((int) $id);
            }
            foreach (Change::query()->where('state', 'running')->where('beat', '<', time() - Change::QUIET)->limit(50)->pluck('id') as $id) {
                Work::dispatch((int) $id);
            }
            Count::tick();
        } catch (Throwable $problem) {
            // During an update or a removal the tables can be missing.
            logger()->warning('terraria: the minute could not be looked at', ['problem' => $problem->getMessage()]);
        }
    }

    public static function one(Plan $plan): void
    {
        $server = Server::query()->find($plan->server_id);
        if ($server === null || $plan->at === null || $server->isSuspended() || $server->status !== null || $server->transfer !== null) {
            return;
        }
        $user = $plan->user();
        // What the person may no longer do by hand does not happen for them by itself either.
        if ($user === null || ! self::may($user, $server, $plan->what) || ! Place::fits($server)) {
            Plan::query()->whereKey($plan->id)->update(['at' => null, 'daily' => null, 'said' => null, 'note' => 'rights']);

            return;
        }
        $place = Place::of($server);
        $console = new Console($server);
        $at = (int) $plan->at;
        $left = $at - time();
        $running = $console->state() === 'running';
        $closed = ! Allowed::open($server);
        if ($left > 20) {
            $minutes = (int) ceil($left / 60);
            $said = $plan->said ?? [];
            $now = array_values(array_filter(Plan::WARNINGS, fn (int $one): bool => $minutes <= $one && ! in_array($one, $said, true)));
            // Asked again just before speaking: what was called off a moment ago is not announced.
            if ($plan->what === 'restart' && $now !== [] && $running && ! $closed && Plan::query()->whereKey($plan->id)->where('at', $at)->exists()) {
                $console->say(self::warning($place->kind, $plan->message, $minutes, $user->language));
                Plan::query()->whereKey($plan->id)->where('at', $at)->update(['said' => json_encode([...$said, ...$now])]);
            }

            return;
        }
        // Closed for this server by the owner of the panel: nothing happens, and what comes every day waits for its next time.
        if ($closed) {
            self::claim($plan, $at, 'closed');

            return;
        }
        $late = $left < -900;
        // The last question, right before it happens, and the answer is taken in the same step.
        if (! self::claim($plan, $at, $running && ! $late ? null : 'skipped')) {
            return;
        }
        if (! $running || $late) {
            // A server that is off stays off, and a restart the panel slept through is not made hours later.
            $plan->daily === null && $plan->what === 'restart' && self::failed($server, $user);

            return;
        }
        try {
            $plan->what === 'save' && $console->say(Say::broadcast($place->kind, self::words('game.saving', $user->language)));
            $console->say('save');
            if ($plan->what === 'restart') {
                sleep(3);
                app(SendsServerPower::class)->send($server, 'restart');
            }
        } catch (Throwable $problem) {
            logger()->warning('terraria: a planned restart or save could not be sent', ['server' => $server->uuid, 'problem' => $problem->getMessage()]);
            Plan::query()->whereKey($plan->id)->update(['note' => 'failed']);
            self::failed($server, $user);

            return;
        }
        Activity::event('server:terraria.planned_'.$plan->what)->subject($server)->log();
    }

    public static function may(User $user, Server $server, string $what): bool
    {
        return $user->can('ext.terraria.restart', $server) && $user->can('control.console', $server) && ($what === 'save' || $user->can('control.restart', $server));
    }

    public static function warning(Kind $kind, ?string $message, int $minutes, ?string $language): string
    {
        $text = self::words('game.restart', $language, ['minutes' => $minutes]).' '.trim((string) $message);

        return Say::broadcast($kind, $text);
    }

    /** Words of this extension in the language of one person: what the players read. */
    public static function words(string $key, ?string $language, array $with = []): string
    {
        return (string) trans("ext-terraria::ui.$key", $with, $language ?: 'en');
    }

    private static function failed(Server $server, User $user): void
    {
        $words = ['server' => $server->name];
        $url = url("/server/$server->uuidShort/terraria");
        Zrzur::event('restart_failed', $server, $words, $url);
        Zrzur::person($user, 'restart_failed', $words, $url);
    }

    /** Takes it off the list, if it is still the one that was read; what comes every day gets its next time. */
    private static function claim(Plan $plan, int $at, ?string $note): bool
    {
        $next = $plan->daily === null ? null : Plan::next($plan->daily, $plan->zone ?: 'UTC', max($at, time()));

        return Plan::query()->whereKey($plan->id)->where('at', $at)->update(['at' => $next, 'said' => $next === null ? null : '[]', 'note' => $note]) === 1;
    }
}
