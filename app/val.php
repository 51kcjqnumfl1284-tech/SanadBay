<?php
/** SANAD BAY - الهوية والإعدادات. القيم السرية والروابط تُقرأ من .env */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/settings.php';

$API_KEY = env('BOT_TOKEN'); //توكن البوت
$admin_id = owner_id(); #المدير الرئيسي
$adminss = all_admins(); #الأدمنز
$dev = $admin_id; #مستلم إشعارات المدير الرئيسي

$bot_username = ltrim(env('BOT_USERNAME', 'SanadBayBot'), '@');
$add_balance = site_url('support_url'); #التواصل للشحن
$ch_bot = site_url('bot_channel_url'); #قناة البوت
$channel = site_url('orders_channel_url'); #رابط قناة الطلبات
$ch = site_url('orders_channel_id'); #معرف قناة الإثبات (@name أو -100...)
$name_bot = bot_title();
$slogan = bot_slogan();
$url_bot = $bot_username !== '' ? 'https://t.me/' . $bot_username : ''; #رابط البوت
$link_invite = $bot_username !== '' ? $url_bot . '?start=' : ''; #رابط الدعوة
/** مفاتيح الدول المحظورة: من اللوحة، وإلا القائمة الأصلية */
function ban_prefixes() {
    $custom = cfg_all()['ban_prefixes'] ?? null;
    if ($custom !== null) { return $custom; }
    return array_values(array_unique(array_map('stripslashes', ["\+1", "\+380", "\+62", "\+7", "\+380", "\+77", "\+86", "\+63", "\+62", "\+60", "\+254", "\+255", "\+34", "\+972", "\+854", "\+94", "\+261", "\+234", "\+91", "\+353", "\+225", "\+381", "\+994", "\+1", "\+233", "\+54", "\+237", "\+235", "\+49", "\+370", "\+46", "\+31", "\+371", "\+43", "\+66", "\+52", "\+34", "\+98", "\+880", "\+221", "\+420", "\+94", "\+51", "\+92", "\+64", "\+224", "\+976", "\+55", "\+93", "\+256", "\+357", "\+33", "\+678", "\+32", "\+39", "\+387", "\+53", "\+232", "\+351", "\+257", "\+229", "\+995", "\+30", "\+231", "\+266", "\+960", "\+41", "\+47", "\+61", "\+211", "\+81", "\+248"])));
}
