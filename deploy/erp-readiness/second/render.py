"""Render the shared Stage baseline for the isolated onboarding site only."""
from pathlib import Path
import sys

site = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
src = (Path(__file__).resolve().parents[2] / "erp-stage-roles/setup.py").read_text(encoding="utf-8-sig")
for original, new in {
    "sv-sissach-erp-pilot.stage.clubunio.com":site,
    "SV Sissach – ERPNext Pilot":"FC Auenblick Stage",
    "clubunio_stage_tenant == 253":"clubunio_stage_tenant == 264",
    "CU253":"CU264",
}.items():
    if original not in src:
        raise ValueError("Review the changed shared Stage template")
    src=src.replace(original,new)
if "253" in src or "sv-sissach" in src:
    raise ValueError("Other tenant present in template")
compile(src,"setup264.py","exec")
sys.stdout.buffer.write(src.encode("utf-8"))
