<?php
/* الأسعار والعمولات */

/** المفتاح => [العنوان، الحد الأقصى، الافتراضي] */
function price_fields() {
    return [
        'invite' => ['مكافأة الدعوة ($)', 1000, 0], 'sel' => ['عمولة التحويل (%)', 100, 0],
        'selmin' => ['أدنى حد للتحويل ($)', 1000000, 0], 'ref_percent' => ['عمولة الإحالة من الشحن (%)', 100, 2],
        'default_margin' => ['نسبة الربح الافتراضية (%)', 10000, 30], 'deposit_min' => ['أدنى إيداع ($)', 1000000, 1],
        'withdraw_min' => ['أدنى سحب ($)', 1000000, 5],
    ];
}

route('pr', 'prices', function () {
    $body = ''; $buttons = [];
    foreach (price_fields() as $k => $f) {
        $body .= "• {$f[0]} : " . cfg($k, $f[2]) . "\n";
        $buttons[] = btn('✏️ ' . $f[0], "a:pr.edit:$k");
    }
    $vip = '';
    foreach (vip_tiers() as $from => $pct) { $vip .= "من {$from}$ ← +{$pct}%\n"; }
    screen('الأسعار والعمولات', $body . "\nمستويات VIP:\n" . ($vip ?: "لا توجد\n"), array_merge(chunk2($buttons), [
        [btn('🏅 مستويات VIP', 'a:pr.vip'), btn('💱 أسعار العملات', 'a:pr.cur')],
        [btn('📈 تطبيق نسبة ربح على كل الخدمات', 'a:pr.all')],
    ], nav()));
});
route('pr.edit', 'prices', function ($k) {
    $f = price_fields()[$k] ?? null;
    if ($f) { ask('pr.value', ['k' => $k], $f[0], 'القيمة الحالية: ' . cfg($k, $f[2]) . "\nأرسل رقماً من 0 إلى {$f[1]}", 'a:pr'); }
});
input('pr.value', 'prices', function ($message, $c) {
    $f = price_fields()[$c['k']] ?? null;
    $v = trim((string) ($message->text ?? ''));
    if (!$f || !is_amount($v) || $v > $f[1]) { ask_again('أرسل رقماً صحيحاً'); return; }
    cfg_set($c['k'], $v);
    audit(Panel::$sql, Panel::$uid, 'تعديل سعر/عمولة', "{$f[0]} = $v");
    done("{$f[0]} = $v", 'a:pr');
});

route('pr.vip', 'prices', function () {
    $body = '';
    foreach (vip_tiers() as $from => $pct) { $body .= "من {$from}$ ← +{$pct}%\n"; }
    screen('مستويات VIP', "إجمالي الشحن ← نسبة الزيادة على كل شحن:\n\n" . ($body ?: 'لا توجد'),
        array_merge([[btn('✏️ تعديل المستويات', 'a:pr.vipedit')]], nav('a:pr')));
});
route('pr.vipedit', 'prices', function () {
    ask('pr.vip', [], 'تعديل مستويات VIP', "أرسل كل مستوى في سطر بصيغة: الحد:النسبة\n\n100:1\n300:3\n500:5\n\nأرسل 0 لإلغاء المستويات.", 'a:pr.vip');
});
input('pr.vip', 'prices', function ($message) {
    $v = trim((string) ($message->text ?? ''));
    $tiers = [];
    if ($v !== '0') {
        foreach (preg_split('/\s*\n\s*/', $v) as $line) {
            if (!preg_match('/^(\d{1,7})\s*:\s*(\d{1,2})$/', $line, $m)) { ask_again('صيغة غير صحيحة: ' . short($line)); return; }
            $tiers[(int) $m[1]] = (int) $m[2];
        }
    }
    cfg_set('vip', (object) $tiers);
    audit(Panel::$sql, Panel::$uid, 'تعديل مستويات VIP', str_replace("\n", ' | ', $v));
    done('تم حفظ المستويات', 'a:pr.vip');
});

route('pr.cur', 'prices', function () {
    $body = "كم تساوي 1$ بكل عملة (للعرض للعميل):\n\n"; $buttons = [];
    foreach (CURRENCIES as $code => $c) {
        list($rate, $name) = currency($code);
        $body .= "• $name : $rate\n";
        if ($code !== 'usd') { $buttons[] = btn("✏️ $name", "a:pr.curedit:$code"); }
    }
    screen('أسعار العملات', $body, array_merge(chunk2($buttons), nav('a:pr')));
});
route('pr.curedit', 'prices', function ($code) {
    if (!isset(CURRENCIES[$code]) || $code === 'usd') { return; }
    ask('pr.cur', ['k' => $code], currency($code)[1], 'السعر الحالي: ' . currency($code)[0] . "\nأرسل قيمة 1$ بهذه العملة", 'a:pr.cur');
});
input('pr.cur', 'prices', function ($message, $c) {
    $v = trim((string) ($message->text ?? ''));
    if (!is_amount($v) || $v <= 0) { ask_again('أرسل رقماً أكبر من صفر'); return; }
    $rates = cfg('rates', []);
    $rates[$c['k']] = (float) $v;
    cfg_set('rates', $rates);
    audit(Panel::$sql, Panel::$uid, 'تعديل سعر صرف', currency($c['k'])[1] . " = $v");
    done('تم حفظ سعر الصرف', 'a:pr.cur');
});

route('pr.all', 'prices', function () {
    ask('pr.all', [], 'نسبة ربح لكل الخدمات', 'أرسل النسبة المئوية. ستُطبق على كل الخدمات بعد التأكيد.', 'a:pr');
});
input('pr.all', 'prices', function ($message) {
    $v = trim((string) ($message->text ?? ''));
    if (!is_amount($v) || $v > 10000) { ask_again('أرسل نسبة صحيحة'); return; }
    admin_state_set(Panel::$uid, ['a' => 'pr.allwait', 'c' => ['v' => $v], 'back' => 'a:pr']);
    confirm('تأكيد', "تطبيق نسبة ربح $v% على كل الخدمات وإلغاء الأسعار الثابتة؟", 'a:pr.allok', 'a:x');
});
route('pr.allok', 'prices', function () {
    $st = admin_state(Panel::$uid);
    if (($st['a'] ?? '') !== 'pr.allwait') { toast('انتهت صلاحية التأكيد', true); return; }
    admin_state_set(Panel::$uid, null);
    Panel::$sql->query('UPDATE serv SET precent=?', [$st['c']['v']]);
    cfg_set('fixed', null);
    audit(Panel::$sql, Panel::$uid, 'نسبة ربح لكل الخدمات', $st['c']['v'] . '%');
    toast('تم التطبيق على كل الخدمات', true);
    panel_dispatch('pr', []);
});
