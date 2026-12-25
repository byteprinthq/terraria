<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Where a setting of the game really lives. An egg may write a value into the settings file at every start, or give it to the program on the
 * command line; then a change in the file alone is gone after the next start. This finds the variable behind a setting and changes that.
 */
final readonly class Bound
{
    /** What the game calls an option on its command line and in its file. */
    private const array OPTIONS = ['maxplayers' => ['maxplayers', 'players'], 'password' => ['password', 'pass'], 'motd' => ['motd'], 'world' => ['world'], 'worldname' => ['worldname'],
        'autocreate' => ['autocreate'], 'difficulty' => ['difficulty'], 'seed' => ['seed'], 'port' => ['port'], 'language' => ['lang', 'language'], 'secure' => ['secure'],
        'npcstream' => ['npcstream'], 'banlist' => ['banlist'], 'worldpath' => ['worldpath'], 'config' => ['config'], 'modpath' => ['modpath'], 'savedirectory' => ['savedirectory'], 'tmlsavedirectory' => ['tmlsavedirectory']];

    /**
     * @param  array<string, string>  $templates  setting => its value with the {{NAMES}} of variables in it, wherever the egg gives it
     * @param  array<string, string>  $values  name of a variable => value
     * @param  array<string, EggVariable>  $variables
     */
    private function __construct(private Server $server, private array $templates, private array $values, private array $variables) {}

    public static function of(Server $server): self
    {
        $values = ['SERVER_PORT' => (string) $server->allocation?->port, 'SERVER_IP' => (string) $server->allocation?->ip, 'SERVER_MEMORY' => (string) $server->memory];
        $variables = [];
        foreach ($server->resolvedVariables() as $variable) {
            $values[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
            $variables[$variable->env_variable] = $variable;
        }
        // The command line is stronger than the file.
        return new self($server, self::inCommand((string) $server->startup) + self::inFile((string) $server->egg->inherit_config_files), $values, $variables);
    }

    /** @return array<string, string> */
    public static function inCommand(string $command): array
    {
        $found = [];
        foreach (self::OPTIONS as $setting => $names) {
            foreach ($names as $name) {
                if (preg_match('/(?:^|\s)-'.$name.'\s+(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'-][^\s"\']*))/i', $command, $part) === 1) {
                    $found[$setting] = (string) end($part);
                    break;
                }
            }
        }

        return $found;
    }

    /** @return array<string, string> what the egg writes into serverconfig.txt at every start */
    public static function inFile(string $rules): array
    {
        $all = json_decode($rules, true);
        $found = [];
        foreach (is_array($all) ? $all : [] as $file => $about) {
            if (basename((string) $file) !== 'serverconfig.txt' || ! is_array($about['find'] ?? null)) {
                continue;
            }
            foreach ($about['find'] as $key => $value) {
                $key = strtolower((string) $key);
                if (! is_scalar($value) || ! isset(self::OPTIONS[$key])) {
                    continue;
                }
                // The parser "file" exchanges the whole line, so the name stands in its value once more.
                $value = preg_replace('/^'.preg_quote($key, '/').'\s*=/i', '', (string) $value);
                $value = preg_replace('/\{\{\s*(?:server\.build\.)?(?:env|environment)\.(\w+)\s*\}\}/', '{{$1}}', (string) $value);
                $found[$key] = (string) preg_replace('/\{\{\s*server\.build\.(?:default\.port|port)\s*\}\}/', '{{SERVER_PORT}}', (string) $value);
            }
        }

        return $found;
    }

    /** Whether the egg gives this value, so that the file is not asked. */
    public function has(string $setting): bool
    {
        return isset($this->templates[$setting]);
    }

    public function value(string $setting): ?string
    {
        return $this->has($setting) ? strtr($this->templates[$setting], $this->names()) : null;
    }

    /** The one variable that decides this value; null when the egg writes a fixed value or puts several together. */
    private function variable(string $setting): ?EggVariable
    {
        if (preg_match_all('/\{\{(\w+)\}\}/', $this->templates[$setting] ?? '', $all) !== 1) {
            return null;
        }

        return $this->variables[$all[1][0]] ?? null;
    }

    /** May this person change it? A value the owner of the panel keeps for themselves stays theirs. */
    public function open(string $setting, User $user): bool
    {
        return $this->refusal($setting, $user) === null;
    }

    /** Why not: "fixed", the owner of the panel keeps it; "startup", the panel's own right for the values of the start is missing. */
    public function refusal(string $setting, User $user): ?string
    {
        if (! $this->has($setting)) {
            return null;
        }
        $variable = $this->variable($setting);
        if ($variable === null || ! $user->root_admin && ! ($variable->user_editable && $variable->user_viewable)) {
            return 'fixed';
        }

        return $user->can('startup.update', $this->server) ? null : 'startup';
    }

    /** Whether the variable takes this value, by the rules the egg has for it. */
    public function takes(string $setting, string $value): bool
    {
        [$variable, $inner] = $this->inner($setting, $value);

        return $variable !== null && $inner !== null && Validator::make(['value' => $inner], ['value' => (string) $variable->rules])->passes();
    }

    /** Asked before: open() and takes(). */
    public function set(string $setting, string $value): void
    {
        [$variable, $inner] = $this->inner($setting, $value);
        throw_if($variable === null || $inner === null, new Refused('fixed'));
        app(UpdatesServerVariable::class)->update($this->server, $variable->id, $inner);
        $this->server->unsetRelations();
    }

    /**
     * "my.wld" for "{{WORLD_NAME}}.wld" means the variable has to be "my".
     *
     * @return array{EggVariable|null, string|null}
     */
    private function inner(string $setting, string $value): array
    {
        $variable = $this->variable($setting);
        if ($variable === null) {
            return [null, null];
        }
        [$before, $after] = explode('{{'.$variable->env_variable.'}}', $this->templates[$setting], 2);

        return [$variable, str_starts_with($value, $before) && str_ends_with($value, $after) && strlen($value) >= strlen($before.$after)
            ? substr($value, strlen($before), strlen($value) - strlen($before.$after)) : null];
    }

    /** @return array<string, string> */
    private function names(): array
    {
        $all = [];
        foreach ($this->values as $name => $value) {
            $all['{{'.$name.'}}'] = $value;
        }

        return $all;
    }
}
