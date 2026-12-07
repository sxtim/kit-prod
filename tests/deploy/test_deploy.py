"""Exercise deployment guards using local Git repos and fake Composer/PHP.

No network access, PHP application, dependency installation or database is used.
"""

import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest


DEPLOY = Path(__file__).resolve().parents[2] / "deploy.sh"
REAL_GIT = shutil.which("git")
PYTHON = shutil.which("python3")


class DeployTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory(prefix="kit-deploy-test-")
        self.addCleanup(self.directory.cleanup)
        self.root = Path(self.directory.name)
        self.work = self.root / "work"
        self.bin = self.root / "bin"
        self.bin.mkdir()
        for helper in ["bash", "dirname", "sha256sum", "awk", "mktemp", "rm"]:
            (self.bin / helper).symlink_to(shutil.which(helper))
        (self.root / "tmp").mkdir()
        self.log = self.root / "events.jsonl"
        self.env = dict(os.environ)
        for key in ["COMPOSER_BIN", "DEPLOY_REF", "FIRST_GIT_DEPLOY", "RUN_MIGRATIONS"]:
            self.env.pop(key, None)
        self.env.update(
            PATH=str(self.bin),
            TMPDIR=str(self.root / "tmp"),
            TEST_LOG=str(self.log),
            RUN_COMPOSER="1",
            GIT_CONFIG_GLOBAL="/dev/null",
            GIT_CONFIG_SYSTEM="/dev/null",
            GIT_TERMINAL_PROMPT="0",
        )
        self.git("init", "--bare", str(self.root / "origin.git"), cwd=self.root)
        self.git("init", "--initial-branch=main", str(self.work), cwd=self.root)
        shutil.copyfile(DEPLOY, self.work / "deploy.sh")
        (self.work / "composer.json").write_text(json.dumps({"require": {"php": "^8.2"}}))
        self.write_lock("current")
        (self.work / "public/build").mkdir(parents=True)
        (self.work / "public/build/manifest.json").write_text("{}\n")
        (self.work / ".gitignore").write_text("/vendor/\n/public/storage\n/storage/\n")
        self.git("add", ".")
        self.git("commit", "-m", "Current release")
        self.before = self.git("rev-parse", "HEAD")
        self.prepare_target()
        (self.work / "vendor").mkdir()
        (self.work / "vendor/autoload.php").write_text("<?php // test fixture\n")
        (self.work / "storage/app/public").mkdir(parents=True)
        (self.work / "public/storage").symlink_to(self.work / "storage/app/public")
        self.executable("git", f"""
import os,sys,json
with open(os.environ['TEST_LOG'],'a') as f:
    f.write(json.dumps({{'kind':'git','args':sys.argv[1:]}})+'\\n')
os.execv({REAL_GIT!r},[{REAL_GIT!r},*sys.argv[1:]])
""")
        self.executable("php", """
import os,sys,json
with open(os.environ['TEST_LOG'],'a') as f:
    f.write(json.dumps({'kind':'php','args':sys.argv[1:]})+'\\n')
""")

    def executable(self, name, source):
        path = self.bin / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(f"#!{PYTHON}\n" + source)
        path.chmod(0o700)
        return path

    def composer(self, name, version="2.6.3", version_exit=0):
        return self.executable(name, f"""
import os,sys,json
from pathlib import Path
args=sys.argv[1:]
row={{'kind':'composer','executable':str(Path(sys.argv[0])),'args':args}}
if 'check-platform-reqs' in args:
    directory=next(a.split('=',1)[1] for a in args if a.startswith('--working-dir='))
    row['lock']=json.loads((Path(directory)/'composer.lock').read_text())
    row['manifest']=json.loads((Path(directory)/'composer.json').read_text())
with open(os.environ['TEST_LOG'],'a') as f:
    f.write(json.dumps(row)+'\\n')
if '--version' in args:
    print('Composer version {version} 2026-01-01 00:00:00')
    sys.exit({version_exit})
if 'check-platform-reqs' in args:
    sys.exit(int(os.environ.get('TEST_PLATFORM_EXIT','0')))
""")

    def git(self, *args, cwd=None):
        result = subprocess.run(
            [REAL_GIT, "-c", "user.name=Deploy Test", "-c", "user.email=test@example.invalid",
             "-c", "commit.gpgsign=false", *args],
            cwd=cwd or self.work, env=self.env, capture_output=True, text=True, check=True,
        )
        return result.stdout.strip()

    def write_lock(self, marker):
        (self.work / "composer.lock").write_text(json.dumps({
            "content-hash": marker, "packages": [], "packages-dev": [],
            "platform": {"php": "^8.2"}, "platform-dev": [],
        }))

    def prepare_target(self, changed_lock=True):
        self.git("reset", "--hard", self.before)
        if changed_lock:
            self.write_lock("target")
            (self.work / "composer.json").write_text(json.dumps({"require": {"php": "^8.4"}}))
        (self.work / "release.txt").write_text("target release\n")
        self.git("add", ".")
        self.git("commit", "-m", "Target release")
        self.target = self.git("rev-parse", "HEAD")
        if not self.git("remote"):
            self.git("remote", "add", "origin", str(self.root / "origin.git"))
        self.git("push", "origin", "HEAD:refs/heads/release-" + self.target[:12])
        self.git("reset", "--hard", self.before)

    def run_deploy(self):
        return subprocess.run(
            ["bash", str(self.work / "deploy.sh"), self.target], cwd=self.work,
            env=self.env, capture_output=True, text=True, timeout=20,
        )

    def events(self):
        return [json.loads(line) for line in self.log.read_text().splitlines()] if self.log.exists() else []

    def assert_blocked(self):
        self.assertNotEqual(self.run_deploy().returncode, 0)
        self.assertEqual(self.git("rev-parse", "HEAD"), self.before)
        self.assertFalse((self.work / "release.txt").exists())
        for event in self.events():
            self.assertFalse(event["kind"] == "git" and event["args"][:1] == ["reset"])
            self.assertFalse(event["kind"] == "php")
            self.assertNotIn("install", event["args"])

    def assert_install(self, executable):
        result = self.run_deploy()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.git("rev-parse", "HEAD"), self.target)
        events = self.events()
        platform = next(i for i, e in enumerate(events) if "check-platform-reqs" in e["args"])
        reset = next(i for i, e in enumerate(events) if e["kind"] == "git" and e["args"][:1] == ["reset"])
        install = next(i for i, e in enumerate(events) if "install" in e["args"])
        self.assertLess(platform, reset)
        self.assertLess(reset, install)
        for event in events:
            if event["kind"] == "composer":
                self.assertEqual(Path(event["executable"]), executable)
        check = events[platform]
        for flag in ["--no-plugins", "--no-scripts", "--lock", "--no-dev"]:
            self.assertIn(flag, check["args"])
        target_lock = json.loads(self.git("show", self.target + ":composer.lock"))
        target_manifest = json.loads(self.git("show", self.target + ":composer.json"))
        self.assertEqual(check["lock"], target_lock)
        self.assertEqual(check["manifest"], target_manifest)
        temporary = next(a.split("=", 1)[1] for a in check["args"] if a.startswith("--working-dir="))
        self.assertFalse(Path(temporary).exists(), "Preflight files must be cleaned up")
        self.assertIn("--no-dev", events[install]["args"])
        self.assertNotIn("migrate", [arg for e in events if e["kind"] == "php" for arg in e["args"]])

    def test_prefers_composer2_and_checks_target_before_reset(self):
        expected = self.composer("composer2")
        self.composer("composer", "1.9.0")
        self.assert_install(expected)

    def test_accepts_composer2_available_as_composer(self):
        self.assert_install(self.composer("composer", "2.2.25"))

    def test_rejects_composer1_before_reset(self):
        self.composer("composer", "1.9.0")
        self.assert_blocked()

    def test_rejects_composer_before_22(self):
        self.composer("composer2", "2.1.14")
        self.assert_blocked()

    def test_rejects_unvalidated_major_version(self):
        self.composer("composer2", "3.0.0")
        self.assert_blocked()

    def test_rejects_broken_composer_without_falling_back(self):
        self.composer("composer2", version_exit=1)
        self.composer("composer")
        self.assert_blocked()

    def test_rejects_unrecognized_version(self):
        self.composer("composer2", "unknown")
        self.assert_blocked()

    def test_explicit_executable_path_with_spaces(self):
        self.composer("composer2", "1.9.0")
        expected = self.composer("custom tools/my composer", "2.7.9")
        self.env["COMPOSER_BIN"] = str(expected)
        self.assert_install(expected)

    def test_missing_explicit_executable_does_not_fall_back(self):
        self.composer("composer2")
        self.env["COMPOSER_BIN"] = str(self.bin / "missing")
        self.assert_blocked()

    def test_missing_composer_stops_before_reset(self):
        self.assert_blocked()

    def test_platform_failure_preserves_working_tree_and_cleans_temp_files(self):
        self.composer("composer2")
        self.env["TEST_PLATFORM_EXIT"] = "1"
        self.assert_blocked()
        check = next(e for e in self.events() if "check-platform-reqs" in e["args"])
        directory = next(a.split("=", 1)[1] for a in check["args"] if a.startswith("--working-dir="))
        self.assertFalse(Path(directory).exists())

    def test_lock_change_still_requires_explicit_flag(self):
        self.composer("composer2")
        self.env.pop("RUN_COMPOSER")
        self.assert_blocked()
        self.assertFalse(any(e["kind"] == "composer" for e in self.events()))

    def test_unchanged_lock_skips_composer(self):
        self.prepare_target(changed_lock=False)
        self.composer("composer2", version_exit=1)
        result = self.run_deploy()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.git("rev-parse", "HEAD"), self.target)
        self.assertFalse(any(e["kind"] == "composer" for e in self.events()))

    def test_missing_vendor_requires_preflight_even_with_unchanged_lock(self):
        self.prepare_target(changed_lock=False)
        (self.work / "vendor/autoload.php").unlink()
        self.assert_install(self.composer("composer2"))


if __name__ == "__main__":
    unittest.main()
