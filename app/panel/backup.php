<?php
/* النسخ الاحتياطي والاستعادة */
require_once __DIR__ . '/../backup_lib.php';

function send_backup($chat, $caption) {
    global $db;
    $file = make_backup($db);
    $r = bot('sendDocument', ['chat_id' => $chat, 'document' => new CURLFile($file, 'application/gzip', basename($file)), 'caption' => $caption]);
    unlink($file);
    return !empty($r->ok);
}

route('bk', 'backup', function () {
    if (!Panel::$sql->is_sqlite()) { screen('النسخ الاحتياطي', 'متاح مع SQLite فقط. استخدم bin/backup.php مع MySQL.', nav()); return; }
    $rows = [[btn('💾 إنشاء نسخة الآن', 'a:bk.now')], [btn(cfg('auto_backup') === 'on' ? '⏸ تعطيل النسخ اليومي' : '🔁 تفعيل النسخ اليومي', 'a:bk.auto')]];
    if (can(Panel::$uid, 'restore')) { $rows[] = [btn('♻️ استعادة من ملف', 'a:bk.restore')]; }
    screen('النسخ الاحتياطي', 'النسخ اليومي للمالك: ' . on_off(cfg('auto_backup') === 'on')
        . "\n\nالملف يحوي بيانات المستخدمين ومفاتيح المصادر. احفظه في مكان خاص ولا ترسله لأحد.", array_merge($rows, nav()));
});
route('bk.now', 'backup', function () {
    if (!Panel::$sql->is_sqlite()) { return; }
    $ok = send_backup(Panel::$chat, '💾 نسخة سند باي الاحتياطية · ' . date('Y-m-d H:i') . ' UTC');
    audit(Panel::$sql, Panel::$uid, 'نسخة احتياطية');
    toast($ok ? 'أُرسلت النسخة إليك' : 'تعذر إرسال النسخة', !$ok);
});
route('bk.auto', 'backup', function () {
    cfg_set('auto_backup', cfg('auto_backup') === 'on' ? 'off' : 'on');
    audit(Panel::$sql, Panel::$uid, 'النسخ اليومي', cfg('auto_backup'));
    toast('تم الحفظ');
    panel_dispatch('bk', []);
});
route('bk.restore', 'restore', function () {
    ask('bk.file', [], 'استعادة قاعدة البيانات', 'أرسل ملف النسخة (‎.sqlite.gz) كمستند. سأفحصه وأطلب تأكيدك قبل أي تغيير.', 'a:bk');
});
input('bk.file', 'restore', function ($message) {
    $doc = $message->document ?? null;
    if (!$doc) { ask_again('أرسل الملف كمستند'); return; }
    if (($doc->file_size ?? 0) > 19 * 1024 * 1024) { ask_again('الملف أكبر من حد Telegram (20MB)'); return; }
    $f = bot('getFile', ['file_id' => $doc->file_id]);
    $bytes = false;
    if (!empty($f->ok)) {
        $bytes = @file_get_contents(telegram_base() . '/file/bot' . API_KEY . '/' . $f->result->file_path, false, stream_context_create(['http' => ['timeout' => 30]]));
    }
    if ($bytes === false) { ask_again('تعذر تنزيل الملف'); return; }
    list($path, $summary) = check_backup($bytes);
    if ($path === null) { ask_again($summary); return; }
    admin_state_set(Panel::$uid, ['a' => 'bk.wait', 'c' => ['path' => basename($path)], 'back' => 'a:bk']);
    confirm('تأكيد الاستعادة', "محتوى النسخة:\n$summary\n\n⚠️ ستُستبدل البيانات الحالية (المستخدمون والأرصدة والخدمات والإعدادات) بمحتوى الملف.\nسأرسل لك نسخة من الحالة الحالية أولاً.", 'a:bk.go', 'a:bk.abort');
});
route('bk.abort', 'restore', function () {
    $st = admin_state(Panel::$uid);
    if (($st['a'] ?? '') === 'bk.wait') { @unlink(SANAD_STORAGE . '/files/' . basename($st['c']['path'])); }
    admin_state_set(Panel::$uid, null);
    toast('تم الإلغاء');
    panel_dispatch('bk', []);
});
route('bk.go', 'restore', function () {
    global $db;
    $st = admin_state(Panel::$uid);
    $path = SANAD_STORAGE . '/files/' . basename($st['c']['path'] ?? '-');
    if (($st['a'] ?? '') !== 'bk.wait' || !is_file($path)) { toast('انتهت صلاحية التأكيد', true); return; }
    admin_state_set(Panel::$uid, null);
    if (!send_backup(Panel::$chat, '🛟 نسخة ما قبل الاستعادة')) { unlink($path); toast('تعذر حفظ نسخة ما قبل الاستعادة، فلم أغيّر شيئاً', true); return; }
    restore_backup($db, $path);
    unlink($path);
    audit(Panel::$sql, Panel::$uid, 'استعادة قاعدة البيانات');
    screen('تمت الاستعادة', 'استُبدلت البيانات بمحتوى النسخة.', nav('a:bk'));
});
