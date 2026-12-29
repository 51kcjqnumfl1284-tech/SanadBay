# اختبارات لوحة المالك. يُنفَّذ داخل run.py (نفس البيئة والدوال)
D, E, F = 901001, 901002, 901003
def shown(u=ADMIN): return '\n'.join(texts(u))
def buttons(u=ADMIN):
    out = []
    for c in calls():
        if c['t'] == 'tg' and c['data'].get('chat_id') == str(u) and c['data'].get('reply_markup'):
            out += [b for r in json.loads(c['data']['reply_markup']).get('inline_keyboard', []) for b in r]
    return out
def data_dir(f): return T + '/storage/data/' + f
def conf(): 
    try: return json.load(open(data_dir('config.json'), encoding='utf-8'))
    except FileNotFoundError: return {}
def pressed(u, data):
    clear(); cb(u, data); return shown(u)
def audit_has(action): return int(one(f"SELECT COUNT(*) FROM sanad_audit WHERE action LIKE '%{action}%'")) > 0
def cron_run(): return sh(['php', 'app/check.php'])
start_user(D); start_user(E); msg(ADMIN, '/start')

@test('زر لوحة التحكم', 'يظهر للمالك فقط في /start', 'للمالك نعم وللعميل لا')
def _():
    clear(); msg(ADMIN, '/start'); a = any(b.get('callback_data') == 'a:home' for b in buttons())
    clear(); msg(D, '/start'); b = any(b.get('callback_data') == 'a:home' for b in buttons(D))
    return a and not b, f'{a} {b}'

@test('الزحف على كل أزرار اللوحة', 'ضغط كل زر يظهر في أي شاشة (عدا تأكيدات الحذف/الاستعادة)', 'كل زر له رد، لا زر منتهٍ، لا أزرار مخالفة')
def _():
    seen, queue, silent, dead = set(), ['a:home'], [], []
    # الزحف يضغط أزرار التعطيل والتبديل فعلياً، فنحفظ الحالة ونعيدها بعده
    def copy_db(src, dst):
        a, b = sqlite3.connect(src), sqlite3.connect(dst); a.backup(b); a.close(); b.close()
    copy_db(T + '/storage/sanad.sqlite', T + '/snap.sqlite'); shutil.copytree(T + '/storage/data', T + '/snapdata')
    skip = ('ok:', ':ok', 'a:bk.go', 'a:n.send', 'a:pr.allok', 'a:m.do', 'a:m.altok', 'a:set.run', 'a:set.sub')
    while queue and len(seen) < 700:
        d = queue.pop(0)
        if d in seen: continue
        seen.add(d)
        if any(x in d for x in skip): continue
        clear(); cb(ADMIN, d)
        out = [c for c in calls() if c['t'] == 'tg' and c['method'] != 'answerCallbackQuery']
        if not out and not toasts(): silent.append(d)
        if any('لم يعد صالحاً' in x for x in toasts()): dead.append(d)
        for b in buttons():
            x = b.get('callback_data', '')
            if x.startswith('a:') and x not in seen: queue.append(x)
    bad = [c for c in calls() if c['t'] == 'bad']
    copy_db(T + '/snap.sqlite', T + '/storage/sanad.sqlite')
    shutil.rmtree(T + '/storage/data'); shutil.move(T + '/snapdata', T + '/storage/data')
    print(f'    pressed {len(seen)} distinct buttons')
    return len(seen) > 80 and not silent and not dead, f'n={len(seen)} silent={silent[:5]} dead={dead[:5]}'

