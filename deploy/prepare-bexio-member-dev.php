<?php

// Apply only the reviewed payload to an inactive copy of the exact DEV baseline.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$base = '/var/www/svs-laravel';
$old = realpath($base.'/current');
$next = realpath($base.'/releases/20261128-clubunio-bexio-members-v1');
$package = $base.'/shared/bexio-member-dev-20261128';
if (! $old || ! $next || $old === $next || ! str_starts_with($old, $base.'/releases/')) {
    exit(1);
}
$manifest = json_decode(file_get_contents($package.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
if (! preg_match('/^[a-f0-9]{40}$/D', $manifest['target']) || count($manifest['files']) !== 41) {
    exit(1);
}
foreach ($manifest['files'] as $file) {
    $path = $file['path'];
    if (str_contains($path, '..') || str_starts_with($path, '/') || ! str_ends_with($path, '.php')
        || ! preg_match('~^(app/ClubUnio/|config/clubunio-bexio-|database/clubunio/2026_11_28_|lang/(de|en)/bexio_|resources/views/clubunio/|routes/console\.php$)~D', $path)) {
        exit(1);
    }
    $before = is_file($old.'/'.$path) ? hash('sha256', str_replace(["\r\n", 'clubora.'], ["\n", 'clubunio.'], file_get_contents($old.'/'.$path))) : null;
    if ($before !== $file['before'] || hash_file('sha256', $package.'/payload/'.$path) !== $file['after']) {
        throw new LogicException('Unexpected source or payload: '.$path);
    }
}
foreach ($manifest['files'] as $file) {
    $to = $next.'/'.$file['path'];
    if (is_link($to)) {
        exit(1);
    }
    if (! is_dir(dirname($to))) {
        mkdir(dirname($to), 02750, true);
    }
    if (! copy($package.'/payload/'.$file['path'], $to)) {
        exit(1);
    }
    chmod($to, 0640);
}
$cache = $next.'/bootstrap/cache/config.php';
$configuration = require $cache;
$rewrite = function ($value) use (&$rewrite, $old, $next) {
    if (is_array($value)) {
        return array_map($rewrite, $value);
    }

    return is_string($value) ? str_replace($old.'/', $next.'/', $value) : $value;
};
$configuration = $rewrite($configuration);
$configuration['clubunio-bexio-contacts'] = ['enabled' => true, 'allow_writes' => false, 'automatic' => false];
$configuration['clubunio-bexio-invoices'] = ['allow_reads' => false, 'automatic' => false, 'page_size' => 10];
file_put_contents($cache, '<?php return '.var_export($configuration, true).';'.PHP_EOL);
echo "Reviewed 41-file DEV payload prepared; external operations still disabled.\n";
