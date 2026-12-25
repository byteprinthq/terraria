<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;

/**
 * Another version of the program on one server.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $kind
 * @property string|null $was
 * @property string $version
 * @property string $step fetch, unpack, check, keep, swap, back
 * @property string $state running, done, failed, undone
 * @property string|null $why
 * @property array<string, mixed>|null $data
 * @property int $tries
 * @property int $beat
 * @property int $made
 */
final class Change extends Model
{
    /** A step that said nothing for so long has lost its worker. */
    public const int QUIET = 420;

    protected $table = 'terraria_changes';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function runs(Server $server): bool
    {
        return self::query()->where('server_id', $server->id)->where('state', 'running')->exists();
    }

    /** Where the program that was there before is kept. */
    public function old(): string
    {
        return ServerFiles::OURS."/program-$this->id";
    }

    /** @param array<string, mixed> $facts */
    public function remember(array $facts): void
    {
        $this->forceFill(['data' => array_replace($this->data ?? [], $facts), 'beat' => time()])->save();
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        return ['id' => $this->id, 'was' => $this->was, 'version' => $this->version, 'step' => $this->step, 'state' => $this->state, 'why' => $this->why, 'at' => (int) $this->made,
            'got' => $this->data['got'] ?? 0, 'size' => $this->data['size'] ?? 0, 'world' => isset($this->data['copy'])];
    }
}
