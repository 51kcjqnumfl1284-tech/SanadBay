<?php
/* المواقع ومصادر الخدمات (واجهة SMM API v2) */
require_once __DIR__ . '/../providers.php';

function provider_usage($n) {
    return [count(Panel::$sql->sql_select_all('serv', 'api', $n)),
        count(Panel::$sql->sql_select_all('order_waiting', 'api', $n))
        + count(Panel::$sql->query("SELECT id FROM sanad_order_intents WHERE api=? AND status IN ('reserved','unknown')", [$n]))];
}
/** https وعنوان عام فقط */
function safe_api_url($url) {
    if (strlen($url) > 300 || !filter_var($url, FILTER_VALIDATE_URL)) { return false; }
    if (is_testing()) { return true; }
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (stripos($url, 'https://') !== 0 || $host === '' || $host === 'localhost' || substr($host, -9) === '.internal') { return false; }
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    return !filter_var($ip, FILTER_VALIDATE_IP) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

route('pv', 'providers', function () {
    $rows = [];
    foreach (provider_list() as $n => $p) {
        $state = !$p->active() ? '⚫' : ($p->configured() ? '🟢' : '🔑');
        $rows[] = [btn("$state " . $p->name(), "a:pv.v:$n")];
    }
    screen('المواقع والمصادر', "🟢 جاهز · 🔑 يحتاج مفتاحاً · ⚫ معطّل\nكل مصدر هو موقع خدمات يوفر واجهة API (الإصدار v2).",
        array_merge($rows, [[btn('➕ إضافة موقع', 'a:pv.add')]], nav()));
});
route('pv.v', 'providers', function ($n) {
    $p = provider($n);
    if (!$p) { panel_dispatch('pv', []); return; }
    list($services, $open) = provider_usage($n);
    $key = $p->api_key === '' ? 'غير مضبوط' : '••••' . substr($p->api_key, -4);
    screen($p->name(), 'الحالة: ' . on_off($p->active()) . "\nالرابط: {$p->api_url}\nالمفتاح: $key\nالخدمات المرتبطة: $services\nطلبات جارية: $open", array_merge([
        [btn('✏️ الاسم', "a:pv.e:name:$n"), btn('✏️ الرابط', "a:pv.e:url:$n")],
        [btn('🔑 المفتاح', "a:pv.e:key:$n"), btn('🧪 فحص الاتصال والرصيد', "a:pv.test:$n")],
        [btn($p->active() ? '⚫ تعطيل' : '🟢 تفعيل', "a:pv.t:$n"), btn('🗑 حذف', "a:pv.del:$n")],
    ], nav('a:pv')));
});

function check_provider_field($field, $v) {
    if ($field === 'name' && ($v === '' || mb_strlen($v) > 40 || strpos($v, "\n") !== false)) { return 'اسم من سطر واحد حتى 40 حرفاً'; }
    if ($field === 'url' && !safe_api_url($v)) { return 'رابط https عام مثل https://site.com/api/v2'; }
    if ($field === 'key' && !preg_match('/^[^\s]{8,200}$/', $v)) { return 'المفتاح من 8 أحرف على الأقل دون مسافات'; }
    return null;
}
/** المفتاح لا يبقى ظاهراً في المحادثة */
function hide_secret_message($message) { bot('deleteMessage', ['chat_id' => Panel::$chat, 'message_id' => $message->message_id]); }

route('pv.e', 'providers', function ($field, $n) {
    $labels = ['name' => 'الاسم', 'url' => 'رابط API', 'key' => 'مفتاح API'];
    if (!isset($labels[$field]) || !provider($n)) { return; }
    ask('pv.value', ['f' => $field, 'n' => $n], $labels[$field], 'أرسل القيمة الجديدة.' . ($field === 'key' ? "\nسأحذف رسالتك فور حفظ المفتاح." : ''), "a:pv.v:$n");
});
input('pv.value', 'providers', function ($message, $c) {
    $v = trim((string) ($message->text ?? ''));
    if ($c['f'] === 'key') { hide_secret_message($message); }
    if ($err = check_provider_field($c['f'], $v)) { ask_again($err); return; }
    if (!provider($c['n'])) { done('المصدر لم يعد موجوداً', 'a:pv'); return; }
    provider_save($c['n'], [$c['f'] => $v]);
    audit(Panel::$sql, Panel::$uid, 'تعديل مصدر', provider($c['n'])->name() . " ({$c['f']})");
    done('تم الحفظ', "a:pv.v:{$c['n']}");
});

route('pv.add', 'providers', function () { ask('pv.new', [], 'موقع جديد', 'أرسل اسماً للموقع', 'a:pv'); });
input('pv.new', 'providers', function ($message, $c, $st) {
    $v = trim((string) ($message->text ?? ''));
    $step = !isset($c['name']) ? 'name' : (!isset($c['url']) ? 'url' : 'key');
    if ($step === 'key') { hide_secret_message($message); }
    if ($err = check_provider_field($step, $v)) { ask_again($err); return; }
    $c[$step] = $v;
    if ($step === 'name') { ask('pv.new', $c, 'رابط API', "أرسل رابط API، مثل:\nhttps://site.com/api/v2", 'a:pv'); return; }
    if ($step === 'url') { ask('pv.new', $c, 'مفتاح API', "أرسل مفتاح API من حسابك في الموقع.\nسأحذف رسالتك فور حفظه.", 'a:pv'); return; }
    $n = max(array_merge([6], array_keys(providers_conf()))) + 1;
    if ($n > 99) { done('بلغت الحد الأقصى للمواقع', 'a:pv'); return; }
    provider_save($n, $c);
    audit(Panel::$sql, Panel::$uid, 'إضافة مصدر', $c['name']);
    done("أُضيف «{$c['name']}». اضغط فحص الاتصال للتأكد منه.", "a:pv.v:$n");
});

route('pv.test', 'providers', function ($n) {
    $p = provider($n);
    if (!$p) { return; }
    if (!$p->configured()) { toast('أضف المفتاح أولاً', true); return; }
    $b = $p->balance();
    toast(isset($b->balance) ? "✅ الاتصال ناجح\nالرصيد: {$b->balance} " . ($b->currency ?? '$')
        : '❌ فشل الاتصال: ' . (isset($b->error) && is_string($b->error) ? $b->error : 'لا استجابة صالحة'), true);
});
route('pv.t', 'providers', function ($n) {
    $p = provider($n);
    if (!$p) { return; }
    $active = !$p->active();
    provider_save($n, ['active' => $active]);
    audit(Panel::$sql, Panel::$uid, $active ? 'تفعيل مصدر' : 'تعطيل مصدر', $p->name());
    toast($active ? 'تم التفعيل' : 'تم التعطيل، وأُخفيت خدماته عن العملاء', true);
    panel_dispatch('pv.v', [$n]);
});
route('pv.del', 'providers', function ($n) {
    $p = provider($n);
    if (!$p) { return; }
    list($services, $open) = provider_usage($n);
    if ($services || $open) { toast("لا يمكن حذفه: مرتبط بـ $services خدمة و$open طلب جارٍ. انقل الخدمات أو عطّله.", true); return; }
    confirm('حذف مصدر', "حذف «{$p->name()}» ومفتاحه؟", "a:pv.delok:$n", "a:pv.v:$n");
});
route('pv.delok', 'providers', function ($n) {
    $p = provider($n);
    if (!$p || array_sum(provider_usage($n))) { return; }
    provider_delete($n);
    audit(Panel::$sql, Panel::$uid, 'حذف مصدر', $p->name());
    toast('تم الحذف');
    panel_dispatch('pv', []);
});
