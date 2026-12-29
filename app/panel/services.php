<?php
/*
 * الأقسام والخدمات. المستويات: c = قسم رئيسي (buttons) · d = قسم فرعي (divi) · s = خدمة (serv)
 */
require_once __DIR__ . '/../providers.php';

function new_code() { return '#' . substr(bin2hex(random_bytes(8)), 0, 10); }
/** [الجدول، عمود الكود، اسم النوع] */
function level_info($l) {
    return ['c' => ['buttons', 'code', 'القسم الرئيسي'], 'd' => ['divi', 'code', 'القسم الفرعي'], 's' => ['serv', 'codeserv', 'الخدمة']][$l] ?? null;
}
function item_row($l, $code) {
    $i = level_info($l);
    return $i ? Panel::$sql->sql_select($i[0], $i[1], $code) : false;
}
function item_back($l, $row) {
    if ($l === 'c') { return 'a:sv'; }
    return $l === 'd' ? "a:sv.c:{$row['codedivi']}" : "a:sv.d:{$row['code']}";
}
function mark($code) { return is_off($code) ? '⚫ ' : '🟢 '; }
function provider_label($n) {
    $p = provider($n);
    return $p ? $p->name() : "مصدر $n (محذوف)";
}

route('sv', 'services', function ($page = 0) {
    $all = Panel::$sql->sql_readarray('buttons');
    list($items, $pg, $at) = pager($all, $page, 8, 'a:sv:');
    $rows = [];
    foreach ($items as $b) { $rows[] = [btn(mark($b['code']) . $b['name'], "a:sv.c:{$b['code']}")]; }
    screen('الأقسام والخدمات', 'الأقسام الرئيسية (المنصات): ' . count($all) . " · صفحة $at\nالأقسام الفرعية: " . Panel::$sql->sql_readarray_count('divi')
        . ' · الخدمات: ' . Panel::$sql->sql_readarray_count('serv'),
        array_merge($rows, $pg, [[btn('➕ قسم رئيسي', 'a:sv.addc')]], nav()));
});

function item_controls($l, $code) {
    return [
        [btn('✏️ الاسم', "a:sv.e:$l:name:$code"), btn('✏️ الوصف', "a:sv.e:$l:caption:$code")],
        [btn(is_off($code) ? '🟢 تفعيل' : '⚫ تعطيل', "a:sv.t:$l:$code"), btn('🗑 حذف', "a:sv.del:$l:$code")],
    ];
}
route('sv.c', 'services', function ($code, $page = 0) {
    $c = item_row('c', $code);
    if (!$c) { panel_dispatch('sv', []); return; }
    $subs = Panel::$sql->sql_select_all('divi', 'codedivi', $code);
    list($items, $pg, $at) = pager($subs, $page, 8, "a:sv.c:$code:");
    $rows = [];
    foreach ($items as $d) { $rows[] = [btn(mark($d['code']) . $d['name'], "a:sv.d:{$d['code']}")]; }
    screen($c['name'], 'الحالة: ' . on_off(!is_off($code)) . "\nالوصف: {$c['caption']}\nالأقسام الفرعية: " . count($subs) . " · صفحة $at",
        array_merge($rows, $pg, [[btn('➕ قسم فرعي', "a:sv.addd:$code")]], item_controls('c', $code), nav('a:sv')));
});
route('sv.d', 'services', function ($code, $page = 0) {
    $d = item_row('d', $code);
    if (!$d) { panel_dispatch('sv', []); return; }
    $servs = Panel::$sql->sql_select_all('serv', 'code', $code);
    list($items, $pg, $at) = pager($servs, $page, 8, "a:sv.d:$code:");
    $rows = [];
    foreach ($items as $s) { $rows[] = [btn(mark($s['codeserv']) . $s['name'], "a:sv.s:{$s['codeserv']}")]; }
    screen($d['name'], 'الحالة: ' . on_off(!is_off($code)) . "\nالوصف: {$d['caption']}\nالخدمات: " . count($servs) . " · صفحة $at",
        array_merge($rows, $pg, [[btn('➕ خدمة يدوياً', "a:sv.adds:$code"), btn('📥 استيراد من مصدر', "a:sv.imp:$code")]],
            item_controls('d', $code), nav("a:sv.c:{$d['codedivi']}")));
});
route('sv.s', 'services', function ($code) {
    $s = item_row('s', $code);
    if (!$s) { panel_dispatch('sv', []); return; }
    $fixed = cfg('fixed', [])[$code] ?? null;
    screen($s['name'], 'الحالة: ' . on_off(!is_off($code)) . "\nالكود: $code\nالمصدر: " . provider_label($s['api'])
        . "\nرقم الخدمة لدى المصدر: {$s['num']}\nنسبة الربح: " . (float) $s['precent'] . "%\nسعر ثابت للألف: "
        . ($fixed === null ? 'لا (حسب النسبة)' : money_fmt($fixed)) . "\nالوصف: {$s['caption']}", array_merge([
        [btn('✏️ رقم الخدمة', "a:sv.e:s:num:$code"), btn('🔗 المصدر', "a:sv.api:$code")],
        [btn('✏️ نسبة الربح', "a:sv.e:s:precent:$code"), btn('💲 سعر ثابت', "a:sv.e:s:fixed:$code")],
        [btn('📂 نقل لقسم آخر', "a:sv.mv:$code"), btn('🧪 فحص لدى المصدر', "a:sv.test:$code")],
    ], item_controls('s', $code), nav("a:sv.d:{$s['code']}")));
});

