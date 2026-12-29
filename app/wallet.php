<?php
/** SANAD BAY - شاشات العميل للإيداع والسحب. الأزرار "w:..." والحالة في data.json */
require_once __DIR__ . '/money.php';

function wallet_reply($chat, $mid, $text, array $rows) {
    $d = ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => true, 'reply_markup' => json_encode(['inline_keyboard' => $rows])];
    if ($mid) { bot('editmessagetext', $d + ['message_id' => $mid]); } else { bot('sendMessage', $d); }
}
function wallet_cancel() { return [[['text' => '✖️ إلغاء ورجوع', 'callback_data' => 'back2']]]; }
function deposit_min() { return (float) cfg('deposit_min', 1); }
function withdraw_min() { return (float) cfg('withdraw_min', 5); }

/** شاشة «شحن الرصيد» */
function deposit_screen($uid, $chat, $mid) {
    $support = site_url('support_url');
    $methods = active_methods();
    $inbot = cfg('deposit_on') !== 'off' && $methods;
    $rows = [];
    if ($inbot) {
        foreach ($methods as $k => $m) { $rows[] = [['text' => '✅︙' . $m['name'], 'callback_data' => "w:m:$k"]]; }
        $text = "💰 شحن الرصيد\n\n1) اختر وسيلة الدفع\n2) حوّل المبلغ\n3) أرسل إثبات الدفع هنا\n\nبعد المراجعة يُضاف الرصيد ويصلك إشعار.\nآيدي حسابك : $uid";
    } else {
        foreach ($methods as $m) { $rows[] = [['text' => '✅︙' . $m['name'], 'url' => $support]]; }
        $text = $support === '' ? "💰 شحن الرصيد\n\nالشحن غير متاح حالياً، وسيتم تفعيله قريباً."
            : "💰 شحن الرصيد\n\nالشحن يدوي عبر الإدارة:\n1) تواصل معنا واتفق على وسيلة الدفع\n2) أرسل إثبات الدفع وآيدي حسابك : $uid\n3) بعد المراجعة يُضاف الرصيد ويصلك إشعار";
    }
    $rows[] = [['text' => "👨‍💻︙تواصل مع الإدارة", 'url' => $support]];
    $rows[] = [['text' => 'إلغاء ورجوع', 'callback_data' => 'back2']];
    wallet_reply($chat, $mid, $text, $rows);
}

function wallet_callback($sql, $uid, $chat, $mid, array $parts) {
    $step = $parts[1] ?? '';
    if ($step === 'm') {
        $m = active_methods()[$parts[2] ?? ''] ?? null;
        if (!$m || cfg('deposit_on') === 'off') { deposit_screen($uid, $chat, $mid); return; }
        state_put('data.json', (string) $uid, ['data' => 'w_dep_amount', 'method' => $m['name']]);
        wallet_reply($chat, $mid, "💳 {$m['name']}\n\n" . ($m['details'] !== '' ? $m['details'] : 'اطلب رقم الحساب من الإدارة.')
            . "\n\nبعد التحويل أرسل المبلغ بالدولار (أدنى إيداع " . deposit_min() . '$)', wallet_cancel());
    } elseif ($step === 'wd') {
        if (cfg('withdraw_on') !== 'on') { wallet_reply($chat, $mid, 'السحب غير متاح حالياً.', wallet_cancel()); return; }
        if ($sql->query("SELECT id FROM sanad_requests WHERE user=? AND type='withdraw' AND status='pending'", [$uid])) {
            wallet_reply($chat, $mid, '⏳ لديك طلب سحب قيد المراجعة.', wallet_cancel());
            return;
        }
        $coin = (float) ($sql->sql_select('users', 'user', $uid)['coin'] ?? 0);
        state_put('data.json', (string) $uid, ['data' => 'w_wd_amount']);
        wallet_reply($chat, $mid, "📤 سحب الرصيد\n\nرصيدك : $coin$\nأدنى سحب : " . withdraw_min() . "$\n\nأرسل المبلغ بالدولار", wallet_cancel());
    } elseif ($step === 'ok') {
        $st = data_json('data.json', true)[(string) $uid] ?? [];
        if (($st['data'] ?? '') !== 'w_wd_confirm' || cfg('withdraw_on') !== 'on') { wallet_reply($chat, $mid, 'انتهى هذا الطلب، ابدأ من جديد.', wallet_cancel()); return; }
        state_put('data.json', (string) $uid, null);
        $rid = create_withdraw($sql, $uid, (float) $st['amount'], $st['dest']);
        if (!$rid) { wallet_reply($chat, $mid, '❌ تعذر الطلب: الرصيد لا يكفي أو لديك طلب معلق.', wallet_cancel()); return; }
        wallet_reply($chat, $mid, "✅ استلمنا طلب السحب #$rid بمبلغ {$st['amount']}$\nحُجز المبلغ حتى تراجعه الإدارة.", wallet_cancel());
        notify_request($sql, $rid);
    }
}

