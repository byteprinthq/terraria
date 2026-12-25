<?php

declare(strict_types=1);

namespace Terraria;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Which versions there are and where their files lie: terraria.org for the plain server, GitHub for TShock and tModLoader. Asked at most every six hours. */
final class Releases
{
    private const array FROM = ['tshock' => 'Pryaxis/TShock', 'tmodloader' => 'tModLoader/tModLoader'];

    /** Older plain servers that terraria.org still hands out, as tried (docs/facts.md). Its list only names the newest. */
    private const array VANILLA = ['1462', '1461', '1458', '1457', '1456', '1449', '1436'];

    /** @return list<array{version: string, title: string, preview: bool, game: string|null}>|null null: the other side did not answer */
    public static function all(Kind $kind): ?array
    {
        $key = "terraria:releases:$kind->value";
        $found = Cache::get($key);
        if ($found === null) {
            try {
                $found = $kind === Kind::Vanilla ? self::vanilla() : self::github(self::FROM[$kind->value], $kind);
                // The last list that was good stays for the days the other side does not answer.
                $found === [] || Cache::put("$key:good", $found, 90 * 86_400);
                $found = $found ?: Cache::get("$key:good", []);
                Cache::put($key, $found, $found === [] ? 300 : 21_600);
            } catch (Throwable $problem) {
                logger()->info('terraria: the versions could not be asked for', ['kind' => $kind->value, 'problem' => $problem->getMessage()]);
                $found = Cache::get("$key:good", false);
                Cache::put($key, $found, 300);
            }
        }

        return $found === false || $found === [] ? null : $found;
    }

    public static function newest(Kind $kind): ?string
    {
        return array_find(self::all($kind) ?? [], fn (array $one): bool => ! $one['preview'])['version'] ?? null;
    }

    /** @return array{url: string, name: string, size: int} the file of a version that all() named */
    public static function file(Kind $kind, string $version, bool $arm): array
    {
        throw_unless(in_array($version, array_column(self::all($kind) ?? [], 'version'), true), new Refused('no_version', 404));
        if ($kind === Kind::Vanilla) {
            return self::sized('https://terraria.org/api/download/pc-dedicated-server/terraria-server-'.str_replace('.', '', $version).'.zip', 'program.zip');
        }
        $from = self::FROM[$kind->value];
        if ($kind === Kind::TModLoader) {
            return self::sized("https://github.com/$from/releases/download/$version/tModLoader.zip", 'program.zip');
        }
        // The names of TShock's files change from version to version, so the page of the version is read.
        $page = self::get("https://github.com/$from/releases/expanded_assets/$version")->throw()->body();
        preg_match_all('#/'.preg_quote("$from/releases/download/$version/", '#').'([\w.+-]+\.zip)#', $page, $all);
        $want = $arm ? '/linux-arm64/i' : '/linux-(?:x64|amd64)/i';
        $name = array_find(array_unique($all[1]), fn (string $one): bool => preg_match($want, $one) === 1) ?? throw new Refused('no_file_for');

        return self::sized("https://github.com/$from/releases/download/$version/$name", 'program.zip');
    }

    /** Follows the way to the file itself, a step at a time, each checked. */
    private static function sized(string $url, string $name): array
    {
        for ($step = 0; $step < 5; $step++) {
            $answer = Outside::to($url)->head($url);
            if ($answer->redirect()) {
                $url = $answer->header('Location');

                continue;
            }
            $size = (int) $answer->throw()->header('Content-Length');
            throw_unless($size > 1_000_000 && $size < 1_500_000_000, new Refused('no_file_for'));

            return ['url' => $url, 'name' => $name, 'size' => $size];
        }
        throw new Refused('no_file_for');
    }

    private static function vanilla(): array
    {
        $names = self::get('https://terraria.org/api/get/dedicated-servers-names')->throw()->json();
        $numbers = [];
        foreach (is_array($names) ? $names : [] as $name) {
            is_string($name) && preg_match('/^terraria-server-(\d{4,5})\.zip$/D', $name, $part) === 1 && $numbers[] = $part[1];
        }
        throw_if($numbers === [], \RuntimeException::class, 'terraria.org names no server.');
        $numbers = array_values(array_unique([...$numbers, ...self::VANILLA]));
        rsort($numbers, SORT_STRING);

        // 1462 is 1.4.6.2, 14410 is 1.4.4.10.
        return array_map(function (string $number): array {
            $version = "$number[0].$number[1].$number[2].".substr($number, 3);

            return ['version' => $version, 'title' => $version, 'preview' => false, 'game' => $version];
        }, $numbers);
    }

    private static function github(string $from, Kind $kind): array
    {
        // The feed is not counted like GitHub's API, which stops after sixty questions an hour for everybody behind one address.
        $text = self::get("https://github.com/$from/releases.atom")->throw()->body();
        throw_if(strlen($text) > 3_000_000, \RuntimeException::class, 'The feed is too large.');
        preg_match_all('#<entry>.*?</entry>#s', $text, $entries);
        $stable = null;
        if ($kind === Kind::TModLoader) {
            $stable = basename((string) self::get("https://github.com/$from/releases/latest")->header('Location'));
        }
        $all = [];
        foreach ($entries[0] as $entry) {
            if (preg_match('#/releases/tag/([\w.+-]{1,60})"#', $entry, $tag) !== 1 || preg_match('#<title>([^<]{0,300})</title>#', $entry, $title) !== 1) {
                continue;
            }
            $title = (string) preg_replace('/^.*Version Update: /', '', html_entity_decode($title[1], ENT_QUOTES | ENT_XML1));
            preg_match('/Terraria (\d[\d.]*\d)/', $title, $game);
            $preview = $kind === Kind::TShock ? preg_match('/pre-?release|beta|alpha/i', $title.$tag[1]) === 1
                : ! str_contains($title, 'heads/stable') && $tag[1] !== $stable;
            $all[] = ['version' => $tag[1], 'title' => mb_substr($title, 0, 80), 'preview' => $preview, 'game' => $game[1] ?? null];
        }
        if ($stable !== null && preg_match('/^v[\d.]+$/D', $stable) === 1 && ! in_array($stable, array_column($all, 'version'), true)) {
            $all[] = ['version' => $stable, 'title' => $stable, 'preview' => false, 'game' => null];
        }

        return $all;
    }

    private static function get(string $url): Response
    {
        return Outside::to($url)->get($url);
    }
}
