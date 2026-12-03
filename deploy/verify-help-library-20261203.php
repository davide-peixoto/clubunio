<?php
// Read-only native catalogue/render verification; no accounts or test rows.
$root = $argv[1] ?? '';
if (!in_array($root, ['/home/runcloud/webapps/ClubUnioStage', '/home/runcloud/webapps/ClubUnioProd'], true)) {
    throw new LogicException('Explicit help release target required');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$checks = 0;
$expect = function ($ok) use (&$checks) { if (!$ok) throw new RuntimeException('Help release verification failed at check '.$checks); $checks++; };
Illuminate\Support\Facades\Http::preventStrayRequests();
$knowledge = app(App\ClubUnio\Services\SupportKnowledge::class);
$counts = ['app' => 34, 'web' => 60];
$keys = [];
foreach (['de', 'en'] as $locale) {
    $app->setLocale($locale);
    foreach ($counts as $surface => $count) {
        $articles = $knowledge->articles($locale, $surface);
        $expect(count($articles) === $count);
        if ($locale === 'de') $keys[$surface] = array_keys($articles);
        else $expect($keys[$surface] === array_keys($articles));
        foreach ($articles as $key => $article) {
            $expect(count($article['steps'] ?? []) >= 3 && !empty($article['notes']));
            $expect(!array_intersect(['video_url', 'player_url', 'recording_url', 'captions_url'], array_keys($article)));
            $expect(isset($article['image_url']) && is_readable($root.'/public/support-media/'.$locale.'/'.$surface.'/'.$key.'.png'));
            $html = view('clubunio.support.guide', ['item' => $article])->render();
            $expect(str_contains($html, e($article['title'])) && !str_contains($html, '<video'));
        }
        $expect(isset($knowledge->articles($locale, $surface, $articles['material_inventory']['steps'][1]['body'])['material_inventory']));
        $expect(isset($knowledge->articles($locale, $surface, $articles['module_availability']['notes'][1])['module_availability']));
    }
}
echo json_encode(['passed' => true, 'counts' => $counts, 'checks' => $checks, 'database_writes' => 0], JSON_THROW_ON_ERROR)."\n";
