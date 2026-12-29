<?php
/* المالية: الإيداع، السحب، الأرصدة، وسائل الدفع */

function request_counts() {
    $out = ['deposit' => 0, 'withdraw' => 0];
    foreach (Panel::$sql->query("SELECT type, COUNT(*) AS c FROM sanad_requests WHERE status='pending' GROUP BY type") as $r) { $out[$r['type']] = (int) $r['c']; }
    return $out;
}

route('m', 'money', function () {
    $n = request_counts();
    screen('المالية', "إيداعات تنتظر : {$n['deposit']}\nسحوبات تنتظر : {$n['withdraw']}\n\nطلبات الإيداع داخل البوت : " . on_off(cfg('deposit_on') !== 'off')
        . "\nالسحب : " . on_off(cfg('withdraw_on') === 'on'), array_merge([
        [btn("📥 الإيداعات ({$n['deposit']})", 'a:m.list:deposit'), btn("📤 السحوبات ({$n['withdraw']})", 'a:m.list:withdraw')],
        [btn('🗂 سجل الطلبات المالية', 'a:m.hist')],
        [btn('➕ شحن رصيد', 'a:m.ask:charge'), btn('➖ خصم رصيد', 'a:m.ask:deduct')],
        [btn('💳 وسائل الدفع', 'a:m.pm')],
        [btn(cfg('deposit_on') === 'off' ? '▶️ تفعيل الإيداع' : '⏸ تعطيل الإيداع', 'a:m.t:deposit_on'),
            btn(cfg('withdraw_on') === 'on' ? '⏸ تعطيل السحب' : '▶️ تفعيل السحب', 'a:m.t:withdraw_on')],
    ], nav()));
});
route('m.t', 'money', function ($key) {
    if ($key === 'deposit_on') { cfg_set($key, cfg($key) === 'off' ? 'on' : 'off'); }
    elseif ($key === 'withdraw_on') { cfg_set($key, cfg($key) === 'on' ? 'off' : 'on'); }
    else { return; }
    audit(Panel::$sql, Panel::$uid, 'تغيير إعداد مالي', "$key = " . cfg($key));
    toast('تم الحفظ');
    panel_dispatch('m', []);
});

function request_line($r) {
    $names = ['pending' => '⏳', 'approved' => '✅', 'rejected' => '❌'];
    return "{$names[$r['status']]} #{$r['id']} · " . ($r['type'] === 'deposit' ? 'إيداع' : 'سحب') . " · {$r['user']} · " . money_fmt($r['amount']);
}
route('m.list', 'money', function ($type, $page = 0) {
    $all = Panel::$sql->query("SELECT * FROM sanad_requests WHERE type=? AND status='pending' ORDER BY id", [$type]);
    list($items, $pg, $at) = pager($all, $page, 8, "a:m.list:$type:");
    $rows = [];
    foreach ($items as $r) { $rows[] = [btn(request_line($r), "a:m.r:{$r['id']}")]; }
    screen($type === 'deposit' ? 'إيداعات تنتظر' : 'سحوبات تنتظر', $all ? "صفحة $at" : 'لا توجد طلبات معلقة', array_merge($rows, $pg, nav('a:m')));
});
route('m.hist', 'money', function ($page = 0) {
    $all = Panel::$sql->query('SELECT * FROM sanad_requests ORDER BY id DESC');
    list($items, $pg, $at) = pager($all, $page, 8, 'a:m.hist:');
    $rows = [];
    foreach ($items as $r) { $rows[] = [btn(request_line($r), "a:m.r:{$r['id']}")]; }
    screen('سجل الطلبات المالية', $all ? "صفحة $at" : 'لا توجد طلبات', array_merge($rows, $pg, nav('a:m')));
});
function request_rows($r) {
    if ($r['status'] !== 'pending') { return []; }
    $rows = [[btn('✅ قبول', "a:m.ok:{$r['id']}"), btn('❌ رفض', "a:m.no:{$r['id']}")]];
    if ($r['type'] === 'deposit') { $rows[] = [btn('✏️ قبول بمبلغ مختلف', "a:m.alt:{$r['id']}")]; }
    return $rows;
}
route('m.r', 'money', function ($rid) {
    $r = Panel::$sql->sql_select('sanad_requests', 'id', (int) $rid);
    if (!$r) { toast('الطلب غير موجود', true); return; }
    $dep = $r['type'] === 'deposit';
    $body = request_line($r) . "\nالتاريخ: {$r['created_at']}\n" . ($dep ? 'وسيلة الدفع: ' . $r['method'] . "\nالإثبات: " : 'يُرسل إلى: ')
        . ($r['proof'] !== '' ? $r['proof'] : '—') . ($r['admin'] ? "\nعالجه: {$r['admin']}" : '');
    $rows = request_rows($r);
    if ($r['file_id'] !== null && $r['file_id'] !== '') { $rows[] = [btn('🖼 عرض صورة الإثبات', "a:m.proof:{$r['id']}")]; }
    $rows[] = [btn('👤 ملف المستخدم', "a:u.v:{$r['user']}")];
    screen($dep ? 'طلب إيداع' : 'طلب سحب', $body, array_merge($rows, nav("a:m.list:{$r['type']}")));
});
route('m.proof', 'money', function ($rid) {
    $r = Panel::$sql->sql_select('sanad_requests', 'id', (int) $rid);
    if (!$r || !$r['file_id']) { return; }
    $res = bot('sendPhoto', ['chat_id' => Panel::$chat, 'photo' => $r['file_id'], 'caption' => "إثبات الطلب #{$r['id']}"]);
    if (empty($res->ok)) { bot('sendDocument', ['chat_id' => Panel::$chat, 'document' => $r['file_id'], 'caption' => "إثبات الطلب #{$r['id']}"]); }
});

