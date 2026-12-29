<?php
/* الطلبات */
require_once __DIR__ . '/../providers.php';

const ORDER_KINDS = ['unknown' => '⚠️ تحتاج مراجعة', 'waiting' => '⏳ جارية', 'done' => '🗂 منتهية'];
function orders_of($kind) {
    if ($kind === 'unknown') { return Panel::$sql->query("SELECT * FROM sanad_order_intents WHERE status='unknown' ORDER BY id"); }
    return Panel::$sql->query('SELECT * FROM ' . ($kind === 'done' ? 'order_done' : 'order_waiting') . ' ORDER BY id DESC');
}
route('o', 'orders', function () {
    $rows = []; $body = '';
    foreach (ORDER_KINDS as $k => $label) {
        $n = count(orders_of($k));
        $body .= "$label : $n\n";
        $rows[] = [btn("$label ($n)", "a:o.list:$k")];
    }
    screen('الطلبات', $body, array_merge($rows, [[btn('🔎 طلبات مستخدم', 'a:o.find')]], nav()));
});
function order_button($kind, $o) {
    $price = money_fmt($o['price']);
    if ($kind === 'unknown') { return btn("#{$o['id']} · {$o['user']} · $price", "a:o.v:unknown:{$o['id']}"); }
    $state = $kind === 'done' ? (['Completed' => '✅', 'Canceled' => '❌', 'Partial' => '☑️'][$o['type']] ?? '•') : '⏳';
    return btn("$state {$o['order_id']} · {$o['user']} · $price", "a:o.v:$kind:{$o['id']}");
}
route('o.list', 'orders', function ($kind, $page = 0) {
    if (!isset(ORDER_KINDS[$kind])) { return; }
    $all = orders_of($kind);
    list($items, $pg, $at) = pager($all, $page, 8, "a:o.list:$kind:");
    $rows = [];
    foreach ($items as $o) { $rows[] = [order_button($kind, $o)]; }
    screen(ORDER_KINDS[$kind], $all ? "صفحة $at" : 'لا توجد طلبات', array_merge($rows, $pg, nav('a:o')));
});
route('o.find', 'orders', function () { ask('o.find', [], 'طلبات مستخدم', 'أرسل آيدي المستخدم', 'a:o'); });
input('o.find', 'orders', function ($message) {
    $uid = trim((string) ($message->text ?? ''));
    if (!is_user_id($uid)) { ask_again('الآيدي أرقام فقط'); return; }
    admin_state_set(Panel::$uid, null);
    $rows = [];
    foreach (['waiting', 'done'] as $k) {
        $table = $k === 'done' ? 'order_done' : 'order_waiting';
        foreach (Panel::$sql->query("SELECT * FROM $table WHERE user=? ORDER BY id DESC LIMIT 8", [$uid]) as $o) { $rows[] = [order_button($k, $o)]; }
    }
    screen("طلبات $uid", $rows ? 'أحدث الطلبات' : 'لا توجد طلبات', array_merge($rows, nav('a:o')));
});
function order_row($kind, $oid) {
    $table = ['unknown' => 'sanad_order_intents', 'waiting' => 'order_waiting', 'done' => 'order_done'][$kind] ?? null;
    return $table ? Panel::$sql->sql_select($table, 'id', (int) $oid) : false;
}
route('o.v', 'orders', function ($kind, $oid) {
    $o = order_row($kind, $oid);
    if (!$o) { toast('الطلب لم يعد موجوداً في هذه القائمة', true); panel_dispatch('o', []); return; }
    $p = provider($o['api']);
    $source = $p ? $p->name() : "مصدر {$o['api']}";
    $rows = [];
    if ($kind === 'unknown') {
        $body = "المستخدم: {$o['user']}\nالمصدر: $source\nالخدمة: {$o['serv_num']}\nالكمية: {$o['quantity']}\nالسعر: " . money_fmt($o['price'])
            . "\nالرابط: {$o['link']}\nالحالة: {$o['status']}\n\nافحص لوحة المصدر أولاً: إن وجدت الطلب فسجّل رقمه، وإلا أرجع المبلغ.";
        if ($o['status'] === 'unknown') { $rows[] = [btn('✔️ نُفذ: تسجيل رقمه', "a:o.placed:$oid"), btn('↩️ استرجاع المبلغ', "a:o.refund:$oid")]; }
    } else {
        $body = "المستخدم: {$o['user']}\nالمصدر: $source\nرقم الطلب لدى المصدر: {$o['order_id']}\nالكمية: {$o['num_order']}\nالسعر: " . money_fmt($o['price']);
        if ($kind === 'waiting') {
            $body .= "\nالرابط: {$o['link']}";
            $rows[] = [btn('🔄 فحص الحالة الآن', "a:o.check:$oid")];
            $rows[] = [btn('❌ إلغاء وإرجاع', "a:o.close:Canceled:$oid"), btn('✅ اعتباره مكتملاً', "a:o.close:Completed:$oid")];
        } else {
            $body .= "\nالحالة: {$o['type']}\nالمتبقي: {$o['remains']}";
        }
    }
    $rows[] = [btn('👤 ملف المستخدم', "a:u.v:{$o['user']}")];
    screen('تفاصيل الطلب', $body, array_merge($rows, nav("a:o.list:$kind")));
});

