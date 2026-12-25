"""Pretended TShock: the files and the answers this extension works with, copied from what the real one was seen to do (docs/facts.md)."""
import json, re, sqlite3, sys, time
from pathlib import Path


def option(name, default=""):
    return next((sys.argv[n + 1] for n, word in enumerate(sys.argv[:-1]) if word == name), default)


world = Path(option("-world", "/home/container/world.wld"))
told = Path("commands.txt").open("a", encoding="utf8", buffering=1)
Path("tshock").mkdir(exist_ok=True)
config = Path("tshock/config.json")
if not config.exists():
    config.write_text(json.dumps({"Settings": {"ServerPassword": "", "MaxSlots": 8, "ServerName": "", "DefaultSpawnRate": 600, "PvPMode": "normal", "EnableWhitelist": False,
                                               "RestApiEnabled": False, "MySqlPassword": "never-shown", "RequireLogin": False}}, indent=2), encoding="utf8")
db = sqlite3.connect("tshock/tshock.sqlite", isolation_level=None)
db.executescript("""
CREATE TABLE IF NOT EXISTS Users (ID INTEGER PRIMARY KEY AUTOINCREMENT, Username TEXT UNIQUE, Password TEXT, UUID TEXT, Usergroup TEXT, Registered TEXT, LastAccessed TEXT, KnownIPs TEXT);
CREATE TABLE IF NOT EXISTS GroupList (GroupName TEXT PRIMARY KEY, Parent TEXT, Commands TEXT, ChatColor TEXT, Prefix TEXT, Suffix TEXT);
CREATE TABLE IF NOT EXISTS PlayerBans (TicketNumber INTEGER PRIMARY KEY AUTOINCREMENT, Identifier TEXT, Reason TEXT, BanningUser TEXT, Date INTEGER, Expiration INTEGER);
INSERT OR IGNORE INTO GroupList VALUES ('guest', '', 'tshock.canchat', '255,255,255', '', ''), ('default', 'guest', 'tshock.warp', '255,255,255', '', ''), ('owner', 'default', '*', '255,255,255', '', '');
INSERT OR IGNORE INTO Users (Username, Password, UUID, Usergroup, Registered, LastAccessed, KnownIPs) VALUES ('Mara', '$2a$07$HASHED', 'UUID-OF-MARA', 'owner', '2026-12-24T20:00:00', '', '["203.0.113.9"]');
""")
players = {0: 'Al "x" /off', 1: "Bo, <b>B</b>"}
print("Pretended TShock\nType 'help' for a list of commands.", flush=True)


def words(line):
    return [re.sub(r"\\(.)", r"\1", a) if q else b for q, a, b in re.findall(r'(")((?:[^"\\]|\\.)*)"|(\S+)', line)]


for line in sys.stdin:
    line = line.rstrip("\n")
    told.write(line + "\n")
    print(line, f"\nServer executed: /{line}.", flush=True)
    word = words(line) or [""]
    if word[0] in ("exit", "off"):
        if Path("slow-stop").exists():
            print("Saving world data:", flush=True)
            time.sleep(20)
        break
    if line == "who -i":
        print(f"Online Players ({len(players)}/8)\n" + ", ".join(f"{name} (Index: {n})" for n, name in players.items()) if players else "There are currently no players online.")
    elif word[0] == "kick" or word[:2] == ["ban", "add"] and word[2].startswith("tsi:"):
        slot = int((word[1] if word[0] == "kick" else word[2])[4:])
        if slot in players and word[0] == "ban":
            for kind in ["uuid:U", "ip:203.0.113.5"][: 1 if "-u" in word else 2]:
                db.execute("INSERT INTO PlayerBans (Identifier, Reason, BanningUser, Date, Expiration) VALUES (?, ?, 'Server', 639000000000000000, 3155378975999999999)", (f"{kind}{slot}", word[3]))
                print("Ban added. Ticket Number 1 was created.")
        print(f"{players.pop(slot, 'Nobody')} has left.")
    elif word[:2] == ["ban", "add"]:
        db.execute("INSERT INTO PlayerBans (Identifier, Reason, BanningUser, Date, Expiration) VALUES (?, ?, 'Server', 639000000000000000, 3155378975999999999)", (word[2], word[3]))
        print("Ban added. Ticket Number 1 was created.")
    elif word[:2] == ["ban", "del"]:
        db.execute("UPDATE PlayerBans SET Expiration = Date WHERE TicketNumber = ?", (word[2],))
        print(f"Ban {word[2]} has now been marked as expired.")
    elif word[:2] == ["user", "group"]:
        done = db.execute("UPDATE Users SET Usergroup = ? WHERE Username = ? AND ? IN (SELECT GroupName FROM GroupList)", (word[3], word[2], word[3])).rowcount
        print("Account has been changed." if done else "That group does not exist.")
    elif word[:2] == ["user", "del"]:
        db.execute("DELETE FROM Users WHERE Username = ?", (word[2],))
    elif word[:2] == ["group", "add"]:
        db.execute("INSERT OR IGNORE INTO GroupList VALUES (?, '', '', '255,255,255', '', '')", (word[2],))
    elif word[:2] == ["group", "parent"]:
        db.execute("UPDATE GroupList SET Parent = ? WHERE GroupName = ?", (word[3], word[2]))
    elif word[:2] == ["group", "del"]:
        db.execute("DELETE FROM GroupList WHERE GroupName = ?", (word[2],))
    elif word[:2] == ["group", "addperm"]:
        db.execute("UPDATE GroupList SET Commands = Commands || ',' || ? WHERE GroupName = ?", (word[3], word[2]))
    elif word[0] == "reload":
        print("Configuration, permissions, and regions reload complete. Some changes may require a server restart.")
    elif word[0] == "save" and world.exists():
        now = world.read_bytes()
        Path(f"{world}.bak").write_bytes(now)
        world.write_bytes(now)
        print("Saving world data:\nValidating world save:\nBacking up world file")
    sys.stdout.flush()
