<?php
// Called only through a capturing local subprocess. Stdout contains secrets; never relay to chat/log.
if (PHP_SAPI !== 'cli') exit(2);
try {
    $root = 'C:/Projects/SVS/backend/application';
    require $root.'/vendor/autoload.php';
    $dotenv = new Symfony\Component\Dotenv\Dotenv;
    $prod = $dotenv->parse(file_get_contents($root.'/.env.prod.local'));
    $dev = $dotenv->parse(file_get_contents($root.'/.env.dev.local'));
    if ($prod['DB_HOST'] === $dev['DB_HOST'] && $prod['DB_DBNAME'] === $dev['DB_DBNAME']) throw new LogicException('Separate production source required');
    $server = $prod['DB_HOST'].(empty($prod['DB_PORT']) ? '' : ','.$prod['DB_PORT']);
    $db = new PDO('sqlsrv:Server='.$server.';Database='.$prod['DB_DBNAME'].';TrustServerCertificate=1;LoginTimeout=12', $prod['DB_USER'], $prod['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $keys = ['SFV_API_BASE_URL', 'SFV_APPLICATION_KEY', 'SFV_APPLICATION_PASS', 'SFV_CLUB_ID', 'SFV_LANGUAGE', 'SFV_SEASON_ID_AUTO', 'SFV_SEASON_ID'];
    $sql = 'SELECT ParameterName,ParameterValue,Aktiv FROM dbo.iniWhatsApp WHERE ParameterName IN ('.implode(',', array_fill(0, count($keys), '?')).')';
    $q = $db->prepare($sql);$q->execute($keys);$rows = $q->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['source' => 'phpmaker-prod', 'rows' => $rows], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['type' => $e::class, 'code' => $e->getCode()]).PHP_EOL);exit(1);
}
