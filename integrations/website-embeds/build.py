"""Build deterministic, installable CMS archives from reviewed sources."""

from pathlib import Path
import sys
import zipfile

root = Path(__file__).resolve().parent
output = Path(sys.argv[1]).resolve()
output.mkdir(parents=True, exist_ok=True)
shared = (root / "shared" / "Embed.php").read_bytes()

for source, package, prefix in (
    ("wordpress", "clubunio-embed-wordpress", "clubunio-embed/"),
    ("joomla", "mod_clubunio_embed", ""),
    ("typo3", "clubunio_embed", ""),
):
    with zipfile.ZipFile(output / (package + ".zip"), "w", compression=zipfile.ZIP_DEFLATED) as archive:
        paths = sorted(path for path in (root / source).rglob("*") if path.is_file())
        entries = [(path.relative_to(root / source).as_posix(), path.read_bytes()) for path in paths]
        entries.append(("Embed.php", shared))
        for name, contents in entries:
            if sys.argv[2:] == ["--production"] and name in ("Embed.php","editor.js"):
                old = rb"dev\.clubunio\.ch"
                if contents.count(old) != 1:
                    raise ValueError("Unexpected endpoint")
                contents = contents.replace(old, rb"app\.clubunio\.com")
            metadata = zipfile.ZipInfo(prefix + name, date_time=(1980, 1, 1, 0, 0, 0))
            metadata.external_attr = 0o100644 << 16
            archive.writestr(metadata, contents, compress_type=zipfile.ZIP_DEFLATED)
