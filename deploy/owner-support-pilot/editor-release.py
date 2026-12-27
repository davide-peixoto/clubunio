"""Release the DEV/Stage Wiki UI and ERPNext On Hold mapping after the separate Wiki server rollout."""
from pathlib import Path
import runpy

if __name__ == '__main__':
    release = runpy.run_path(str(Path(__file__).with_name('app-release.py')))
    release['main'](
        base='b542603af798167b5a642167d4f6dffdabcf3559',
        new=['app/ClubUnio/Services/PlatformWikiEditor.php',
             'resources/views/clubunio/support/wiki-recovery.blade.php'],
        old=['app/ClubUnio/Http/SupportCenterController.php',
             'app/ClubUnio/Services/PlatformWiki.php',
             'app/ClubUnio/Services/PlatformSupportMetrics.php',
             'app/ClubUnio/Services/ErpNextSupport.php',
             'lang/de/platform_wiki.php', 'lang/en/platform_wiki.php',
             'resources/views/clubunio/support/platform-wiki.blade.php'],
        smoke='editor-check.php')
