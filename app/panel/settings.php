<?php
/* إعدادات البوت */

/** حقول نصية قابلة للتعديل: المفتاح => [العنوان، النوع، التلميح] */
function setting_fields() {
    return [
        'name' => ['اسم البوت في الرسائل', 'line', 'مثال: SANAD BAY | سند باي'],
        'slogan' => ['الشعار', 'line', 'سطر قصير يظهر في الترحيب'],
        'start' => ['نص الترحيب', 'long', 'يظهر في /start'],
        'help' => ['نص التعليمات', 'long', 'يظهر في /help'],
        'support_url' => ['رابط الدعم والشحن', 'url', 'مثال: https://t.me/username'],
        'bot_channel_url' => ['رابط قناة البوت', 'url', 'مثال: https://t.me/channel'],
        'orders_channel_url' => ['رابط قناة الطلبات', 'url', 'مثال: https://t.me/channel'],
        'orders_channel_id' => ['معرف قناة الطلبات', 'channel', '@name أو -100… (البوت مشرف فيها)'],
        'channel' => ['قناة الاشتراك الإجباري', 'channel', '@name أو -100… (البوت مشرف فيها)'],
    ];
}
function setting_value($key) {
    if ($key === 'name') { return bot_title(); }
    if ($key === 'slogan') { return bot_slogan(); }
    if (in_array($key, ['support_url', 'bot_channel_url', 'orders_channel_url', 'orders_channel_id'], true)) { return site_url($key); }
    if ($key === 'channel') { return (string) cfg('channel', env('REQUIRED_CHANNEL')); }
    return (string) cfg($key);
}

route('set', 'settings', function () {
    $rows = [
        [btn(cfg('run') === 'stop' ? '▶️ تشغيل البوت' : '⏸ إيقاف البوت', 'a:set.run')],
        [btn(cfg('runchannel') === 'stop' ? '▶️ تفعيل الاشتراك الإجباري' : '⏸ تعطيل الاشتراك الإجباري', 'a:set.sub')],
    ];
    $buttons = [];
    foreach (setting_fields() as $k => $f) { $buttons[] = btn('✏️ ' . $f[0], "a:set.f:$k"); }
    $rows = array_merge($rows, chunk2($buttons), [[btn('🌍 الدول المحظورة', 'a:set.ban')]], nav());
    screen('إعدادات البوت', 'حالة البوت : ' . (cfg('run') === 'stop' ? '⛔ متوقف' : '🟢 يعمل')
        . "\nالاشتراك الإجباري : " . (required_channel() !== '' ? '🟢 ' . required_channel() : '⚫ معطّل'), $rows);
});
route('set.run', 'settings', function () {
    $stop = cfg('run') !== 'stop';
    cfg_set('run', $stop ? 'stop' : 'run');
    audit(Panel::$sql, Panel::$uid, $stop ? 'إيقاف البوت' : 'تشغيل البوت');
    toast($stop ? 'تم إيقاف البوت عن العملاء' : 'تم تشغيل البوت');
    panel_dispatch('set', []);
});
route('set.sub', 'settings', function () {
    $stop = cfg('runchannel') !== 'stop';
    cfg_set('runchannel', $stop ? 'stop' : 'run');
    audit(Panel::$sql, Panel::$uid, $stop ? 'تعطيل الاشتراك الإجباري' : 'تفعيل الاشتراك الإجباري');
    toast(!$stop && required_channel() === '' ? 'فُعّل، لكن لم تُحدد قناة بعد' : 'تم الحفظ', true);
    panel_dispatch('set', []);
});
route('set.f', 'settings', function ($key) {
    $f = setting_fields()[$key] ?? null;
    if (!$f) { return; }
    $v = setting_value($key);
    screen($f[0], "القيمة الحالية:\n" . ($v === '' ? '— (الافتراضي)' : $v), array_merge([
        [btn('✏️ تعديل', "a:set.edit:$key"), btn('♻️ استعادة الافتراضي', "a:set.reset:$key")],
    ], nav('a:set')));
});
route('set.edit', 'settings', function ($key) {
    $f = setting_fields()[$key] ?? null;
    if ($f) { ask('set.value', ['k' => $key], $f[0], "أرسل القيمة الجديدة.\n{$f[2]}", "a:set.f:$key"); }
});
input('set.value', 'settings', function ($message, $c) {
    $f = setting_fields()[$c['k']] ?? null;
    $v = trim((string) ($message->text ?? ''));
    if (!$f || $v === '') { ask_again('أرسل نصاً'); return; }
    if ($f[1] === 'line' && (mb_strlen($v) > 120 || strpos($v, "\n") !== false)) { ask_again('سطر واحد لا يتجاوز 120 حرفاً'); return; }
    if ($f[1] === 'long' && mb_strlen($v) > 3000) { ask_again('النص أطول من 3000 حرف'); return; }
    if ($f[1] === 'url' && !preg_match('#^(https://|tg://)[^\s]+$#i', $v)) { ask_again('الرابط يجب أن يبدأ بـ https://'); return; }
    if ($f[1] === 'channel' && !preg_match('/^(@[A-Za-z0-9_]{4,32}|-100\d{5,})$/', $v)) { ask_again('المعرف بصيغة @name أو -100…'); return; }
    cfg_set($c['k'], $v);
    audit(Panel::$sql, Panel::$uid, 'تعديل إعداد', $f[0]);
    done("تم حفظ: {$f[0]}", "a:set.f:{$c['k']}");
});
route('set.reset', 'settings', function ($key) {
    if (!isset(setting_fields()[$key])) { return; }
    confirm('استعادة الافتراضي', 'مسح القيمة المخصصة لـ«' . setting_fields()[$key][0] . '»؟', "a:set.resetok:$key", "a:set.f:$key");
});
route('set.resetok', 'settings', function ($key) {
    if (!isset(setting_fields()[$key])) { return; }
    cfg_set($key, null);
    audit(Panel::$sql, Panel::$uid, 'استعادة الافتراضي', $key);
    toast('تم');
    panel_dispatch('set.f', [$key]);
});

route('set.ban', 'settings', function () {
    $list = ban_prefixes();
    screen('الدول المحظورة', "يُمنع التحقق للأرقام التي تبدأ بهذه المفاتيح (" . count($list) . "):\n\n" . ($list ? implode('  ', $list) : 'لا شيء'),
        array_merge([[btn('➕ إضافة مفتاح', 'a:set.banadd'), btn('➖ حذف مفتاح', 'a:set.bandel')]], nav('a:set')));
});
route('set.banadd', 'settings', function () { ask('set.ban', ['op' => 'add'], 'إضافة مفتاح دولة', 'أرسل المفتاح مثل ‎+44', 'a:set.ban'); });
route('set.bandel', 'settings', function () { ask('set.ban', ['op' => 'del'], 'حذف مفتاح دولة', 'أرسل المفتاح الذي تريد حذفه مثل ‎+44', 'a:set.ban'); });
input('set.ban', 'settings', function ($message, $c) {
    $v = '+' . ltrim(trim((string) ($message->text ?? '')), '+');
    if (!preg_match('/^\+\d{1,4}$/', $v)) { ask_again('المفتاح أرقام فقط مثل +44'); return; }
    $list = ban_prefixes();
    $list = $c['op'] === 'add' ? array_values(array_unique(array_merge($list, [$v]))) : array_values(array_diff($list, [$v]));
    cfg_set('ban_prefixes', $list);
    audit(Panel::$sql, Panel::$uid, $c['op'] === 'add' ? 'حظر دولة' : 'رفع حظر دولة', $v);
    done('تم تحديث القائمة', 'a:set.ban');
});
