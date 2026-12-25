<?php

declare(strict_types=1);

namespace Terraria;

use Pterodactyl\Models\User;

/**
 * The settings of a server as forms. A sheet is one file; which sheets there are depends on the server. Each field says where its value really
 * comes from: the file, a variable of the egg, or the administrator.
 */
final class Sheets
{
    /** serverconfig.txt. What belongs to a new world is asked on the page of the worlds. */
    private const array SERVER = [
        'maxplayers' => ['number', 1, 255], 'password' => ['secret'], 'motd' => ['text', 200], 'language' => ['choice', []],
        'secure' => ['choice', ['0', '1']], 'npcstream' => ['number', 0, 60], 'upnp' => ['choice', ['0', '1']], 'priority' => ['choice', ['0', '1', '2', '3', '4', '5']],
    ];

    private const array JOURNEY = ['time_setfrozen', 'time_setdawn', 'time_setnoon', 'time_setdusk', 'time_setmidnight', 'godmode', 'wind_setstrength', 'rain_setstrength', 'time_setspeed', 'rain_setfrozen',
        'wind_setfrozen', 'increaseplacementrange', 'setdifficulty', 'biomespread_setfrozen', 'setspawnrate'];

    /** Holds passwords, keys or places on the disk: such lines are neither shown nor changed here. */
    private const string CLOSED = '/^(?:MySql|Postgres|Sql|Storage|Rest|LogRest|ApplicationRest|EnableTokenEndpoint|UseSqlLogs|RevertToTextLogs|LogPath|WorldTileProvider|ServerPort)|Password$|Token|Secret|ApiKey|ConnectionString/i';

    /** TShock has these too, but the command line is stronger. */
    private const array SAME = ['MaxSlots' => 'maxplayers'];

    private const array GROUPS = [
        'join' => '/^(?:ServerPassword|MaxSlots|ReservedSlots|ServerName|UseServerName|ServerFull|EnableWhitelist|Whitelist|KickProxy|EnableGeoIP|HardcoreOnly|MediumcoreOnly|SoftcoreOnly)/',
        'accounts' => '/Login|Register|Registration|Guest|Password|BCrypt|UUID/',
        'saving' => '/Save|Backup/',
        'chat' => '/Chat|Broadcast|Command|DisplayIP|DeathMessages/',
        'cheats' => '/Threshold|Range|MaxHP|MaxMP|MaxDamage|MaxProjDamage|Zenith|InvisPvP|Prevent|Ignore|HardcoreDeath|MediumcoreDeath|HardcoreKick|HardcoreBan|MediumcoreKick|MediumcoreBan|DefaultIPBan|BannedItems/',
        'world' => '/Invasion|Spawn|PvP|Build|Hardmode|Dungeon|Bomb|Snow|Tomb|ForceTime|Region|Allow|Statue|Force|Respawn/',
    ];

    public function __construct(private readonly ServerFiles $files, private readonly Place $place, private readonly User $user) {}

