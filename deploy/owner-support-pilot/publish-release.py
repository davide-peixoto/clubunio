"""DEV/Stage wiki approval and support assignment. Apply wiki-release.sql first."""
from pathlib import Path
import runpy

if __name__ == '__main__':
    runpy.run_path(str(Path(__file__).with_name('app-release.py')))['main'](
        base='9f2a81e0427d537c23ae091ec96e1e922f853f34',
        new=['app/ClubUnio/Services/SupportPilotAssignment.php',
             'app/ClubUnio/Services/SupportWikiReleases.php',
             'resources/views/clubunio/support/wiki-release.blade.php'],
        old=['app/ClubUnio/Http/SupportCenterController.php',
             'app/ClubUnio/Services/PlatformWikiEditor.php',
             'app/ClubUnio/Services/PlatformWiki.php',
             'lang/de/platform_wiki.php', 'lang/en/platform_wiki.php',
             'resources/views/clubunio/support/platform-wiki.blade.php'],
        smoke='publish-check.php')
