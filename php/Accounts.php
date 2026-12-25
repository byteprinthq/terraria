<?php

declare(strict_types=1);

namespace Terraria;

use PDO;
use RuntimeException;
use Throwable;

/**
 * TShock's own database (tshock.sqlite): accounts, groups and bans, read from a copy of the file. Passwords, addresses of people and the marks of
 * their computers are not asked for, so they cannot get out.
 */
final class Accounts
{
    public const string FILE = 'tshock/tshock.sqlite';

    private const string BEFORE = ServerFiles::OURS.'/tshock.sqlite.before';

    private const int MOST = 40_000_000;

    public function __construct(private readonly ServerFiles $files) {}

    /** @return array{found: bool, accounts: list<array<string, mixed>>, groups: list<array<string, mixed>>, bans: list<array<string, mixed>>} */
    public function read(): array
    {
        return $this->files->size(self::FILE) === null ? ['found' => false, 'accounts' => [], 'groups' => [], 'bans' => []]
            : $this->with(fn (string $copy): array => ['found' => true] + self::open($copy));
    }

    /**
     * Makes an account or gives it a new password while the server is off. On the console the game would show the password to everybody who may read it.
     */
    public function set(string $name, ?string $password, string $group): void
    {
        $this->edit(function (PDO $db) use ($name, $password, $group): void {
            throw_unless(self::has($db, 'GroupList', 'GroupName', $group), new Refused('no_group', 404));
            $there = self::has($db, 'Users', 'Username', $name);
            throw_if(! $there && $password === null, new Refused('no_account', 404));
            $hash = $password === null ? null : password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            if ($there && $hash === null) {
                $db->prepare('UPDATE Users SET Usergroup = ? WHERE Username = ?')->execute([$group, $name]);
            } elseif ($there) {
                // The mark of the computer goes too: otherwise the old one would still get in without a password.
                $db->prepare("UPDATE Users SET Password = ?, UUID = '', Usergroup = ? WHERE Username = ?")->execute([$hash, $group, $name]);
            } else {
                $db->prepare("INSERT INTO Users (Username, Password, UUID, Usergroup, Registered) VALUES (?, ?, '', ?, ?)")->execute([$name, $hash, $group, gmdate('Y-m-d\\TH:i:s')]);
            }
        });
    }

    public function drop(string $name): void
    {
        $this->edit(function (PDO $db) use ($name): void {
            throw_unless(self::has($db, 'Users', 'Username', $name), new Refused('no_account', 404));
            $db->prepare('DELETE FROM Users WHERE Username = ?')->execute([$name]);
        });
    }

    public function group(string $name, ?string $parent): void
    {
        $this->edit(function (PDO $db) use ($name, $parent): void {
            throw_if($parent === null && ! self::has($db, 'GroupList', 'GroupName', $name), new Refused('no_group', 404));
            throw_if($parent !== null && self::has($db, 'GroupList', 'GroupName', $name), new Refused('name_taken', 409, ['name' => $name]));
            $parent === null ? $db->prepare('DELETE FROM GroupList WHERE GroupName = ?')->execute([$name])
                : $db->prepare("INSERT INTO GroupList (GroupName, Parent, Commands, ChatColor, Prefix, Suffix) VALUES (?, ?, '', '255,255,255', '', '')")->execute([$name, $parent]);
        });
    }

    public function right(string $group, string $right, bool $on): void
    {
        $this->edit(function (PDO $db) use ($group, $right, $on): void {
            $row = $db->prepare('SELECT Commands FROM GroupList WHERE GroupName = ?');
            $row->execute([$group]);
            $now = $row->fetchColumn();
            throw_if($now === false, new Refused('no_group', 404));
            $rights = array_values(array_diff(array_filter(array_map(trim(...), explode(',', (string) $now))), [$right]));
            $on && $rights[] = $right;
            $db->prepare('UPDATE GroupList SET Commands = ? WHERE GroupName = ?')->execute([implode(',', $rights), $group]);
        });
    }

    /** Only while the server is off: it holds the file open otherwise, and two writers break it. @param \Closure(PDO): void $work */
    private function edit(\Closure $work): void
    {
        foreach (['-wal', '-journal'] as $end) {
            throw_if(($this->files->size(self::FILE.$end) ?? 0) > 0, new Refused('accounts_open'));
        }
        $this->with(function (string $copy) use ($work): void {
            $db = self::db($copy, false);
            $tables = self::tables($db);
            self::plain($tables, 'Users');
            self::plain($tables, 'GroupList');
            $work($db);
            $good = $db->query('PRAGMA integrity_check')->fetchColumn();
            unset($db);
            throw_unless($good === 'ok', new Refused('accounts_unreadable'));
            // The one before, once: should the new one not please the game, it lies there.
            $this->files->folder(ServerFiles::OURS);
            $this->files->size(self::BEFORE) !== null && $this->files->remove(self::BEFORE);
            $this->files->copy(self::FILE, self::BEFORE);
            $this->files->write(self::FILE, (string) file_get_contents($copy));
        });
    }

    private static function has(PDO $db, string $table, string $column, string $value): bool
    {
        $query = $db->prepare("SELECT count(*) FROM $table WHERE $column = ?");
        $query->execute([$value]);

        return (int) $query->fetchColumn() > 0;
    }

