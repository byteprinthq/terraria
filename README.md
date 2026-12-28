# Terraria

Everything a Terraria server needs, on one page: settings as forms, players and bans, worlds with a way back, mods and plugins, versions, events and planned
restarts. For the plain server, TShock and tModLoader; each shows only what it can do.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of a Terraria server: players, world, time in the game and what needs attention](art/page.webp)

This is not an official tool. It has nothing to do with Re-Logic, the makers of TShock or those of tModLoader.

## What you get

A page "Terraria" on every server that runs the game:

- **Overview**: is it running, who is on, which world with its size, difficulty and time, what was beaten, which version, and in plain words what is wrong:
  a world that is damaged, a mod that did not load, settings that cannot be read. Start, stop and save in one press.
- **Settings**: `serverconfig.txt` as a form, and with TShock its `config.json` and the settings for characters kept on the server, with a search and an
  explanation for each value. Only what you change is rewritten, and the last change can be taken back.
- **Players**: kick, ban for a time and with a reason, lift bans, write to everybody. With TShock also who may join, accounts, groups and their rights.
- **Worlds**: make one with size, difficulty, evil and seed, choose, copy, download, upload. A world is looked at before it is let in. Before one is removed,
  replaced or repaired, a copy is kept.
- **Mods and plugins**: the mods of tModLoader with title, version and what they need, the plugins of TShock. Switch, upload, remove.
- **Version**: what runs, what is newest, change to another one with a way back.
- **Events and restarts**: time, weather, armies, clearing things on the ground, and restarts or saves by plan with warnings in the game.

## What each server can do

| | Plain server | TShock | tModLoader |
|---|---|---|---|
| Settings, worlds, versions | yes | yes | yes |
| Kick and ban | yes, a ban always takes the address | yes, with a reason and an end | yes, a ban always takes the address |
| Who may join, accounts, groups | no | yes | no |
| Time, save, settle liquids | yes | yes | yes |
| Events, weather, difficulty, spawn rates | no | yes | no |
| Mods or plugins | no | plugins | mods |

## Every feature in pictures

### See how things stand

Is it running, who is on, which world, and in plain words what needs attention.

![The overview of a Terraria server with players, world, time in the game and a list of what needs attention](art/page.webp)

### Change settings without opening a file

Every value has an explanation. Only what you change is rewritten, and the last change can be taken back.

![Settings of TShock as a form with a search](art/settings.webp)

### Look after players

Who is on, bans, accounts and groups, and a message to everybody.

![Players online, bans, accounts and groups](art/players.webp)

### Ban for a time, with a reason

The dialog says what is banned. With TShock you choose how long and whether the address is banned, too.

![Dialog for a ban with a reason and a length](art/ban.webp)

### Keep worlds safe

Choose, copy, download and upload worlds. What is removed or replaced can be put back.

![Three worlds with their size, difficulty and seed](art/worlds.webp)

### Make a new world

Size, difficulty, evil and seed. The game makes it at the next start.

![Dialog for a new world](art/new-world.webp)

### See mods and plugins

Switch, upload and remove them.

![The plugins of a TShock server](art/mods.webp)

### Change the version, with a way back

The world is copied first, and the version before can be put back.

![The version on the server and the newest one](art/version.webp)

### Events and planned restarts

Time, weather, armies and clean-up at a press, and a restart with warnings in the game.

![Buttons for time, weather, events and clean-up](art/events.webp)

### See who came when

