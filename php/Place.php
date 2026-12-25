<?php

declare(strict_types=1);

namespace Terraria;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Which Terraria a server runs, and where on it things lie. All paths are seen from the root of the server, without a slash in front. */
final class Place
{
    public const string HOME = '/home/container';

    /** @var array<string, string>|null serverconfig.txt */
    private ?array $config = null;

    private function __construct(public readonly Server $server, public readonly Kind $kind, public readonly Bound $bound, private readonly ServerFiles $files) {}

    public static function kind(Server $server): ?Kind
    {
        $egg = $server->egg;
        $kind = Kind::read($server->startup, $egg->name);
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('terraria')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($egg->name), $chosen, true) ? $kind ?? Kind::Vanilla : null;
        }

        return $kind;
    }

    public static function fits(Server $server): bool
    {
        return self::kind($server) !== null;
    }

    public static function of(Server $server, ?ServerFiles $files = null): self
    {
        return new self($server, self::kind($server) ?? throw new Refused('game', 404), Bound::of($server), $files ?? new ServerFiles($server));
    }

    /** The settings file of the game; null when the command does not read one. */
    public function configFile(): ?string
    {
        return $this->bound->has('config') ? self::path((string) $this->bound->value('config')) : null;
    }

    /** @return array<string, string> */
    public function config(): array
    {
        $file = $this->configFile();

        return $this->config ??= $file === null ? [] : Lines::read($this->files->text($file) ?? '');
    }

    /** What counts for the game: the egg before the file. */
    public function value(string $setting): ?string
    {
        return $this->bound->value($setting) ?? $this->config()[$setting] ?? null;
    }

    /** Whether there is a place at all where this setting could be written. */
    public function settable(string $setting): bool
    {
        return $this->bound->has($setting) || $this->configFile() !== null;
    }

    /** "world.wld": the world that is loaded at the next start. */
    public function world(): ?string
    {
        $path = self::path((string) $this->value('world'));

        return $path === null || ! str_ends_with(strtolower($path), '.wld') ? null : $path;
    }

    public function worlds(): string
    {
        $world = $this->world();
        if ($world !== null) {
            return $this->above($world);
        }
        $said = self::path((string) $this->value('worldpath'));

        return $said ?? ($this->kind === Kind::Vanilla ? 'saves/Worlds' : '');
    }

    public function mods(): string
    {
        return self::path((string) $this->value('modpath')) ?? trim($this->saves().'/Mods', '/');
    }

    /** Where tModLoader keeps the settings of its mods. */
    public function saves(): string
    {
        return self::path((string) $this->value('tmlsavedirectory')) ?? '.local/share/Terraria/tModLoader';
    }

    private function above(string $path): string
    {
        return str_contains($path, '/') ? dirname($path) : '';
    }

    /** From "/home/container/x", "~/x" or "./x" to "x". Null: empty, or it leads out of the server. The root itself is "". */
    public static function path(string $said): ?string
    {
        $said = trim($said);
        if ($said === '' || preg_match('/[\x00-\x1f\\\\]/', $said) === 1) {
            return null;
        }
        if ($said === '~' || str_starts_with($said, '~/')) {
            $said = self::HOME.substr($said, 1);
        }
        if (str_starts_with($said, '/')) {
            if ($said !== self::HOME && ! str_starts_with($said, self::HOME.'/')) {
                return null;
            }
            $said = substr($said, strlen(self::HOME));
        }
        $parts = array_filter(explode('/', $said), fn (string $part): bool => $part !== '' && $part !== '.');

        return in_array('..', $parts, true) ? null : implode('/', $parts);
    }
}
