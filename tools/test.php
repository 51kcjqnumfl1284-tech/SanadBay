<?php
/** أداة المطور الأصلية test.php: ترسل طلباً مدفوعاً حقيقياً! لا ترفعها إلى الاستضافة.
 *  php tools/test.php <api> <خدمة> <رابط> <عدد> --real-paid-order */
if (PHP_SAPI !== 'cli' || !in_array('--real-paid-order', $argv) || count($argv) < 6) { fwrite(STDERR, "مرفوض: يلزم --real-paid-order وكل المعاملات\n"); exit(1); }
require __DIR__ . '/../app/providers.php';
$api = provider($argv[1]);
echo json_encode($api->order(['service' => $argv[2], 'link' => $argv[3], 'quantity' => $argv[4]])), "\n";
