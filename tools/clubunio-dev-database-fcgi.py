"""Private DEV FPM-socket diagnostic, run as www-data; no HTTP endpoint/login."""

import json
import socket
import struct
import sys


def length(n):
    return bytes([n]) if n < 128 else struct.pack('!I', n | 0x80000000)


def record(kind, data):
    return struct.pack('!BBHHBB', 1, kind, 1, len(data), 0, 0) + data


def run(mode):
    if mode not in ['baseline', 'reuse', 'reuse-dirty', 'live']:
        raise ValueError('Expected baseline, reuse, reuse-dirty or live')
    params = {
        'SCRIPT_FILENAME': '/var/www/svs-laravel/current/tools/clubunio-dev-database-check.php',
        'REQUEST_METHOD': 'INTERNAL', 'SERVER_PROTOCOL': 'HTTP/1.1',
        'CLUBUNIO_DB_PROBE_MODE': 'reuse' if mode == 'reuse-dirty' else mode,
        'CLUBUNIO_DB_PROBE_DIRTY': '1' if mode == 'reuse-dirty' else '0',
        'REMOTE_ADDR': '127.0.0.1',
    }
    content = b''
    for key, value in params.items():
        key, value = key.encode(), value.encode()
        content += length(len(key)) + length(len(value)) + key + value
    with socket.socket(socket.AF_UNIX) as connection:
        connection.settimeout(40)
        connection.connect('/run/php/svs-laravel.sock')
        connection.sendall(record(1, struct.pack('!HB5x', 1, 0))
                           + record(4, content) + record(4, b'') + record(5, b''))

        def receive(size):
            data = b''
            while len(data) < size:
                chunk = connection.recv(size - len(data))
                if not chunk:
                    raise RuntimeError('Unexpected FastCGI end')
                data += chunk
            return data

        stdout = b''
        while True:
            _, kind, _, size, padding, _ = struct.unpack('!BBHHBB', receive(8))
            data = receive(size)
            if padding:
                receive(padding)
            if kind == 6:
                stdout += data
            elif kind == 3:
                break
    try:
        result = json.loads(stdout.split(b'\r\n\r\n', 1)[1])
    except (ValueError, IndexError):
        # Do not echo an application stack trace/HTML containing private data.
        raise RuntimeError('No probe JSON; inspect private application log') from None
    checks = ['schema_ok', 'clean_session', 'bindings_ok', 'missing_actor_denied', 'foreign_tenant_denied']
    if mode != 'baseline':
        checks += ['persistent', 'reset_ok']
    if any(result.get(key) is not True for key in checks):
        raise RuntimeError('DEV database diagnostic failed; inspect private application log')
    return result


if __name__ == '__main__':
    for requested in sys.argv[1:] or ['live']:
        print(json.dumps(run(requested)), flush=True)
