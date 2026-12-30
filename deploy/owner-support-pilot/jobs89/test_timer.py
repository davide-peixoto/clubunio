"""Offline checks for the two owner jobs. No Docker or systemd access."""
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

import restore
import timer


class OwnerTimerTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        home = Path(temp.name)
        self.code = b"offline fixture"
        (home / "execute.py").write_bytes(self.code)
        self.proof = {
            "image": restore.PIN,
            "site": restore.SITE,
            "execute": hashlib.sha256(self.code).hexdigest(),
        }
        self.container = {
            "Image": restore.PIN,
            "State": {"Running": True},
            "Config": {"Labels": {"com.docker.compose.project": "clubunio-erp-dev"}},
            "NetworkSettings": {"Networks": {"clubunio-erp-dev_default": {"IPAddress": "172.19.0.8"}}},
            "Mounts": [{"Name": "clubunio-erp-dev_sites", "Destination": "/home/frappe/frappe-bench/sites"}],
        }
        self.enterContext(patch.object(timer, "HOME", home))
        self.enterContext(patch.object(timer.Path, "cwd", return_value=home))
        self.enterContext(patch.object(timer.os, "geteuid", return_value=0, create=True))
        self.enterContext(patch.object(timer.socket, "gethostname", return_value="svs-pi-server"))
        self.inspect = self.enterContext(patch.object(timer.subprocess, "check_output"))
        self.run = self.enterContext(patch.object(timer.subprocess, "run"))

    def prepare(self):
        (timer.HOME / "proof.json").write_text(json.dumps(self.proof))
        self.inspect.return_value = json.dumps([self.container]).encode()

    def test_restored_image_and_site_match_both_jobs(self):
        self.prepare()
        self.assertEqual(timer.guard(), self.code)
        self.assertEqual(timer.SCHEDULE, {
            "counts": "*-*-* 05:41:00 Europe/Zurich",
            "preferences": "*-*-* *:17:00 Europe/Zurich",
        })
        self.inspect.assert_called_once_with(["docker", "inspect", "clubunio-erp-dev-backend-1"])

    def test_image_change_blocks_both_jobs_before_execution(self):
        self.container["Image"] = "sha256:" + "0" * 64
        self.prepare()
        for task in ("counts", "preferences"):
            with self.subTest(task=task), patch.object(timer.sys, "argv", ["timer.py", "run", task]):
                with self.assertRaises(RuntimeError):
                    timer.main()
        self.run.assert_not_called()

    def test_stale_restore_or_changed_source_blocks_execution(self):
        for key in ("image", "site", "execute"):
            with self.subTest(key=key), patch.dict(self.proof, {key: "stale"}):
                self.prepare()
                with self.assertRaises(RuntimeError):
                    timer.guard()
        self.inspect.assert_not_called()

    def test_wrong_site_volume_is_rejected(self):
        self.container["Mounts"][0]["Name"] = "other"
        self.prepare()
        with self.assertRaises(RuntimeError):
            timer.guard()


if __name__ == "__main__":
    unittest.main()
