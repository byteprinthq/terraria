# What the real servers do

Seen on 24 December 2026 on servers made with the eggs of our Library, in containers of Wings 1.13.6. Nothing here is from memory; what was not seen says so.

| Kind | Version | Egg | Image |
|---|---|---|---|
| Vanilla | 1.4.6.2 | terraria-vanilla | yolks:debian_bookworm |
| TShock | 6.2.1 for Terraria 1.4.5.8 | tshock | yolks:dotnet_9 |
| tModLoader | v2026.11.2.1 Preview, Terraria 1.4.4.9 | tmodloader | yolks:dotnet_8 |

None of them asked for an account or for terms.

## Where things lie (from the root of the server)

| | Vanilla | TShock | tModLoader |
|---|---|---|---|
| Worlds | `saves/Worlds/` | the root (`-world name.wld`) | `saves/Worlds/`, `name.wld` and `name.twld` |
| Settings | `serverconfig.txt` | `tshock/config.json`, `tshock/sscconfig.json` | `serverconfig.txt` |
| People | `banlist.txt`, made at the first ban | `tshock/tshock.sqlite`, `tshock/whitelist.txt` | as vanilla |
| Added | nothing | `ServerPlugins/*.dll` | `mods/*.tmod`, `mods/enabled.json` |

The game keeps its last copies itself: `name.wld.bak`, `name.wld.bak2`, with tModLoader `name.twld.bak` and once a day `saves/Worlds/Backups/2026-12-24-world.zip`.

## Settings that are not where they seem to be

- The vanilla egg writes ten lines of `serverconfig.txt` again at every start, from the variables of the server. A change of these lines in the file is gone after the next start.
- The TShock egg gives port, number of players, world and size on the command line. TShock says so: "Startup parameter overrode maximum player slot configuration value".
  Number of players and size are variables that only the administrator may change there. TShock does not read `serverconfig.txt` unless the command names it with
  `-config serverconfig.txt`; then it does, and seed, difficulty and name of a new world work.
- The tModLoader egg gives password, message of the day, language, world and size on the command line, and writes the difficulty into the file.
- The vanilla egg makes a **Journey** world when nothing else is chosen. Characters that are not made for Journey are turned away: `Net.PlayerIsNotCreativeAndWorldIsCreative`.

## Another language than English

`language=fr-FR` in `serverconfig.txt` of the plain server 1.4.6.2: the server prints `Saisissez « aide » pour une liste de commandes.` and `Aucun joueur connecté.`
The egg waits for `Type 'help' for a list of commands`, so the panel shows "Starting" for as long as it runs. The commands `playing`, `save` and `help` are still taken.

## A new world

- It is made at the start, when the file of the world is not there. A small one took 1 to 4 minutes on a busy machine. Commands sent meanwhile are carried out afterwards.
- `seed=1.2.2.777` means size 1 (small), difficulty 2 (Expert), evil 2 (crimson), seed 777. It is stronger than `autocreate` and `difficulty`. Seen with 1.4.5.8 and 1.4.6.2;
  the world file then said Expert, crimson, seed 777.

## A world file

The front holds: version (279 for 1.4.4.9, 326 for 1.4.5.8, 329 for 1.4.6.2), "relogic", a table with the places of eleven parts, then name, seed, id, size, mode,
special worlds, when it was made, time, moon, blood moon, eclipse, crimson or corruption, bosses, armies, Hardmode, slime rain, rain. Checked against worlds in which these
were set by command. The last place in the table lies inside a whole file, so a file that was cut off is recognised. Bosses that were beaten were not seen as set: no boss was fought.

A world that is cut off: the game says `Load failed!  No backup found.` and stays there, neither off nor ready. The panel shows it as starting for ever.

TShock 6.2.1 (Terraria 1.4.5.8), given a world of format 329 (saved by 1.4.6.2), stops at the start: `System.IO.FileFormatException: File is from a later version of Terraria.`

## Console

**Vanilla and tModLoader:** `help playing save kick ban password version time port maxplayers say motd dawn noon dusk midnight settle seed exit`, tModLoader also `modlist`.
- `playing` prints `Ann (203.0.113.5:46926)` for each player, then `3 players connected.` or `No players connected.` The addresses are left out by this extension.
- `kick` takes the whole rest of the line as the name, large and small letters are the same. No reason can be given. A name that is not there gives no answer.
- `ban` writes `//Name` and the **address** into `banlist.txt`. Everybody with that address is out. There is no time and no reason. The file is read whenever somebody
  joins: taking the two lines out lets the person in at once, without a restart.
- `password` prints the password into the console. This extension never sends it.
- `save` ends with `Backing up world file`, with tModLoader then `Saving modded world data`.

