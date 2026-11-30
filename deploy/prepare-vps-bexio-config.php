<?php

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['stage', 'prod'], true)) {
    exit(1);
}
$env = $argv[1];
$root = '/home/runcloud/webapps/ClubUnio'.ucfirst($env);
$file = $root.'/bootstrap/cache/config.php';
if (! is_file($file) || is_link($file)) {
    exit(1);
}
$config = require $file;
$origin = $env === 'stage' ? 'https://stage.clubunio.com' : 'https://app.clubunio.com';
if (($config['app']['url'] ?? null) !== $origin || ($config['database']['connections']['clubunio']['database'] ?? null) !== 'clubunio_'.$env) {
    exit(1);
}
// Schema/capture are installed, but no independently unverified connection is activated.
$config['clubunio-bexio-contacts'] = ['enabled' => true, 'allow_writes' => false, 'automatic' => false];
$config['clubunio-bexio-invoices'] = ['allow_reads' => false, 'automatic' => false, 'page_size' => 10];
file_put_contents($file, '<?php return '.var_export($config, true).';'.PHP_EOL);
echo "Bexio configuration defaults installed; external operations remain disabled.\n";