/** يعيد true إذا كانت الرسالة خطوة إيداع أو سحب */
function wallet_message($sql, $uid, $chat, $message) {
    $st = data_json('data.json', true)[(string) $uid] ?? [];
    $step = $st['data'] ?? '';
    if (strpos($step, 'w_') !== 0) { return false; }
    $text = trim((string) ($message->text ?? ''));
    if ($text !== '' && $text[0] === '/') { return false; }
    $say = function ($t, $rows = null) use ($chat) { wallet_reply($chat, null, $t, $rows ?? wallet_cancel()); };
    if ($step === 'w_dep_amount') {
        if (!is_amount($text) || $text < deposit_min()) { $say('❌ أرسل مبلغاً صحيحاً لا يقل عن ' . deposit_min() . '$'); return true; }
        state_put('data.json', (string) $uid, ['data' => 'w_dep_proof', 'amount' => $text] + $st);
        $say('🧾 أرسل الآن إثبات الدفع: صورة الإيصال، أو رقم العملية كتابةً');
    } elseif ($step === 'w_dep_proof') {
        $photos = $message->photo ?? null;
        $file = $photos ? end($photos)->file_id : ($message->document->file_id ?? '');
        $proof = mb_substr($text !== '' ? $text : (string) ($message->caption ?? ''), 0, 300);
        if ($file === '' && $proof === '') { $say('❌ أرسل صورة الإيصال أو رقم العملية'); return true; }
        state_put('data.json', (string) $uid, null);
        if (count($sql->query("SELECT id FROM sanad_requests WHERE user=? AND type='deposit' AND status='pending'", [$uid])) >= 3) {
            $say('⏳ لديك 3 طلبات قيد المراجعة. انتظر معالجتها.');
            return true;
        }
        $rid = create_deposit($sql, $uid, (float) $st['amount'], $st['method'], $proof, $file);
        $say("✅ استلمنا طلب الإيداع #$rid بمبلغ {$st['amount']}$\nسيصلك إشعار بعد المراجعة.");
        notify_request($sql, $rid);
    } elseif ($step === 'w_wd_amount') {
        $coin = (float) ($sql->sql_select('users', 'user', $uid)['coin'] ?? 0);
        if (!is_amount($text) || $text < withdraw_min() || $text > $coin) { $say('❌ المبلغ يجب أن يكون بين ' . withdraw_min() . "$ و$coin$"); return true; }
        state_put('data.json', (string) $uid, ['data' => 'w_wd_dest', 'amount' => $text]);
        $say('أرسل وسيلة الاستلام ورقم الحساب واسم صاحبه في رسالة واحدة');
    } else {
        if ($text === '' || mb_strlen($text) > 300) { $say('❌ أرسل بيانات الاستلام نصاً (حتى 300 حرف)'); return true; }
        state_put('data.json', (string) $uid, ['data' => 'w_wd_confirm', 'amount' => $st['amount'], 'dest' => $text]);
        $say("تأكيد طلب السحب:\nالمبلغ : {$st['amount']}$\nإلى : $text", [[['text' => '✅ تأكيد', 'callback_data' => 'w:ok'], ['text' => '✖️ إلغاء', 'callback_data' => 'back2']]]);
    }
    return true;
}

function notify_request($sql, $rid) {
    $r = $sql->sql_select('sanad_requests', 'id', $rid);
    $dep = $r['type'] === 'deposit';
    $text = ($dep ? "📥 طلب إيداع #$rid" : "📤 طلب سحب #$rid") . "\nالمستخدم : {$r['user']}\nالمبلغ : " . (float) $r['amount'] . '$'
        . ($dep ? "\nالوسيلة : {$r['method']}\nالإثبات : " . ($r['proof'] !== '' ? $r['proof'] : 'صورة') : "\nإلى : {$r['proof']}");
    foreach (admins_with('money') as $a) {
        bot('sendMessage', ['chat_id' => $a, 'text' => $text, 'reply_markup' => json_encode(['inline_keyboard' => [[['text' => '🔍 مراجعة الطلب', 'callback_data' => "a:m.r:$rid"]]]])]);
    }
}
