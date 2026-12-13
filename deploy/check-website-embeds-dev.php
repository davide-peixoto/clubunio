<?php

use App\ClubUnio\Http\WebsiteEmbedController;
use App\ClubUnio\Models\ClubFunction;
use App\ClubUnio\Models\Competition;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\MemberFunction;
use App\ClubUnio\Models\Season;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\StaffFunction;
use App\ClubUnio\Models\Team;
use App\ClubUnio\Models\TeamPlayer;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\TeamStaff;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\WebsiteEmbedData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--dev-rollback' || ! isset($argv[2], $argv[3])) {
    fwrite(STDERR, "Usage: php check-website-embeds-dev.php --dev-rollback DEV_APP PREPARED_FILES\n");
    exit(2);
}

$root = realpath($argv[2]) ?: throw new RuntimeException('Invalid DEV application path');
$overlay = realpath($argv[3]) ?: throw new RuntimeException('Invalid DEV overlay path');
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_dev'
    || config('app.url') !== 'https://dev.clubunio.ch') {
    throw new LogicException('DEV PostgreSQL only');
}
$identity = $db->selectOne('SELECT current_database() AS database, current_user AS role');
if ($identity->database !== 'clubunio_dev' || $identity->role !== 'clubunio_dev_app') {
    throw new LogicException('Unexpected DEV database identity');
}

foreach (['Http/WebsiteEmbedController', 'Services/WebsiteEmbedData', 'Services/SocialStudioData'] as $class) {
    require_once $overlay.'/app/ClubUnio/'.$class.'.php';
}
Route::prefix('api')->group($overlay.'/routes/clubunio-website-embeds.php');
Route::getRoutes()->refreshNameLookups();
config(['clubunio-website-embeds.enabled' => true, 'view.compiled' => $overlay.'/views-cache']);
app('view')->getFinder()->prependLocation($overlay.'/resources/views');
foreach (['de', 'en'] as $locale) {
    app('translator')->addLines(collect(require $overlay.'/lang/'.$locale.'/website_embed.php')
        ->mapWithKeys(fn ($text, $key) => ['website_embed.'.$key => $text])->all(), $locale);
}
Http::preventStrayRequests();
Mail::fake();
Queue::fake();

$checks = 0;
$expect = function (bool $condition, string $label) use (&$checks): void {
    if (! $condition) {
        throw new RuntimeException($label);
    }
    $checks++;
};
$create = function (string $class, array $attributes) {
    $record = new $class;
    $record->forceFill($attributes)->save();

    return $record;
};

$db->beginTransaction();
try {
    $tenant = $create(Tenant::class, ['name' => 'Website test', 'slug' => 'website-'.bin2hex(random_bytes(8))]);
    $owned = fn ($class, $attributes) => $create($class, $attributes + ['tenant_id' => $tenant->id]);
    $season = $owned(Season::class, ['name' => 'Test season', 'active' => true]);
    $owned(Setting::class, ['area' => 'general', 'key' => 'SaisonID', 'label' => 'Season', 'value_type' => 'integer',
        'enabled' => true, 'encrypted_value' => Crypt::encryptString((string) $season->id)]);
    $team = $owned(Team::class, ['name' => 'Synthetic team', 'active' => true]);
    $teamSeason = $owned(TeamSeason::class, ['team_id' => $team->id, 'season_id' => $season->id, 'label' => 'Synthetic team', 'active' => true]);
    $coach = $owned(Member::class, ['first_name' => 'Synthetic', 'last_name' => 'Coach', 'email' => 'private@example.invalid']);
    $player = $owned(Member::class, ['first_name' => 'Synthetic', 'last_name' => 'Player']);
    $hidden = $owned(Member::class, ['first_name' => 'Hidden', 'last_name' => 'Member']);
    $role = $owned(StaffFunction::class, ['name' => 'Coaching role', 'code' => 'website-test']);
    $staff = $owned(TeamStaff::class, ['team_season_id' => $teamSeason->id, 'member_id' => $coach->id, 'staff_function_id' => $role->id]);
    $squad = $owned(TeamPlayer::class, ['team_season_id' => $teamSeason->id, 'member_id' => $player->id]);
    $owned(TeamPlayer::class, ['team_season_id' => $teamSeason->id, 'member_id' => $hidden->id]);
    $board = $owned(ClubFunction::class, ['name' => 'Board role', 'is_board' => true]);
    $assignment = $owned(MemberFunction::class, ['member_id' => $coach->id, 'club_function_id' => $board->id]);
    $fixture = $owned(Competition::class, ['plays_on' => now('Europe/Zurich')->addDay()->toDateString(),
        'host_name' => 'Synthetic home', 'guest_name' => 'Synthetic away', 'starts_at' => '15:00', 'show_on_signage' => true]);
    $key = bin2hex(random_bytes(16));
    $base = ['tenant_id' => (int) $tenant->id, 'frame_origins' => ['https://cms.example']];
    $publish = function (string $feed, array $options = []) use ($base, $key): void {
        config(['clubunio-website-embeds.publications' => [$key => $base + ['feed' => $feed] + $options]]);
    };
    $read = fn ($locale = 'en', $query = '') => app(WebsiteEmbedController::class)(
        Request::create('/api/v1/website-embeds/'.$key.'/'.$locale.$query),
        app(WebsiteEmbedData::class), $key, $locale
    );

    $publish('team-detail', ['team_id' => (int) $team->id, 'staff_assignment_ids' => [(int) $staff->id],
        'player_assignment_ids' => [(int) $squad->id], 'fixture_ids' => [(int) $fixture->id]]);
    $response = $read();
    $html = $response->getContent();
    $expect($response->getStatusCode() === 200, 'Team page');
    foreach (['Synthetic team', 'Coaching staff', 'Synthetic Coach', 'Coaching role', 'Synthetic P.', 'Synthetic home'] as $text) {
        $expect(str_contains($html, $text), 'Missing '.$text);
    }
    foreach (['private@example.invalid', 'Hidden Member', 'Synthetic Player'] as $text) {
        $expect(! str_contains($html, $text), 'Private field '.$text);
    }
    $expect(str_contains($response->headers->get('Content-Security-Policy'), 'frame-ancestors https://cms.example'), 'Embedding origin');
    $expect(str_contains($read('de')->getContent(), 'Trainerteam'), 'German locale');
    $publish('board', ['function_assignment_ids' => [(int) $assignment->id]]);
    $expect(str_contains($read()->getContent(), 'Board role'), 'Board role projection');
    $publish('officials', ['function_assignment_ids' => [(int) $assignment->id]]);
    $expect(! str_contains($read()->getContent(), 'Board role'), 'Non-board scope');
    $publish('match-centre', ['fixture_ids' => [(int) $fixture->id]]);
    $expect(str_contains($read()->getContent(), 'Synthetic home'), 'Match centre selection');
    try {
        $read('en', '?team_id=1');
        $expect(false, 'Query override accepted');
    } catch (HttpException $error) {
        $expect($error->getStatusCode() === 404, 'Query override status');
    }
    if (($argv[4] ?? '') === '--preview') {
        file_put_contents($overlay.'/views-cache/website-preview.html', $html);
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Website DEV check failed: '.$error->getMessage()."\n");
    $exit = 1;
} finally {
    $db->rollBack();
}

if (isset($exit)) {
    exit($exit);
}

echo "Website DEV checks passed: {$checks}; synthetic records rolled back.\n";