@test('إعدادات البوت', 'اسم وترحيب وروابط تُحفظ وتظهر للعميل', 'تظهر ثم تعود للافتراضي')
def _():
    cb(ADMIN, 'a:set.edit:name'); msg(ADMIN, 'متجر الاختبار'); cb(ADMIN, 'a:set.edit:start'); msg(ADMIN, 'ترحيب خاص\nسطر ثان')
    cb(ADMIN, 'a:set.edit:support_url'); msg(ADMIN, 'ليس رابطاً'); rejected = 'https://' in shown()
    msg(ADMIN, 'https://t.me/newsupport')
    clear(); msg(D, '/start'); w = shown(D); clear(); msg(D, '/help'); urls = [b.get('url') for b in buttons(D)]
    saved = conf().get('name') == 'متجر الاختبار'
    cb(ADMIN, 'a:set.resetok:start'); cb(ADMIN, 'a:set.resetok:name'); cb(ADMIN, 'a:set.resetok:support_url'); clear(); msg(D, '/start')
    return saved and rejected and 'ترحيب خاص' in w and 'https://t.me/newsupport' in urls and 'ترحيب خاص' not in shown(D), f'{saved} {rejected} {w[:60]}'

@test('إيقاف البوت والاشتراك الإجباري من الأزرار', 'تبديل الحالة', 'يُمنع العميل ثم يعود')
def _():
    cb(ADMIN, 'a:set.run'); clear(); msg(D, '/start'); x = 'التحديث' in shown(D); cb(ADMIN, 'a:set.run')
    cb(ADMIN, 'a:set.edit:channel'); msg(ADMIN, '@sanad_chan'); ctl(member='left'); clear(); msg(D, '/start'); y = 'اشترك' in shown(D)
    cb(ADMIN, 'a:set.sub'); clear(); msg(D, '/start'); z = 'مرحباً' in shown(D); cb(ADMIN, 'a:set.sub'); cb(ADMIN, 'a:set.resetok:channel'); ctl()
    clear(); msg(D, '/start')
    return x and y and z and 'مرحباً' in shown(D), f'{x} {y} {z}'

@test('الدول المحظورة', 'إضافة مفتاح وحذفه', 'القائمة تتغير وتؤثر على التحقق')
def _():
    cb(ADMIN, 'a:set.banadd'); msg(ADMIN, '+967'); a = '+967' in conf()['ban_prefixes']
    N = 902000; msg(N, f'/start {D}'); msg(N, contact={'user_id': N, 'phone_number': '967700000001'}); clear(); msg(N, '/start'); b = 'لا يمكنك' in shown(N)
    cb(ADMIN, 'a:set.bandel'); msg(ADMIN, '967')
    return a and b and '+967' not in conf()['ban_prefixes'], f'{a} {b}'

@test('المنصات والأقسام', 'إضافة وتعديل وتعطيل وحذف', 'المعطّل يختفي عن العميل')
def _():
    cb(ADMIN, 'a:sv.addc'); msg(ADMIN, 'منصة جديدة'); msg(ADMIN, 'وصف المنصة'); c = one("SELECT code FROM buttons WHERE name='منصة جديدة'")
    cb(ADMIN, f'a:sv.e:c:name:{c}'); msg(ADMIN, 'منصة معدلة')
    clear(); cb(D, 'addusers'); a = any('منصة معدلة' == b['text'] for b in buttons(D))
    cb(ADMIN, f'a:sv.t:c:{c}'); clear(); cb(D, 'addusers'); b = any('منصة معدلة' == b['text'] for b in buttons(D))
    cb(ADMIN, f'a:sv.t:c:{c}'); clear(); cb(D, 'addusers'); c2 = any('منصة معدلة' == b['text'] for b in buttons(D))
    cb(ADMIN, f'a:sv.del:c:{c}'); still = one(f"SELECT COUNT(*) FROM buttons WHERE code='{c}'")
    cb(ADMIN, f'a:sv.delok:c:{c}'); gone = one(f"SELECT COUNT(*) FROM buttons WHERE code='{c}'")
    return a and not b and c2 and still == '1' and gone == '0', f'{a} {b} {c2} {still} {gone}'