function apply_decision($rid, $approve, $amount = null) {
    $r = decide_request(Panel::$sql, (int) $rid, $approve, Panel::$uid, $amount);
    if (!$r) { toast('عولج هذا الطلب مسبقاً أو المستخدم غير موجود', true); return false; }
    audit(Panel::$sql, Panel::$uid, ($approve ? 'قبول ' : 'رفض ') . ($r['type'] === 'deposit' ? 'إيداع' : 'سحب'), "#$rid · {$r['user']} · " . money_fmt($r['amount']));
    if ($r['type'] === 'deposit') {
        if ($approve) { notify_charge($r['charge']); }
        else { bot('sendMessage', ['chat_id' => $r['user'], 'text' => "❌ رُفض طلب الإيداع #$rid. تواصل مع الإدارة إن كنت قد دفعت."]); }
    } else {
        bot('sendMessage', ['chat_id' => $r['user'], 'text' => $approve ? "✅ نُفذ طلب السحب #$rid بمبلغ " . money_fmt($r['amount'])
            : "❌ رُفض طلب السحب #{$rid}، وأُعيد " . money_fmt($r['amount']) . ' إلى رصيدك.']);
    }
    return true;
}
route('m.ok', 'money', function ($rid) {
    $r = Panel::$sql->sql_select('sanad_requests', 'id', (int) $rid);
    if (!$r) { return; }
    $q = $r['type'] === 'deposit' ? 'إضافة ' . money_fmt($r['amount']) . " إلى رصيد {$r['user']}؟ (تأكد من وصول الدفعة)"
        : 'هل حوّلت ' . money_fmt($r['amount']) . " إلى:\n{$r['proof']}\n\nالتأكيد يغلق الطلب كمدفوع.";
    confirm('تأكيد القبول', $q, "a:m.okok:$rid", "a:m.r:$rid");
});
route('m.okok', 'money', function ($rid) {
    if (apply_decision($rid, true)) { toast('تم القبول'); }
    panel_dispatch('m.r', [$rid]);
});
route('m.no', 'money', function ($rid) { confirm('تأكيد الرفض', "رفض الطلب #{$rid}؟", "a:m.nook:$rid", "a:m.r:$rid"); });
route('m.nook', 'money', function ($rid) {
    if (apply_decision($rid, false)) { toast('تم الرفض'); }
    panel_dispatch('m.r', [$rid]);
});
route('m.alt', 'money', function ($rid) { ask('m.alt', ['rid' => (int) $rid], 'قبول بمبلغ مختلف', 'أرسل المبلغ الذي وصلك فعلاً بالدولار', "a:m.r:$rid"); });
input('m.alt', 'money', function ($message, $c) {
    $v = trim((string) ($message->text ?? ''));
    if (!is_amount($v) || $v <= 0) { ask_again('أرسل مبلغاً صحيحاً'); return; }
    admin_state_set(Panel::$uid, ['a' => 'm.altwait', 'c' => ['rid' => $c['rid'], 'v' => $v], 'back' => "a:m.r:{$c['rid']}"]);
    confirm('تأكيد', "قبول الإيداع #{$c['rid']} بمبلغ {$v}\$؟", 'a:m.altok', 'a:x');
});
route('m.altok', 'money', function () {
    $st = admin_state(Panel::$uid);
    if (($st['a'] ?? '') !== 'm.altwait') { toast('انتهت صلاحية التأكيد', true); return; }
    admin_state_set(Panel::$uid, null);
    if (apply_decision($st['c']['rid'], true, $st['c']['v'])) { toast('تم القبول'); }
    panel_dispatch('m.r', [$st['c']['rid']]);
});

