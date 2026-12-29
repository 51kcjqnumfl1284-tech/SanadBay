<?php
/**
 * SANAD BAY - نواة لوحة المالك.
 * الأزرار: "a:الشاشة:وسيط:وسيط". الإدخال النصي: حالة مستقلة لكل مشرف في admin_state.json
 */
require_once __DIR__ . '/../money.php';

const BRAND = "⚜️ SANAD BAY ⚜️";

/** سياق الطلب الحالي */
class Panel {
    public static $sql;
    public static $uid;
    public static $chat;
    public static $mid = null;
    public static $cbid = null;
    public static $answered = false;
    public static $routes = [];
    public static $inputs = [];
}

function route($name, $perm, callable $fn) { Panel::$routes[$name] = [$perm, $fn]; }
function input($name, $perm, callable $fn) { Panel::$inputs[$name] = [$perm, $fn]; }

function btn($label, $cb) { return ['text' => $label, 'callback_data' => $cb]; }
function nav($back = null) {
    $row = [];
    if ($back !== null) { $row[] = btn('⬅️ رجوع', $back); }
    $row[] = btn('👑 لوحة التحكم', 'a:home');
    return [$row];
}
function chunk2(array $buttons) { return array_chunk($buttons, 2); }

/** يعرض الشاشة في الرسالة نفسها عند الضغط على زر، وإلا رسالة جديدة */
function screen($title, $body, array $rows) {
    $text = BRAND . "\n┏━ $title\n\n" . $body;
    $text = mb_substr($text, 0, 4000);
    $data = ['chat_id' => Panel::$chat, 'text' => $text, 'disable_web_page_preview' => true,
        'reply_markup' => json_encode(['inline_keyboard' => $rows])];
    if (Panel::$mid !== null) {
        $r = bot('editmessagetext', $data + ['message_id' => Panel::$mid]);
        if (!empty($r->ok) || stripos($r->description ?? '', 'not modified') !== false) { return; }
    }
    bot('sendMessage', $data);
}
function toast($text, $alert = false) {
    if (Panel::$cbid === null) { bot('sendMessage', ['chat_id' => Panel::$chat, 'text' => $text]); return; }
    if (Panel::$answered) { return; }
    Panel::$answered = true;
    bot('answerCallbackQuery', ['callback_query_id' => Panel::$cbid, 'text' => mb_substr($text, 0, 190), 'show_alert' => $alert]);
}
function confirm($title, $question, $yes, $no) {
    screen($title, $question, [[btn('✅ تأكيد', $yes), btn('✖️ إلغاء', $no)]]);
}

function admin_state($uid) { return data_json('admin_state.json', true)[(string) $uid] ?? null; }
function admin_state_set($uid, $state) { state_put('admin_state.json', (string) $uid, $state); }

/** يطلب من المشرف إرسال قيمة، مع زر إلغاء يعيده إلى $back */
function ask($input, array $ctx, $title, $prompt, $back) {
    admin_state_set(Panel::$uid, ['a' => $input, 'c' => $ctx, 'back' => $back]);
    screen($title, $prompt, [[btn('✖️ إلغاء', 'a:x')]]);
}
function ask_again($why) {
    bot('sendMessage', ['chat_id' => Panel::$chat, 'text' => "❌ $why\nأعد الإرسال أو اضغط إلغاء.",
        'reply_markup' => json_encode(['inline_keyboard' => [[btn('✖️ إلغاء', 'a:x')]]])]);
}
/** نتيجة عملية إدخال نصي */
function done($text, $back) {
    admin_state_set(Panel::$uid, null);
    bot('sendMessage', ['chat_id' => Panel::$chat, 'text' => "✅ $text", 'disable_web_page_preview' => true,
        'reply_markup' => json_encode(['inline_keyboard' => [[btn('⬅️ متابعة', $back)], [btn('👑 لوحة التحكم', 'a:home')]]])]);
}

