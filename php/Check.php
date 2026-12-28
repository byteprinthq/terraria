<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;
use Throwable;

/** What one server's minute needs: the questions to the node, in the queue. */
final class Check implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'standard';

    /** One per plan in the queue: a queue that is behind does not fill up with the same question. */
    public int $uniqueFor = 120;

    /** Seconds a node that did not answer is left alone. */
    private const int REST = 120;

    public function __construct(private readonly int $plan) {}

    public function uniqueId(): string
    {
        return (string) $this->plan;
    }

    /**
     * Only a node that could not be reached at all, or did not answer in time, is left alone. An error it answers with, for example about the
     * files of one server, says nothing about the others on it.
     */
    private static function noAnswer(Throwable $problem): bool
    {
        for ($one = $problem; $one !== null; $one = $one->getPrevious()) {
            if ($one instanceof DaemonConnectionException && $one->getPrevious() instanceof ConnectionException) {
                return true;
            }
        }

        return false;
    }

    /** Leaves the node alone for a while, if that is what went wrong. */
    public static function silent(int $node, Throwable $problem): void
    {
        self::noAnswer($problem) && Cache::put("terraria:silent:$node", true, self::REST);
    }

    public function handle(): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        $lock = Cache::lock('terraria:plan:'.$this->plan, 55);
        if (! $lock->get()) {
            return;
        }
        try {
            // Read now, not when it was put into the queue.
            $plan = Plan::query()->find($this->plan);
            $node = $plan === null ? null : Server::query()->whereKey($plan->server_id)->value('node_id');
            if ($plan !== null && ! Cache::has("terraria:silent:$node")) {
                Watch::one($plan);
            }
        } catch (Throwable $problem) {
            isset($node) && self::silent((int) $node, $problem);
            // A node that is away is not a fault of this extension.
            logger()->warning('terraria: a server could not be looked at', ['plan' => $this->plan, 'problem' => $problem->getMessage()]);
        } finally {
            $lock->release();
        }
    }
}