/* ---------- شحن وخصم مباشر ---------- */
function ask_amount($op, $uid) {
    $u = Panel::$sql->sql_select('users', 'user', $uid);
    ask('m.amount', ['op' => $op, 'uid' => $uid], $op === 'charge' ? 'شحن رصيد' : 'خصم رصيد',
        "المستخدم $uid\nرصيده: " . money_fmt($u['coin']) . "\n\nأرسل المبلغ بالدولار", "a:u.v:$uid");
}
route('m.ask', 'money', function ($op) {
    ask('m.user', ['op' => $op === 'deduct' ? 'deduct' : 'charge'], $op === 'deduct' ? 'خصم رصيد' : 'شحن رصيد', 'أرسل آيدي المستخدم', 'a:m');
});
route('m.charge', 'money', function ($uid) { if (Panel::$sql->sql_select('users', 'user', $uid)) { ask_amount('charge', $uid); } });
route('m.deduct', 'money', function ($uid) { if (Panel::$sql->sql_select('users', 'user', $uid)) { ask_amount('deduct', $uid); } });
input('m.user', 'money', function ($message, $c) {
    $uid = trim((string) ($message->text ?? ''));
    if (!is_user_id($uid) || !Panel::$sql->sql_select('users', 'user', $uid)) { ask_again('لا يوجد مستخدم بهذا الآيدي'); return; }
    ask_amount($c['op'], $uid);
});
input('m.amount', 'money', function ($message, $c) {
    $v = trim((string) ($message->text ?? ''));
    if (!is_amount($v) || $v <= 0) { ask_again('أرسل مبلغاً صحيحاً أكبر من صفر'); return; }
    admin_state_set(Panel::$uid, ['a' => 'm.wait', 'c' => $c + ['v' => $v], 'back' => "a:u.v:{$c['uid']}"]);
    confirm('تأكيد العملية', ($c['op'] === 'charge' ? "شحن $v$ (مع زيادة VIP) إلى " : "خصم $v$ من ") . "المستخدم {$c['uid']}؟", 'a:m.do', 'a:x');
});
route('m.do', 'money', function () {
    $st = admin_state(Panel::$uid);
    if (($st['a'] ?? '') !== 'm.wait') { toast('نُفذت العملية أو انتهت صلاحيتها', true); return; }
    admin_state_set(Panel::$uid, null);
    list('op' => $op, 'uid' => $uid, 'v' => $v) = $st['c'];
    $amount = (float) $v;
    $admin = Panel::$uid;
    if ($op === 'charge') {
        $r = Panel::$sql->transaction(function ($sql) use ($uid, $amount, $admin) { return charge_in_tx($sql, $uid, $amount, "admin:$admin"); });
        if (!$r) { toast('المستخدم غير موجود', true); return; }
        audit(Panel::$sql, $admin, 'شحن رصيد', "$uid · " . money_fmt($amount));
        $detail = notify_charge($r);
        screen('تم شحن الرصيد', "المستخدم $uid\n$detail", nav("a:u.v:$uid"));
    } else {
        $r = Panel::$sql->transaction(function ($sql) use ($uid, $amount, $admin) { return move_balance($sql, $uid, -$amount, 'admin_deduct', "admin:$admin", true); });
        if (!$r) { toast('الرصيد لا يكفي أو المستخدم غير موجود', true); panel_dispatch('u.v', [$uid]); return; }
        audit(Panel::$sql, $admin, 'خصم رصيد', "$uid · " . money_fmt($amount));
        bot('sendMessage', ['chat_id' => $uid, 'text' => "تم خصم $amount$ من رصيدك.\nرصيدك الآن : {$r['after']}$"]);
        screen('تم خصم الرصيد', "المستخدم $uid\nالرصيد الآن: " . money_fmt($r['after']), nav("a:u.v:$uid"));
    }
});

