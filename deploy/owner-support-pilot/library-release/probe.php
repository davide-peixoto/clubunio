<?php
// build.py prepends the immutable legacy implementation for a side-by-side comparison.
namespace LibraryRelease;

use App\ClubUnio\Services\{HelpLibrary, OriginalSupportKnowledge, SupportKnowledge, SupportModuleContext};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (\Throwable $error) {
    fwrite(STDERR, get_class($error).' '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});
function ensure(bool $valid): void {
    if (!$valid) throw new \LogicException('Library verification failed');
}
function ordered(array $data): array {
    // PostgreSQL JSONB may change object key order. Preserve list and article order.
    foreach ($data as &$value) if (is_array($value)) $value = ordered($value);
    if (!array_is_list($data)) ksort($data);
    return $data;
}
function compare(array $before, array $after): void {
    ensure(array_keys($before) === array_keys($after));
    ensure(ordered($before) === ordered($after));
}

$env = $argv[1];
$db = DB::connection('clubunio');
ensure(in_array($env, ['dev','stage','prod'], true));
ensure($db->selectOne('select current_database() as db')->db === 'clubunio_'.$env);
$library = app(HelpLibrary::class);
$legacy = new OriginalSupportKnowledge();
$current = app(SupportKnowledge::class);
$context = app(SupportModuleContext::class);
$rows = $searches = $images = $examples = $views = 0;
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION READ ONLY');
    ensure($db->table('clubunio.help_library')->count() === 256);
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        foreach (['web'=>82, 'app'=>46] as $surface=>$expected) {
            $prefix = lang_path($locale.'/support-'.$surface.'-');
            $catalogue = require $prefix.'guides.php';
            $catalogue += require $prefix.'extra.php';
            ensure(count($catalogue) === $expected);
            compare($catalogue, $library->published($locale, $surface));
            $all = $current->articles($locale, $surface);
            compare($legacy->articles($locale, $surface), $all);
            if ($surface === 'app') {
                $index = $context->appIndex($all);
                ensure(($index['Chat'][0] ?? null) === 'chat' && $context->appIndex([]) === []);
                foreach ($index as $topics) ensure(!array_diff($topics, array_keys($catalogue)));
            } else {
                ensure($context->webTopic('clubunio.portal.members') === 'members' && isset($all['members']));
                ensure($context->webTopic('clubunio.portal.unknown') === null);
            }
            foreach ($catalogue as $key=>$guide) {
                ensure(isset($all[$key]['image_url']));
                $images++;
                if (isset($all[$key]['screenshot_url'])) $examples++;
                $rows++;
            }
            foreach ([reset($catalogue)['title'], end($catalogue)['steps'][0]['title'], '  LOGIN ', 'unmatched_19d70'] as $query) {
                compare($legacy->articles($locale, $surface, $query), $current->articles($locale, $surface, $query));
                $searches++;
            }
            $key = array_key_first($catalogue);
            $data = $library->editor($locale, $surface, $key);
            $html = view('clubunio.support.help-library', $data + ['actor'=>(object)['id'=>-1]])->render();
            ensure(str_contains($html, e($catalogue[$key]['title'])));
            $views++;
        }
    }
} finally {
    $db->rollBack();
}
echo json_encode(['status'=>'ok'] + compact('env','rows','images','examples','searches','views'), JSON_THROW_ON_ERROR);