/** يغلق الطلب مرة واحدة ويبلغ العميل */
function finish_order($o, $state, $remains) {
    $closed = close_order(Panel::$sql, $o['api'], $o['order_id'], $state, $remains);
    if ($closed) { bot('sendMessage', ['chat_id' => $closed['user'], 'text' => $closed['final_caption'], 'disable_web_page_preview' => true]); }
    return $closed;
}
route('o.check', 'orders', function ($oid) {
    $o = order_row('waiting', $oid);
    if (!$o) { toast('الطلب أُغلق مسبقاً', true); return; }
    $p = provider($o['api']);
    $s = $p ? $p->status($o['order_id']) : null;
    $state = is_object($s) ? (string) ($s->status ?? '') : '';
    if ($state === 'Cancelled') { $state = 'Canceled'; }
    if (!in_array($state, ['Completed', 'Canceled', 'Partial'], true) || ($state === 'Partial' && !is_numeric($s->remains ?? null))) {
        toast($state === '' ? 'تعذر الحصول على الحالة من المصدر' : "الحالة لدى المصدر: $state", true);
        return;
    }
    if (finish_order($o, $state, $s->remains ?? 0)) {
        audit(Panel::$sql, Panel::$uid, 'إغلاق طلب حسب المصدر', "{$o['order_id']} · $state");
        toast("أُغلق الطلب: $state", true);
    }
    panel_dispatch('o.list', ['waiting']);
});
route('o.close', 'orders', function ($state, $oid) {
    $o = order_row('waiting', $oid);
    if (!$o || !in_array($state, ['Canceled', 'Completed'], true)) { return; }
    confirm('تأكيد', $state === 'Canceled' ? "إلغاء الطلب {$o['order_id']} وإرجاع " . money_fmt($o['price']) . " للمستخدم؟\nلا يلغيه لدى المصدر."
        : "اعتبار الطلب {$o['order_id']} مكتملاً دون استرجاع؟", "a:o.closeok:$state:$oid", "a:o.v:waiting:$oid");
});
route('o.closeok', 'orders', function ($state, $oid) {
    $o = order_row('waiting', $oid);
    if (!$o || !in_array($state, ['Canceled', 'Completed'], true) || !finish_order($o, $state, 0)) { toast('الطلب أُغلق مسبقاً', true); }
    else { audit(Panel::$sql, Panel::$uid, $state === 'Canceled' ? 'إلغاء طلب' : 'إكمال طلب', $o['order_id']); toast('تم'); }
    panel_dispatch('o.list', ['waiting']);
});

function refund_intent($iid) {
    $row = Panel::$sql->sql_select('sanad_order_intents', 'id', (int) $iid);
    if (!$row || $row['status'] !== 'unknown' || !release_order(Panel::$sql, $row['id'], 'unknown', 'refunded by admin ' . Panel::$uid)) { return false; }
    audit(Panel::$sql, Panel::$uid, 'استرجاع طلب غير مؤكد', "#$iid");
    bot('sendMessage', ['chat_id' => $row['user'], 'text' => 'تمت إعادة ' . (float) $row['price'] . '$ إلى رصيدك لتعذر تنفيذ طلبك.']);
    return true;
}
function place_intent($iid, $order_id) {
    $row = Panel::$sql->sql_select('sanad_order_intents', 'id', (int) $iid);
    if (!$row || $row['status'] !== 'unknown' || !ctype_digit($order_id)
        || Panel::$sql->query('SELECT 1 FROM order_waiting WHERE api=? AND order_id=? UNION ALL SELECT 1 FROM order_done WHERE api=? AND order_id=?', [$row['api'], $order_id, $row['api'], $order_id])) {
        return false;
    }
    record_placed(Panel::$sql, $row['id'], ['user' => $row['user'], 'caption' => (string) $row['caption'], 'ms_user' => 0, 'ms_channel' => 0,
        'order_id' => $order_id, 'api' => $row['api'], 'price' => $row['price'], 'num_order' => $row['quantity'], 'link' => $row['link']]);
    audit(Panel::$sql, Panel::$uid, 'تسجيل طلب غير مؤكد', "#$iid → $order_id");
    return true;
}
route('o.refund', 'orders', function ($iid) { confirm('تأكيد الاسترجاع', "إرجاع مبلغ الطلب #$iid للمستخدم؟", "a:o.refundok:$iid", "a:o.v:unknown:$iid"); });
route('o.refundok', 'orders', function ($iid) {
    toast(refund_intent($iid) ? 'تم الاسترجاع' : 'عولج هذا الطلب مسبقاً', true);
    panel_dispatch('o.list', ['unknown']);
});
route('o.placed', 'orders', function ($iid) { ask('o.placed', ['iid' => (int) $iid], 'رقم الطلب لدى المصدر', 'أرسل رقم الطلب كما يظهر في لوحة المصدر', "a:o.v:unknown:$iid"); });
input('o.placed', 'orders', function ($message, $c) {
    if (!place_intent($c['iid'], trim((string) ($message->text ?? '')))) { ask_again('الرقم غير صالح أو مستخدم، أو الطلب عولج'); return; }
    done('سُجل الطلب وسيُتابع تلقائياً', 'a:o.list:waiting');
});
