<?php
/* الإحصائيات وسجل العمليات */

route('st', 'stats', function () {
    $sql = Panel::$sql;
    $one = function ($q, $p = []) use ($sql) { return (float) ($sql->query($q, $p)[0]['c'] ?? 0); };
    $types = ['Completed' => 0, 'Canceled' => 0, 'Partial' => 0];
    foreach ($sql->query('SELECT type, COUNT(*) AS c FROM order_done GROUP BY type') as $r) { $types[$r['type']] = $r['c']; }
    $body = '👥 المستخدمون: ' . $sql->sql_readarray_count('users')
        . "\n🚫 المحظورون: " . count(data_lines('ban.txt'))
        . "\n\n📦 الطلبات\nجارية: " . $sql->sql_readarray_count('order_waiting')
        . "\nمكتملة: {$types['Completed']}\nملغاة: {$types['Canceled']}\nجزئية: {$types['Partial']}"
        . "\n\n💰 المال\nأرصدة العملاء: " . money_fmt($one('SELECT COALESCE(SUM(coin),0) AS c FROM users'))
        . "\nإجمالي المصروف: " . money_fmt($one('SELECT COALESCE(SUM(spent),0) AS c FROM users'))
        . "\nإجمالي الشحن: " . money_fmt($one('SELECT COALESCE(SUM(charge),0) AS c FROM users'))
        . "\nسحوبات مدفوعة: " . money_fmt($one("SELECT COALESCE(SUM(amount),0) AS c FROM sanad_requests WHERE type='withdraw' AND status='approved'"))
        . "\n\n🛍 الأقسام: " . $sql->sql_readarray_count('buttons') . ' · الفرعية: ' . $sql->sql_readarray_count('divi')
        . ' · الخدمات: ' . $sql->sql_readarray_count('serv');
    $last = data_read('cron_last_run.txt');
    $body .= "\n\n🔁 آخر متابعة تلقائية: " . ($last !== '' ? substr($last, 0, 19) . ' UTC' : 'لم تعمل بعد');
    screen('الإحصائيات', $body, array_merge([[btn('🔄 تحديث', 'a:st')]], nav()));
});
route('log', 'stats', function ($page = 0) {
    $all = Panel::$sql->query('SELECT * FROM sanad_audit ORDER BY id DESC LIMIT 300');
    list($items, $pg, $at) = pager($all, $page, 10, 'a:log:');
    $body = $all ? "صفحة $at (آخر 300 عملية)\n\n" : 'لا توجد عمليات بعد';
    foreach ($items as $a) { $body .= substr($a['created_at'], 5, 11) . " · {$a['actor']}\n{$a['action']}" . ($a['detail'] !== '' ? ': ' . short($a['detail'], 80) : '') . "\n\n"; }
    screen('سجل العمليات', $body, array_merge($pg, nav()));
});