function pager(array $items, $page, $per, $cb) {
    $pages = max(1, (int) ceil(count($items) / $per));
    $page = max(0, min((int) $page, $pages - 1));
    $row = [];
    if ($page > 0) { $row[] = btn('◀️ السابق', $cb . ($page - 1)); }
    if ($page < $pages - 1) { $row[] = btn('التالي ▶️', $cb . ($page + 1)); }
    return [array_slice($items, $page * $per, $per), $row ? [$row] : [], ($page + 1) . "/$pages"];
}
function short($text, $n = 40) { return mb_strlen($text) > $n ? mb_substr($text, 0, $n) . '…' : $text; }
function money_fmt($v) { return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') . '$'; }
function on_off($v) { return $v ? '🟢 مفعّل' : '⚫ معطّل'; }

function panel_dispatch($name, array $args) {
    $r = Panel::$routes[$name] ?? null;
    if (!$r) { toast('هذا الزر لم يعد صالحاً', true); return; }
    if ($r[0] !== null && !can(Panel::$uid, $r[0])) { toast('ليست لديك صلاحية لهذا القسم', true); return; }
    $r[1](...$args);
}

route('home', null, function () {
    admin_state_set(Panel::$uid, null);
    $sections = [['settings', '⚙️ إعدادات البوت', 'set'], ['services', '🛍 الأقسام والخدمات', 'sv'],
        ['providers', '🔗 المواقع والمصادر', 'pv'], ['users', '👥 المستخدمون', 'u'], ['money', '💰 المالية', 'm'],
        ['orders', '📦 الطلبات', 'o'], ['prices', '💲 الأسعار والعمولات', 'pr'], ['notify', '🔔 الإشعارات', 'n'],
        ['admins', '👮 المشرفون', 'ad'], ['stats', '📊 الإحصائيات', 'st'], ['stats', '🧾 سجل العمليات', 'log'], ['backup', '💾 النسخ الاحتياطي', 'bk']];
    $buttons = [];
    foreach ($sections as $s) { if (can(Panel::$uid, $s[0])) { $buttons[] = btn($s[1], 'a:' . $s[2]); } }
    $pend = count(Panel::$sql->query("SELECT id FROM sanad_requests WHERE status='pending'"));
    $unknown = count(Panel::$sql->query("SELECT id FROM sanad_order_intents WHERE status='unknown'"));
    $body = (cfg('run') === 'stop' ? '⛔ البوت متوقف عن العملاء' : '🟢 البوت يعمل') . "\n";
    if (can(Panel::$uid, 'money')) { $body .= "⏳ طلبات مالية تنتظرك : $pend\n"; }
    if (can(Panel::$uid, 'orders')) { $body .= "⚠️ طلبات تحتاج مراجعة : $unknown\n"; }
    $rows = chunk2($buttons);
    $rows[] = [btn('🔄 تحديث', 'a:home'), btn('✖️ إغلاق', 'a:close')];
    screen('لوحة إدارة سند باي', $body, $rows);
});
route('close', null, function () {
    admin_state_set(Panel::$uid, null);
    screen('تم إغلاق اللوحة', "أرسل /admin لفتحها من جديد، أو /start للقائمة الرئيسية.", [[btn('👑 فتح اللوحة', 'a:home')]]);
});
/* إلغاء أي إدخال جارٍ والعودة لمكانه */
route('x', null, function () {
    $st = admin_state(Panel::$uid);
    admin_state_set(Panel::$uid, null);
    toast('تم الإلغاء');
    $parts = explode(':', $st['back'] ?? 'a:home');
    panel_dispatch($parts[1] ?? 'home', array_slice($parts, 2));
});

foreach (['settings', 'prices', 'notify', 'services', 'providers', 'users', 'money', 'orders', 'admins', 'stats', 'backup', 'commands'] as $part) {
    require_once __DIR__ . "/$part.php";
}

function panel_callback($data, $cbid) {
    Panel::$cbid = $cbid;
    $parts = explode(':', $data);
    panel_dispatch($parts[1] ?? '', array_slice($parts, 2));
    toast('');
}

/** يعيد true إذا استُهلكت الرسالة من لوحة الإدارة */
function panel_message($message) {
    $text = trim((string) ($message->text ?? ''));
    $word = explode(' ', $text)[0];
    if ($text === 'م' || $word === '/admin' || $word === '/panel') { panel_dispatch('home', []); return true; }
    if ($word === '/start' || $word === '/help') { admin_state_set(Panel::$uid, null); return false; }
    if ($word === '/cancel') {
        admin_state_set(Panel::$uid, null);
        panel_dispatch('home', []);
        return true;
    }
    if (panel_command($text)) { return true; }
    $st = admin_state(Panel::$uid);
    if (!$st) { return false; }
    $in = Panel::$inputs[$st['a']] ?? null;
    if (!$in || !can(Panel::$uid, $in[0])) { admin_state_set(Panel::$uid, null); return false; }
    $in[1]($message, $st['c'] ?? [], $st);
    return true;
}
