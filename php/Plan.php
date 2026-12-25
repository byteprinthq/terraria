<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The next planned restart or save of one server, once or every day.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property int|null $at Unix time
 * @property string $what restart or save
 * @property string|null $daily "05:00", then it comes again every day
 * @property string|null $zone the time zone "daily" is meant in
 * @property string|null $message
 * @property list<int>|null $said the warnings already given
 * @property string|null $note why it was switched off or did not work
 */
final class Plan extends Model
{
    /** Minutes before it at which the people in the game are told. */
    public const array WARNINGS = [30, 15, 10, 5, 1];

    protected $table = 'terraria_plans';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['said' => 'array'];
    }

    public static function of(Server $server): self
    {
        return self::query()->firstOrNew(['server_id' => $server->id]);
    }

    public function user(): ?User
    {
        return User::query()->find($this->user_id);
    }

    /** The next time the clock shows this, in that zone. */
    public static function next(string $clock, string $zone, int $after): int
    {
        $day = (new \DateTimeImmutable("@$after"))->setTimezone(new \DateTimeZone($zone));
        [$hour, $minute] = array_map(intval(...), explode(':', $clock));
        $next = $day->setTime($hour, $minute);

        return ($next->getTimestamp() > $after ? $next : $day->modify('+1 day')->setTime($hour, $minute))->getTimestamp();
    }

    /** Warnings that lie before now are not said at all. @return list<int> */
    public static function past(int $at): array
    {
        return array_values(array_filter(self::WARNINGS, fn (int $one): bool => $one * 60 > $at - time() + 30));
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        return ['at' => $this->at === null ? null : (int) $this->at, 'what' => $this->what ?? 'restart', 'daily' => $this->daily, 'zone' => $this->zone, 'message' => $this->message ?? '', 'note' => $this->note];
    }
}