@test('خدمة: تعديل وتعطيل', 'تعديل الحقول ثم تعطيل الخدمة', 'لا يمكن طلب المعطّلة حتى بزر قديم')
def _():
    cb(ADMIN, 'a:sv.e:s:name:#svc1'); msg(ADMIN, 'خدمة معدلة'); cb(ADMIN, 'a:sv.e:s:caption:#svc1'); msg(ADMIN, 'وصف جديد')
    cb(ADMIN, 'a:sv.e:s:num:#svc1'); msg(ADMIN, 'abc'); msg(ADMIN, '101')
    row = db("SELECT name,caption,num FROM serv WHERE codeserv='#svc1'")[0]
    fund(D, 50); order_to_confirm(D, 'https://t.me/off1'); cb(ADMIN, 'a:sv.t:s:#svc1'); before = coin(D); clear(); cb(D, 'done'); n = len(adds())
    clear(); cb(D, 'selcetcoll|#div1'); hidden = not any('خدمة معدلة' in b['text'] for b in buttons(D))
    cb(ADMIN, 'a:sv.t:s:#svc1'); clear(); cb(D, 'selcetcoll|#div1'); back = any('خدمة معدلة' in b['text'] for b in buttons(D))
    return row == ['خدمة معدلة', 'وصف جديد', '101'] and n == 0 and coin(D) == before and hidden and back, f'{row} adds={n} {hidden} {back}'

@test('الأسعار: نسبة وسعر ثابت', 'تغيير نسبة الربح ثم سعر ثابت ثم إلغاؤه', 'الخصم يطابق: 4 ثم 7 ثم 4')
def _():
    out = []
    cb(ADMIN, 'a:sv.e:s:precent:#svc1'); msg(ADMIN, '100')
    for i, fixed in enumerate([None, '7', '0']):
        if fixed is not None: cb(ADMIN, 'a:sv.e:s:fixed:#svc1'); msg(ADMIN, fixed)
        b = coin(D); order_to_confirm(D, f'https://t.me/price{i}'); cb(D, 'done'); out.append(round(b - coin(D), 6))
    cb(ADMIN, 'a:sv.e:s:precent:#svc1'); msg(ADMIN, '50')
    return out == [4, 7, 4], out

@test('نسبة ربح لكل الخدمات', 'تحتاج تأكيداً', 'لا تغيير قبل التأكيد، ثم كلها 25')
def _():
    cb(ADMIN, 'a:pr.all'); msg(ADMIN, '25'); a = one('SELECT COUNT(*) FROM serv WHERE precent=25'); cb(ADMIN, 'a:pr.allok')
    b = one('SELECT COUNT(*) FROM serv WHERE precent<>25'); db('UPDATE serv SET precent=50')
    return a == '0' and b == '0', f'{a} {b}'

@test('VIP والإحالة والعملات', 'تغيير المستويات ونسبة الإحالة وسعر الصرف', 'تُطبق فعلياً')
def _():
    cb(ADMIN, 'a:pr.vipedit'); msg(ADMIN, '10:20'); price('ref_percent', 10)
    N = 902100; msg(N, f'/start {D}'); msg(N, contact={'user_id': N, 'phone_number': '967700000002'}); msg(N, '/start'); d0 = coin(D)
    fund(N, 10); first = coin(N); ref = round(coin(D) - d0, 6); fund(N, 10); second = round(coin(N) - first, 6)
    cb(ADMIN, 'a:pr.curedit:s'); msg(ADMIN, '10'); cb(N, 'selectcoin|s'); clear(); msg(N, '/start'); cur = f'{coin(N) * 10:g} ريال سعودي' in shown(N)
    cb(ADMIN, 'a:pr.vipedit'); msg(ADMIN, '100:1\n200:2\n300:3\n400:4\n500:5'); price('ref_percent', 2)
    return ref == 1 and second == 12 and cur, f'ref={ref} second={second} cur={cur} {shown(N)[-60:]}'

