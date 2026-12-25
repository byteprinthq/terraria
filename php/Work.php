<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Does the steps of a change, one after the other, and gives itself out again while the node is still fetching. */
final class Work implements ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    /** Unpacking some hundred megabytes on a slow disk takes its time; the node answers only when it is done. */
    public int $timeout = 400;

    public string $queue = 'standard';

    public mixed $delay = null;

    public function __construct(private readonly int $change) {}

    public function handle(): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        // The queue hands a long job out a second time after a while; the lock sends that one away.
        $lock = Cache::lock('terraria:work:'.$this->change, 410);
        if (! $lock->get()) {
            return;
        }
        $wait = null;
        try {
            for ($step = 0; $step < 8; $step++) {
                $change = Change::query()->find($this->change);
                if ($change === null || $change->state !== 'running') {
                    return;
                }
                $wait = $this->one($change);
                if ($wait !== 0) {
                    break;
                }
            }
        } finally {
            $lock->release();
        }
        if ($wait !== null) {
            $job = new self($this->change);
            $job->delay = $wait;
            dispatch($job);
        }
    }

    private function one(Change $change): ?int
    {
        // Counted before the work: a step that kills its worker is not tried for ever. Waiting for the download is not a try.
        $change->forceFill(['tries' => $change->tries + ($change->step === 'fetch' ? 0 : 1), 'beat' => time()])->save();
        try {
            throw_if($change->tries > 3, new Refused('stuck'));

            // Who began it may have lost the right while it waited, or the server was closed for it. The way back is always open.
            throw_if($change->step !== 'back' && ! self::still($change), new Refused('rights'));

            return (new Swap($change))->step();
        } catch (Throwable $problem) {
            $why = $problem instanceof Refused ? $problem->getMessage() : 'node';
            $problem instanceof Refused || logger()->warning('terraria: a change of the version stopped', ['change' => $change->id, 'step' => $change->step, 'problem' => $problem->getMessage()]);
            // Before the exchange nothing of the server was touched; from there on it is put back.
            if ($change->step === 'back' || $why === 'running') {
                $change->forceFill(['state' => 'halted', 'why' => $why])->save();

                return null;
            }
            $change->forceFill(['step' => 'back', 'why' => $why, 'tries' => 0])->save();

            return 0;
        }
    }

    private static function still(Change $change): bool
    {
        $server = Server::query()->find($change->server_id);
        $user = User::query()->find($change->user_id);

        return $server !== null && $user !== null && Allowed::open($server) && Allowed::limit($server, 'version', true) !== false
            && array_all(['ext.terraria.version', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete'], fn (string $right): bool => $user->can($right, $server));
    }
}