/* ---------- وسائل الدفع ---------- */
function save_methods($m) { cfg_set('methods', (object) $m); }
route('m.pm', 'money', function () {
    $rows = [];
    foreach (methods() as $k => $m) { $rows[] = [btn(($m['active'] ? '🟢 ' : '⚫ ') . $m['name'], "a:m.pmv:$k")]; }
    screen('وسائل الدفع', 'المفعّلة فقط تظهر للعميل. أضف لكل وسيلة رقم الحساب وتعليمات التحويل.',
        array_merge($rows, [[btn('➕ وسيلة جديدة', 'a:m.pmadd')]], nav('a:m')));
});
route('m.pmv', 'money', function ($k) {
    $m = methods()[$k] ?? null;
    if (!$m) { panel_dispatch('m.pm', []); return; }
    screen($m['name'], 'الحالة: ' . on_off($m['active']) . "\n\nتعليمات الدفع:\n" . ($m['details'] !== '' ? $m['details'] : '— لم تُضف بعد'), array_merge([
        [btn('✏️ الاسم', "a:m.pme:name:$k"), btn('✏️ رقم الحساب والتعليمات', "a:m.pme:details:$k")],
        [btn($m['active'] ? '⚫ تعطيل' : '🟢 تفعيل', "a:m.pmt:$k"), btn('🗑 حذف', "a:m.pmdel:$k")],
    ], nav('a:m.pm')));
});
route('m.pmt', 'money', function ($k) {
    $all = methods();
    if (!isset($all[$k])) { return; }
    $all[$k]['active'] = !$all[$k]['active'];
    save_methods($all);
    audit(Panel::$sql, Panel::$uid, 'تغيير وسيلة دفع', $all[$k]['name']);
    toast('تم الحفظ');
    panel_dispatch('m.pmv', [$k]);
});
route('m.pme', 'money', function ($field, $k) {
    if (!isset(methods()[$k]) || !in_array($field, ['name', 'details'], true)) { return; }
    ask('m.pme', ['f' => $field, 'k' => $k], 'تعديل وسيلة الدفع', $field === 'name' ? 'أرسل الاسم الجديد' : 'أرسل رقم الحساب واسم صاحبه وتعليمات التحويل', "a:m.pmv:$k");
});
input('m.pme', 'money', function ($message, $c) {
    $v = trim((string) ($message->text ?? ''));
    $all = methods();
    if ($v === '' || mb_strlen($v) > ($c['f'] === 'name' ? 40 : 800) || !isset($all[$c['k']])) { ask_again('قيمة فارغة أو طويلة'); return; }
    $all[$c['k']][$c['f']] = $v;
    save_methods($all);
    audit(Panel::$sql, Panel::$uid, 'تعديل وسيلة دفع', $all[$c['k']]['name']);
    done('تم الحفظ', "a:m.pmv:{$c['k']}");
});
route('m.pmadd', 'money', function () { ask('m.pmadd', [], 'وسيلة دفع جديدة', 'أرسل اسم الوسيلة (مثال: جيب)', 'a:m.pm'); });
input('m.pmadd', 'money', function ($message) {
    $v = trim((string) ($message->text ?? ''));
    if ($v === '' || mb_strlen($v) > 40) { ask_again('اسم حتى 40 حرفاً'); return; }
    $all = methods();
    $k = 'p' . bin2hex(random_bytes(3));
    $all[$k] = ['name' => $v, 'details' => '', 'active' => true];
    save_methods($all);
    audit(Panel::$sql, Panel::$uid, 'إضافة وسيلة دفع', $v);
    done("أُضيفت «{$v}». أضف رقم الحساب والتعليمات الآن.", "a:m.pmv:$k");
});
route('m.pmdel', 'money', function ($k) {
    $m = methods()[$k] ?? null;
    if ($m) { confirm('حذف وسيلة دفع', "حذف «{$m['name']}»؟", "a:m.pmdelok:$k", "a:m.pmv:$k"); }
});
route('m.pmdelok', 'money', function ($k) {
    $all = methods();
    if (!isset($all[$k])) { return; }
    audit(Panel::$sql, Panel::$uid, 'حذف وسيلة دفع', $all[$k]['name']);
    unset($all[$k]);
    save_methods($all);
    toast('تم الحذف');
    panel_dispatch('m.pm', []);
});
