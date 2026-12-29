<?php
/** SANAD BAY - الإعدادات القابلة للتغيير من لوحة المالك. تُحفظ في data/ على القرص الدائم */
require_once __DIR__ . '/bootstrap.php';

const PERMS = [
    'settings' => 'إعدادات البوت', 'services' => 'الأقسام والخدمات', 'providers' => 'المواقع والمصادر',
    'users' => 'المستخدمون', 'money' => 'المالية', 'orders' => 'الطلبات', 'prices' => 'الأسعار والعمولات',
    'notify' => 'الإشعارات', 'stats' => 'الإحصائيات والسجل', 'backup' => 'النسخ الاحتياطي',
];
const CURRENCIES = [
    'usd' => [1, 'دولار'], 'y' => [600, 'ريال يمني قديم'], 'o' => [1200, 'ريال يمني جديد'], 's' => [4, 'ريال سعودي'],
    'g' => [4, 'ريال قطري'], 'r' => [4, 'درهم ٳماراتي'], 'd' => [1.7, 'اسيا'], 'j' => [30, 'جنيه مصري'],
];
const DEFAULT_METHODS = ['kuraimi' => 'بنك الكريمي', 'sabafon' => 'رصيد سبافون', 'usdt' => 'بايير - USDT',
    'sawa' => 'بطائق سوا STC - موبايلي', 'najm' => 'النجم + الحزمي + الامتياز', 'bank' => 'الراجحي - الأهلي - أبيان',
    'asia' => 'كروت آسيا - فودافون كاش'];

function cfg_all() { return data_json('config.json', true); }
function cfg($key, $default = '') {
    $all = cfg_all();
    return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
}
function cfg_set($key, $value) { state_put('config.json', $key, $value); }

/** قيمة من اللوحة، وإلا من متغيرات الخادم */
function site_url($key) {
    $env = ['support_url' => 'SUPPORT_URL', 'bot_channel_url' => 'BOT_CHANNEL_URL',
        'orders_channel_url' => 'ORDERS_CHANNEL_URL', 'orders_channel_id' => 'ORDERS_CHANNEL_ID'];
    return (string) cfg($key, env($env[$key]));
}
function bot_title() { return (string) cfg('name', 'SANAD BAY | سند باي'); }
function bot_slogan() { return (string) cfg('slogan', 'سند باي.. ثقة تليق بك، وتميز يتجاوز التوقعات.'); }
function required_channel() {
    return cfg('runchannel') === 'stop' ? '' : (string) cfg('channel', env('REQUIRED_CHANNEL'));
}

/* ---------- المشرفون ---------- */
function owner_id() { return (string) env('ADMIN_ID', '8825820386'); }
function env_admins() { return array_values(array_filter(array_map('trim', explode(',', env('EXTRA_ADMIN_IDS'))), 'is_user_id')); }
function db_admins() { return data_json('admins.json', true); }
function all_admins() {
    return array_values(array_unique(array_merge([owner_id()], env_admins(), array_map('strval', array_keys(db_admins())))));
}
function is_owner($id) { return (string) $id === owner_id(); }
function is_admin($id) { return in_array((string) $id, all_admins(), true); }
/** «admins» و«restore» للمالك وحده */
function can($id, $perm) {
    if (is_owner($id)) { return true; }
    if ($perm === 'admins' || $perm === 'restore') { return false; }
    if (in_array((string) $id, env_admins(), true)) { return true; }
    $a = db_admins()[(string) $id] ?? null;
    return $a !== null && in_array($perm, $a['perms'] ?? [], true);
}
function admins_with($perm) {
    return array_values(array_filter(all_admins(), function ($a) use ($perm) { return can($a, $perm); }));
}

/* ---------- الأسعار ---------- */
function currency($code) {
    if (!isset(CURRENCIES[$code])) { $code = 'usd'; }
    $rate = cfg('rates', [])[$code] ?? CURRENCIES[$code][0];
    return [(float) $rate, CURRENCIES[$code][1]];
}
/** الشرائح: حد الشحن => نسبة الزيادة */
function vip_tiers() {
    $t = cfg('vip', [100 => 1, 200 => 2, 300 => 3, 400 => 4, 500 => 5]);
    ksort($t);
    return $t;
}
function vip_level($charge) {
    $level = 0;
    foreach (vip_tiers() as $from => $pct) { if ($charge >= $from) { $level = $pct; } }
    return $level;
}
function referral_percent() { return (float) cfg('ref_percent', 2); }
/** سعر بيع الألف: سعر ثابت إن وُجد، وإلا سعر المزود + نسبة الربح */
function sale_price($serv, $rate) {
    $fixed = cfg('fixed', [])[$serv['codeserv']] ?? null;
    return $fixed !== null ? (float) $fixed : (float) $rate * (1 + (float) $serv['precent'] / 100);
}

/* ---------- التفعيل والتعطيل ---------- */
function is_off($code) { return isset(cfg('off', [])[$code]); }
function set_off($code, $off) {
    $lock = sanad_lock('off');
    $all = cfg('off', []);
    if ($off) { $all[$code] = 1; } else { unset($all[$code]); }
    cfg_set('off', (object) $all);
    flock($lock, LOCK_UN);
}

/* ---------- وسائل الشحن ---------- */
function methods() {
    $m = cfg_all()['methods'] ?? null;
    if ($m !== null) { return $m; }
    $on = array_map('trim', explode(',', env('PAYMENT_METHODS')));
    $out = [];
    foreach (DEFAULT_METHODS as $k => $name) { $out[$k] = ['name' => $name, 'details' => '', 'active' => in_array($k, $on, true)]; }
    return $out;
}
function active_methods() { return array_filter(methods(), function ($m) { return !empty($m['active']); }); }

/* ---------- سجل العمليات ---------- */
function audit($sql, $actor, $action, $detail = '') {
    $sql->sql_write('sanad_audit', ['actor' => (string) $actor, 'action' => mb_substr($action, 0, 60), 'detail' => mb_substr((string) $detail, 0, 400)]);
    log_event('admin', $action, ['admin' => (string) $actor]);
}
