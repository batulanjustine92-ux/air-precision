import subprocess, unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
class LabBuildTests(unittest.TestCase):
    def test_deployment_files(self):
        subprocess.run(['python3','scripts/build_lab.py'],cwd=root,check=True)
        dist=root/'dist'/'air-lab'
        self.assertEqual({p.name for p in dist.iterdir()},{'index.php','guard.php','api.php','lab.js','verify.php','verify-identity.php','verify-staff.php','verify-management.php','verify-release.php'})
        api=(dist/'api.php').read_text()
        self.assertEqual(api.count('<?php'),1)
        self.assertIn('function airLabAuthorized()',api)
        self.assertIn('final class AirDemoStore',api)
        self.assertIn("if (!airLabAuthorized()) respond(403",api)
        self.assertIn("hash_equals",api)
        self.assertIn("dirname(__DIR__,2)",api)
        self.assertIn("$_SERVER['REMOTE_USER']",api)
        self.assertIn( "'synthetic-only'",api)
        self.assertNotIn('legacy-intake',api)
    def test_public_baseline_stays_offline(self):
        source=(root/'web'/'index.html').read_text()
        self.assertNotIn('/air-lab/api.php',source)
        self.assertNotIn('/air-lab/lab.js',source)
        index=(root/'backend'/'lab'/'index.php').read_text()
        self.assertIn("if (!airLabAuthorized())",index)
        self.assertIn('[data-screen="order"] > :not([data-air-server-panel])',index)
        self.assertIn('hash_file',index)
        self.assertIn('Saved to server', (root/'backend/lab/lab.js').read_text())
if __name__=='__main__': unittest.main()
