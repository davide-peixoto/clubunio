"""Run a reviewed Python maintenance file over the existing pinned SSH connection.

Output must be aggregate-only; credentials are never command-line arguments.
"""
import argparse
from pathlib import Path
import subprocess
import sys


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('script', type=Path)
    args = parser.parse_args()
    command = ['ssh', '-T', '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes',
               '-o', 'ConnectTimeout=12', '-i', 'C:/Users/Administrator/.ssh/id_ed25519',
               'root@vps.clubunio.com', 'python3 -B -']
    result = subprocess.run(command, input=args.script.read_bytes(), capture_output=True)
    sys.stdout.buffer.write(result.stdout);sys.stderr.buffer.write(result.stderr)
    raise SystemExit(result.returncode)


if __name__ == '__main__':
    main()
