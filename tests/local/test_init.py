"""Check independent local credentials and protection against overwriting settings."""
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]

class LocalInitTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.source = Path(self.temp.name)
        (self.source / 'composer.lock').write_text('{}')
        (self.source / '.env.example').write_text((ROOT / '.env.example').read_text())

    def run_init(self, *extra):
        return subprocess.run(['python3', '-B', str(ROOT / 'scripts/local-init.py'),
                               '--source', str(self.source), *extra], capture_output=True)

    def test_fresh_configuration_has_independent_secrets_and_safe_database(self):
        self.assertEqual(self.run_init().returncode, 0)
        marker = dict(line.split('=', 1) for line in (self.source / '.env.local-docker').read_text().splitlines())
        env = (self.source / '.env').read_text()
        self.assertNotEqual(marker['LOCAL_DB_PASSWORD'], marker['LOCAL_DB_ROOT_PASSWORD'])
        self.assertIn('DB_HOST=db\n', env)
        self.assertIn('DB_DATABASE=kit_local\n', env)
        self.assertIn('MAIL_MAILER=log\n', env)
        self.assertIn('TG_TOKEN=\n', env)
        self.assertIn('APP_KEY=' + marker['LOCAL_APP_KEY'], env)
        self.assertEqual((self.source / '.env').stat().st_mode & 0o777, 0o600)
        before = (self.source / '.env').read_bytes()
        self.assertNotEqual(self.run_init().returncode, 0)
        self.assertEqual((self.source / '.env').read_bytes(), before)

    def test_existing_environment_is_never_overwritten(self):
        (self.source / '.env').write_text('keep-existing-settings')
        self.assertNotEqual(self.run_init().returncode, 0)
        self.assertEqual((self.source / '.env').read_text(), 'keep-existing-settings')
        self.assertFalse((self.source / '.env.local-docker').exists())

    def test_invalid_port_creates_no_secrets(self):
        self.assertNotEqual(self.run_init('--port', '80').returncode, 0)
        self.assertFalse((self.source / '.env.local-docker').exists())
