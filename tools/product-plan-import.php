<?php
/** Private stdin only. The runtime account owns the snapshot, never the PHP source. */
use App\ClubUnio\Services\ProductPlan;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

umask(0077);
try {
    $board = app(\App\ClubUnio\Services\ProductBoard::class);
    if (($argv[1] ?? '') === '--review') {
        $review = [];
        foreach ($board->live((new ProductPlan())->read())['tasks'] as $key=>$task) {
            $review[$key] = ['status'=>$task['status'], 'priority'=>$task['priority'],
                'proposals'=>array_keys($task['pending'])];
            if (preg_match('/^(CU|ERP)-/', $key)) $review[$key]['title'] = $task['title'];
        }
        echo json_encode($review, JSON_THROW_ON_ERROR).PHP_EOL;
        exit(0);
    }
    $json = stream_get_contents(STDIN, 4_000_001);
    $plan = new ProductPlan();
    $data = $plan->decode($json);
    $dir = storage_path('clubunio-product');
    if (!is_dir($dir) && !mkdir($dir, 0700)) throw new RuntimeException();
    if (is_link($dir)) throw new RuntimeException();
    $lock = fopen($dir.'/write.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException();
    $file = $dir.'/plan.json';
    if (is_file($file)) {
        $old = $plan->decode(file_get_contents($file));
        if ($data['checked'] < $old['checked'] || array_diff_key($old['tasks'], $data['tasks'])
            || array_diff_key($old['modules'], $data['modules'])) throw new RuntimeException();
    }
    $tmp = $dir.'/'.bin2hex(random_bytes(16)).'.tmp';
    try {
        if (file_put_contents($tmp, $json) !== strlen($json) || file_get_contents($tmp) !== $json) throw new RuntimeException();
        $sync = $board->sync($data);
        if (!rename($tmp, $file)) throw new RuntimeException();
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
    echo json_encode(['sha256'=>hash_file('sha256', $file), 'tasks'=>count($data['tasks']),
        'modules'=>count($data['modules']), 'checked'=>$data['checked'], 'erp'=>$sync], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "Planning snapshot rejected.\n");
    exit(1);
}