/* ---------- تعديل ---------- */
function edit_fields() {
    return ['name' => 'الاسم', 'caption' => 'الوصف', 'num' => 'رقم الخدمة', 'precent' => 'نسبة الربح %', 'fixed' => 'السعر الثابت للألف $'];
}
route('sv.e', 'services', function ($l, $field, $code) {
    $row = item_row($l, $code);
    if (!$row || !isset(edit_fields()[$field])) { return; }
    $now = $field === 'fixed' ? (cfg('fixed', [])[$code] ?? 'لا يوجد') : $row[$field];
    ask('sv.value', ['l' => $l, 'f' => $field, 'code' => $code], 'تعديل ' . edit_fields()[$field],
        "الحالي: $now\n\nأرسل القيمة الجديدة." . ($field === 'fixed' ? "\nأرسل 0 لإلغاء السعر الثابت." : ''), "a:sv.$l:$code");
});
/** يعيد رسالة الخطأ أو null */
function check_field($field, $v) {
    if ($v === '') { return 'أرسل نصاً'; }
    if ($field === 'name' && (mb_strlen($v) > 60 || strpos($v, "\n") !== false)) { return 'الاسم سطر واحد حتى 60 حرفاً'; }
    if ($field === 'caption' && mb_strlen($v) > 900) { return 'الوصف حتى 900 حرف'; }
    if ($field === 'num' && !preg_match('/^\d{1,12}$/', $v)) { return 'رقم الخدمة أرقام فقط'; }
    if (($field === 'precent' || $field === 'fixed') && (!is_amount($v) || $v > 100000)) { return 'أرسل رقماً صحيحاً'; }
    return null;
}
input('sv.value', 'services', function ($message, $c) {
    $v = trim((string) ($message->text ?? ''));
    if ($err = check_field($c['f'], $v)) { ask_again($err); return; }
    $i = level_info($c['l']);
    if (!item_row($c['l'], $c['code'])) { done('العنصر لم يعد موجوداً', 'a:sv'); return; }
    if ($c['f'] === 'fixed') {
        $fixed = cfg('fixed', []);
        if ((float) $v <= 0) { unset($fixed[$c['code']]); } else { $fixed[$c['code']] = (float) $v; }
        cfg_set('fixed', (object) $fixed);
    } else {
        Panel::$sql->sql_edit($i[0], $c['f'], $v, $i[1], $c['code']);
    }
    audit(Panel::$sql, Panel::$uid, 'تعديل ' . $i[2], edit_fields()[$c['f']] . ": $v ({$c['code']})");
    done('تم الحفظ', "a:sv.{$c['l']}:{$c['code']}");
});

