<?php
/** أداة المطور الأصلية t.php: عرض سعر خدمة. php tools/t.php <api> <رقم الخدمة> */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/providers.php';
function get_serv($file, $serv) {
    $api = provider($file);
    foreach ((array) ($api ? $api->services() : []) as $s) {
        if (is_object($s) && ($s->service ?? null) == $serv) { return ['rate' => $s->rate, 'min' => $s->min, 'max' => $s->max]; }
    }
    return false;
}
print_r(get_serv($argv[1] ?? '3', $argv[2] ?? '7839'));
