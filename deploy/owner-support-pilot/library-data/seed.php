<?php
// CLI only. Immutable baseline of the previously public web/app help guides.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') throw new LogicException('CLI required');
$root = dirname(__DIR__, 3);
$values = [];
$keys = [];
$require = static function(bool $valid, string $field): void {
    if (!$valid) throw new RuntimeException("Unexpected catalogue content: $field");
};
$text = static fn($v) => is_string($v) && trim($v) !== '' && !str_contains($v, "\0");
foreach (['web'=>82, 'app'=>46] as $surface=>$expected) {
    foreach (['de','en'] as $locale) {
        $prefix = "$root/lang/$locale/support-$surface-";
        $guides = require $prefix.'guides.php';
        $extra = require $prefix.'extra.php';
        $require(!array_intersect_key($guides,$extra), "$locale/$surface duplicate");
        $guides += $extra;
        $keys[$surface] ??= array_keys($guides);
        $require(count($guides) === $expected && array_keys($guides) === $keys[$surface], "$locale/$surface keys");
        $position = 0;
        foreach ($guides as $key=>$guide) {
            $position++;
            $require(is_string($key) && preg_match('/^[a-z][a-z0-9_]*$/D', $key) === 1, 'guide_key');
            $id = "$locale/$surface/$key";
            $require(array_keys($guide) === ['title','intro','steps','notes']
                && $text($guide['title']) && $text($guide['intro'])
                && array_is_list($guide['steps']) && count($guide['steps']) >= 3
                && array_is_list($guide['notes']), $id);
            foreach ($guide['steps'] as $step) {
                $require(array_keys($step) === ['title','body'] && $text($step['title']) && $text($step['body']), "$id step");
            }
            foreach ($guide['notes'] as $note) $require($text($note), "$id note");
            $json = json_encode($guide, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $require(!str_contains($json,'$guide$') && !str_contains($json, 'clubunio_prod'), "$id literal");
            $values[] = "('$surface','$locale','$key',1,'published'," . '$guide$' . $json . '$guide$' . "::jsonb,$position)";
        }
    }
}
$require(count($values) === 256, 'count');
echo "INSERT INTO clubunio.help_library (surface,locale,guide_key,revision,state,payload,position) VALUES\n",
     implode(",\n",$values),";\n";