@test('ربط موقع جديد', 'إضافة موقع ومفتاح وفحص واستيراد وتعطيل وحذف', 'يعمل بالكامل والمفتاح لا يظهر')
def _():
    cb(ADMIN, 'a:pv.add'); msg(ADMIN, 'موقعي'); msg(ADMIN, 'رابط سيئ'); msg(ADMIN, 'http://127.0.0.1:8791/p7'); clear(); msg(ADMIN, 'NEWKEY_SECRET_123456')
    deleted = any(c.get('method') == 'deleteMessage' for c in calls())
    cb(ADMIN, 'a:pv.test:7'); ok = any('الاتصال ناجح' in x for x in toasts())
    cb(ADMIN, 'a:sv.impp:#div1:7'); cb(ADMIN, 'a:sv.impok:#div1:7:101'); cb(ADMIN, 'a:sv.impok:#div1:7:101')
    rows = db("SELECT codeserv FROM serv WHERE api='7'"); code = rows[0][0]
    cb(ADMIN, 'a:sv.find:#div1:7'); n0 = len(calls()); msg(ADMIN, '999'); found = [b for b in buttons() if b.get('callback_data', '').startswith('a:sv.impok:')]
    b = coin(D); order_to_confirm(D, 'https://t.me/newsite', code=code); cb(D, 'done'); sent = adds()[-1]['n'] == 7 and coin(D) < b
    cb(ADMIN, 'a:pv.t:7'); b = coin(D); clear(); cb(D, f'selcetserv|101|{code}'); blocked = 'https' not in shown(D) and not any(x.get('data','') for x in adds())
    clear(); cb(D, 'selcetcoll|#div1'); msg(ADMIN, '/get_serv ' + code); cb(ADMIN, 'a:pv.t:7')
    cb(ADMIN, 'a:pv.del:7'); refused = any('لا يمكن حذفه' in x for x in toasts())
    ctl(status={'status': 'Completed'}); cron_run(); ctl()
    cb(ADMIN, f'a:sv.delok:s:{code}'); cb(ADMIN, 'a:pv.delok:7'); conf7 = json.load(open(data_dir('providers.json')))['7']
    everything = json.dumps([c for c in calls() if c['t'] == 'tg'], ensure_ascii=False)
    return deleted and ok and len(rows) == 1 and len(found) >= 1 and sent and refused and conf7 == {'deleted': True} and 'NEWKEY' not in everything, \
        f'del={deleted} ok={ok} rows={len(rows)} found={len(found)} sent={sent} refused={refused} conf={conf7}'

@test('تعديل رابط ومفتاح مزود مدمج', 'تغيير رابط المزود 2 من اللوحة', 'الطلبات تذهب للرابط الجديد')
def _():
    cb(ADMIN, 'a:pv.e:url:2'); msg(ADMIN, 'http://127.0.0.1:8791/p8'); cb(ADMIN, 'a:pv.e:name:2'); msg(ADMIN, 'المزود الثاني')
    order_to_confirm(D, 'https://t.me/url2', code='#svc2'); clear(); cb(D, 'done'); n = adds()[-1]['n'] if adds() else None
    cb(ADMIN, 'a:pv.e:url:2'); msg(ADMIN, 'http://127.0.0.1:8791/p2')
    return n == 8, n

@test('طلب إيداع: قبول ورفض', 'العميل يرسل الإثبات والمالك يقبل مرة واحدة', 'يُشحن مرة، والمرفوض لا يُشحن')
def _():
    cb(ADMIN, 'a:m.pme:details:kuraimi'); msg(ADMIN, 'حساب 123456 باسم سند')
    clear(); cb(E, 'mama'); a = any(b.get('callback_data') == 'w:m:kuraimi' for b in buttons(E))
    b0 = coin(E); clear(); cb(E, 'w:m:kuraimi'); d = 'حساب 123456' in shown(E); msg(E, 'abc'); msg(E, '10'); clear(); msg(E, photo=[{'file_id': 'PHOTO1'}])
    rid = one(f"SELECT id FROM sanad_requests WHERE user='{E}' ORDER BY id DESC"); told = any(b.get('callback_data') == f'a:m.r:{rid}' for b in buttons())
    held = coin(E) == b0
    clear(); cb(ADMIN, f'a:m.r:{rid}'); cb(ADMIN, f'a:m.proof:{rid}'); proof = any(c.get('method') == 'sendPhoto' for c in calls())
    cb(ADMIN, f'a:m.ok:{rid}'); mid = coin(E); cb(ADMIN, f'a:m.okok:{rid}'); cb(ADMIN, f'a:m.okok:{rid}'); got = round(coin(E) - b0, 6)
    cb(E, 'w:m:kuraimi'); msg(E, '5'); msg(E, 'حوالة 999'); r2 = one(f"SELECT MAX(id) FROM sanad_requests")
    assert f'#{r2}؟' in pressed(ADMIN, f'a:m.no:{r2}'); cb(ADMIN, f'a:m.nook:{r2}'); cb(ADMIN, f'a:m.okok:{r2}'); st = one(f"SELECT status FROM sanad_requests WHERE id={r2}")
    cb(E, 'w:m:kuraimi'); msg(E, '50'); msg(E, 'حوالة 7'); r3 = one(f"SELECT MAX(id) FROM sanad_requests"); c0 = coin(E)
    cb(ADMIN, f'a:m.alt:{r3}'); clear(); msg(ADMIN, '4'); assert 'بمبلغ 4$' in shown() and f'#{r3}' in shown(), shown(); cb(ADMIN, 'a:m.altok'); alt = round(coin(E) - c0, 6)
    return a and d and told and held and proof and mid == b0 and got == 10 and st == 'rejected' and alt == 4, f'{a} {d} {told} {held} {proof} got={got} {st} alt={alt}'

