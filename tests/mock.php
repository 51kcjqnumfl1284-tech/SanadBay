<?php
/** محاكي Telegram والمزودين — للاختبار فقط */
$dir = getenv('MOCK_DIR');
$ctl = json_decode(@file_get_contents("$dir/ctl.json"), true) ?: [];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$post = $_POST;
function logit($row) { global $dir; file_put_contents("$dir/calls.jsonl", json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX); }
header('Content-Type: application/json');
if (preg_match('#^/bot[^/]+/(\w+)$#', $path, $m)) {
    foreach ($_FILES as $k => $f) { $post[$k] = ['file' => $f['name'], 'content' => file_get_contents($f['tmp_name'])]; }
    logit(['t' => 'tg', 'method' => $m[1], 'data' => $post]);
    if ($m[1] === 'getChatMember') { echo json_encode(['ok' => true, 'result' => ['status' => $ctl['member'] ?? 'member']]); exit; }
    if ($m[1] === 'getMe') { echo '{"ok":true,"result":{"id":1}}'; exit; }
    if (!empty($ctl['noinline']) && strpos($post['reply_markup'] ?? '', 'switch_inline_query') !== false) { echo json_encode(['ok' => false, 'description' => 'Bad Request: BUTTON_TYPE_INVALID']); exit; }
    if (isset($post['parse_mode']) && strpos($post['text'] ?? '', 'BAD_MD') !== false) { echo json_encode(['ok' => false, 'description' => "Bad Request: can't parse entities"]); exit; }
    echo json_encode(['ok' => true, 'result' => ['message_id' => random_int(10, 999999)]]); exit;
}
if (preg_match('#^/p(\d)$#', $path, $m)) {
    $n = $m[1]; $a = $post['action'] ?? '';
    logit(['t' => 'prov', 'n' => (int) $n, 'data' => $post]);
    if ($a === 'services') { echo json_encode([['service' => 101, 'rate' => '2.00', 'min' => '10', 'max' => '100000'], ['service' => 999, 'rate' => '0.01', 'min' => '10', 'max' => '100000']]); exit; }
    if ($a === 'balance') { echo '{"balance":"50.0","currency":"USD"}'; exit; }
    if ($a === 'add') {
        $mode = $ctl['add'] ?? 'ok';
        if ($mode === 'error') { echo '{"error":"neworder.error.not_enough_funds"}'; exit; }
        if ($mode === 'garbage') { http_response_code(502); echo '<html>bad gateway</html>'; exit; }
        if ($mode === 'timeout') { sleep(4); echo '{"order":1}'; exit; }
        echo json_encode(['order' => random_int(100000, 999999)]); exit;
    }
    if ($a === 'status') { echo json_encode($ctl['status'] ?? ['status' => 'In progress']); exit; }
}
http_response_code(404);
