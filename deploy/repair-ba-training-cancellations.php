<?php

/** Reviewed one-time planner corrections, never ownership inference or importer changes. */
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AutomaticTeamPlanningService, PitchPlanningNotificationService, PitchPlanningProjection, PitchPlanningService, SilentTeamPlanningService, TeamPlanningService};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue};

try {
    umask(0077);
    $home = '/root/clubunio-releases/ba-training-cancellations-20261203';
    $root = '/home/runcloud/webapps/ClubUnioProd';
    $database = $argv[1] ?? '';
    $mode = $argv[2] ?? '';
    $copy = (bool) preg_match('/^clubunio_ba_training_qa_[a-f0-9]{8}$/D', $database);
    if (! ($copy && $mode === 'rehearse') && ! ($database === 'clubunio_prod' && in_array($mode, ['apply', 'verify'], true))) {
        throw new LogicException('Explicit copy/live mode required');
    }
    if ($mode === 'apply' && getenv('CLUBUNIO_BA_TESTED_OWNER') !== '1') {
        throw new LogicException('Tested owner wrapper required');
    }
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($copy) {
        $connection = json_decode(file_get_contents('/root/clubunio-releases/svs-startup-20261202/connection.json'), true, 512, JSON_THROW_ON_ERROR);
        $connection['database'] = $database;
        config(['database.connections.clubunio' => $connection]);
        DB::purge('clubunio');
    }
    config(['logging.default' => 'null', 'cache.default' => 'array', 'session.driver' => 'array']);
    Http::preventStrayRequests(); Mail::fake(); Queue::fake();
    $db = DB::connection('clubunio');
    if ($db->selectOne('SELECT current_database() d')->d !== $database) throw new LogicException('Database mismatch');
    $tenant = Tenant::findOrFail(12);
    if ($tenant->slug !== 'sv-sissach') throw new LogicException('Tenant mismatch');
    $actor = Account::findOrFail(2);
    $projection = app(PitchPlanningProjection::class);
    $planner = app(PitchPlanningService::class);
    // Operator-approved historical backfill must not publish old cancellations again.
    $quiet = new class extends PitchPlanningNotificationService {
        public int $suppressed = 0;
        public function record(Tenant $tenant, array $event): void { $this->suppressed++; }
    };
    $app->instance(PitchPlanningNotificationService::class, $quiet);
    $cases = [
        ['event'=>106, 'legacy'=>54, 'slot'=>1319, 'date'=>'2026-12-01', 'field'=>33, 'event_end'=>'22:15', 'linked'=>false],
        ['event'=>107, 'legacy'=>55, 'slot'=>1319, 'date'=>'2026-12-08', 'field'=>33, 'event_end'=>'22:15', 'linked'=>true],
        ['event'=>108, 'legacy'=>56, 'slot'=>1319, 'date'=>'2026-12-15', 'field'=>33, 'event_end'=>'22:15', 'linked'=>true],
        ['event'=>93, 'legacy'=>42, 'slot'=>1320, 'date'=>'2026-12-24', 'field'=>35, 'event_end'=>'21:45', 'linked'=>true],
        ['event'=>94, 'legacy'=>43, 'slot'=>1320, 'date'=>'2026-12-31', 'field'=>35, 'event_end'=>'21:45', 'linked'=>true],
    ];
    $schema = 'clubunio';
    $digest = fn ($table) => $db->selectOne("SELECT md5(coalesce(string_agg(to_jsonb(t)::text,'' ORDER BY to_jsonb(t)::text),'')) h FROM $schema.\"$table\" t")->h;
    $base = function () use ($db, $cases) {
        $events = $db->table('clubunio.team_events')->where('tenant_id',12)->whereIn('id',array_column($cases,'event'))->orderBy('id')->get()->all();
        $slots = $db->table('clubunio.training_slots')->where('tenant_id',12)->whereIn('id',[1319,1320])->orderBy('id')->get()->all();
        $links = $db->table('clubunio.automatic_team_planning_sources')->where('tenant_id',12)->whereIn('event_id',array_column($cases,'event'))->orderBy('id')->get()->all();
        return ['events'=>$events, 'slots'=>$slots, 'links'=>$links];
    };
    $hash = fn ($data) => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    $readCalendar = fn () => collect($projection->entries($tenant,'2026-12-01','2026-12-31'))->keyBy('key')->sortKeys()->all();
    $keys = array_map(fn ($c) => 'training:'.$c['slot'].':'.$c['date'], $cases);
    $verify = function () use ($projection, $tenant, $cases, $db, $readCalendar, $keys) {
        $entries = $readCalendar();
        foreach ($cases as $case) {
            $key = 'training:'.$case['slot'].':'.$case['date'];
            if (isset($entries[$key])) throw new LogicException('Cancelled booking still occupies calendar');
            $exception = $db->table('clubunio.pitch_training_exceptions')->where('tenant_id',12)->where('training_slot_id',$case['slot'])->where('original_date',$case['date'])->sole();
            if (! $exception->cancelled || $exception->date !== $case['date'] || (int)$exception->field_id !== $case['field']
                || substr($exception->starts_at,0,5) !== '20:15' || (int)$exception->duration_minutes !== 90) throw new LogicException('Cancellation placement mismatch');
        }
        foreach (['training:1319:2026-12-22','training:1319:2026-12-29','training:1320:2026-12-10','training:1320:2026-12-17'] as $key) {
            if (! isset($entries[$key])) throw new LogicException('Unaffected Ba booking disappeared');
        }
        if (! $projection->trainingModels($tenant,'2026-12-08',24)->where('id',1319)->isEmpty()) throw new LogicException('Signage still shows cancelled training');
    };
    if ($mode === 'verify') {
        $db->beginTransaction(); $db->statement('SET TRANSACTION READ ONLY');
        $pin = json_decode(file_get_contents($home.'/review-pin.json'),true,512,JSON_THROW_ON_ERROR);
        if ($hash($base()) !== $pin['base_sha256']) throw new LogicException('Original events/weekly slots/links changed');
        $verify(); $db->rollBack();
        $result = ['passed'=>true,'read_only'=>true,'cancelled_occurrences'=>5,'dates'=>array_column($cases,'date'),'original_records_unchanged'=>true];
        file_put_contents($home.'/live-verified.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        echo json_encode($result),PHP_EOL; exit;
    }
    $db->beginTransaction();
    try {
        app(TeamPlanningService::class)->lock($tenant);
        $beforeBase = $base();
        $baseHash = $hash($beforeBase);
        if ($mode === 'apply') {
            $pin = json_decode(file_get_contents($home.'/review-pin.json'),true,512,JSON_THROW_ON_ERROR);
            if (! hash_equals($pin['base_sha256'],$baseHash)) throw new LogicException('Reviewed source/slot/link changed');
        }
        $beforeCalendar = $readCalendar();
        $protected = [];
        if ($copy) {
            foreach ($db->select("SELECT table_name FROM information_schema.tables WHERE table_schema='clubunio' AND table_type='BASE TABLE'") as $row) {
                if (! in_array($row->table_name,['pitch_training_exceptions','object_changes'],true)) $protected[$row->table_name] = $digest($row->table_name);
            }
        }
        $oldExceptions = $db->table('clubunio.pitch_training_exceptions')->orderBy('id')->get()->keyBy('id')->all();
        $auditCount = $db->table('clubunio.object_changes')->count();
        $run = function () use ($cases,$db,$tenant,$actor,$planner,$projection) {
            $created = 0;
            foreach ($cases as $case) {
                $event = $db->table('clubunio.team_events')->where('tenant_id',12)->where('id',$case['event'])->lockForUpdate()->firstOrFail();
                $start = Time::parse($event->starts_at)->tz('Europe/Zurich'); $end = Time::parse($event->ends_at)->tz('Europe/Zurich');
                if ((int)$event->legacy_id !== $case['legacy'] || (int)$event->team_season_id !== 816 || $event->kind !== 'TRAINING'
                    || $event->status !== 'ABGESAGT' || $event->deleted_at || $start->format('Y-m-d H:i') !== $case['date'].' 20:15'
                    || $end->format('Y-m-d H:i') !== $case['date'].' '.$case['event_end']) throw new LogicException('Reviewed cancelled event changed');
                $links = $db->table('clubunio.automatic_team_planning_sources')->where('tenant_id',12)->where('event_id',$case['event'])->get();
                $key = 'training:'.$case['slot'].':'.$case['date'];
                if ($links->count() !== ($case['linked'] ? 1 : 0)
                    || ($case['linked'] && ($links->sole()->source_key !== $key || $links->sole()->managed))) throw new LogicException('Legacy source protection changed');
                $entry = $planner->resolve($tenant,$key);
                if ($entry['team_season_ids'] !== [816] || $entry['field_id'] !== $case['field'] || $entry['starts_at'] !== '20:15'
                    || $entry['duration_minutes'] !== 90 || $entry['date'] !== $case['date']) throw new LogicException('Reviewed slot placement changed');
                $others = $db->table('clubunio.automatic_team_planning_sources as a')->join('clubunio.team_events as e','e.id','=','a.event_id')
                    ->where('a.tenant_id',12)->where('e.tenant_id',12)->where('a.source_kind','training')->where('a.source_id',$case['slot'])
                    ->where('a.original_date',$case['date'])->where('e.status','AKTIV')->whereNull('e.deleted_at')->exists();
                if ($others) throw new LogicException('Active event still owns the dated booking');
                if ($entry['status'] === 'cancelled') {
                    $receipt = $db->table('clubunio.object_changes')->where('tenant_id',12)->where('object_type','ba_legacy_training_cancellation')->where('object_id',$case['event'])->get()
                        ->contains(fn ($r) => (json_decode($r->after_value,true)['source_key']??null)===$key);
                    if (! $receipt) throw new LogicException('Independent cancellation requires renewed review');
                    continue;
                }
                $after = $planner->cancel($actor,$tenant,$key,['revision'=>$entry['revision']]);
                $db->table('clubunio.object_changes')->insert(['tenant_id'=>12,'actor_id'=>$actor->id,'object_type'=>'ba_legacy_training_cancellation',
                    'object_id'=>$case['event'],'before_value'=>json_encode(['status'=>$event->status],JSON_THROW_ON_ERROR),
                    'after_value'=>json_encode(['review'=>'operator_20261203','source_key'=>$key,'event_id'=>$case['event'],'slot_id'=>$case['slot'],
                        'event_legacy_id'=>$case['legacy'],'cancelled'=>true,'planner_revision'=>$after['revision']],JSON_THROW_ON_ERROR)]);
                $created++;
            }
            return $created;
        };
        $created = $run();
        $verify();
        if ($hash($base()) !== $baseHash) throw new LogicException('Original weekly plans/events/protected links mutated');
        $afterCalendar = $readCalendar();
        foreach ($beforeCalendar as $key=>$entry) {
            if (! in_array($key,$keys,true) && ($afterCalendar[$key]??null) !== $entry) throw new LogicException('Unrelated calendar entry changed');
        }
        if (array_diff_key($afterCalendar,$beforeCalendar)) throw new LogicException('Unexpected calendar entry created');
        foreach ($oldExceptions as $id=>$row) {
            if ((array)$db->table('clubunio.pitch_training_exceptions')->where('id',$id)->first() !== (array)$row) throw new LogicException('Existing planner exception changed');
        }
        if ($copy) {
            $auditAfter = $db->table('clubunio.object_changes')->count();
            if ($created !== 5 || $auditAfter-$auditCount !== 10 || $run() !== 0 || $db->table('clubunio.object_changes')->count() !== $auditAfter) throw new LogicException('Backfill/repeat mismatch');
            $db->beginTransaction();
            $app->instance(TeamPlanningService::class,new SilentTeamPlanningService);
            $automatic = app(AutomaticTeamPlanningService::class)->run($tenant,816);
            if ($automatic['created'] !== 0 || $automatic['updated'] !== 0) throw new LogicException('Automatic planning recreated or changed source event');
            $verify(); $db->rollBack();
            foreach ($protected as $table=>$oldHash) if ($digest($table) !== $oldHash) throw new LogicException('Protected table changed: '.$table);
            file_put_contents($home.'/review-pin.json',json_encode(['base_sha256'=>$baseHash,'cases'=>$cases,'base'=>$beforeBase],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        }
        $db->commit();
        $result = ['passed'=>true,'created'=>$created,'repeat_writes'=>$copy?0:null,'dated_cancellations'=>5,'weekly_slots_unchanged'=>true,
            'team_events_unchanged'=>true,'legacy_links_preserved'=>true,'notification_events_suppressed'=>$quiet->suppressed,
            'other_tables_preserved'=>$copy?count($protected):null,'other_calendar_entries_unchanged'=>true,'dates'=>array_column($cases,'date')];
        file_put_contents($home.'/'.($copy?'copy-result.json':'applied.json'),json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        echo json_encode($result),PHP_EOL;
    } catch (Throwable $e) { while($db->transactionLevel()>0) $db->rollBack(); throw $e; }
} catch (Throwable $e) {
    file_put_contents('/root/clubunio-releases/ba-training-cancellations-20261203/error-private.txt',(string)$e);
    fwrite(STDERR,'Ba training correction stopped; private diagnostics retained'.PHP_EOL); exit(1);
}