route('sv.t', 'services', function ($l, $code) {
    if (!item_row($l, $code)) { return; }
    $off = !is_off($code);
    set_off($code, $off);
    audit(Panel::$sql, Panel::$uid, ($off ? 'تعطيل ' : 'تفعيل ') . level_info($l)[2], $code);
    toast($off ? 'تم التعطيل وأُخفي عن العملاء' : 'تم التفعيل');
    panel_dispatch("sv.$l", [$code]);
});
route('sv.del', 'services', function ($l, $code) {
    $row = item_row($l, $code);
    if (!$row) { return; }
    $warn = ['c' => "\nسيُحذف معه كل أقسامه الفرعية وخدماتها.", 'd' => "\nستُحذف معه كل خدماته.", 's' => ''][$l];
    confirm('تأكيد الحذف', "حذف «{$row['name']}» نهائياً؟$warn", "a:sv.delok:$l:$code", "a:sv.$l:$code");
});
route('sv.delok', 'services', function ($l, $code) {
    $row = item_row($l, $code);
    if (!$row) { toast('محذوف مسبقاً'); panel_dispatch('sv', []); return; }
    Panel::$sql->transaction(function ($sql) use ($l, $code) {
        if ($l === 'c') {
            foreach ($sql->sql_select_all('divi', 'codedivi', $code) as $d) { $sql->sql_del('serv', 'code', $d['code']); }
            $sql->sql_del('divi', 'codedivi', $code);
            $sql->sql_del('buttons', 'code', $code);
        } elseif ($l === 'd') {
            $sql->sql_del('serv', 'code', $code);
            $sql->sql_del('divi', 'code', $code);
        } else {
            $sql->sql_del('serv', 'codeserv', $code);
        }
    });
    set_off($code, false);
    audit(Panel::$sql, Panel::$uid, 'حذف ' . level_info($l)[2], $row['name']);
    toast('تم الحذف');
    $back = explode(':', item_back($l, $row));
    panel_dispatch($back[1], array_slice($back, 2));
});

/* ---------- إضافة قسم ---------- */
route('sv.addc', 'services', function () { ask('sv.cat', ['parent' => null], 'قسم رئيسي جديد', 'أرسل اسم القسم (مثال: تليجرام)', 'a:sv'); });
route('sv.addd', 'services', function ($parent) {
    if (item_row('c', $parent)) { ask('sv.cat', ['parent' => $parent], 'قسم فرعي جديد', 'أرسل اسم القسم الفرعي (مثال: مشاهدات)', "a:sv.c:$parent"); }
});
input('sv.cat', 'services', function ($message, $c, $st) {
    $v = trim((string) ($message->text ?? ''));
    if (!isset($c['name'])) {
        if ($err = check_field('name', $v)) { ask_again($err); return; }
        ask('sv.cat', $c + ['name' => $v], 'وصف القسم', 'أرسل وصف القسم الذي يراه العميل', $st['back']);
        return;
    }
    if ($err = check_field('caption', $v)) { ask_again($err); return; }
    $code = new_code();
    if ($c['parent'] === null) {
        Panel::$sql->sql_write('buttons', ['code' => $code, 'name' => $c['name'], 'caption' => $v]);
    } else {
        Panel::$sql->sql_write('divi', ['code' => $code, 'name' => $c['name'], 'codedivi' => $c['parent'], 'caption' => $v]);
    }
    audit(Panel::$sql, Panel::$uid, 'إضافة قسم', $c['name']);
    done("أُضيف القسم «{$c['name']}»", ($c['parent'] === null ? 'a:sv.c:' : 'a:sv.d:') . $code);
});