    /** @return array{accounts: list<array<string, mixed>>, groups: list<array<string, mixed>>, bans: list<array<string, mixed>>} */
    public static function open(string $path): array
    {
        $db = self::db($path, true);
        $tables = self::tables($db);
        $until = microtime(true) + 3;
        $rows = function (string $table, array $wanted) use ($db, $tables, $until): array {
            if (! isset($tables[$table])) {
                return [];
            }
            self::plain($tables, $table);
            $there = array_column(array_filter($db->query("PRAGMA table_xinfo($table)")->fetchAll(PDO::FETCH_ASSOC), fn (array $column): bool => (int) $column['hidden'] === 0), 'name');
            $columns = array_map(fn (string $column): string => "substr($column, 1, 20000) AS $column", array_values(array_intersect($wanted, $there)));
            if ($columns === []) {
                return [];
            }
            $query = $db->query('SELECT '.implode(', ', $columns)." FROM $table LIMIT 3000");
            $all = [];
            while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                $all[] = $row;
                throw_if(microtime(true) > $until, RuntimeException::class, 'reading takes too long');
            }

            return $all;
        };
        $text = fn (mixed $value, int $most = 120): string => mb_substr(mb_scrub((string) $value), 0, $most);
        $accounts = $groups = $bans = [];
        foreach ($rows('Users', ['Username', 'Usergroup', 'Registered', 'LastAccessed']) as $row) {
            $accounts[] = ['name' => $text($row['Username']), 'group' => $text($row['Usergroup'] ?? ''), 'made' => $text($row['Registered'] ?? '', 30), 'last' => $text($row['LastAccessed'] ?? '', 30)];
        }
        foreach ($rows('GroupList', ['GroupName', 'Parent', 'Commands']) as $row) {
            $rights = array_values(array_unique(array_filter(array_map(trim(...), explode(',', $text($row['Commands'] ?? '', 20_000))))));
            $groups[] = ['name' => $text($row['GroupName']), 'parent' => $text($row['Parent'] ?? ''), 'rights' => $rights];
        }
        foreach ($rows('PlayerBans', ['TicketNumber', 'Identifier', 'Reason', 'BanningUser', 'Date', 'Expiration']) as $row) {
            $end = self::time($row['Expiration'] ?? null);
            if ($end !== null && $end <= time()) {
                continue;
            }
            [$kind, $who] = [...explode(':', $text($row['Identifier'] ?? '', 300), 2), ''];
            // Addresses and the marks of computers stay on the server: that there is such a ban is enough to lift it.
            $bans[] = ['id' => (int) $row['TicketNumber'], 'kind' => in_array($kind, ['ip', 'uuid', 'name', 'acc'], true) ? $kind : 'other', 'name' => in_array($kind, ['name', 'acc'], true) ? $text($who) : '',
                'reason' => $text($row['Reason'] ?? '', 200), 'by' => $text($row['BanningUser'] ?? '', 60), 'at' => self::time($row['Date'] ?? null), 'until' => $end];
        }

        return ['accounts' => $accounts, 'groups' => $groups, 'bans' => array_reverse($bans)];
    }

    /** Ticks of .NET since the year 1; the greatest number means for ever. */
    private static function time(mixed $ticks): ?int
    {
        $seconds = intdiv((int) $ticks, 10_000_000) - 62_135_596_800;

        return $seconds > 0 && $seconds < 32_503_680_000 ? $seconds : null;
    }

    private static function db(string $path, bool $reading): PDO
    {
        $db = new PDO("sqlite:$path", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::SQLITE_ATTR_OPEN_FLAGS => $reading ? PDO::SQLITE_OPEN_READONLY : PDO::SQLITE_OPEN_READWRITE]);
        // The file comes from the server, so whoever may write there chose what is in it.
        $db->exec('PRAGMA trusted_schema = OFF');

        return $db;
    }

    /** @return array<string, array<string, mixed>> */
    private static function tables(PDO $db): array
    {
        $all = [];
        foreach ($db->query('SELECT name, type, sql, tbl_name FROM sqlite_master')->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            // Something that acts by itself when a row is written does not belong into this file.
            throw_if($entry['type'] === 'trigger', RuntimeException::class, 'the database holds a trigger');
            $all[(string) $entry['name']] = $entry;
        }

        return $all;
    }

    /** @param array<string, array<string, mixed>> $tables */
    private static function plain(array $tables, string $table): void
    {
        $entry = $tables[$table] ?? null;
        throw_if($entry === null || $entry['type'] !== 'table' || preg_match('/^\s*CREATE\s+VIRTUAL/i', (string) $entry['sql']) === 1, RuntimeException::class, "$table is not a plain table");
    }

    /**
     * @template T
     *
     * @param  \Closure(string): T  $work
     * @return T
     */
    private function with(\Closure $work): mixed
    {
        $size = $this->files->size(self::FILE) ?? throw new Refused('no_accounts', 404);
        throw_if($size > self::MOST, new Refused('too_big'));
        $bytes = $this->files->text(self::FILE, self::MOST) ?? throw new Refused('no_accounts', 404);
        $copy = (string) tempnam(sys_get_temp_dir(), 'terrx');
        try {
            file_put_contents($copy, $bytes);
            unset($bytes);

            return $work($copy);
        } catch (Refused $no) {
            throw $no;
        } catch (Throwable $problem) {
            logger()->warning('terraria: the database of accounts cannot be used', ['problem' => $problem->getMessage()]);
            throw new Refused('accounts_unreadable');
        } finally {
            @unlink($copy);
        }
    }
}
