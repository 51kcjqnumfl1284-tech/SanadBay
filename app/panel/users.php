<?php
/* المستخدمون */

function banned_ids() { return data_lines('ban.txt'); }
function set_ban($uid, $ban) {
    data_remove_line('ban.txt', $uid);
    if ($ban) { data_append('ban.txt', $uid); }
}
function set_verified($uid) {
    data_remove_line('is_no.txt', $uid);
    data_remove_line('is_ok.txt', $uid);
    data_append('is_ok.txt', $uid);
}
/** يمحو بيانات العضو. السجل المالي يبقى للمحاسبة ومنع تكرار مكافأة الدعوة */
function delete_user_data($sql, $uid) {
    $ok = $sql->transaction(function ($sql) use ($uid) {
        $u = $sql->query('SELECT coin FROM users WHERE user=? FOR UPDATE', [$uid]);
        if (!$u) { return false; }
        if ($sql->sql_select('order_waiting', 'user', $uid)
            || $sql->query("SELECT id FROM sanad_order_intents WHERE user=? AND status IN ('reserved','unknown')", [$uid])
            || $sql->query("SELECT id FROM sanad_requests WHERE user=? AND status='pending'", [$uid])) { return false; }
        if ((float) $u[0]['coin'] != 0) { move_balance($sql, $uid, -(float) $u[0]['coin'], 'user_deleted', 'admin'); }
        $sql->sql_del('order_done', 'user', $uid);
        $sql->sql_del('users', 'user', $uid);
        $sql->query("UPDATE users SET fromuser='None' WHERE fromuser=?", [$uid]);
        $sql->query("UPDATE sanad_requests SET proof='', file_id='' WHERE user=?", [$uid]);
        $sql->query("UPDATE sanad_order_intents SET link='', caption=NULL WHERE user=?", [$uid]);
        return true;
    });
    if ($ok) {
        foreach (['members.txt', 'is_ok.txt', 'is_no.txt', 'best_users.txt', 'user_one_dollar.txt'] as $f) { data_remove_line($f, $uid); }
        state_put('data.json', (string) $uid, null);
        state_put('cache.json', (string) $uid, null);
    }
    return $ok;
}

route('u', 'users', function ($page = 0) {
    $total = Panel::$sql->sql_readarray_count('users');
    $users = Panel::$sql->query('SELECT user, coin FROM users ORDER BY id DESC');
    list($items, $pg, $at) = pager($users, $page, 8, 'a:u:');
    $banned = banned_ids();
    $rows = [];
    foreach ($items as $u) {
        $rows[] = [btn((in_array($u['user'], $banned) ? '🚫 ' : '👤 ') . "{$u['user']} · " . money_fmt($u['coin']), "a:u.v:{$u['user']}")];
    }
    screen('المستخدمون', "العدد: $total · المحظورون: " . count($banned) . " · صفحة $at\nالأحدث أولاً.",
        array_merge($rows, $pg, [[btn('🔎 بحث بالآيدي', 'a:u.find'), btn('🚫 المحظورون', 'a:u.banned')]], nav()));
});
route('u.banned', 'users', function ($page = 0) {
    list($items, $pg, $at) = pager(banned_ids(), $page, 8, 'a:u.banned:');
    $rows = [];
    foreach ($items as $u) { $rows[] = [btn("🚫 $u", "a:u.v:$u")]; }
    screen('المحظورون', ($items ? "صفحة $at" : 'لا يوجد محظورون'), array_merge($rows, $pg, [[btn('🚫 حظر آيدي', 'a:u.banid')]], nav('a:u')));
});
route('u.find', 'users', function () { ask('u.find', ['op' => 'view'], 'بحث', 'أرسل آيدي المستخدم', 'a:u'); });
route('u.banid', 'users', function () { ask('u.find', ['op' => 'ban'], 'حظر بالآيدي', 'أرسل آيدي المستخدم المراد حظره', 'a:u.banned'); });
input('u.find', 'users', function ($message, $c) {
    $uid = trim((string) ($message->text ?? ''));
    if (!is_user_id($uid)) { ask_again('الآيدي أرقام فقط'); return; }
    if ($c['op'] === 'ban') {
        if (is_admin($uid)) { ask_again('لا يمكن حظر مشرف'); return; }
        set_ban($uid, true);
        audit(Panel::$sql, Panel::$uid, 'حظر', $uid);
        done("تم حظر $uid", 'a:u.banned');
        return;
    }
    if (!Panel::$sql->sql_select('users', 'user', $uid)) { ask_again('لا يوجد مستخدم بهذا الآيدي'); return; }
    admin_state_set(Panel::$uid, null);
    panel_dispatch('u.v', [$uid]);
});

