<?php
/* المشرفون والصلاحيات (المالك فقط) */

function save_admin($id, $data) {
    state_put('admins.json', (string) $id, $data);
}
route('ad', 'admins', function () {
    $rows = [];
    foreach (db_admins() as $id => $a) { $rows[] = [btn("👮 $id · " . count($a['perms']) . ' صلاحية', "a:ad.v:$id")]; }
    $env = env_admins();
    screen('المشرفون', 'المالك: ' . owner_id() . ($env ? "\nمشرفون من إعدادات الخادم (كل الأقسام): " . implode('، ', $env) : '')
        . "\nالمضافون: " . count($rows), array_merge($rows, [[btn('➕ إضافة مشرف', 'a:ad.add')]], nav()));
});
route('ad.add', 'admins', function () {
    ask('ad.add', [], 'إضافة مشرف', 'أرسل آيدي المشرف. يجب أن يكون قد ضغط /start في البوت.', 'a:ad');
});
input('ad.add', 'admins', function ($message) {
    $id = trim((string) ($message->text ?? ''));
    if (!is_user_id($id) || !Panel::$sql->sql_select('users', 'user', $id)) { ask_again('لا يوجد مستخدم بهذا الآيدي'); return; }
    if (is_admin($id)) { ask_again('هو مشرف بالفعل'); return; }
    save_admin($id, ['perms' => []]);
    audit(Panel::$sql, Panel::$uid, 'إضافة مشرف', $id);
    bot('sendMessage', ['chat_id' => $id, 'text' => "👮 أصبحت مشرفاً. أرسل /admin لفتح اللوحة."]);
    done("أُضيف المشرف $id. حدد صلاحياته الآن.", "a:ad.v:$id");
});
route('ad.v', 'admins', function ($id) {
    $a = db_admins()[$id] ?? null;
    if ($a === null) { panel_dispatch('ad', []); return; }
    $buttons = [];
    foreach (PERMS as $k => $label) { $buttons[] = btn((in_array($k, $a['perms'], true) ? '✅ ' : '⬜ ') . $label, "a:ad.p:$id:$k"); }
    screen("مشرف $id", 'اضغط على الصلاحية لمنحها أو سحبها.', array_merge(chunk2($buttons), [[btn('🗑 إزالة المشرف', "a:ad.del:$id")]], nav('a:ad')));
});
route('ad.p', 'admins', function ($id, $perm) {
    $a = db_admins()[$id] ?? null;
    if ($a === null || !isset(PERMS[$perm])) { return; }
    $has = in_array($perm, $a['perms'], true);
    $a['perms'] = $has ? array_values(array_diff($a['perms'], [$perm])) : array_merge($a['perms'], [$perm]);
    save_admin($id, $a);
    audit(Panel::$sql, Panel::$uid, $has ? 'سحب صلاحية' : 'منح صلاحية', "$id · " . PERMS[$perm]);
    toast($has ? 'سُحبت' : 'مُنحت');
    panel_dispatch('ad.v', [$id]);
});
route('ad.del', 'admins', function ($id) { confirm('إزالة مشرف', "إزالة $id من المشرفين؟", "a:ad.delok:$id", "a:ad.v:$id"); });
route('ad.delok', 'admins', function ($id) {
    if (!isset(db_admins()[$id])) { return; }
    save_admin($id, null);
    admin_state_set($id, null);
    audit(Panel::$sql, Panel::$uid, 'إزالة مشرف', $id);
    toast('تمت الإزالة');
    panel_dispatch('ad', []);
});