@test('طلب سحب', 'معطّل افتراضياً ثم طلب وتأكيد ورفض وقبول', 'حجز فوري، استرجاع عند الرفض')
def _():
    clear(); cb(E, 'w:wd'); off = 'غير متاح' in shown(E)
    cb(ADMIN, 'a:m.t:withdraw_on'); price('withdraw_min', 2); clear(); msg(E, '/start'); btn_ = any(b.get('callback_data') == 'w:wd' for b in buttons(E))
    b0 = coin(E); cb(E, 'w:wd'); msg(E, '1'); msg(E, '999999'); msg(E, '3'); msg(E, 'الكريمي 111 باسم فلان'); no_hold = coin(E) == b0
    cb(E, 'w:ok'); cb(E, 'w:ok'); held = round(b0 - coin(E), 6)
    r = one("SELECT MAX(id) FROM sanad_requests"); cb(ADMIN, f'a:m.nook:{r}'); cb(ADMIN, f'a:m.nook:{r}'); refunded = coin(E) == b0
    cb(E, 'w:wd'); msg(E, '2'); msg(E, 'حساب 5'); cb(E, 'w:ok'); r2 = one("SELECT MAX(id) FROM sanad_requests"); cb(ADMIN, f'a:m.okok:{r2}'); cb(ADMIN, f'a:m.nook:{r2}')
    paid = round(b0 - coin(E), 6); cb(ADMIN, 'a:m.t:withdraw_on')
    return off and btn_ and no_hold and held == 3 and refunded and paid == 2, f'{off} {btn_} {no_hold} held={held} {refunded} paid={paid}'

@test('وسائل الدفع', 'إضافة وتعطيل وحذف وتعطيل الإيداع', 'تظهر للعميل حسب الحالة')
def _():
    cb(ADMIN, 'a:m.pmadd'); clear(); msg(ADMIN, 'محفظة جيب'); assert '«محفظة جيب»' in shown(), shown(); k = [k for k, v in conf()['methods'].items() if v['name'] == 'محفظة جيب'][0]
    def seen(): clear(); cb(E, 'mama'); return any('محفظة جيب' in b['text'] for b in buttons(E))
    a = seen(); cb(ADMIN, f'a:m.pmt:{k}'); b = seen(); cb(ADMIN, f'a:m.pmt:{k}'); cb(ADMIN, f'a:m.pmdelok:{k}'); c = seen()
    cb(ADMIN, 'a:m.t:deposit_on'); clear(); cb(E, 'mama'); d = not any(x.get('callback_data', '').startswith('w:m:') for x in buttons(E)); cb(ADMIN, 'a:m.t:deposit_on')
    return a and not b and not c and d, f'{a} {b} {c} {d}'

