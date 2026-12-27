"""Check that the CMS builder produces complete and reproducible archives."""

from pathlib import Path
import json
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET
import zipfile

root = Path(__file__).resolve().parent


def verify(first: Path, second: Path, name: str, expected: set[str], prefix: str = "") -> None:
    first_archive = first / name
    if first_archive.read_bytes() != (second / name).read_bytes():
        raise ValueError(f"{name}: archive is not reproducible")

    with zipfile.ZipFile(first_archive) as archive:
        if archive.testzip() is not None:
            raise ValueError(f"{name}: a ZIP entry is corrupt")
        members = archive.namelist()
        if len(members) != len(set(members)) or not {prefix + path for path in expected}.issubset(members):
            raise ValueError(f"{name}: archive layout is invalid")
        if archive.read(prefix + "Embed.php") != (root / "shared" / "Embed.php").read_bytes():
            raise ValueError(f"{name}: shared renderer was not packaged")
        for entry in members:
            if entry.endswith((".xml", ".xlf")):
                ET.fromstring(archive.read(entry))
            if entry.endswith(".json"):
                json.loads(archive.read(entry))


def main() -> None:
    with tempfile.TemporaryDirectory(prefix="clubunio-embeds-build-") as temporary:
        directory = Path(temporary)
        first, second = directory / "first", directory / "second"
        for output in (first, second):
            subprocess.run([sys.executable, str(root / "build.py"), str(output)], check=True)
        verify(first, second, "clubunio-embed-wordpress.zip", {"clubunio-embed.php", "block.json", "editor.js"}, "clubunio-embed/")
        verify(first, second, "mod_clubunio_embed.zip", {"mod_clubunio_embed.php", "mod_clubunio_embed.xml",
               "language/de-DE/mod_clubunio_embed.ini", "language/en-GB/mod_clubunio_embed.ini"})
        verify(first, second, "clubunio_embed.zip", {"composer.json", "ext_tables.sql", "Configuration/TCA/Overrides/tt_content.php",
               "Configuration/TypoScript/setup.typoscript", "Resources/Private/Language/locallang.xlf",
               "Resources/Private/Language/de.locallang.xlf"})
    print("WordPress, Joomla and TYPO3 archives are complete and reproducible.")


if __name__ == "__main__":
    main()
