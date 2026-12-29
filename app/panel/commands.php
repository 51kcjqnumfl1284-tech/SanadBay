<?php
/* أوامر الإدارة النصية الأصلية، بنفس الصلاحيات */

function panel_command($text) {
    $parts = preg_split('/\s+/', $text);
    $cmd = $parts[0];
    $arg = $parts[1] ?? '';
    $perms = ['/run' => 'settings', '/stop' => 'settings', '/runchannel' => 'settings', '/stopchannel' => 'settings',
        '/ban' => 'users', '/unban' => 'users', '/pro' => 'users', '/get_user' => 'users', '/get_serv' => 'services',
        '/pending' => 'orders', '/refund_intent' => 'orders', '/placed' => 'orders'];
    if (!isset($perms[$cmd])) { return false; }
    $reply = function ($t) { bot('sendMessage', ['chat_id' => Panel::$chat, 'text' => $t, 'disable_web_page_preview' => true]); };
    if (!can(Panel::$uid, $perms[$cmd])) { $reply('ليست لديك صلاحية لهذا الأمر'); return true; }
    admin_state_set(Panel::$uid, null);
    switch ($cmd) {
        case '/run': case '/stop':
            cfg_set('run', ltrim($cmd, '/'));
            audit(Panel::$sql, Panel::$uid, $cmd);
            $reply($cmd === '/run' ? '✅ تم تشغيل البوت' : '⏸️ تم إيقاف البوت مؤقتاً');
            break;
        case '/runchannel': case '/stopchannel':
            cfg_set('runchannel', $cmd === '/runchannel' ? 'run' : 'stop');
            audit(Panel::$sql, Panel::$uid, $cmd);
            $reply($cmd === '/runchannel' ? '✅ تم تفعيل الاشتراك الإجباري' : '⏸️ تم إيقاف الاشتراك الإجباري');
            break;
        case '/ban': case '/unban':
            if (!is_user_id($arg) || is_admin($arg)) { $reply('❌ أرسل آيدي عضو صحيح'); break; }
            $ban = $cmd === '/ban';
            set_ban($arg, $ban);
            audit(Panel::$sql, Panel::$uid, $cmd, $arg);
            $reply($ban ? 'تم حظر العضو' : 'تم إلغاء الحظر');
            bot('sendMessage', ['chat_id' => $arg, 'text' => $ban ? 'تم حظرك من البوت' : 'تم إلغاء حظرك من البوت']);
            break;
        case '/pro':
            if (!is_user_id($arg)) { $reply('❌ أرسل آيدي عضو صحيح'); break; }
            set_verified($arg);
            audit(Panel::$sql, Panel::$uid, $cmd, $arg);
            $reply('✅ تم');
            bot('sendMessage', ['chat_id' => $arg, 'text' => '✅ تم التحقق من حسابك. أرسل /start للمتابعة']);
            break;
        case '/get_user':
            if (!is_user_id($arg) || !Panel::$sql->sql_select('users', 'user', $arg)) { $reply('❌ لا يوجد مستخدم بهذا الآيدي'); break; }
            panel_dispatch('u.v', [$arg]);
            break;
        case '/get_serv':
            if (!item_row('s', $arg)) { $reply('❌ لا توجد خدمة بهذا الكود'); break; }
            panel_dispatch('sv.s', [$arg]);
            break;
        case '/pending':
            panel_dispatch('o.list', ['unknown']);
            break;
        case '/refund_intent':
            $reply(ctype_digit($arg) && refund_intent($arg) ? '✅ تم' : '❌ تحقق من رقم الطلب والأمر');
            break;
        case '/placed':
            $reply(ctype_digit($arg) && place_intent($arg, $parts[2] ?? '') ? '✅ تم' : '❌ تحقق من رقم الطلب والأمر');
            break;
    }
    return true;
}
