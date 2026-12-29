<?php
/* الإشعارات والرسائل الجماعية */

route('n', 'notify', function () {
    $last = Panel::$sql->query('SELECT * FROM sanad_broadcast ORDER BY id DESC LIMIT 5');
    $names = ['queued' => '⏳ في الطابور', 'done' => '✅ اكتملت', 'canceled' => '✖️ أُلغيت'];
    $body = 'إشعار عضو جديد : ' . on_off(cfg('notify_new_member') !== 'off') . "\nإشعار كل طلب جديد : " . on_off(cfg('notify_orders') !== 'off') . "\n";
    $cancel = [];
    if ($last) { $body .= "\nآخر الرسائل الجماعية:\n"; }
    foreach ($last as $b) {
        $body .= "#{$b['id']} · {$names[$b['status']]} · وصلت {$b['sent']} · فشلت {$b['failed']}\n";
        if ($b['status'] === 'queued') { $cancel[] = [btn("✖️ إيقاف الرسالة #{$b['id']}", "a:n.stop:{$b['id']}")]; }
    }
    screen('الإشعارات', $body, array_merge([
        [btn('🆕 إشعار العضو الجديد', 'a:n.t:notify_new_member'), btn('📦 إشعار الطلبات', 'a:n.t:notify_orders')],
        [btn('📣 رسالة لكل المستخدمين', 'a:n.bc')],
    ], $cancel, nav()));
});
route('n.t', 'notify', function ($key) {
    if (!in_array($key, ['notify_new_member', 'notify_orders'], true)) { return; }
    cfg_set($key, cfg($key) === 'off' ? 'on' : 'off');
    audit(Panel::$sql, Panel::$uid, 'تغيير إشعار', "$key = " . cfg($key));
    toast('تم الحفظ');
    panel_dispatch('n', []);
});
route('n.bc', 'notify', function () {
    ask('n.bc', [], 'رسالة جماعية', 'أرسل الرسالة كما تريدها أن تصل (نص أو صورة أو ملف). ستراجعها قبل الإرسال.', 'a:n');
});
input('n.bc', 'notify', function ($message) {
    admin_state_set(Panel::$uid, ['a' => 'n.wait', 'c' => ['chat' => (string) Panel::$chat, 'mid' => $message->message_id], 'back' => 'a:n']);
    bot('copyMessage', ['chat_id' => Panel::$chat, 'from_chat_id' => Panel::$chat, 'message_id' => $message->message_id]);
    $n = Panel::$sql->sql_readarray_count('users');
    confirm('مراجعة الرسالة الجماعية', "⬆️ هذه هي الرسالة. إرسالها إلى $n مستخدم؟\nلا تحذفها من المحادثة قبل اكتمال الإرسال.", 'a:n.send', 'a:x');
});
route('n.send', 'notify', function () {
    $st = admin_state(Panel::$uid);
    if (($st['a'] ?? '') !== 'n.wait') { toast('انتهت صلاحية التأكيد', true); return; }
    admin_state_set(Panel::$uid, null);
    Panel::$sql->sql_write('sanad_broadcast', ['from_chat' => $st['c']['chat'], 'message_id' => $st['c']['mid'], 'status' => 'queued', 'cursor_user' => '']);
    audit(Panel::$sql, Panel::$uid, 'رسالة جماعية', '#' . Panel::$sql->insert_id());
    toast('أُضيفت للطابور، ويبدأ الإرسال خلال دقيقة', true);
    panel_dispatch('n', []);
});
route('n.stop', 'notify', function ($bid) {
    Panel::$sql->query("UPDATE sanad_broadcast SET status='canceled' WHERE id=? AND status='queued'", [(int) $bid]);
    audit(Panel::$sql, Panel::$uid, 'إيقاف رسالة جماعية', "#$bid");
    toast('تم الإيقاف');
    panel_dispatch('n', []);
});
