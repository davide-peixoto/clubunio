"""No deployment runs here: verify the release writer's filesystem boundary."""
import importlib.util
from pathlib import Path
import unittest

spec=importlib.util.spec_from_file_location('main_promotion_owner',Path(__file__).resolve().parents[1]/'deploy/main-promotion/owner.py')
owner=importlib.util.module_from_spec(spec);spec.loader.exec_module(owner)

class PromotionBoundaryTest(unittest.TestCase):
    def test_private_generated_and_uploaded_files_cannot_be_payload_targets(self):
        for path in ['.env','app/../../.env','/etc/passwd','C:/Windows/system.ini',
                     'bootstrap/cache/config.php','bootstrap/cache/routes-v7.php',
                     'public/.env','public/.htaccess','public/index.php',
                     'public/storage/member-photo.jpg','public/uploads/invoice.pdf',
                     'app/.git/config','vendor/autoload.php','storage/logs/laravel.log']:
            with self.subTest(path=path),self.assertRaises(AssertionError):owner.check_name(path)

    def test_reviewed_source_and_repository_assets_are_valid_targets(self):
        for path in ['app/ClubUnio/Api/ApiDocumentation.php','bootstrap/app.php',
                     'config/auth.php','routes/api.php','lang/en.json',
                     'resources/views/clubunio/marketing.blade.php',
                     'public/images/marketing/2026-12-03/de/members.jpg',
                     'database/clubunio/2026_11_25_010000_keycloak_logout_watermarks.php']:
            with self.subTest(path=path):owner.check_name(path)

if __name__=='__main__':unittest.main()