    /** @return list<array{id: string, path: string|null}> */
    public function all(): array
    {
        $all = [];
        if ($this->place->kind === Kind::TShock) {
            $all[] = ['id' => 'tshock', 'path' => 'tshock/config.json'];
            $all[] = ['id' => 'characters', 'path' => 'tshock/sscconfig.json'];
        } else {
            $all[] = ['id' => 'server', 'path' => $this->place->configFile()];
        }
        if ($this->place->kind === Kind::TModLoader) {
            $folder = $this->place->saves().'/ModConfigs';
            foreach ($this->files->in($folder) as $name => $entry) {
                if (! $entry['folder'] && $entry['size'] < 500_000 && count($all) < 100 && preg_match('/^([\w.-]{1,150})\.json$/D', (string) $name, $part) === 1) {
                    $all[] = ['id' => "mod:$part[1]", 'path' => "$folder/$name"];
                }
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $path = $this->path($id);
        $text = $path === null ? '' : $this->files->text($path);
        $made = $text !== null;
        $sheet = ['id' => $id, 'path' => $path, 'made' => $made, 'readable' => true, 'sum' => sha1((string) $text), 'fields' => [], 'hidden' => [], 'back' => (new History($this->files))->last($id)];
        if ($id === 'server') {
            $sheet['fields'] = $this->server();
        } elseif ($made) {
            $data = self::decode($text, $id);
            $sheet['readable'] = $data !== null;
            foreach ($data ?? [] as $key => $value) {
                $key = (string) $key;
                $field = $this->field($id, $key, $value);
                if ($field !== null) {
                    $sheet['fields'][] = $field;
                } elseif (preg_match(self::CLOSED, $key) === 1) {
                    $sheet['hidden'][] = $key;
                }
            }
        }

        return $sheet;
    }

    /**
     * Writes only what changed. Everything is checked before the first change is made.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> the names of what was changed
     */
    public function save(string $id, array $values, ?string $sum, bool $back = false): array
    {
        $sheet = $this->show($id);
        throw_unless($sheet['readable'] && ($sheet['made'] || $id === 'server'), new Refused('unreadable'));
        throw_if($sum !== null && $sum !== $sheet['sum'], new Refused('changed'));
        $fields = array_column($sheet['fields'], null, 'key');
        $changed = $old = [];
        foreach ($values as $key => $value) {
            // The way back never brings a setting that is no longer offered.
            if ($back && ! isset($fields[$key])) {
                continue;
            }
            $field = $fields[$key] ?? throw new Refused('value', 422, ['name' => (string) $key]);
            // The way back can also mean that a line was not there at all.
            $value = $back && $value === null ? null : self::checked($field, $value);
            if ($field['kind'] !== 'secret' && $value === $field['value']) {
                continue;
            }
            throw_unless($field['open'], new Refused($field['why'] ?? 'fixed', 403, ['name' => (string) $key]));
            if ($field['from'] === 'variable') {
                throw_unless($this->place->bound->takes($field['bound'], (string) $value), new Refused('rule', 422, ['name' => (string) $key]));
            }
            $changed[$key] = $value;
            $field['kind'] === 'secret' || $old[$key] = $field['value'];
        }
        if ($changed === []) {
            return [];
        }
        $inFile = array_filter($changed, fn (string $key): bool => $fields[$key]['from'] === 'file', ARRAY_FILTER_USE_KEY);
        if ($inFile !== []) {
            $path = $sheet['path'] ?? throw new Refused('no_file');
            $text = $this->files->text($path) ?? '';
            throw_unless(sha1($text) === $sheet['sum'], new Refused('changed'));
            $back || (new History($this->files))->keep($id, $old);
            $this->files->write($path, $id === 'server' ? Lines::write($text, array_map(fn (mixed $value): ?string => $value === null ? null : (string) $value, $inFile)) : self::encode($text, $id, $inFile));
        } elseif (! $back) {
            (new History($this->files))->keep($id, $old);
        }
        foreach (array_diff_key($changed, $inFile) as $key => $value) {
            $this->place->bound->set($fields[$key]['bound'], (string) $value);
        }

        return array_map(strval(...), array_keys($changed));
    }

    private function path(string $id): ?string
    {
        $sheet = array_find($this->all(), fn (array $one): bool => $one['id'] === $id);

        return ($sheet ?? throw new Refused('no_file', 404))['path'];
    }

    /** @return list<array<string, mixed>> */
    private function server(): array
    {
        $all = [];
        $config = $this->place->config();
        $fields = self::SERVER;
        foreach (self::JOURNEY as $name) {
            $fields["journeypermission_$name"] = ['choice', ['0', '1', '2']];
        }
        foreach ($fields as $key => $rule) {
            $bound = $this->place->bound->has($key);
            if (! $bound && $this->place->configFile() === null) {
                continue;
            }
            $value = $bound ? $this->place->bound->value($key) : $config[$key] ?? null;
            $choices = $rule[0] === 'choice' ? $rule[1] : null;
            if ($choices !== null && $value !== null && ! in_array($value, $choices, true)) {
                $choices[] = $value;
            }
            // In another language than English the panel no longer sees the server run (its egg waits for an English line), and this page cannot
            // read the answers of the game (docs/facts.md). So there is no language to choose, only the way back where another one is set.
            if ($key === 'language') {
                if ($bound || ! Game::speaksAnother($value)) {
                    continue;
                }
                $choices = ['en-US', $value];
            }
            $all[] = ['key' => $key, 'group' => str_starts_with($key, 'journey') ? 'journey' : 'server', 'kind' => $rule[0], 'value' => match ($rule[0]) {
                'secret' => null, 'number' => is_numeric($value) ? (int) $value : null, default => $value
            }, 'set' => $rule[0] === 'secret' ? (string) $value !== '' : null, 'min' => $rule[0] === 'number' ? $rule[1] : null, 'max' => $rule[0] === 'number' ? $rule[2] : null, 'choices' => $choices,
                'from' => $bound ? 'variable' : 'file', 'bound' => $bound ? $key : null, 'open' => ! $bound || $this->place->bound->open($key, $this->user), 'why' => $bound ? $this->place->bound->refusal($key, $this->user) : null, 'help' => null];
        }

        return $all;
    }

    /** @return array<string, mixed>|null null: not something a form can change */
    private function field(string $id, string $key, mixed $value): ?array
    {
        $secret = $id === 'tshock' && $key === 'ServerPassword';
        if (! $secret && (preg_match(self::CLOSED, $key) === 1 && ! ($id === 'tshock' && $key === 'MinimumPasswordLength') || preg_match('/^[\w .-]{1,100}$/Du', $key) !== 1)) {
            return null;
        }
        $colour = is_array($value) && array_is_list($value) && count($value) === 3 && array_all($value, fn (mixed $part): bool => is_int($part) && $part >= 0 && $part < 256);
        $kind = match (true) {
            $secret => 'secret', is_bool($value) => 'switch', is_int($value) => 'number', is_float($value) => 'decimal', $key === 'PvPMode', $key === 'ForceTime' => 'choice', is_string($value) => 'text', $colour => 'colour', default => null
        };
        if ($kind === null || is_string($value) && mb_strlen($value) > 2000) {
            return null;
        }
        $bound = $id === 'tshock' ? self::SAME[$key] ?? null : null;
        $bound = $bound !== null && $this->place->bound->has($bound) ? $bound : null;
        if ($bound !== null) {
            $value = (int) $this->place->bound->value($bound);
        }
        $group = $id === 'tshock' ? array_find_key(self::GROUPS, fn (string $words): bool => preg_match($words, $key) === 1) ?? 'other' : null;
        $help = $id === 'tshock' || $id === 'characters' ? (string) trans("ext-terraria::tshock.$key", [], $this->user->language ?: 'en') : '';
        $choices = $kind === 'choice' ? ($key === 'PvPMode' ? ['normal', 'always', 'disabled', 'pvpwithnoteam'] : ['normal', 'day', 'night']) : null;
        if ($choices !== null && ! in_array($value, $choices, true)) {
            $choices[] = $value;
        }

        return ['key' => $key, 'group' => $group, 'kind' => $kind, 'value' => $secret ? null : ($colour ? sprintf('#%02x%02x%02x', ...$value) : $value), 'set' => $secret ? (string) $value !== '' : null, 'min' => $bound !== null ? 1 : null,
            'max' => $bound !== null ? 255 : null, 'choices' => $choices, 'from' => $bound === null ? 'file' : 'variable', 'bound' => $bound, 'open' => $bound === null || $this->place->bound->open($bound, $this->user), 'why' => $bound === null ? null : $this->place->bound->refusal($bound, $this->user),
            'help' => $help === '' || str_starts_with($help, 'ext-terraria::') ? null : $help];
    }

    /** @param array<string, mixed> $field */
    private static function checked(array $field, mixed $value): bool|int|float|string
    {
        $bad = new Refused('value', 422, ['name' => $field['key']]);
        switch ($field['kind']) {
            case 'switch':
                throw_unless(is_bool($value), $bad);

                return $value;
            case 'number':
                throw_unless(is_int($value) && $value >= ($field['min'] ?? -2_147_483_648) && $value <= ($field['max'] ?? 2_147_483_647), $bad);

                return $value;
            case 'decimal':
                throw_unless((is_int($value) || is_float($value)) && is_finite((float) $value) && abs($value) < 1e9, $bad);

                return (float) $value;
            case 'choice':
                throw_unless(is_string($value) && in_array($value, $field['choices'], true), $bad);

                return $value;
            case 'colour':
                throw_unless(is_string($value) && preg_match('/^#[0-9a-f]{6}$/Di', $value) === 1, $bad);

                return strtolower($value);
        }
        $value = $value === null ? '' : $value;
        throw_unless(is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= ($field['kind'] === 'secret' ? 64 : 500) && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1, $bad);
        // This one is put on the command line of the server, where such signs mean something else.
        throw_if($field['from'] === 'variable' && preg_match('/["\'\\\\$`]/', $value) === 1, new Refused('signs', 422, ['name' => $field['key']]));

        return $value;
    }

    /** @return array<array-key, mixed>|null */
    private static function decode(string $text, string $id): ?array
    {
        $data = json_decode(str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text, true, 64);
        $data = is_array($data) && $id !== 'server' && ! str_starts_with($id, 'mod:') ? ($data['Settings'] ?? $data) : $data;

        return is_array($data) && ($data === [] || ! array_is_list($data)) ? $data : null;
    }

    /** @param array<string, mixed> $values */
    private static function encode(string $text, string $id, array $values): string
    {
        // As objects, so that an empty {} does not become [].
        $data = json_decode(str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text, false, 64);
        throw_unless($data instanceof \stdClass, new Refused('unreadable'));
        $in = ! str_starts_with($id, 'mod:') && ($data->Settings ?? null) instanceof \stdClass ? $data->Settings : $data;
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($in->{$key});
            } elseif (is_array($in->{$key} ?? null)) {
                $in->{$key} = array_map(hexdec(...), str_split(substr((string) $value, 1), 2));
            } else {
                $in->{$key} = $value;
            }
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);

        // Two spaces, as the game writes it.
        return (string) preg_replace_callback('/^ +/m', fn (array $gap): string => str_repeat(' ', intdiv(strlen($gap[0]), 2)), $json);
    }
}
