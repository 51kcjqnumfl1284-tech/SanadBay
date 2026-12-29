<?php
require_once __DIR__ . '/val.php';
require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/wallet.php';

/* لا يُقبل أي تحديث دون سر Webhook؛ بدونه يستطيع أي شخص انتحال المدير */
$secret = env('WEBHOOK_SECRET');
if (strlen($secret) < 24 || !hash_equals($secret, (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
    http_response_code(403);
    exit;
}
ob_start();
define('API_KEY', $API_KEY);
$my_bot = [
    [['text' => $name_bot, 'url' => $url_bot]],
];

function shortNumber($num)
{
    $units = ['', 'K', 'M', 'B', 'T'];
    for ($i = 0; $num >= 1000 && $i < 4; $i++) {
        $num /= 1000;
    }
    return round((float) $num, 1) . $units[$i];
}

function rand_text(){
    return '#' . substr(bin2hex(random_bytes(8)), 0, 10);
}

function check_m($id, $chat){
    $join = bot('getChatMember', ["chat_id" => $chat, "user_id" => $id])->result->status ?? null;
    return !($join == 'left' or $join == 'kicked');
}

function welcome_text($first_name, $coin_line, $custom = '') {
    global $name_bot, $slogan;
    $body = $custom !== '' ? $custom : "✨ أهلاً بك في $name_bot\n$slogan\n\n• خدمات رقمية لمختلف المنصات\n• متابعون · إعجابات · مشاهدات\n• متابعة حالة طلبك أولاً بأول";
    return "🙋🏻‍♂️ مرحباً $first_name\n\n$body\n\n💳 رصيدك : $coin_line";
}

function help_text($custom = '') {
    global $name_bot;
    if ($custom !== '') { return $custom; }
    return "📘 تعليمات $name_bot\n\n1) اختر «خدماتنا» ثم المنصة والخدمة\n2) أرسل الرابط ثم العدد (من مضاعفات 10)\n3) راجع السعر ثم أكد الطلب\n\n♻️ سياسة الرصيد\n• إذا ألغى المزود الطلب يعود المبلغ كاملاً إلى رصيدك\n• إذا اكتمل جزئياً يعود رصيد الكمية المتبقية\n\n⚠️ تنبيهات\n• لا تطلب للرابط نفسه قبل اكتمال طلبه السابق\n• تأكد من صحة الرابط وأن الحساب عام\n• مدة التنفيذ تختلف حسب الخدمة والمزود";
}

$up = file_get_contents('php://input');
$update = json_decode($up);
if (!is_object($update) || !isset($update->update_id)) { exit; }
$actor = $update->message->from->id ?? $update->callback_query->from->id ?? $update->inline_query->from->id ?? null;
if ($actor === null) { exit; }
// الأوامر والأرصدة في المحادثة الخاصة فقط
$chat_type = $update->message->chat->type ?? $update->callback_query->message->chat->type ?? 'private';
if ($chat_type !== 'private') { exit; }
// طلب واحد لكل مستخدم في اللحظة نفسها (يمنع النقر المزدوج)
$user_lock = sanad_lock('u_' . $actor);
try {
    require_once __DIR__ . '/sql_class.php';
} catch (Throwable $e) {
    log_event('error', 'database unavailable: ' . $e->getMessage());
    http_response_code(503); // Telegram يعيد الإرسال لاحقاً
    exit;
}
// منع تنفيذ التحديث نفسه مرتين
if ($sql->query('INSERT IGNORE INTO sanad_processed_updates (update_id) VALUES (?)', [$update->update_id]) === 0) { exit; }
$message = $data = null;
$id = $id2 = $chat_id = $chat_id2 = $text = null;
$jsons = [];
$get_jsons = new stdClass();
if ($update->message) {
    $message = $update->message;
    $chat_id = $message->chat->id;
    $text = $message->text;
    $extext = explode(" ", $text);
    $first_name = $update->message->from->first_name;
    $username = $message->from->username;
    $id = $message->from->id;
    $message_id = $message->message_id;
    $entities = $message->entities;
    $language_code = $message->from->language_code;
    $tc = $update->message->chat->type;
    $jsons = data_json('data.json', true);
    $get_jsons = data_json('data.json');
    $re_message = $update->message->reply_to_message;
    $re_text = $re_message->text;
}


//data callback
if ($update->callback_query) {
    $chat_id2 = $update->callback_query->message->chat->id;
    $id2 = $update->callback_query->from->id;
    $first_name = $update->callback_query->from->first_name;
    $message_id2 = $update->callback_query->message->message_id;
    $data = $update->callback_query->data;
    $exdata = explode("|", $data);
    $jsons = data_json('data.json', true);
    $get_jsons = data_json('data.json');
}


if($update->inline_query->query){
    $inline = $update->inline_query;
    $query_id = $inline->id;
    $query = $inline->query;
    $query_form_id = $inline->from->id;
    if($query == 'mylink' && $link_invite !== ''){
        $promo = "✨ $name_bot\n$slogan\n\nخدمات رقمية لمختلف المنصات.\nانضم من الرابط أدناه 👇";
        bot('answerInlineQuery',[
            'inline_query_id'=>$query_id,
            'cache_time'=>0,
            'results' => json_encode([[
                'type'=>'article',
                'id'=>'invite' . $query_form_id,
                'title'=>"اضغط هنا لنشر رابط الدعوة الخاص بك",
                'description'=>$slogan,
                'input_message_content'=>['disable_web_page_preview'=>true,'message_text'=>$promo],
                'reply_markup' => ['inline_keyboard' => [
                    [['text' => "الدخول إلى سند باي", 'url' => $link_invite.$query_form_id]],
                ]]
            ]])
        ]);
    }
}
$bans = explode("\n", data_read('ban.txt'));
$is_ok = data_read('is_ok.txt');
$is_no = data_read('is_no.txt');
$ex_is_ok = explode("\n", $is_ok);
$ex_is_no = explode("\n", $is_no);

if($message){
    if(!in_array($id, $adminss)){
        if (in_array($id, $ex_is_no) or in_array($id, $bans)) {
            bot('sendmessage', [
                'chat_id' => $id,
                'text' => "لا يمكنك استخدام البوت",
                'reply_to_message_id' => $message_id
            ]);
            return;
        } 
    }
}

$json_config = data_json('config.json', true);
$config = data_json('config.json');
$run = $config->run;

$members = data_read('members.txt');
$exmembers = explode("\n", $members);
if (!in_array($id, $exmembers) and $update->message){
    $jsonsstart = data_json('cache.json', true);
    $get_jsonsstart = data_json('cache.json');
    if(in_array($extext[1], $exmembers)){
        if($extext[0] == '/start' && is_user_id($extext[1] ?? null)){
            state_put('cache.json', "$id", $extext[1]);
            $IS_LINK = true;
        }
    
    }
    $ch_sub = required_channel();
    $join = $ch_sub !== '' ? (bot('getChatMember', ["chat_id" => $ch_sub, "user_id" => $id])->result->status ?? null) : null;
    if($join !== null){
        if ($join == 'left' or $join == 'kicked') {
            bot('sendMessage',[
                    'chat_id' => $chat_id,
                    'text' => "
عذرا.. ⚠️
لايمكنك استخدام البوت حتى تشترك في القنوات..

$ch_sub

اشترك في القناة ثم أرسل 
/start
        ",

                ]
            );
            return;
        }
    }
    $get_s = $get_jsonsstart->{$id};
    if($get_s != null or $IS_LINK){
        if (!$message->contact->user_id && !in_array($id, $ex_is_ok) && !in_array($id, $ex_is_no)) {
            bot('sendmessage', [
                'chat_id' => $chat_id,
                'text' => "🔐 للتأكد من أن الحساب حقيقي، اضغط زر «التحقق من الحساب» لمشاركة جهة اتصالك.",
                'reply_to_message_id' => $message_id,
                "reply_markup" => json_encode([
                    "keyboard" => [
                        [["text" => "التحقق من الحساب", "request_contact" => true]],
                    ]
                ])
            ]);
            return;
        }
        
        if (!in_array($id, $ex_is_ok) && !in_array($id, $ex_is_no)) {
            if ($message->contact->user_id == $id) {
                $number = "+".$message->contact->phone_number;
                $is_ban = false;
                foreach (ban_prefixes() as $one) {
                    if (strpos($number, $one) === 0) {
                        $is_ban = true;
                        break;
                    }
                }

                if ($is_ban) {
                    bot('sendmessage', [
                        'chat_id' => $chat_id,
                        'text' => "❌ تعذر قبول هذا الرقم، ولا يمكنك استخدام البوت.",
                        'reply_to_message_id' => $message_id,
                        'reply_markup' => json_encode([
                            'remove_keyboard' => true
                        ])
                    ]);
                    data_append('is_no.txt', $id);
                    return;
                } else {
                    bot('sendmessage', [
                        'chat_id' => $chat_id,
                        'text' => "✅ تم التحقق من حسابك. أرسل /start للمتابعة.",
                        'reply_to_message_id' => $message_id,
                        'reply_markup' => json_encode([
                            'remove_keyboard' => true
                        ])
                    ]);
                    data_append('is_ok.txt', $id);
                    // يبقى المُحيل محفوظاً حتى تسجيل العضو (كان يُمسح فتضيع عمولة 2%)
                    $invite = (float) ($config->invite ?? 0);
                    if (is_user_id((string) $get_s) && $invite > 0 && !$sql->sql_select('users', 'user', $id)
                        && !$sql->sql_select('sanad_ledger', 'ref', "invitee:$id")) {
                        $sql->transaction(function ($sql) use ($get_s, $invite, $id) {
                            move_balance($sql, $get_s, $invite, 'invite_bonus', "invitee:$id");
                        });
                    }
                    bot('sendmessage', [
                        'chat_id' => $get_s,
                        'text' => "
                        🙋🏻‍♂︙انضم عضو جديد عبر رابط دعوتك 
💎︙تم إضافة $invite$ إلى رصيدك بنجاح ✅
                        ",
                    ]);
                
                #return;
                }
            } else {
                bot('sendmessage', [
                    'chat_id' => $chat_id,
                    'text' => "❌ جهة الاتصال لا تخص حسابك.",
                    'reply_to_message_id' => $message_id
                ]);
                return;
            }
        }
    }
}

if ($message->text && !in_array($id, $exmembers)) {
    data_append('members.txt', $id);
    $all = count(array_filter($exmembers)) + 1;
    $get_s = data_json('cache.json', true)["$id"] ?? 'None';
    if (!$sql->sql_select('users', 'user', $id)) {
        $sql->sql_write('users', ['coin' => 0, 'user' => $id, 'spent' => 0, 'charge' => 0, 'mycoin' => 'usd', 'fromuser' => $get_s, 'coinfromuser' => 0]);
    }
    state_put('cache.json', "$id", null);
    if (cfg('notify_new_member') !== 'off') { bot('sendMessage', [
        'chat_id' => $dev,
        'text' => "
        *عضو جديد في سند باي*
-----------------------
• معلومات العضو الجديد 
• الاسم : $first_name
• الايدي : $id
-----------------------
• عدد الاعضاء الكلي  : *$all*
 ",
        'parse_mode' => "MarkDown",
    ]); }
}


if($message->text ?? null){
    $ch_sub = required_channel();
    if($ch_sub !== '' && !in_array($id, $adminss)){
        $join = bot('getChatMember', ["chat_id" => $ch_sub, "user_id" => $id])->result->status ?? null;
        if ($join == 'left' or $join == 'kicked') {
            bot('sendMessage', ['chat_id' => $chat_id,
                'text' => "🔒 للمتابعة، اشترك في قناتنا أولاً:\n\n$ch_sub\n\nثم أرسل /start"]);
            return;
        }
    }
}

/** الخدمة وأقسامها ومصدرها كلها مفعّلة */
function service_open($sql, $serv){
    $sub = $sql->sql_select('divi', 'code', $serv['code']);
    $p = provider($serv['api']);
    return !is_off($serv['codeserv']) && !is_off($serv['code']) && !($sub && is_off($sub['codedivi'])) && $p && $p->active();
}

function get_serv($file, $serv){
    static $cache = [];
    if (!array_key_exists($file, $cache)) {
        $api = provider($file);
        $list = $api ? $api->services() : null;
        $cache[$file] = is_array($list) ? $list : [];
    }
    foreach($cache[$file] as $ss){
        if (is_object($ss) && isset($ss->service) && $ss->service == $serv){
            if (!is_numeric($ss->rate ?? null) || $ss->rate <= 0) { return false; }
            return ['rate' => $ss->rate, 'min' => $ss->min, 'max' => $ss->max];
        }
    }
    return false;
}


function is_multi_ten($num){
    if($num <= 1){
        return false;
    }
    if($num % 10 == 0)  {
        return true;
    }else{
        return false;
    }
}
function isint($num){
    if ($num < 0){
        return false;
    }
    if(is_numeric($num)){
        return true;
    }else{
        return false;
    }
}

function get_coin_info($c){
    return currency((string) $c);
}


$back2 = [
    [['text' => "إلغاء ورجوع", 'callback_data' => "back2"]],
];
$back_add = [
    [['text' => "إلغاء ورجوع", 'callback_data' => "addusers"]],
];

$start = [
    [['text' => "🚀︙خدماتنا", 'callback_data' => "addusers"]],
    [['text' => "💰︙شحن الرصيد", 'callback_data' => "mama"],['text' => "🔄︙تحويل رصيد", 'callback_data' => "sendmoney"]],
    [['text' => "📊︙حسابي", 'callback_data' => "my"],['text' => "🎁︙ادعُ واربح", 'switch_inline_query' => "mylink"]],
    [["text"=>"🎮︙متجر الألعاب", "callback_data"=>"fafs"],
["text"=>"💳︙متجر البطاقات" ,"callback_data"=>"fofo"]],
    [['text' => "📈︙الإحصائيات", 'callback_data' => "myaccount"],['text' => "📘︙التعليمات والدعم", 'callback_data' => "help"]],
    [['text' => "💱︙تغيير العملة", 'callback_data' => "changecoin"]],
 [['text' => "📢︙قناة سند باي", 'url' => $ch_bot],['text' => "🧾︙قناة الطلبات", 'url' => $channel]]
];
if (cfg('withdraw_on') === 'on') { $start[] = [['text' => "📤︙سحب الرصيد", 'callback_data' => "w:wd"]]; }
if (is_admin($id ?? $id2)) { $start[] = [['text' => "👑︙لوحة التحكم", 'callback_data' => "a:home"]]; }
$changecoin = [
    [['text' => "ريال يمني قديمYEM︙🇾🇪", 'callback_data' => "selectcoin|y"]],
    [['text' => "ريال يمني جديدYEM︙🇾🇪", 'callback_data' => "selectcoin|o"]],
    [['text' => "ريال سعودي SAR︙🇸🇦", 'callback_data' => "selectcoin|s"]],
    [['text' => "ريال قطري QAR︙🇶🇦", 'callback_data' => "selectcoin|g"]],
    [['text' => "درهم إماراتي AED︙🇦🇪", 'callback_data' => "selectcoin|r"]],
    [['text' => "آسيا IQD︙🇮🇶", 'callback_data' => "selectcoin|d"]],
    [['text' => "جنيه مصري EGP︙🇪🇬", 'callback_data' => "selectcoin|j"]],
    [['text' => "دولار أمريكي USD︙🇺🇸", 'callback_data' => "selectcoin|usd"]],
    [['text' => "إلغاء ورجوع", 'callback_data' => "back2"]],
];
$ok = [
    [['text' => "إلغاء ❌", 'callback_data' => "addusers"], ['text' => "تأكيد الطلب ✅", 'callback_data' => "done"]],
];

if (is_admin($id ?? $id2)) {
    require_once __DIR__ . '/panel/core.php';
    Panel::$sql = $sql;
    Panel::$uid = (string) ($id ?? $id2);
    Panel::$chat = $chat_id ?? $chat_id2;
    Panel::$mid = $data ? $message_id2 : null;
    if ($message && panel_message($message)) { return; }
    if ($data) {
        if (strpos($data, 'a:') === 0) { panel_callback($data, $update->callback_query->id); return; }
        admin_state_set(Panel::$uid, null); // انتقل لواجهة العميل
    }
} elseif ($data && strpos($data, 'a:') === 0) {
    bot('answerCallbackQuery', ['callback_query_id' => $update->callback_query->id, 'text' => 'هذه اللوحة للإدارة فقط', 'show_alert' => true]);
    return;
}

if ($update->message) {
    if($run == 'stop' && !in_array($id, $adminss)){
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => '🛠️ سند باي تحت التحديث حالياً. نعود إليكم قريباً، شكراً لانتظاركم.',
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
        ]);
        return;
    }
    if ($extext[0] == '/help') {
        state_put('data.json', "$id", null);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => help_text((string) ($config->help ?? '')),
            'reply_markup' => json_encode(['inline_keyboard' => [[['text' => "💬︙الدعم", 'url' => $add_balance]], [['text' => "القائمة الرئيسية", 'callback_data' => "back2"]]]])]);
        return;
    }
    if ($extext[0] == '/start') {
        state_put('data.json', "$id", null);
        $sq = $sql->sql_select('users', 'user', $id);
        $info_coin = get_coin_info($sq['mycoin'] ?? 'usd');
        $coin_line = ($info_coin[0] * (float) ($sq['coin'] ?? 0)) . ' ' . $info_coin[1];
        if (!in_array($id, data_lines('user_one_dollar.txt'))) {
            data_append('user_one_dollar.txt', $id);
        }
        $sent = bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => welcome_text($first_name, $coin_line, (string) ($config->start ?? '')),
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode(['inline_keyboard' => $start])
        ]);
        log_event('bot', !empty($sent->ok) ? '/start: Telegram قبل الرد' : '/start: فشل إرسال الرد');
        return;
    }

    if (wallet_message($sql, $id, $chat_id, $message)) { return; }

    if($text && $get_jsons->{$id}->data == 'sendmoney'){
        if(!is_user_id($text) || $text == $id || !$sql->sql_select('users', 'user', $text)){
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => "❌ المستلم غير موجود. أرسل آيدي عضو آخر مشترك في البوت.",
                'reply_markup' => json_encode(['inline_keyboard' => $back2])]);
            return;
        }
        state_put('data.json', "$id", ['data' => 'sendmoney2', 'for' => $text]);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => "أرسل المبلغ المراد تحويله (بالدولار)",
            'reply_markup' => json_encode(['inline_keyboard' => $back2])]);
        return;
    }
    if($text && $get_jsons->{$id}->data == 'sendmoney2'){
        $min = (float) ($config->selmin ?? 0);
        $prec = max(0, min(100, (float) ($config->sel ?? 0)));
        if(!is_amount($text) || $text <= 0 || $text < $min){
            bot('sendMessage', ['chat_id' => $chat_id,
                'text' => "❌ أرسل مبلغاً صحيحاً.\nالحد الأدنى : $min$\nالعمولة : $prec%",
                'reply_markup' => json_encode(['inline_keyboard' => $back2])]);
            return;
        }
        $for = (string) $get_jsons->{$id}->for;
        state_put('data.json', "$id", null);
        $amount = (float) $text;
        $precent = round($amount * $prec / 100, 8);
        $after_precent = $amount - $precent;
        try {
            $res = $sql->transaction(function ($sql) use ($id, $for, $amount, $after_precent) {
                // ترتيب ثابت للأقفال يمنع التعارض بين تحويلين متعاكسين
                $ids = [(string) $id, $for]; sort($ids);
                foreach ($ids as $u) { $sql->query('SELECT coin FROM users WHERE user=? FOR UPDATE', [$u]); }
                $from = move_balance($sql, $id, -$amount, 'transfer_out', "to:$for", true);
                if ($from === false) { return false; }
                $to = move_balance($sql, $for, $after_precent, 'transfer_in', "from:$id");
                if ($to === false) { throw new RuntimeException('recipient missing'); }
                return [$from, $to];
            });
        } catch (Throwable $e) {
            log_event('error', 'transfer failed: ' . $e->getMessage());
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => "❌ تعذر التحويل ولم يُخصم أي مبلغ."]);
            return;
        }
        if ($res === false) {
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => "❌ رصيدك لا يكفي لهذا المبلغ",
                'reply_markup' => json_encode(['inline_keyboard' => $back2])]);
            return;
        }
        list($from, $to) = $res;
        $summary = "من : $first_name ($id)\nإلى : $for\n\nالمبلغ : $amount$\nالعمولة : $precent$\nالمبلغ الواصل : $after_precent$";
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => "✅ تم التحويل بنجاح\n\n$summary\nرصيدك الآن : {$from['after']}$"]);
        bot('sendMessage', ['chat_id' => $for, 'text' => "💸 وصلك تحويل رصيد\n\n$summary\nرصيدك الآن : {$to['after']}$"]);
        foreach(admins_with('money') as $one){
            bot('sendMessage', ['chat_id' => $one, 'text' => "#عملية_تحويل\n\n$summary\n\nالمرسل: {$from['before']}$ ← {$from['after']}$\nالمستلم: {$to['before']}$ ← {$to['after']}$"]);
        }
        return;
    }


    if($text && $get_jsons->{$id}->data == 'link'){
        if (!is_order_link($text)) {
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "❌ الرابط غير صالح. أرسل رابطاً يبدأ بـ https:// أو معرفاً مثل @name",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            return;
        }
        $but = $sql->sql_select('order_waiting', 'link', $text);
        if($but){
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "
                ⏳ يوجد طلب قيد التنفيذ لهذا الرابط. انتظر اكتماله أو أرسل رابطاً آخر.
                ",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            return;
        }
        $jsons["$id"]["data"] = 'num';
        $jsons["$id"]["link"] = $text;
        state_put('data.json', "$id", $jsons["$id"]);
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => "
 🔢︙أرسل الآن العدد المطلوب 
            ",
            'reply_markup' => json_encode([
                'inline_keyboard' => $back_add
            ])
        ]);
    }
    if($text && $get_jsons->{$id}->data == 'num'){
        if(!preg_match('/^\d{1,9}$/', $text)){
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "
❌ يرجى إرسال أرقام صحيحة فقط
                ",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            return;
        }
        if(!is_multi_ten($text)){
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "
❌ يجب أن يكون العدد من مضاعفات 10

مثال 100, 1200, 110
                ",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            return;
        }
        $sq = $sql->sql_select('users', 'user', $id);
        $coin = $sq['coin'];
        $codeserv = $get_jsons->{$id}->codeserv;
        $sq22 = $sql->sql_select('serv', 'codeserv', $codeserv);
        $api = $sq22['api'];
        $name = $sq22['name'];
        $num = $sq22['num'];
        $prec = $sq22['precent'];
        // رقم الخدمة من قاعدة البيانات لا من الزر (الزر قابل للتزوير)
        $g = $sq22 && service_open($sql, $sq22) ? get_serv($api, $num) : false;
        if (!$g){
            $jsons["$id"] = null;
            state_put('data.json', "$id", $jsons["$id"] ?? null);
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "❌ الخدمة غير متاحة حالياً، وقد أُبلغت الإدارة.",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            foreach(admins_with('services') as $one){
                bot('sendMessage', [
                    'chat_id' => $one,
                    'text' => "
#إبلاغ

حصل خطأ في أحد الخدمات
الخدمة : $name
رقم الخدمة : $num
ال api : $api
                    ",
                ]);
            }
            return;
        }

        $sqsq = $sql->sql_select('users', 'user', $id);
        $mycoin = $sqsq['mycoin'];
        $info_coin = get_coin_info($mycoin);
        $coin_name = $info_coin[1];

        $rate = $g['rate'];
        $price = sale_price($sq22, $rate); //price of 1000
        $price2 = $price * $info_coin[0];
        $price_one = $price / 1000;
        $price_order = $price_one * $text;
        $price_order2 = ($price_one * $text) * $info_coin[0];
        $coin2 = $coin * $info_coin[0];
        $coin_after = $coin - $price_order;
        $coin_after2 = ($coin - $price_order) * $info_coin[0];
        $min = $g['min'];
        $max = $g['max'];
        if ($text < $min or $text > $max){
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "
الخدمة : $name
سعر الف عضو : $price2 $coin_name

أدنى حد للرشق هو $min وأقصى حد هو $max

أرسل العدد المطلوب من جديد ويجب أن يكون محصورا بين الحد الأدنى والأقصى
                ",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            return;
        }
        if($coin < $price_order){
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "
❌ رصيدك غير كافٍ لهذا العدد
                ",
                'reply_markup' => json_encode([
                    'inline_keyboard' => $back_add
                ])
            ]);
            return;
        }
        $jsons["$id"]["data"] = 'done';
        $jsons["$id"]["num"] = $text;
        $jsons["$id"]["api"] = $api;
        $jsons["$id"]["price_order"] = $price_order;
        $jsons["$id"]["price_k"] = $price;
        $jsons["$id"]["ts"] = time();
        $nonce = bin2hex(random_bytes(6));
        $jsons["$id"]["nonce"] = $nonce;
        $ok[0][1]['callback_data'] = "done|$nonce";
        state_put('data.json', "$id", $jsons["$id"]);
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => "
🏆︙نوع الخدمة : $name
🎮︙كود الخدمة : $codeserv
📺︙السعر لكل الف عضو : $price2 $coin_name
🚀︙العدد المطلوب : $text
🛍︙السعر الكلي : $price_order2 $coin_name
💎︙رصيدك الحالي : $coin2 $coin_name