/* ---------- إضافة خدمة ---------- */
function provider_buttons($cb) {
    $buttons = [];
    foreach (provider_list() as $n => $p) { $buttons[] = btn(($p->usable() ? '🟢 ' : '⚫ ') . $p->name(), $cb . $n); }
    return chunk2($buttons);
}
route('sv.adds', 'services', function ($sub) {
    if (item_row('d', $sub)) { ask('sv.new', ['sub' => $sub], 'خدمة جديدة', 'أرسل اسم الخدمة', "a:sv.d:$sub"); }
});
input('sv.new', 'services', function ($message, $c, $st) {
    $v = trim((string) ($message->text ?? ''));
    $step = !isset($c['name']) ? 'name' : (!isset($c['num']) ? 'num' : (!isset($c['api']) ? 'api' : (!isset($c['caption']) ? 'caption' : 'precent')));
    if ($step === 'api') { screen('اختر المصدر', 'اضغط على المصدر من الأزرار', array_merge(provider_buttons('a:sv.newapi:'), [[btn('✖️ إلغاء', 'a:x')]])); return; }
    if ($err = check_field($step, $v)) { ask_again($err); return; }
    $c[$step] = $v;
    if ($step === 'name') { ask('sv.new', $c, 'رقم الخدمة', 'أرسل رقم الخدمة كما هو لدى المصدر', $st['back']); return; }
    if ($step === 'num') {
        admin_state_set(Panel::$uid, ['a' => 'sv.new', 'c' => $c, 'back' => $st['back']]);
        screen('اختر المصدر', 'من أي موقع تُنفَّذ الخدمة؟', array_merge(provider_buttons('a:sv.newapi:'), [[btn('✖️ إلغاء', 'a:x')]]));
        return;
    }
    if ($step === 'caption') {
        ask('sv.new', $c, 'نسبة الربح', 'أرسل نسبة الربح % (الافتراضية ' . cfg('default_margin', 30) . ')', $st['back']);
        return;
    }
    $code = new_code();
    Panel::$sql->sql_write('serv', ['code' => $c['sub'], 'name' => $c['name'], 'codeserv' => $code, 'num' => $c['num'],
        'api' => $c['api'], 'caption' => $c['caption'], 'precent' => $c['precent']]);
    audit(Panel::$sql, Panel::$uid, 'إضافة خدمة', $c['name']);
    done("أُضيفت الخدمة «{$c['name']}»", "a:sv.s:$code");
});
route('sv.newapi', 'services', function ($n) {
    $st = admin_state(Panel::$uid);
    if (($st['a'] ?? '') !== 'sv.new' || !isset($st['c']['num']) || !provider($n)) { toast('انتهت صلاحية الخطوة', true); return; }
    ask('sv.new', $st['c'] + ['api' => $n], 'وصف الخدمة', 'أرسل الوصف الذي يراه العميل', $st['back']);
});

/* ---------- تغيير المصدر والنقل والفحص ---------- */
route('sv.api', 'services', function ($code) {
    if (item_row('s', $code)) { screen('اختر المصدر', 'المصدر الجديد للخدمة', array_merge(provider_buttons("a:sv.apiok:$code:"), nav("a:sv.s:$code"))); }
});
route('sv.apiok', 'services', function ($code, $n) {
    if (!item_row('s', $code) || !provider($n)) { return; }
    Panel::$sql->sql_edit('serv', 'api', $n, 'codeserv', $code);
    audit(Panel::$sql, Panel::$uid, 'تغيير مصدر خدمة', "$code → " . provider_label($n));
    toast('تم الحفظ');
    panel_dispatch('sv.s', [$code]);
});
route('sv.mv', 'services', function ($code, $page = 0) {
    $s = item_row('s', $code);
    if (!$s) { return; }
    list($items, $pg) = pager(Panel::$sql->sql_readarray('divi'), $page, 8, "a:sv.mv:$code:");
    $rows = [];
    foreach ($items as $d) {
        $parent = item_row('c', $d['codedivi']);
        $rows[] = [btn(($parent['name'] ?? '?') . ' ← ' . $d['name'], "a:sv.mvok:$code:{$d['code']}")];
    }
    screen('نقل الخدمة', "اختر القسم الجديد لـ«{$s['name']}»", array_merge($rows, $pg, nav("a:sv.s:$code")));
});
route('sv.mvok', 'services', function ($code, $sub) {
    if (!item_row('s', $code) || !item_row('d', $sub)) { return; }
    Panel::$sql->sql_edit('serv', 'code', $sub, 'codeserv', $code);
    audit(Panel::$sql, Panel::$uid, 'نقل خدمة', "$code → $sub");
    toast('تم النقل');
    panel_dispatch('sv.s', [$code]);
});
route('sv.test', 'services', function ($code) {
    $s = item_row('s', $code);
    if (!$s) { return; }
    $p = provider($s['api']);
    $found = null;
    foreach ($p ? (array) $p->services() : [] as $x) {
        if (is_object($x) && isset($x->service) && $x->service == $s['num']) { $found = $x; break; }
    }
    if (!$found) { toast('لم يُعثر على الخدمة لدى المصدر، أو تعذر الاتصال به', true); return; }
    toast("✅ موجودة\nسعر المصدر للألف: {$found->rate}$\nسعر البيع: " . money_fmt(sale_price($s, $found->rate))
        . "\nالحدود: {$found->min} - {$found->max}", true);
});