@test('إدارة المستخدم: ملف وحظر وحذف', 'حظر وفك ثم حذف البيانات بتأكيد', 'يُحظر ويُحذف ويبقى السجل المالي')
def _():
    start_user(F); fund(F, 5); v = pressed(ADMIN, f'a:u.v:{F}'); card = 'الرصيد: 5$' in v and f'@u{F}' in v
    assert f'المستخدم {F}؟' in pressed(ADMIN, f'a:u.ban:{F}'); cb(ADMIN, f'a:u.banok:{F}'); clear(); msg(F, '/start'); x = 'لا يمكنك' in shown(F); cb(ADMIN, f'a:u.unban:{F}'); clear(); msg(F, '/start'); y = 'مرحباً' in shown(F)
    cb(ADMIN, f'a:u.msg:{F}'); clear(); msg(ADMIN, 'أهلاً'); m = any(c.get('method') == 'copyMessage' and c['data']['chat_id'] == str(F) for c in calls())
    led = 'شحن' in pressed(ADMIN, f'a:u.ledger:{F}')
    cb(ADMIN, f'a:u.del:{F}'); still = one(f"SELECT COUNT(*) FROM users WHERE user='{F}'"); cb(ADMIN, f'a:u.delok:{F}')
    gone = one(f"SELECT COUNT(*) FROM users WHERE user='{F}'"); ledger = int(one(f"SELECT COUNT(*) FROM sanad_ledger WHERE user='{F}'"))
    out = F'{F}\n' not in open(data_dir('members.txt')).read()
    return card and x and y and m and led and still == '1' and gone == '0' and ledger >= 2 and out, f'{card} {x} {y} {m} {led} {still} {gone} {ledger} {out}'

@test('الطلبات', 'تفاصيل وفحص حالة وإلغاء بإرجاع', 'إرجاع مرة واحدة')
def _():
    order_to_confirm(D, 'https://t.me/adm1'); cb(D, 'done'); oid = one("SELECT id FROM order_waiting WHERE link='https://t.me/adm1'")
    v = 'https://t.me/adm1' in pressed(ADMIN, f'a:o.v:waiting:{oid}')
    ctl(status={'status': 'In progress'}); clear(); cb(ADMIN, f'a:o.check:{oid}'); st = any('In progress' in x for x in toasts())
    b = coin(D); cb(ADMIN, f'a:o.close:Canceled:{oid}'); cb(ADMIN, f'a:o.closeok:Canceled:{oid}'); cb(ADMIN, f'a:o.closeok:Canceled:{oid}'); r = round(coin(D) - b, 6)
    order_to_confirm(D, 'https://t.me/adm2'); cb(D, 'done'); oid = one("SELECT id FROM order_waiting WHERE link='https://t.me/adm2'")
    b = coin(D); ctl(status={'status': 'Completed'}); cb(ADMIN, f'a:o.check:{oid}'); done_ = one("SELECT COUNT(*) FROM order_waiting WHERE link='https://t.me/adm2'")
    cb(ADMIN, 'a:o.find'); clear(); msg(ADMIN, str(D)); found = any(x.get('callback_data', '').startswith('a:o.v:done:') for x in buttons())
    return v and st and r == 3 and done_ == '0' and coin(D) == b and found, f'{v} {st} {r} {done_} {found}'

@test('المشرفون والصلاحيات', 'مشرف بصلاحية واحدة لا يتجاوزها', 'يرى قسمه فقط؛ الإزالة تمنعه')
def _():
    cb(ADMIN, 'a:ad.add'); msg(ADMIN, str(E)); cb(ADMIN, f'a:ad.p:{E}:users')
    h = pressed(E, 'a:home'); labels = [b['text'] for b in buttons(E)]
    only = '👥 المستخدمون' in labels and '💰 المالية' not in labels and '👮 المشرفون' not in labels
    b = coin(D); denied = []
    for d in ['a:m.ask:charge', 'a:ad', f'a:ad.p:{E}:money', 'a:bk.now', 'a:bk.restore', 'a:set.run', 'a:sv.delok:s:#svc2', f'a:m.charge:{D}', f'a:u.ledger:{D}']:
        clear(); cb(E, d)
        if not any('صلاحية' in x for x in toasts()): denied.append(d)
    msg(E, '/stop'); msg(E, '/refund_intent 1'); safe = conf().get('run') != 'stop' and coin(D) == b and one("SELECT COUNT(*) FROM serv WHERE codeserv='#svc2'") == '1'
    cb(E, f'a:u.banok:{ADMIN}'); safe = safe and str(ADMIN) not in (open(data_dir('ban.txt')).read() if os.path.exists(data_dir('ban.txt')) else '')
    cb(ADMIN, f'a:ad.p:{E}:money'); b = coin(D); cb(E, 'a:m.ask:charge'); msg(E, str(D)); msg(E, '1'); cb(E, 'a:m.do'); can_ = round(coin(D) - b, 6) == 1
    cb(ADMIN, f'a:ad.delok:{E}'); clear(); cb(E, 'a:home'); gone = any('للإدارة فقط' in x for x in toasts())
    return only and not denied and safe and can_ and gone, f'only={only} notdenied={denied} safe={safe} can={can_} gone={gone}'