🪫︙سيتبقى رصيدك في حال الطلب : $coin_after2 $coin_name

📋︙هل تريد تأكيد الطلب؟
            ",
            'reply_markup' => json_encode([
                'inline_keyboard' => $ok
            ])
        ]);
        return;
    }
}

if ($data) {

    if(!in_array($id2, $adminss)){
        if (in_array($id2, $ex_is_no) or in_array($id2, $bans)) {
            bot('sendmessage', [
                'chat_id' => $chat_id2,
                'text' => "لا يمكنك استخدام البوت",
            ]);
            return;
        } 
    }
    /*  
    * أوامر الأعضاء
    */
    if($data == 'changecoin'){
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "يرجى اختيار نوع العملة",
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $changecoin
            ])
        ]);
    }
    if($data == 'mama'){
        state_put('data.json', "$id2", null);
        deposit_screen($id2, $chat_id2, $message_id2);
    }
    if (strpos($data, 'w:') === 0) {
        wallet_callback($sql, $id2, $chat_id2, $message_id2, explode(':', $data));
        bot('answerCallbackQuery', ['callback_query_id' => $update->callback_query->id]);
        return;
    }
    if($exdata[0] == 'selectcoin' && in_array($exdata[1] ?? '', ['usd','y','s','d','j','r','g','o'], true)){
        $sql->sql_edit('users', 'mycoin', $exdata[1], 'user', $id2);
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "تم اختيار نوع العملة",
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $back2
            ])
        ]);
    }

    if($data == 'mystat'){
        $order_done = $sql->sql_select_all('order_done', 'user', $id2);
        $my_all = '';
        foreach($order_done as $one){
            $my_all .= $one['caption']."\n--------------\n";
        }
        if($my_all == ''){
            bot('answerCallbackQuery',[
                'callback_query_id'=>$update->callback_query->id,
                'text'=>"ليس لديك طلبات مكتملة بعد", 
                'show_alert'=>true,
                'cache_time'=> 20
            ]);
            return;
        }
        bot('answerCallbackQuery',[
            'callback_query_id'=>$update->callback_query->id,
            'text'=>"✅ ستصلك التفاصيل بعد قليل", 
            'show_alert'=>true,
            'cache_time'=> 20
        ]);
        $file = SANAD_STORAGE . '/files/' . (int) $id2 . '.txt';
        file_put_contents($file, $my_all);
        bot('sendDocument', ['chat_id' => $chat_id2, 'document' => new CURLFile($file, 'text/plain', 'orders.txt')]);
        unlink($file);
        return;
    }
    if($run == 'stop' && !in_array($id2, $adminss)){
        bot('answerCallbackQuery',[
            'callback_query_id'=>$update->callback_query->id,
            'text'=>"الخدمة متوقفة مؤقتاً، نعود قريباً", 
            'show_alert'=>true,
            'cache_time'=> 20
        ]);
        return;
    }
    if($data == 'back2'){
        state_put('data.json', "$id2", null);
        $sq = $sql->sql_select('users', 'user', $id2);
        $info_coin = get_coin_info($sq['mycoin'] ?? 'usd');
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => welcome_text($first_name, ($info_coin[0] * (float) ($sq['coin'] ?? 0)) . ' ' . $info_coin[1], (string) ($config->start ?? '')),
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode(['inline_keyboard' => $start])
        ]);
    }
    if($data == 'help'){
        $help = help_text((string) ($config->help ?? ''));
        $rows = [[['text' => "💬︙الدعم", 'url' => $add_balance]], [['text' => "إلغاء ورجوع", 'callback_data' => "back2"]]];
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => $help,
            'reply_markup' => json_encode(['inline_keyboard' => $rows])
        ]);
    }
    /**
     * تحويل نقاط
     */
    if($data =='sendmoney'){
        $jsons["$id2"]["data"] = 'sendmoney';
        state_put('data.json', "$id2", $jsons["$id2"] ?? null);
        $min = $config->selmin;
        $prec = $config->sel;
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "
يجب أن يكون العضو المراد التحويل له مشتركا في البوت

تحويل الرصيد بالدولار فقط..
قم الآن بإرسال الايدي الخاص به
عمولة التحويل : $prec%
أدنى حد للتحويل : $min$
            ",
            'reply_markup' => json_encode([
                'inline_keyboard' => $back2
            ])
        ]);
    }
    if($data =='fofo'){
        $jsons["$id2"]["data"] = 'fofo';
        state_put('data.json', "$id2", $jsons["$id2"] ?? null);
        $min = $config->selmin;
        $prec = $config->sel;
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "
💳 متجر البطاقات
هذا القسم غير متاح حالياً.
            ",
            'reply_markup' => json_encode([
                'inline_keyboard' => $back2
            ])
        ]);
    }
        if($data =='fafs'){
        $jsons["$id2"]["data"] = 'fafs';
        state_put('data.json', "$id2", $jsons["$id2"] ?? null);
        $min = $config->selmin;
        $prec = $config->sel;
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "
🎮 متجر الألعاب
هذا القسم غير متاح حالياً.
            ",
            'reply_markup' => json_encode([
                'inline_keyboard' => $back2
            ])
        ]);
    }
    if($data == 'myaccount'){
        $back_add = [
            [['text' => "إلغاء ورجوع", 'callback_data' => "back2"]],
        ];
        $all = count($exmembers);
        $best_userss = explode("\n", data_read('best_users.txt'));
        if(in_array($id2, $best_userss)){
            $me = "العضوية :  مميز";
        }else{
            $me = "العضوية :  عادي";
        }
        $best_users = count($best_userss) ?? 0;
        $coin_users = $sql->sql_readarray('users');
        $coin_all = 0;
        $coin_spent = 0;
        foreach($coin_users as $coins){
            $coin = $coins['coin'];
            $spent = $coins['spent'];
            $user = $coins['user'];
            $charge = $coins['charge'];
            if($id2 == $user){
                $us_coin = $coin;
                $us_spent = $spent;
                $us_charge = $charge;
            }
            $coin_all += $coin;
            $coin_spent += $spent;
        }
        $vip = vip_level($us_charge);
        $done = $sql->sql_readarray_count('order_done');
        $waiting = $sql->sql_readarray_count('order_waiting');
        $order_done = count($sql->sql_select_all('order_done', 'type', 'Completed'));
        $order_Canceled = count($sql->sql_select_all('order_done', 'type', 'Canceled')) ?? 0;
        $order_Partial = count($sql->sql_select_all('order_done', 'type', 'Partial')) ?? 0;
        $all_order = $done + $waiting;

        $order_user = $sql->sql_select_all('order_done', 'user', $id2);
        $us_done = 0;
        $us_cans = 0;
        $us_part = 0;
        // إجمالي الأرصدة معلومة تجارية: للمدير فقط
        $money = can($id2, 'stats') ? "\n🏆︙إجمالي أرصدة العملاء : $coin_all$\n🪗︙إجمالي المصروف : $coin_spent$" : '';
        foreach($order_user as $od_us){
            if($od_us['type'] == 'Completed'){
                $us_done += 1;
            }
            if($od_us['type'] == 'Canceled'){
                $us_cans += 1;
            }
            if($od_us['type'] == 'Partial'){
                $us_part += 1;
            }
        }
        $us_all = $us_done + $us_cans + $us_part;
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "
👋︙مرحبآ عزيزي : $first_name

👤︙عدد العملاء : $all$money
🛍︙عدد الطلبات الكلي : $all_order
✅︙الطلبات المكتملة : $order_done
📦︙الطلبات الملغاة : $order_Canceled
☑️︙الطلبات المكتملة جزئيا : $order_Partial
⏳︙الطلبات الجاري تنفيذها : $waiting
            ",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $back_add
            ])
        ]);
    }
    if($data == 'my'){
                $back_add = [
                [['text' => "طلباتي بالتفصيل 📜", 'callback_data' => "mystat"]],
            [['text' => "إلغاء ورجوع", 'callback_data' => "back2"]],
        ];
        $all = count($exmembers);
        $best_userss = explode("\n", data_read('best_users.txt'));
        if(in_array($id2, $best_userss)){
            $me = "العضوية :  مميز 🏅";
        }else{
            $me = "العضوية :  عادي 🥈";
        }
        $best_users = count($best_userss) ?? 0;
        $coin_users = $sql->sql_readarray('users');
        $coin_all = 0;
        $coin_spent = 0;
        foreach($coin_users as $coins){
            $coin = $coins['coin'];
            $spent = $coins['spent'];
            $user = $coins['user'];
            $charge = $coins['charge'];
            $coinfromuser = $coins['coinfromuser'];
            if($id2 == $user){
                $us_coin = $coin;
                $us_spent = $spent;
                $us_charge = $charge;
                $coin_from_user = $coinfromuser;
            }
            $coin_all += $coin;
            $coin_spent += $spent;
        }
        $vip = vip_level($us_charge);
        $done = $sql->sql_readarray_count('order_done');
        $waiting = $sql->sql_readarray_count('order_waiting');
        $order_done = count($sql->sql_select_all('order_done', 'type', 'Completed'));
        $order_Canceled = count($sql->sql_select_all('order_done', 'type', 'Canceled')) ?? 0;
        $order_Partial = count($sql->sql_select_all('order_done', 'type', 'Partial')) ?? 0;
        $all_order = $done + $waiting;

        $order_user = $sql->sql_select_all('order_done', 'user', $id2);
        $us_done = 0;
        $us_cans = 0;
        $us_part = 0;
        foreach($order_user as $od_us){
            if($od_us['type'] == 'Completed'){
                $us_done += 1;
            }
            if($od_us['type'] == 'Canceled'){
                $us_cans += 1;
            }
            if($od_us['type'] == 'Partial'){
                $us_part += 1;
            }
        }
        $us_all = $us_done + $us_cans + $us_part;

        $sqsq = $sql->sql_select('users', 'user', $id2);
        $mycoin = $sqsq['mycoin'];
        $info_coin = get_coin_info($mycoin);
        $coin_name = $info_coin[1];
        $us_coin2 = $us_coin * $info_coin[0];
        $us_spent2 = $us_spent * $info_coin[0];
        $us_charge2 = $us_charge * $info_coin[0];
        $coin_from_user2 = $coin_from_user * $info_coin[0];

        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "
👋︙مرحبآ عزيزي : $first_name

🎛︙معلومات حسابك 

🆔︙ ايدي حسابك : $id2
🎫︙ $me
🏆︙ مستوى الحساب : VIP$vip
💸︙ رصيدك المتوفر : $us_coin2 $coin_name
💸︙ رصيد دعوة الاعضاء الكلي : $coin_from_user2 $coin_name
💸︙ رصيدك المستهلك : $us_spent2 $coin_name
💰︙رصيدك المشحون : $us_charge2 $coin_name
📊︙ عدد طلباتك : $us_all
☑️︙ طلباتك المكتملة : $us_done
🛍︙ طلباتك الملغاة : $us_cans
🔐︙ طلباتك المكتملة جزئياً : $us_part
ــــــــــــــــــــــــــــــــــــــــــــــ
🔗︙ رابطك الخاص : $link_invite$id2
            ",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $back_add
            ])
        ]);
    }
    $confirm_ok = $exdata[0] == 'done' && $get_jsons->{$id2}->data == 'done' && ($exdata[1] ?? '') === ($get_jsons->{$id2}->nonce ?? null);
    if ($confirm_ok){
        state_put('data.json', "$id2", null);
        $alert = function ($t) use ($update) {
            bot('answerCallbackQuery', ['callback_query_id' => $update->callback_query->id, 'text' => $t, 'show_alert' => true]);
        };
        if(!in_array($id2, data_lines('best_users.txt')) and !in_array($id2, data_lines('user_one_dollar.txt'))){
            $alert("أرسل /start أولاً ثم أعد الطلب");
            return;
        }
        $st = $get_jsons->{$id2};
        $codeserv = $st->codeserv ?? '';
        $num_order = (int) ($st->num ?? 0);
        $price_order = round((float) ($st->price_order ?? 0), 8);
        $price_k = (float) ($st->price_k ?? 0);
        $link = (string) ($st->link ?? '');
        if (time() - (int) ($st->ts ?? 0) > 900) { $alert("انتهت صلاحية العرض، اطلب الخدمة من جديد"); return; }
        $sq22 = $sql->sql_select('serv', 'codeserv', $codeserv);
        $apis = $sq22['api'] ?? '';
        $name = $sq22['name'] ?? '';
        $num = $sq22['num'] ?? '';
        $api = provider($apis);
        if (!$sq22 || !service_open($sql, $sq22) || !$api || !$api->usable() || $price_order <= 0 || $num_order <= 0 || !is_order_link($link)) {
            $alert("الخدمة غير متاحة حالياً ولم يُخصم أي مبلغ");
            return;
        }
        $res = reserve_order($sql, $id2, $price_order, $apis, $num, $link, $num_order);
        if ($res['status'] === 'insufficient') { $alert("رصيدك غير كافٍ لهذا الطلب"); return; }
        if ($res['status'] === 'duplicate') { $alert("يوجد طلب قيد التنفيذ لهذا الرابط. انتظر اكتماله."); return; }
        $intent = $res['id'];
        bot('answerCallbackQuery', ['callback_query_id' => $update->callback_query->id, 'text' => "جاري إرسال طلبك..."]);

        $mycoin = $sql->sql_select('users', 'user', $id2)['mycoin'] ?? 'usd';
        $info_coin = get_coin_info($mycoin);
        $coin_name = $info_coin[1];
        $coin = $res['before'];
        $coin_after = $res['after'];
        $price_k2 = $price_k * $info_coin[0];
        $price_order2 = $price_order * $info_coin[0];
        $coin2 = $coin * $info_coin[0];
        $coin_after2 = $coin_after * $info_coin[0];
        $mm = $sql->sql_readarray_count('order_waiting') + $sql->sql_readarray_count('order_done') + 1;
        $tlb = "[#طلب_جديد]";
        $cap = "
*✅︙اسم الخدمة : $name*
*📺︙كود الخدمة : $codeserv*
*🛍︙رقم الطلب : $mm*
*💰︙السعر لكل 1000 : $price_k2 $coin_name*
*💎︙العدد المطلوب : $num_order*
*🪙︙إجمالي السعر : $price_order2 $coin_name*
*💷︙بالدولار : $price_order*
🔗︙الرابط : $link
";
        $sql->sql_edit('sanad_order_intents', 'caption', $cap, 'id', $intent);

        $order = $api->order(array('service' => $num, 'link' => $link, 'quantity' => $num_order));
        $order_id = (is_object($order) && is_scalar($order->order ?? null)) ? (string) $order->order : '';
        $error = (is_object($order) && isset($order->error)) ? redact(mb_substr(is_string($order->error) ? $order->error : json_encode($order->error), 0, 300)) : '';

        if ($error !== '' || $api->not_sent) {
            release_order($sql, $intent, 'reserved', $error !== '' ? $error : 'not sent');
            log_event('order', 'failed', ['intent' => $intent, 'api' => $apis, 'error' => $error]);
            bot('sendMessage', ['chat_id' => $chat_id2, 'text' => "❌ نعتذر، تعذر تنفيذ الطلب من المصدر.\nلم يُخصم أي مبلغ من رصيدك."]);
            foreach(admins_with('orders') as $one){
                bot('sendMessage', ['chat_id' => $one, 'text' => "#خطأ_طلب\nالخدمة : $num — $name\napi : $apis\nالخطأ : " . ($error ?: 'تعذر الاتصال')]);
            }
            return;
        }
        if ($order_id === '' || $order_id === '0') {
            // لا نعرف هل نفذ المزود الطلب: لا استرجاع ولا إعادة إرسال قبل المراجعة
            $sql->sql_edit('sanad_order_intents', 'status', 'unknown', 'id', $intent);
            log_event('order', 'unknown', ['intent' => $intent, 'api' => $apis]);
            bot('sendMessage', ['chat_id' => $chat_id2, 'text' => "⏳ طلبك قيد المراجعة لأن المزود لم يؤكد استلامه.\nالمبلغ محجوز، وسيُنفذ الطلب أو يعود إلى رصيدك."]);
            foreach(admins_with('orders') as $one){
                bot('sendMessage', ['chat_id' => $one, 'text' => "⚠️ طلب غير مؤكد رقم $intent يحتاج مراجعة\n/pending"]);
            }
            return;
        }

        $waiting = ['user' => $id2, 'caption' => $cap, 'ms_user' => 0, 'ms_channel' => 0, 'order_id' => $order_id,
            'api' => $apis, 'price' => $price_order, 'num_order' => $num_order, 'link' => $link];
        try {
            record_placed($sql, $intent, $waiting);
        } catch (Throwable $e) {
            log_event('error', 'record failed: ' . $e->getMessage(), ['intent' => $intent, 'provider_order' => $order_id]);
            $sql->sql_edit('sanad_order_intents', 'status', 'unknown', 'id', $intent);
            foreach(admins_with('orders') as $one){
                bot('sendMessage', ['chat_id' => $one, 'text' => "⚠️ طلب مقبول لدى المزود ولم يُسجل:\n/placed $intent $order_id"]);
            }
            return;
        }
        log_event('order', 'placed', ['intent' => $intent, 'api' => $apis, 'order' => $order_id, 'user' => $id2]);
        bot('editmessagetext', ['chat_id' => $chat_id2, 'message_id' => $message_id2, 'text' => "✅ تم تأكيد الطلب"]);
        $cap2 = "
🛍︙الخدمة : $name
♻️︙كود الخدمة : $codeserv
🎛︙رقم الطلب : $mm
🛎︙سعر الألف : $price_k2 $coin_name
📥︙العدد المطلوب : $num_order
⚜︙تم خصم : $price_order2 $coin_name
✅︙رصيدك قبل الطلب : $coin2 $coin_name
📌︙رصيدك بعد الطلب : $coin_after2 $coin_name

🔗︙الرابط : $link
";
        $stut = '⏳ حالة الطلب : جار التنفيذ...';
        $for_user = bot('sendMessage', ['chat_id' => $chat_id2, 'text' => $tlb.$cap2.$stut, 'disable_web_page_preview' => true]);
        $f_user = $for_user->result->message_id ?? 0;
        $f_chat = 0;
        if ($ch !== '') {
            $for_chat = bot('sendMessage', ['chat_id' => $ch, 'text' => $tlb.$cap.$stut, 'parse_mode'=>'markdown',
                'disable_web_page_preview' => true, 'reply_markup' => json_encode(['inline_keyboard' => $my_bot])]);
            $f_chat = $for_chat->result->message_id ?? 0;
        }
        $sql->query('UPDATE order_waiting SET ms_user=?, ms_channel=? WHERE order_id=? AND api=?', [$f_user, $f_chat, $order_id, $apis]);
        $b = $api->balance();
        $balance = $b->balance ?? '?';
        $cap_for_admin = "#طلب_جديد\nالعضو : $first_name ($id2)\nالخدمة : $name ($codeserv / $num)\nرقم الطلب : $mm\nالعدد : $num_order\nالسعر : $price_order$\nرصيد العضو : $coin$ ← $coin_after$\napi $apis — رصيد المزود : $balance$\nالرابط : $link\n";
        foreach(cfg('notify_orders') !== 'off' ? admins_with('orders') : [] as $one){
            bot('sendMessage', ['chat_id' => $one, 'text' => $cap_for_admin.$stut, 'disable_web_page_preview' => true]);
        }
    }
    if ($exdata[0] == 'done' && !$confirm_ok){
        bot('answerCallbackQuery',[
            'callback_query_id'=>$update->callback_query->id,
            'text'=>"انتهى هذا العرض، اطلب الخدمة من جديد", 
            'show_alert'=>true,
            'cache_time'=> 20
        ]);
        return;
    }
    if($data == 'addusers'){
        $jsons["$id2"] = null;
        state_put('data.json', "$id2", $jsons["$id2"] ?? null);
        $but = $sql->sql_readarray('buttons');
        $serv = [];
        foreach ($but as $button) {
            $code = $button['code'];
            $name = $button['name'];
            if (is_off($code)) { continue; }
            $serv[] = [['text' => $name, 'callback_data' => "selcetdivi|".$code]];
        }
        $serv[] = [['text' => "إلغاء ورجوع", 'callback_data' => "back2"]];
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => "🚀 خدمات سند باي\n\nاختر المنصة المطلوبة 👇",
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $serv
            ])
        ]);
    }
    if($exdata[0] == 'selcetdivi'){
        $but = $sql->sql_select_all('divi', 'codedivi', $exdata[1]);
        $serv = [];
        foreach ($but as $button) {
            $code = $button['code'];
            $name = $button['name'];
            $cap = $button['caption'];
            if (is_off($code) || is_off($exdata[1])) { continue; }
            $serv[] = [['text' => $name, 'callback_data' => "selcetcoll|".$code]];
        }
        $serv[] = [['text' => "إلغاء ورجوع", 'callback_data' => "addusers"]];
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => ($cap ?? '') ?: ($sql->sql_select('buttons', 'code', $exdata[1])['caption'] ?? 'اختر القسم'),
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $serv
            ])
        ]);
    }

    if ($exdata[0] == 'fmfm'){
        bot('answerCallbackQuery',[
            'callback_query_id'=>$update->callback_query->id,
            'text'=>"جاري تحميل الخدمات ...", 
            'show_alert'=>false,
            'cache_time'=> 20
        ]);
        }
        if ($exdata[0] == 'selcetcoll'){
        bot('answerCallbackQuery',[
            'callback_query_id'=>$update->callback_query->id,
            'text'=>"جاري تحميل الخدمات ...", 
            'show_alert'=>false,
            'cache_time'=> 20
        ]);
        
        $but = $sql->sql_select_all('serv', 'code', $exdata[1]);
        $qq = $sql->sql_select('divi', 'code', $exdata[1]);

        $sq = $sql->sql_select('users', 'user', $id2);
        $mycoin = $sq['mycoin'];
        $info_coin = get_coin_info($mycoin);
        $coin_name = $info_coin[1];

        $cap = $qq['caption'];
        #return;
        $serv = [];
        $serv[] = [['text' => "🛍︙نوع الخدمة", 'callback_data' => "no"]];
        $serv[] = [['text' => '💷︙السعر 1K', 'callback_data' => "no"], ['text' => "ادنى ◁ اقصى 📊", 'callback_data' => "no"]];
        foreach ($but as $ser) {
            $code = $ser['codeserv'];
            $name = $ser['name'];
            $num = $ser['num'];
            $apis = $ser['api'];
            $prec_c = $ser['precent'];
            $g = service_open($sql, $ser) ? get_serv($apis, $num) : false;
            if(!$g){
                continue;
            }
            $rate = $g['rate'];
            #$sq = $sql->sql_select('serv', 'codeserv', $code);
            $price = sale_price($ser, $rate) * $info_coin[0];
            $min = $g['min'];
            $max = $g['max'];
            $serv[] = [['text' => $name.' 🏆', 'callback_data' => "selcetserv|".$num."|".$code]];
            $serv[] = [['text' => $price.'↤'.$coin_name, 'callback_data' => "selcetserv|".$num."|".$code], ['text' => shortNumber($max).' ⇆ '.shortNumber($min).' 📊', 'callback_data' => "selcetserv|".$num."|".$code]];
            $g = '';
        }
        $serv[] = [['text' => "إلغاء ورجوع", 'callback_data' => "addusers"]];
        $v = bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => $cap,
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $serv
            ])
        ]);
        #file_put_contents('t.txt', 'sss', FILE_APPEND);

    }

    if($exdata[0] == 'selcetserv'){
        $jsons["$id2"]["data"] = 'link';
        $jsons["$id2"]["serv"] = $exdata[1];
        $jsons["$id2"]["codeserv"] = $exdata[2];
        state_put('data.json', "$id2", $jsons["$id2"] ?? null);
        $sq = $sql->sql_select('serv', 'codeserv', $exdata[2]);
        $cap = $sq['caption'];
        $prec_c = $sq['precent'];
        $num = $sq['num'];
        $apis = $sq['api'];

        $sqsq = $sql->sql_select('users', 'user', $id2);
        $mycoin = $sqsq['mycoin'];
        $info_coin = get_coin_info($mycoin);
        $coin_name = $info_coin[1];

        $g = $sq && service_open($sql, $sq) ? get_serv($apis, $num) : false;
        $rate = $g['rate'] ?? 0;
        $price = $sq ? sale_price($sq, $rate) * $info_coin[0] : 0;
        if (!$g) { bot('answerCallbackQuery', ['callback_query_id'=>$update->callback_query->id, 'text'=>'الخدمة غير متاحة حالياً', 'show_alert'=>true]); state_put('data.json', "$id2", null); return; }
        $min = shortNumber($g['min']);
        $max = shortNumber($g['max']);
        $ms = "
💰︙السعر لكل الف عضو : $price $coin_name

🚀︙الحد الأدنى للطلب : $min
🏆︙الحد الأقصى للطلب : $max


✅︙أرسل الآن الرابط
        ";
        bot('editmessagetext', [
            'chat_id' => $chat_id2,
            'message_id' => $message_id2,
            'text' => $cap."\n".$ms,
            'parse_mode' => "MarkDown",
            'disable_web_page_preview' => true,
            'reply_markup' => json_encode([
                'inline_keyboard' => $back_add
            ])
        ]);
    }
}