/* ---------- استيراد من قائمة المصدر ---------- */
route('sv.imp', 'services', function ($sub) {
    if (item_row('d', $sub)) { screen('استيراد خدمة', 'اختر المصدر', array_merge(provider_buttons("a:sv.impp:$sub:"), nav("a:sv.d:$sub"))); }
});
/** قائمة خدمات المصدر مع تصفية اختيارية */
function provider_catalog($n, $filter = '') {
    $p = provider($n);
    $list = $p ? $p->services() : null;
    if (!is_array($list)) { return null; }
    return array_values(array_filter($list, function ($x) use ($filter) {
        return is_object($x) && isset($x->service, $x->rate) && preg_match('/^\d{1,12}$/', (string) $x->service)
            && ($filter === '' || mb_stripos($x->service . ' ' . ($x->name ?? '') . ' ' . ($x->category ?? ''), $filter) !== false);
    }));
}
route('sv.impp', 'services', function ($sub, $n, $page = 0) {
    $st = admin_state(Panel::$uid);
    $filter = ($st['a'] ?? '') === 'sv.filter' && $st['c']['n'] == $n ? (string) ($st['c']['q'] ?? '') : '';
    $list = provider_catalog($n, $filter);
    if ($list === null) { toast('تعذر جلب الخدمات. افحص المصدر من «المواقع والمصادر»', true); return; }
    list($items, $pg, $at) = pager($list, $page, 8, "a:sv.impp:$sub:$n:");
    $rows = [];
    foreach ($items as $x) { $rows[] = [btn(short("{$x->service} · {$x->rate}$ · " . ($x->name ?? ''), 55), "a:sv.impok:$sub:$n:{$x->service}")]; }
    screen('خدمات ' . provider_label($n), count($list) . " خدمة · صفحة $at" . ($filter !== '' ? "\nبحث: $filter" : '')
        . "\nاضغط على خدمة لإضافتها بنسبة ربح " . cfg('default_margin', 30) . '%',
        array_merge($rows, $pg, [[btn('🔎 بحث', "a:sv.find:$sub:$n")]], nav("a:sv.d:$sub")));
});
route('sv.find', 'services', function ($sub, $n) {
    ask('sv.filter', ['sub' => $sub, 'n' => $n], 'بحث في خدمات المصدر', 'أرسل كلمة من اسم الخدمة أو رقمها', "a:sv.imp:$sub");
});
input('sv.filter', 'services', function ($message, $c, $st) {
    $q = trim((string) ($message->text ?? ''));
    if ($q === '' || mb_strlen($q) > 50) { ask_again('أرسل كلمة قصيرة'); return; }
    admin_state_set(Panel::$uid, ['a' => 'sv.filter', 'c' => ['q' => $q] + $c, 'back' => $st['back']]);
    panel_dispatch('sv.impp', [$c['sub'], $c['n']]);
});
route('sv.impok', 'services', function ($sub, $n, $num) {
    if (!item_row('d', $sub)) { return; }
    foreach (Panel::$sql->sql_select_all('serv', 'code', $sub) as $s) {
        if ($s['api'] == $n && $s['num'] == $num) { toast('مضافة مسبقاً في هذا القسم', true); return; }
    }
    foreach (provider_catalog($n) ?? [] as $x) {
        if ((string) $x->service !== (string) $num) { continue; }
        $name = mb_substr(trim((string) ($x->name ?? "خدمة $num")), 0, 60);
        Panel::$sql->sql_write('serv', ['code' => $sub, 'name' => $name, 'codeserv' => new_code(), 'num' => $num, 'api' => $n,
            'caption' => $name, 'precent' => cfg('default_margin', 30)]);
        audit(Panel::$sql, Panel::$uid, 'استيراد خدمة', $name);
        toast("✅ أُضيفت: $name", true);
        return;
    }
    toast('الخدمة لم تعد موجودة لدى المصدر', true);
});