@test('إلغاء الإدخال', 'زر الإلغاء يوقف الإدخال ويعود للشاشة', 'النص التالي لا يُنفذ')
def _():
    cb(ADMIN, 'a:pr.edit:invite'); before = conf().get('invite'); t = pressed(ADMIN, 'a:x'); msg(ADMIN, '999')
    cb(ADMIN, 'a:set.edit:name'); msg(ADMIN, '/cancel'); msg(ADMIN, 'اسم خاطئ')
    cb(ADMIN, 'a:m.ask:charge'); msg(ADMIN, str(D)); msg(ADMIN, '5'); cb(ADMIN, 'a:x'); b = coin(D); cb(ADMIN, 'a:m.do')
    return conf().get('invite') == before and 'الأسعار' in t and conf().get('name') != 'اسم خاطئ' and coin(D) == b, f'{t[:40]}'

@test('رسالة جماعية', 'مراجعة ثم تأكيد ثم إرسال بالمتابعة', 'تصل للجميع مرة واحدة وتُحصى الفاشلة')
def _():
    cb(ADMIN, 'a:n.bc'); clear(); msg(ADMIN, 'إعلان مهم'); pre = one('SELECT COUNT(*) FROM sanad_broadcast')
    cb(ADMIN, 'a:n.send'); cb(ADMIN, 'a:n.send'); n = int(one('SELECT COUNT(*) FROM users'))
    clear(); ctl(blocked=[str(D)]); 
    for _i in range(4): cron_run()
    got = [c['data']['chat_id'] for c in calls() if c.get('method') == 'copyMessage']
    row = db('SELECT status,sent,failed FROM sanad_broadcast')
    return pre == '0' and len(got) == len(set(got)) == n and row == [['done', str(n - 1), '1']], f'{pre} {len(got)}/{n} {row}'

@test('الإشعارات', 'تعطيل إشعار الطلبات والعضو الجديد', 'لا تصل بعد التعطيل')
def _():
    cb(ADMIN, 'a:n.t:notify_orders'); cb(ADMIN, 'a:n.t:notify_new_member'); order_to_confirm(D, 'https://t.me/quiet'); clear(); cb(D, 'done'); start_user(903000)
    q = not texts(ADMIN); cb(ADMIN, 'a:n.t:notify_orders'); cb(ADMIN, 'a:n.t:notify_new_member'); clear(); start_user(903001)
    return q and bool(texts(ADMIN)), f'quiet={q} {texts(ADMIN)[:1]}'

@test('الإحصائيات وسجل العمليات', 'أرقام حقيقية وعمليات مسجلة', 'تطابق القاعدة')
def _():
    s_ = pressed(ADMIN, 'a:st'); n = one('SELECT COUNT(*) FROM users'); l = pressed(ADMIN, 'a:log')
    return f'المستخدمون: {n}' in s_ and str(ADMIN) in l and audit_has('حظر') and audit_has('شحن') and audit_has('مشرف'), s_[:100]