With our extension [Insights](https://github.com/bloxent/insights) 1.1 the first page shows players, processor, memory and network over 24 hours, seven
and thirty days.

![The first page with the state, four figures and a chart of players](art/lastday.webp)

Terraria tells nobody outside how many play. So the number is known whenever somebody looks at the page, and, if you switch it on under More, every five
minutes. Each question leaves one or two lines in the console, and one for each player.

![The switch for counting players every five minutes](art/count.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/terraria/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/terraria

The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package.

## Settings (admin)

| Setting | Default | |
|---|---|---|
| Eggs of the game | empty | Empty: recognised by the start command or the egg's name. |
| Safety copies kept | 20 | Copies of worlds the extension made by itself, per server. Copies made by hand and removed worlds are never cleared away. |

## Rights of subusers

`view`, `settings`, `players`, `accounts`, `worlds`, `mods`, `version`, `act`, `restart`. On top of these the panel's own rights count: reading files to see,
creating and updating files to change, deleting files to remove, the console for commands, restart for restarts.
Where an egg keeps the world or a setting in a startup value, changing it also needs the panel's right to change the startup, and the page says so when it is missing.

Whoever has `accounts` can make themselves administrator in the game. Whoever has `mods` can put programs on the server.

## What leaves the panel

The question for versions: to `terraria.org` or `github.com`, from the panel, at most every six hours for each kind of server. A new version is fetched by the node from the same places.

## Through Zrzur

With the extension Zrzur Bot installed: a restart is coming, a planned restart did not happen. Without it nothing changes.

## With Plans

Shown on Terraria eggs. Limits: copies of worlds made by hand, whether the version may be changed, whether mods or plugins may be added. Where the extension is
closed for a server, its addresses refuse, planned restarts pause and a change of the version that is under way is undone.

## Limits, said openly

- Mods come from the Steam Workshop. The server has no Steam program, so mods are uploaded as `.tmod` files. The page says where to find them.
- The server has to speak English. In another language the panel stays on "Starting" and this page cannot read the game, so no language is offered; where one is set, the page says so and offers the way back.
- A world saved by a newer Terraria than the server runs is not let in or chosen.
- Bosses cannot be called from the console. TShock answers that somebody in the game has to do it.
- TShock's remote access (REST) is not used: the panel could only reach it if the port was opened to the world without encryption. The console and the files do the same work.
- New accounts and passwords need the server to be off. On a running server the password would stand in the console.
- TShock's list of who may join knows internet addresses, not names.
- Time, difficulty and what was beaten are read from the world file, so they are as of the last save.
- A world is removed, repaired or put back only while the server is off.
- Copies in `.terraria` count towards the server's disk space. They can also be seen and deleted through the file manager.
- An older version of the game may not load a world that a newer one saved. That is why a copy is made first.
- There is no picture of the map. Drawing one means reading every block of the world.
- Restart warnings are given at 30, 15, 10, 5 and 1 minutes, on a clock that ticks once a minute.

What was seen on real servers, with the versions it was tried with: [docs/facts.md](docs/facts.md).

## Remove it

    blx remove terraria

`blx off terraria` only pauses it: the page and its addresses are gone, planned restarts do not run, everything is kept until `blx on terraria`.

Removing takes away the page and the settings of the extension. It does not touch worlds, mods or what was set in the game.

**What stays in the server's folder**, all of it in `.terraria` (delete the folder in the file manager when you do not need it; until then it counts towards the disk space):

| In `.terraria` | What it is |
|---|---|
| `worlds` | copies of worlds, each with its `.wld` and, with tModLoader, its `.twld` |
| `history` | what settings were before a change |
| `plugins-off` | plugins of TShock that were switched off. They are not loaded; move one back to `ServerPlugins` to use it |
| `removed` | mods and plugins that were removed |
| `program-<number>` | the version before the last change, some hundred megabytes |
| `tshock.sqlite.before` | the accounts of TShock as they were before the last change made while the server was off |
| `banned.json` | the names behind the addresses that the plain server or tModLoader banned |
| `arrivals`, `coming`, `new`, `gone` | files on the way in or out |

**In the database** the tables `terraria_plans` and `terraria_changes` stay. Installed again, they are used again, so a restart planned for every day runs again.

## Build it yourself

    blx dev

Tests: `tests/run.sh <panel>` runs `units.php` for reading and writing and `panel.php` for every route with a pretended TShock. `tests/guest.py` joins a real server as a player.

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

Terraria is a trademark of Re-Logic, used here only to say what this is for.

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