route('u.v', 'users', function ($uid) {
    if (!is_user_id($uid)) { return; }
    $u = Panel::$sql->sql_select('users', 'user', $uid);
    $banned = in_array($uid, banned_ids());
    if (!$u) {
        screen("مستخدم $uid", 'غير مسجل في قاعدة البيانات.' . ($banned ? "\n🚫 محظور" : ''),
            array_merge($banned ? [[btn('✅ فك الحظر', "a:u.unban:$uid")]] : [], nav('a:u')));
        return;
    }
    $chat = bot('getChat', ['chat_id' => $uid])->result ?? null;
    $name = $chat ? trim(($chat->first_name ?? '') . ' ' . ($chat->last_name ?? '')) . (isset($chat->username) ? " @{$chat->username}" : '') : 'غير معروف';
    $done = count(Panel::$sql->sql_select_all('order_done', 'user', $uid));
    $open = count(Panel::$sql->sql_select_all('order_waiting', 'user', $uid));
    $status = $banned ? '🚫 محظور' : (in_array($uid, data_lines('is_no.txt')) ? '❌ مرفوض التحقق' : '🟢 نشط');
    $body = "الاسم: $name\nالآيدي: $uid\nالحالة: $status\n\nالرصيد: " . money_fmt($u['coin']) . "\nالمشحون: " . money_fmt($u['charge'])
        . "\nالمصروف: " . money_fmt($u['spent']) . "\nVIP: " . vip_level($u['charge']) . "\nأرباح الدعوة: " . money_fmt($u['coinfromuser'])
        . "\nدعاه: {$u['fromuser']}\nالطلبات: $done منتهية · $open جارية";
    $rows = [[$banned ? btn('✅ فك الحظر', "a:u.unban:$uid") : btn('🚫 حظر', "a:u.ban:$uid"), btn('✔️ توثيق الحساب', "a:u.pro:$uid")]];
    if (can(Panel::$uid, 'money')) {
        $rows[] = [btn('➕ شحن رصيد', "a:m.charge:$uid"), btn('➖ خصم رصيد', "a:m.deduct:$uid")];
        $rows[] = [btn('📒 حركة الرصيد', "a:u.ledger:$uid")];
    }
    $rows[] = [btn('✉️ مراسلة', "a:u.msg:$uid"), btn('🗑 حذف بياناته', "a:u.del:$uid")];
    screen('ملف المستخدم', $body, array_merge($rows, nav('a:u')));
});
route('u.ban', 'users', function ($uid) {
    if (is_admin($uid)) { toast('لا يمكن حظر مشرف', true); return; }
    confirm('تأكيد الحظر', "حظر المستخدم {$uid}؟", "a:u.banok:$uid", "a:u.v:$uid");
});
route('u.banok', 'users', function ($uid) {
    if (!is_user_id($uid) || is_admin($uid)) { return; }
    set_ban($uid, true);
    audit(Panel::$sql, Panel::$uid, 'حظر', $uid);
    bot('sendMessage', ['chat_id' => $uid, 'text' => 'تم حظرك من البوت']);
    toast('تم الحظر');
    panel_dispatch('u.v', [$uid]);
});
route('u.unban', 'users', function ($uid) {
    if (!is_user_id($uid)) { return; }
    set_ban($uid, false);
    audit(Panel::$sql, Panel::$uid, 'فك الحظر', $uid);
    bot('sendMessage', ['chat_id' => $uid, 'text' => 'تم إلغاء حظرك من البوت']);
    toast('تم فك الحظر');
    panel_dispatch('u.v', [$uid]);
});
route('u.pro', 'users', function ($uid) {
    if (!is_user_id($uid)) { return; }
    set_verified($uid);
    audit(Panel::$sql, Panel::$uid, 'توثيق', $uid);
    bot('sendMessage', ['chat_id' => $uid, 'text' => '✅ تم التحقق من حسابك. أرسل /start للمتابعة']);
    toast('تم التوثيق');
});
route('u.msg', 'users', function ($uid) { ask('u.msg', ['uid' => $uid], 'مراسلة المستخدم', 'أرسل الرسالة (نص أو صورة أو ملف)', "a:u.v:$uid"); });
input('u.msg', 'users', function ($message, $c) {
    $r = bot('copyMessage', ['chat_id' => $c['uid'], 'from_chat_id' => Panel::$chat, 'message_id' => $message->message_id]);
    audit(Panel::$sql, Panel::$uid, 'مراسلة مستخدم', $c['uid']);
    done(!empty($r->ok) ? 'وصلت رسالتك' : 'تعذر الإرسال: ربما أوقف المستخدم البوت', "a:u.v:{$c['uid']}");
});
route('u.ledger', 'money', function ($uid, $page = 0) {
    if (!is_user_id($uid)) { return; }
    $all = Panel::$sql->query('SELECT * FROM sanad_ledger WHERE user=? ORDER BY id DESC', [$uid]);
    list($items, $pg, $at) = pager($all, $page, 10, "a:u.ledger:$uid:");
    $body = $all ? "صفحة $at\n\n" : 'لا توجد حركات';
    foreach ($items as $l) {
        $body .= substr($l['created_at'], 0, 16) . ' · ' . ledger_label($l['reason']) . "\n" . ($l['delta'] > 0 ? '+' : '')
            . money_fmt($l['delta']) . ' ← ' . money_fmt($l['balance_after']) . "\n\n";
    }
    screen("حركة رصيد $uid", $body, array_merge($pg, nav("a:u.v:$uid")));
});
function ledger_label($r) {
    return ['order' => 'طلب', 'order_failed_refund' => 'استرجاع طلب فاشل', 'order_canceled' => 'استرجاع ملغي', 'order_partial' => 'استرجاع جزئي',
        'admin_charge' => 'شحن', 'admin_deduct' => 'خصم إداري', 'transfer_out' => 'تحويل صادر', 'transfer_in' => 'تحويل وارد',
        'invite_bonus' => 'مكافأة دعوة', 'referral_2pct' => 'عمولة إحالة', 'withdraw_hold' => 'سحب', 'withdraw_refund' => 'سحب مرفوض',
        'user_deleted' => 'حذف بيانات'][$r] ?? $r;
}
route('u.del', 'users', function ($uid) {
    if (is_admin($uid)) { toast('لا يمكن حذف مشرف', true); return; }
    confirm('حذف بيانات المستخدم', "حذف ملف المستخدم $uid ورصيده وطلباته المنتهية نهائياً؟\nيبقى السجل المالي للمحاسبة. لا يمكن التراجع إلا من نسخة احتياطية.",
        "a:u.delok:$uid", "a:u.v:$uid");
});
route('u.delok', 'users', function ($uid) {
    if (!is_user_id($uid) || is_admin($uid)) { return; }
    if (!delete_user_data(Panel::$sql, $uid)) { toast('لم يُحذف: له طلبات جارية أو طلب مالي معلق، أو حُذف مسبقاً', true); return; }
    audit(Panel::$sql, Panel::$uid, 'حذف بيانات مستخدم', $uid);
    toast('تم حذف البيانات', true);
    panel_dispatch('u', []);
});
