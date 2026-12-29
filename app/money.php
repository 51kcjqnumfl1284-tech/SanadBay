<?php
/** SANAD BAY - الشحن وطلبات الإيداع والسحب. كل تغيير رصيد عبر move_balance داخل معاملة */
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/orders.php';

/** شحن مع زيادة VIP وعمولة الإحالة. يعيد false إن لم يوجد العضو. يجب أن يُستدعى داخل معاملة */
function charge_in_tx($sql, $uid, $amount, $ref) {
    $us = $sql->query('SELECT * FROM users WHERE user=? FOR UPDATE', [$uid]);
    if (!$us) { return false; }
    $charge = (float) $us[0]['charge'];
    $vip = vip_level($charge);
    $bonus = round($amount * $vip / 100, 8);
    $bal = move_balance($sql, $uid, $amount + $bonus, 'admin_charge', $ref);
    $sql->sql_edit('users', 'charge', $charge + $amount, 'user', $uid);
    $from = null;
    $commission = round($amount * referral_percent() / 100, 8);
    $referrer = (string) $us[0]['fromuser'];
    if ($commission > 0 && is_user_id($referrer) && move_balance($sql, $referrer, $commission, 'referral_2pct', "invitee:$uid") !== false) {
        $sql->query('UPDATE users SET coinfromuser=ROUND(coinfromuser+?, 8) WHERE user=?', [$commission, $referrer]);
        $from = $referrer;
    }
    return ['uid' => (string) $uid, 'amount' => $amount, 'after' => $bal['after'], 'vip' => $vip, 'bonus' => $bonus,
        'vip_after' => vip_level($charge + $amount), 'from' => $from, 'commission' => $commission];
}

/** رسائل ما بعد الشحن. تعيد ملخصاً للمدير */
function notify_charge($r) {
    $uid = $r['uid'];
    if ($r['from']) {
        bot('sendMessage', ['chat_id' => $r['from'], 'text' => "🎁 شحن عضو دعوته رصيده، وأضيفت لك عمولة " . referral_percent() . "% : {$r['commission']}$"]);
    }
    $total = $r['amount'] + $r['bonus'];
    $detail = "الرصيد المضاف : {$r['amount']}$\nمستوى الحساب : VIP{$r['vip']} (+{$r['vip']}%)\nالزيادة : {$r['bonus']}$\nالإجمالي المضاف : $total$\nالرصيد الآن : {$r['after']}$";
    bot('sendMessage', ['chat_id' => $uid, 'text' => "✅ تم شحن رصيدك\n\n$detail"]);
    if (!in_array($uid, data_lines('best_users.txt'))) {
        data_append('best_users.txt', $uid);
        bot('sendMessage', ['chat_id' => $uid, 'text' => "🏅 تهانينا، أصبحت من عملائنا المميزين."]);
    }
    if ($r['vip'] != $r['vip_after'] && $r['vip_after'] != 0) {
        bot('sendMessage', ['chat_id' => $uid, 'text' => "🎉 تمت ترقية حسابك إلى VIP{$r['vip_after']}\nستحصل على {$r['vip_after']}% إضافية مع كل شحن."]);
    }
    return $detail;
}

/**
 * طلب سحب: يُحجز المبلغ فوراً حتى لا يُصرف مرتين.
 * @return int|false رقم الطلب
 */
function create_withdraw($sql, $uid, $amount, $destination) {
    return $sql->transaction(function ($sql) use ($uid, $amount, $destination) {
        if ($sql->query("SELECT id FROM sanad_requests WHERE user=? AND type='withdraw' AND status='pending'", [$uid])) { return false; }
        if (move_balance($sql, $uid, -$amount, 'withdraw_hold', 'withdraw', true) === false) { return false; }
        $sql->sql_write('sanad_requests', ['type' => 'withdraw', 'user' => $uid, 'amount' => $amount, 'method' => '',
            'proof' => $destination, 'status' => 'pending']);
        return $sql->insert_id();
    });
}
function create_deposit($sql, $uid, $amount, $method, $proof, $file_id) {
    $sql->sql_write('sanad_requests', ['type' => 'deposit', 'user' => $uid, 'amount' => $amount, 'method' => $method,
        'proof' => $proof, 'file_id' => $file_id, 'status' => 'pending']);
    return $sql->insert_id();
}

/** قبول أو رفض مرة واحدة فقط. $amount يسمح بتعديل مبلغ الإيداع عند القبول */
function decide_request($sql, $rid, $approve, $admin, $amount = null) {
    return $sql->transaction(function ($sql) use ($rid, $approve, $admin, $amount) {
        $rows = $sql->query('SELECT * FROM sanad_requests WHERE id=? FOR UPDATE', [$rid]);
        if (!$rows || $rows[0]['status'] !== 'pending') { return false; }
        $r = $rows[0];
        $value = $amount !== null && $r['type'] === 'deposit' ? (float) $amount : (float) $r['amount'];
        $charge = null;
        if ($r['type'] === 'deposit' && $approve) {
            $charge = charge_in_tx($sql, $r['user'], $value, "request:$rid");
            if ($charge === false) { return false; }
        }
        if ($r['type'] === 'withdraw' && !$approve) {
            if (move_balance($sql, $r['user'], $value, 'withdraw_refund', "request:$rid") === false) { return false; }
        }
        $sql->query('UPDATE sanad_requests SET status=?, amount=?, admin=? WHERE id=?',
            [$approve ? 'approved' : 'rejected', $value, (string) $admin, $rid]);
        return ['charge' => $charge, 'amount' => $value] + $r;
    });
}