@test('نسخ احتياطي واستعادة من Telegram', 'نسخة ثم تغيير ثم رفع الملف وتأكيد', 'تعود البيانات والإعدادات')
def _():
    cb(ADMIN, 'a:set.edit:slogan'); msg(ADMIN, 'شعار قبل النسخ')
    users = db('SELECT user,coin FROM users ORDER BY user'); servs = db('SELECT codeserv,name FROM serv ORDER BY codeserv')
    clear(); cb(ADMIN, 'a:bk.now'); sent = any(c.get('method') == 'sendDocument' for c in calls())
    os.makedirs(T + '/files', exist_ok=True); shutil.copy(T + '/lastdoc', T + '/files/BK1')
    fund(D, 77); cb(ADMIN, 'a:sv.delok:s:#svc6'); cb(ADMIN, 'a:set.edit:slogan'); msg(ADMIN, 'شعار بعد النسخ')
    open(T + '/files/BAD', 'wb').write(b'not a backup')
    cb(ADMIN, 'a:bk.restore'); clear(); msg(ADMIN, document={'file_id': 'BAD', 'file_size': 12}); bad = '❌' in shown()
    clear(); msg(ADMIN, document={'file_id': 'BK1', 'file_size': 1000}); asked = 'تأكيد الاستعادة' in shown()
    untouched = one("SELECT COUNT(*) FROM serv WHERE codeserv='#svc6'") == '0'
    clear(); cb(ADMIN, 'a:bk.go'); pre = any(c.get('method') == 'sendDocument' for c in calls())
    ok = db('SELECT user,coin FROM users ORDER BY user') == users and db('SELECT codeserv,name FROM serv ORDER BY codeserv') == servs and conf().get('slogan') == 'شعار قبل النسخ'
    fund(D, 1); works = audit_has('استعادة')
    return sent and bad and asked and untouched and pre and ok and works, f'{sent} {bad} {asked} {untouched} {pre} {ok} {works} {shown()[:80]}'

@test('النسخة اليومية', 'تفعيلها ثم تشغيل المتابعة مرتين', 'تُرسل مرة واحدة للمالك')
def _():
    cb(ADMIN, 'a:bk.auto'); clear(); cron_run(); cron_run(); n = [c for c in calls() if c.get('method') == 'sendDocument']; cb(ADMIN, 'a:bk.auto')
    return len(n) == 1 and n[0]['data']['chat_id'] == str(ADMIN), len(n)

@test('ترقية قاعدة الإنتاج', 'قاعدة قديمة دون الجداول الجديدة', 'تُنشأ تلقائياً دون مساس بالبيانات')
def _():
    if DRIVER != 'sqlite': return True, 'sqlite فقط'
    before = db('SELECT user,coin FROM users ORDER BY user')
    for t in ('sanad_requests', 'sanad_audit', 'sanad_broadcast'): db(f'DROP TABLE {t}')
    clear(); msg(D, '/start')
    return 'مرحباً' in shown(D) and db('SELECT user,coin FROM users ORDER BY user') == before and one('SELECT COUNT(*) FROM sanad_audit') == '0', shown(D)[:60]

@test('سلامة نهائية', 'لا أخطاء PHP ولا أزرار مخالفة ولا أسرار، والسجل المالي مطابق', 'خالية')
def _():
    logs = ''.join(open(os.path.join(T, 'storage/logs', f)).read() for f in os.listdir(T + '/storage/logs'))
    new = ('core.php', 'settings.php', 'prices.php', 'notify.php', 'services.php', 'providers.php', 'users.php', 'money.php', 'orders.php', 'admins.php', 'stats.php', 'backup.php', 'commands.php', 'wallet.php', 'backup_lib.php', 'check.php')
    errs = [l for l in logs.splitlines() if '[error]' in l or ('[php]' in l and (not os.environ.get('SANAD_DEBUG') or any('@ ' + f in l for f in new))) or 'BUTTON_DATA' in l or 'too long' in l]
    leaks = [x for x in ('TESTTOKEN', 'KEY_SECRET', 'NEWKEY', SECRET) if x in logs]
    d = db('SELECT u.user,u.coin FROM users u LEFT JOIN sanad_ledger l ON l.user=u.user GROUP BY u.user,u.coin HAVING ABS(u.coin-COALESCE(SUM(l.delta),0))>0.000001')
    return not errs and not leaks and not d, f'{errs[:4]} {leaks} {d}'
