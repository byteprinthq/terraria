"""A very small Terraria player for tests: joins a server, says what happens to it and stays for some seconds.

guest.py <host> <port> <name> <seconds> [password] [line...]   The lines are said in the chat after joining.
RELEASE: 326 for 1.4.5.8 (TShock 6.2.1), 329 for 1.4.6.2; tModLoader servers want another client.
"""
import os, socket, struct, sys, time, uuid

host, port, name, stay = sys.argv[1], int(sys.argv[2]), sys.argv[3], float(sys.argv[4])
password = sys.argv[5] if len(sys.argv) > 5 else None
lines = sys.argv[6:]
s = socket.create_connection((host, port), 10)


def text(value):
    raw = value.encode()
    size, head = len(raw), b''
    while True:
        head += bytes([size & 127 | (128 if size > 127 else 0)])
        size >>= 7
        if not size:
            return head + raw


def send(kind, body=b''):
    s.sendall(struct.pack('<HB', len(body) + 3, kind) + body)


send(1, text('Terraria' + os.environ.get('RELEASE', '326')))
me, buffer, end, seen, told = None, b'', time.time() + stay, set(), False
while time.time() < end:
    s.settimeout(1)
    try:
        got = s.recv(65536)
    except TimeoutError:
        got = None
    if got == b'':
        print('closed by the server')
        break
    buffer += got or b''
    while len(buffer) >= 3:
        size, kind = struct.unpack('<HB', buffer[:3])
        if len(buffer) < size:
            break
        body, buffer = buffer[3:size], buffer[size:]
        seen.add(kind)
        if kind == 37:
            print('asked for a password')
            send(38, text(password or ''))
        elif kind == 3 and me is None:
            me = body[0]
            print('slot', me)
            who = struct.pack('<B', me)
            send(4, who + bytes([0, 0]) + struct.pack('<f', 0) + bytes([1]) + text(name) + bytes([0, 0, 0, 0]) + bytes([90, 90, 90]) * 7 + bytes([8 if os.environ.get('JOURNEY') else 0, 0, 0]))
            send(68, text(str(uuid.uuid5(uuid.NAMESPACE_DNS, name))))
            send(16, who + struct.pack('<hh', 100, 100))
            send(42, who + struct.pack('<hh', 20, 20))
            send(6)
        elif kind == 7 and not told:
            told = True
            send(8, struct.pack('<iib', -1, -1, 0))
        elif kind == 49:
            send(12, struct.pack('<BhhihhBB', me, -1, -1, 0, 0, 0, 0, 1))
            print('in the world')
            for line in lines:
                send(82, struct.pack('<H', 1) + text('Say') + text(line))
        elif kind == 2:
            print('refused or removed:', body.decode('utf-8', 'replace'))
        elif kind == 82 and len(body) > 5 and body[:2] == b'\x01\x00':
            print('chat:', body[2:].decode('utf-8', 'replace'))
print('packets', sorted(seen))
