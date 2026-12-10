"""Offline responsive checks of real, synthetic Blade exports; no browser login or provider calls."""
import argparse
import os
from pathlib import Path
import shutil
import subprocess

ROOT = Path(__file__).resolve().parents[1]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--directory', default='storage/framework/testing/ai-visual')
    args = parser.parse_args()
    directory = (ROOT / args.directory).resolve()
    assert directory.is_relative_to((ROOT / 'storage/framework/testing').resolve())
    chrome = next((p for p in [os.environ.get('CHROME_BIN'), shutil.which('google-chrome'), shutil.which('chromium'),
        'C:/Program Files/Google/Chrome/Application/chrome.exe'] if p and Path(p).is_file()), None)
    if not chrome:
        raise RuntimeError('Chrome/Chromium is required for AI visual acceptance')
    # CDP emulation sets the real CSS viewport; Chrome's CLI window has a 500px minimum.
    result = subprocess.run(['node', str(ROOT / 'tools/ai-platform-visual.mjs'), chrome, str(directory)],
        timeout=120, creationflags=subprocess.CREATE_NO_WINDOW if os.name == 'nt' else 0)
    if result.returncode:
        raise SystemExit(result.returncode)
    return


if __name__ == '__main__':
    main()