**TShock:** many commands, among them `who kick ban mute user group whitelist broadcast save reload time worldevent hardmode butcher clear wind settle maxspawns spawnrate worldmode`.
- `who -i` prints `Online Players (3/8)` and `Bo (Index: 0), Ann (Index: 2)`. A picture in a name is written out: `[i:1]` becomes `[Iron Pickaxe]`. So names cannot be used
  to point at somebody, the number can: `kick tsi:2 "reason"`.
- `ban add tsi:2 "reason" 10m` bans the mark of the computer and the address, each with its own number. With `-u`, `-a`, `-n`, `-ip` it can be said what is banned. `ban del 1` ends one.
  With `-u -a` behind the length, only the computer is banned. A reason and names with quotes, commas, `/off` and markup arrived as they were typed (three players of our own, TShock 6.2.1).
- `reload` ends with `Configuration, permissions, and regions reload complete. Some changes may require a server restart.`
- `save` prints `Backing up world file` only when there was a file before.
- A `tshock/config.json` that is no JSON ends in `Fatal TShock initialization exception`, and the server does not come up.
- `user add name password group` works, but what is typed stands in the console for everybody who may read it. An account written into the database while the server is off
  works as well: a password made with PHP's `password_hash` (bcrypt) was taken by `/login`.
- `spawnboss` answers `You must use this command in-game.` `worldevent` knows meteor, fullmoon, bloodmoon, eclipse, sandstorm, rain slime, rain coin, lanternsnight,
  meteorshower and the invasions goblins, snowmen, pirates, pumpkinmoon, frostmoon, martians. It gives no answer when it worked.
- `off` ends the program. Wings takes that for a crash and starts the server again. So this extension stops with the panel's own buttons.
- `whitelist 1.2.3.4` takes addresses only. Taking one out means changing the file and `reload`.
- Until somebody took the first administrator's rights, the console and `tshock/setup-code.txt` hold a code for it.
- "Backups Enabled" is written at the start. In the minutes watched, without players, no copy was made.

## Other versions, tried

- Plain server 1.4.6.2 to 1.4.4.9 and back: 44 MB, a few seconds. The older one could not read the world of the newer one: it ended at once with a `NullReferenceException` in
  `client-crashlog.txt`. After the way back everything ran as before. So the page warns, and the world is copied first.
- tModLoader 2026.11.2.1 (preview) to 2026.10.3.1 (stable) and back: 61 MB. World and mods were read by both.
- A mod made for the older game (`0.11.8.3`) writes `An error occurred while loading BossChecklist v1.1.6.1` into `tModLoader-Logs/server.log`. The game takes it out of `enabled.json` by itself and starts without it.
- Nothing in tModLoader's files says which version they are; only the first lines of that log do.
- A planned restart on a real TShock 6.2.1: the warning stood in the game 54 seconds before, the world was saved, the server went down and wrote its first new line 10 seconds later.
- A change of the version on a real vanilla server (1.4.6.2 to 1.4.5.8, 29 names) whose process was ended with kill -9 after 15 names, once while the old files went out and once while the new ones came in: until it went on, every other change was refused, then it was finished by itself, every file as after an unbroken change, and the way back gave every file as before.
- `TerrariaServer.bin.x86_64` is the same file in 1.4.6.2 and 1.4.5.8. What tells versions apart is `TerrariaServer.exe`.

## TShock's REST

With `RestApiEnabled` it listens on port 7878 inside the container. It answered on the machine itself. It did not answer to the panel's container on the same machine
(timed out twice), because Docker keeps the networks apart, and Wings has no way to pass a question on. It could be reached only by opening the port to the world, without encryption.
So this extension does not use it. `/status` answers without any token.

## tModLoader and mods

- A `.tmod` begins with `TMOD`, the version of tModLoader, 280 bytes of checks and a length; then name, version, a table of files, and `Info` with title, author and needed mods.
- Needed mods that are there are switched on by the server itself. If one is missing, or a mod breaks, the server **switches the mod off, writes that into `enabled.json` and
  starts without it**: `Missing mod: SerousCommonLib required by MagicStorage`, `An error occurred while loading BossChecklist v1.1.6.1`. A world is then opened without the things of that mod.
- `saves/ModConfigs` was not there after a start with a mod that has settings. It appears only when settings were saved.

## New versions

- `terraria.org/api/get/dedicated-servers-names` names the newest vanilla server. Older ones are at `terraria.org/api/download/pc-dedicated-server/terraria-server-1458.zip`
  (seen: 1436, 1449, 1456, 1457, 1458, 1461, 1462).
- GitHub's API gives 60 answers an hour for one address. When that was used up, the installer of the TShock egg fetched nothing and still said `install complete`. The feed
  (`releases.atom`) and the files themselves do not count.
- The tModLoader egg takes the newest release of all, also a preview.
