#!/usr/bin/env python3
"""اختبارات سند باي من الطرف إلى الطرف. تتطلب MariaDB محلية. لا اتصال خارجياً.
   python3 tests/run.py   (متغيرات: TEST_DB_USER TEST_DB_PASS)"""
import json, os, random, shutil, sqlite3, subprocess, sys, tempfile, threading, time, urllib.request, urllib.error
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
T = tempfile.mkdtemp(prefix='sanadtest-')
ADMIN = 8825820386
SECRET = 'testsecret_0123456789abcdef012345'
DBU, DBP, DBN = os.environ.get('TEST_DB_USER', 'sanadtest'), os.environ.get('TEST_DB_PASS', 'sanadtest'), 'sanad_test'
ENV = dict(os.environ, APP_ENV='testing', SANAD_ENV_FILE=T + '/none', SANAD_STORAGE=T + '/storage', MOCK_DIR=T,
           BOT_TOKEN='123456:TESTTOKEN_abcdefghijklmnopqrstuvwxyz', BOT_USERNAME='sanadbay_test_bot', WEBHOOK_SECRET=SECRET,
           DB_HOST='localhost', DB_USER=DBU, DB_PASSWORD=DBP, DB_NAME=DBN, TELEGRAM_API_BASE='http://127.0.0.1:8791',
           PROVIDER_TIMEOUT='2', PHP_CLI_SERVER_WORKERS='8', SUPPORT_URL='https://t.me/example_support',
           ORDERS_CHANNEL_ID='-1001111111111', PAYMENT_METHODS='kuraimi,usdt', CRON_BATCH='50',
           CRON_SECRET='cronsecret_0123456789abcdef0123')
for n in range(1, 7):
    ENV[f'PROVIDER_{n}_KEY'] = f'KEY_SECRET_{n}_zzzz'
    ENV[f'PROVIDER_{n}_URL'] = f'http://127.0.0.1:8791/p{n}'
results = []
def sh(cmd, **kw): return subprocess.run(cmd, capture_output=True, text=True, env=ENV, cwd=ROOT, **kw)
DRIVER = os.environ.get('TEST_DRIVER', 'mysql')
ENV['DB_DRIVER'] = DRIVER
def db(q):
    if DRIVER == 'sqlite':
        con = sqlite3.connect(T + '/storage/sanad.sqlite', timeout=20)
        try:
            rows = con.execute(q).fetchall(); con.commit()
        finally: con.close()
        fmt = lambda v: 'NULL' if v is None else (str(int(v)) if isinstance(v, float) and v.is_integer() else str(v))
        return [[fmt(v) for v in r] for r in rows]
    r = subprocess.run(['mysql', '-u', DBU, f'-p{DBP}', '-N', '-B', '--default-character-set=utf8mb4', DBN, '-e', q], capture_output=True, text=True, check=True)
    return [l.split('\t') for l in r.stdout.splitlines()]
def one(q): r = db(q); return r[0][0] if r else None
def coin(u): return round(float(one(f"SELECT coin FROM users WHERE user='{u}'") or -999), 6)
def ctl(**kw): open(T + '/ctl.json', 'w').write(json.dumps(kw))
def calls(): 
    try: return [json.loads(l) for l in open(T + '/calls.jsonl', encoding='utf-8')]
    except FileNotFoundError: return []
def clear(): open(T + '/calls.jsonl', 'w').close()
def texts(to=None): return [c['data'].get('text', '') for c in calls() if c['t'] == 'tg' and (to is None or c['data'].get('chat_id') == str(to))]
def adds(): return [c for c in calls() if c['t'] == 'prov' and c['data'].get('action') == 'add']
uid = [1000]
def post(update, secret=SECRET):
    req = urllib.request.Request('http://127.0.0.1:8792/webhook.php', json.dumps(update).encode(), {'Content-Type': 'application/json'})
    if secret is not None: req.add_header('X-Telegram-Bot-Api-Secret-Token', secret)
    try:
        with urllib.request.urlopen(req, timeout=40) as r: return r.status
    except urllib.error.HTTPError as e: return e.code
def nid(): uid[0] += 1; return uid[0]
def msg(u, text=None, chat='private', secret=SECRET, **extra):
    m = {'message_id': nid(), 'chat': {'id': u, 'type': chat}, 'from': {'id': u, 'first_name': 'تجربة_أ'}, **extra}
    if text is not None: m['text'] = text
    code = post({'update_id': nid(), 'message': m}, secret)
    confirm(u)
    return code
def confirm(u):
    for c in reversed(calls()):
        m = c['data'].get('reply_markup') if c.get('t') == 'tg' and c['data'].get('chat_id') == str(u) else None
        for row in json.loads(m).get('inline_keyboard', []) if m else []:
            for b in row:
                if b.get('callback_data', '').startswith('done|'): quotes[u] = b['callback_data']
        if m and u in quotes: break
    return quotes.get(u, 'done')
quotes = {}
def cbu(u, data):
    if data == 'done': data = confirm(u)
    return {'update_id': nid(), 'callback_query': {'id': str(nid()), 'from': {'id': u, 'first_name': 'T'}, 'message': {'message_id': 5, 'chat': {'id': u, 'type': 'private'}}, 'data': data}}
def cb(u, data): return post(cbu(u, data))
def test(name, goal, expected):
    def deco(fn):
        try:
            clear(); ctl()
            ok, actual = fn()
        except Exception as e:
            ok, actual = False, f'استثناء: {e!r}'
        results.append((name, goal, expected, actual, bool(ok)))
        print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else f'  -> {actual}'))
        return fn
    return deco
def money(op, u, amount):
    cb(ADMIN, f'a:m.ask:{op}'); msg(ADMIN, str(u)); msg(ADMIN, str(amount)); cb(ADMIN, 'a:m.do')
def fund(u, amount): money('charge', u, amount)
def price(key, value): cb(ADMIN, f'a:pr.edit:{key}'); msg(ADMIN, str(value))
def toasts(): return [c['data'].get('text', '') for c in calls() if c.get('method') == 'answerCallbackQuery' and c['data'].get('text')]
def start_user(u): msg(u, '/start')
def order_to_confirm(u, link, qty='1000', serv='101', code='#svc1'):
    cb(u, f'selcetserv|{serv}|{code}'); msg(u, link); msg(u, qty)

# ---- تجهيز ----
if DRIVER == 'mysql': subprocess.run(['mysql', '-u', DBU, f'-p{DBP}', '-e', f'DROP DATABASE IF EXISTS {DBN}; CREATE DATABASE {DBN} CHARACTER SET utf8mb4'], check=True, capture_output=True)
mig = sh(['php', 'bin/migrate.php'])
procs = [subprocess.Popen(['php', '-S', '127.0.0.1:8791', 'tests/mock.php'], cwd=ROOT, env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL),
         subprocess.Popen(['php', '-S', '127.0.0.1:8792', '-t', 'public'], cwd=ROOT, env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)]
time.sleep(1.5)
db("INSERT INTO buttons(code,name,caption) VALUES('#sec1','تليجرام','اختر القسم')")
db("INSERT INTO divi(code,name,codedivi,caption) VALUES('#div1','مشاهدات','#sec1','خدمات المشاهدات')")
for code, api, num in [('#svc1',1,101),('#svc2',2,101),('#svc3',3,101),('#svc4',4,101),('#svc5',5,101),('#svc6',6,101)]:
    db(f"INSERT INTO serv(code,name,codeserv,num,api,caption,precent) VALUES('#div1','خدمة {api}','{code}','{num}','{api}','وصف',50)")
A, B, C = 111111, 222222, 333333
PRICE = 3.0  # rate 2 + 50% لكل 1000

try:
    @test('ترحيل قاعدة البيانات', 'إنشاء الجداول على قاعدة فارغة وتكرار آمن', 'نجاح مرتين')
    def _():
        r = sh(['php', 'bin/migrate.php']); return mig.returncode == 0 and r.returncode == 0, (mig.stdout + r.stdout).strip()
    @test('Webhook بلا سر', 'منع انتحال Telegram', '403 دون أي أثر')
    def _():
        a = msg(ADMIN, 'م', secret=None); b = msg(ADMIN, 'م', secret='x' * 32)
        return a == b == 403 and not calls(), f'{a},{b}, calls={len(calls())}'
    @test('أمر /help', 'تعليمات مع أزرار', 'رسالة تعليمات')
    def _():
        msg(A, '/help'); t = texts(A)
        return any('تعليمات' in x for x in t) and any(c['data'].get('reply_markup') for c in calls() if c.get('method') == 'sendMessage'), t[:1]
    @test('/start دون Inline Mode', 'رفض Telegram لزر الدعوة', 'يعاد الإرسال دون الزر')
    def _():
        ctl(noinline=True); msg(A, '/start'); m = [c for c in calls() if c.get('method') == 'sendMessage' and 'مرحباً' in c['data'].get('text', '')]
        return len(m) == 2 and 'switch_inline_query' not in m[-1]['data']['reply_markup'] and 'addusers' in m[-1]['data']['reply_markup'], len(m)
    @test('/start وتسجيل المستخدم', 'ترحيب باسم سند باي وصف في users', 'رسالة + مستخدم واحد')
    def _():
        start_user(A); start_user(B)
        t = texts(A); n = one(f"SELECT COUNT(*) FROM users WHERE user='{A}'")
        return any('SANAD BAY' in x and 'ثقة تليق بك' in x for x in t) and n == '1', f'users={n}, welcome={len(t)}'
    @test('الأزرار دون روابط فارغة', 'عدم إرسال زر url غير مضبوط', 'لا url فارغ؛ الأزرار الأساسية موجودة')
    def _():
        msg(A, '/start'); m = [c for c in calls() if c['data'].get('reply_markup')][-1]
        kb = json.loads(m['data']['reply_markup'])['inline_keyboard']; flat = [b for r in kb for b in r]
        return all(b.get('url') != '' for b in flat) and any(b.get('callback_data') == 'addusers' for b in flat), [b['text'] for b in flat]
    @test('القوائم والشاشات', 'كل أزرار العميل ترد دون خطأ', 'رد لكل زر')
    def _():
        silent = []
        for d in ['addusers', 'selcetdivi|#sec1', 'selcetcoll|#div1', 'mama', 'help', 'my', 'myaccount', 'changecoin', 'selectcoin|usd', 'sendmoney', 'fofo', 'fafs', 'back2']:
            clear(); cb(A, d)
            if not any(c['method'] == 'editmessagetext' for c in calls() if c['t'] == 'tg'): silent.append(d)
        return not silent, f'بلا رد: {silent}'
    @test('إخفاء الإجماليات المالية', 'العميل لا يرى أرصدة كل العملاء', 'تظهر للمدير فقط')
    def _():
        cb(A, 'myaccount'); a = '\n'.join(texts(A)); clear(); start_user(ADMIN); cb(ADMIN, 'myaccount'); m = '\n'.join(texts(ADMIN))
        return 'إجمالي أرصدة' not in a and 'إجمالي أرصدة' in m, 'مطابق'
    @test('الاشتراك الإجباري', 'منع غير المشترك', 'رسالة اشتراك ولا تسجيل')
    def _():
        open(T + '/storage/data/config.json', 'w').write('{"channel":"@sanad_test","runchannel":"run"}')
        ctl(member='left'); start_user(444444); t = texts(444444)
        os.remove(T + '/storage/data/config.json')
        return any('اشترك' in x for x in t) and not any('مرحباً' in x for x in t), t[:1]
    @test('المحادثات الجماعية', 'تجاهل الأوامر خارج الخاص', 'لا رد')
    def _():
        msg(ADMIN, 'م', chat='group'); return not calls(), len(calls())
    @test('لوحة المدير', 'المدير يفتح اللوحة ويفحص المزودين', 'لوحة + 6 أرصدة دون مفاتيح')
    def _():
        msg(ADMIN, 'م'); t = '\n'.join(texts(ADMIN))
        for n in range(1, 7): cb(ADMIN, f'a:pv.test:{n}'); cb(ADMIN, f'a:pv.v:{n}')
        every = json.dumps([c for c in calls() if c['t'] == 'tg'], ensure_ascii=False)
        got = sum('50.0' in x for x in toasts())
        return 'لوحة إدارة سند باي' in t and got == 6 and 'KEY_SECRET' not in every, f'{got}'
    @test('منع انتحال المدير', 'مستخدم عادي لا ينفذ أوامر الإدارة', 'لا لوحة ولا رصيد ولا تغيير إعداد')
    def _():
        msg(A, 'م'); msg(A, '/stop'); msg(A, '/admin'); cb(A, 'a:m.ask:charge'); msg(A, str(A)); msg(A, '1000'); cb(A, 'a:m.do'); cb(A, 'a:set.run'); cb(A, f'a:ad.add')
        cfg = os.path.exists(T + '/storage/data/config.json')
        return coin(A) == 0 and not cfg and not any('لوحة إدارة' in x for x in texts(A)), f'coin={coin(A)} cfg={cfg}'
    @test('الشحن اليدوي من المدير', 'إضافة رصيد وتسجيله', 'رصيد 10 وسجل في ledger')
    def _():
        fund(A, 10); l = one(f"SELECT COUNT(*) FROM sanad_ledger WHERE user='{A}' AND reason='admin_charge'")
        return coin(A) == 10 and l == '1', f'coin={coin(A)} ledger={l}'
    @test('رفض مبالغ الإدارة غير الصالحة', 'سالب أو نص', 'لا تغيير')
    def _():
        cb(ADMIN, 'a:m.ask:charge'); msg(ADMIN, str(A)); msg(ADMIN, '-5'); msg(ADMIN, 'abc'); cb(ADMIN, 'a:m.do'); cb(ADMIN, 'a:x')
        return coin(A) == 10, coin(A)
    @test('خصم الرصيد من المدير', 'حذف رصيد', '10 - 1 ثم إرجاعه')
    def _():
        money('deduct', A, 1); c = coin(A); fund(A, 1)
        return c == 9 and coin(A) == 10, f'{c} -> {coin(A)}'
    @test('تنفيذ الطلب عبر المزودين 1-6', 'إرسال وتسجيل وخصم مرة واحدة لكل مزود', '6 طلبات، خصم 18')
    def _():
        fund(B, 20); bad = []
        for n in range(1, 7):
            before = coin(B); clear(); order_to_confirm(B, f'https://t.me/chan{n}', code=f'#svc{n}'); cb(B, 'done')
            a = adds()
            if not (len(a) == 1 and a[0]['n'] == n and round(before - coin(B), 6) == PRICE): bad.append((n, len(a), before - coin(B)))
        w = one(f"SELECT COUNT(*) FROM order_waiting WHERE user='{B}'")
        return not bad and w == '6' and coin(B) == 2, f'bad={bad} waiting={w} coin={coin(B)}'
    @test('النقر المزدوج المتزامن', 'تأكيدان متزامنان للعرض نفسه', 'طلب واحد وخصم واحد')
    def _():
        order_to_confirm(A, 'https://t.me/race1'); clear(); before = coin(A)
        th = [threading.Thread(target=post, args=(cbu(A, 'done'),)) for _ in range(8)]
        [t.start() for t in th]; [t.join() for t in th]
        return len(adds()) == 1 and round(before - coin(A), 6) == PRICE, f'adds={len(adds())} debit={before - coin(A)}'
    @test('إعادة إرسال التحديث نفسه', 'Telegram يكرر التحديث', 'تنفيذ واحد')
    def _():
        order_to_confirm(A, 'https://t.me/replay1'); clear(); u = cbu(A, 'done'); post(u); post(u)
        return len(adds()) == 1, len(adds())
    @test('منع تكرار الرابط', 'طلب ثان لرابط قيد التنفيذ', 'رفض بلا خصم')
    def _():
        before = coin(A); clear(); cb(A, 'selcetserv|101|#svc1'); msg(A, 'https://t.me/race1')
        return any('قيد التنفيذ لهذا الرابط' in x for x in texts(A)) and coin(A) == before, texts(A)[-1:]
    @test('رابط واحد من مستخدمين معاً', 'سباق على نفس الرابط', 'طلب واحد فقط')
    def _():
        fund(B, 10); order_to_confirm(A, 'https://t.me/shared'); order_to_confirm(B, 'https://t.me/shared'); total = coin(A) + coin(B); clear()
        th = [threading.Thread(target=post, args=(cbu(u, 'done'),)) for u in (A, B)]
        [t.start() for t in th]; [t.join() for t in th]
        return len(adds()) == 1 and round(total - coin(A) - coin(B), 6) == PRICE, f'adds={len(adds())}'
    @test('تزوير رقم الخدمة في الزر', 'دفع سعر رخيص وأخذ خدمة أغلى', 'يُحسب السعر من الخدمة المسجلة')
    def _():
        fund(A, 10); order_to_confirm(A, 'https://t.me/forge1', serv='999'); before = coin(A); clear(); cb(A, 'done'); a = adds()
        return len(a) == 1 and a[0]['data']['service'] == '101' and round(before - coin(A), 6) == PRICE, f'debit={before - coin(A)}'
    @test('رصيد غير كاف عند التأكيد', 'رصيد تغير بين العرض والتأكيد', 'لا طلب ولا رصيد سالب')
    def _():
        start_user(C); fund(C, 3); order_to_confirm(C, 'https://t.me/c1'); money('deduct', C, 2); clear(); cb(C, 'done')
        return not adds() and coin(C) == 1, f'adds={len(adds())} coin={coin(C)}'
    @test('رفض المزود', 'خطأ صريح عند إنشاء الطلب', 'لا خصم نهائي، الرابط متاح ثانية')
    def _():
        fund(A, 20); before = coin(A); order_to_confirm(A, 'https://t.me/err1'); ctl(add='error'); cb(A, 'done')
        c1 = coin(A); ctl(); order_to_confirm(A, 'https://t.me/err1'); cb(A, 'done')
        return c1 == before and round(before - coin(A), 6) == PRICE, f'{before} {c1} {coin(A)}'
    @test('انقطاع أثناء الإرسال (مهلة)', 'لا نعرف نتيجة المزود', 'المبلغ محجوز، لا إعادة إرسال، حالة unknown')
    def _():
        before = coin(A); order_to_confirm(A, 'https://t.me/to1'); ctl(add='timeout'); clear(); cb(A, 'done')
        st = one("SELECT status FROM sanad_order_intents WHERE link='https://t.me/to1'")
        return st == 'unknown' and len(adds()) == 1 and round(before - coin(A), 6) == PRICE, f'{st} adds={len(adds())}'
    @test('استرجاع المدير للطلب غير المؤكد', '/refund_intent مرتين', 'استرجاع مرة واحدة')
    def _():
        i = one("SELECT id FROM sanad_order_intents WHERE link='https://t.me/to1'"); before = coin(A)
        msg(ADMIN, '/pending'); msg(ADMIN, f'/refund_intent {i}'); msg(ADMIN, f'/refund_intent {i}')
        return round(coin(A) - before, 6) == PRICE, coin(A) - before
    @test('استجابة تالفة ثم /placed', 'HTTP 502 ثم تأكيد المدير', 'ينتقل إلى order_waiting دون خصم ثان')
    def _():
        order_to_confirm(A, 'https://t.me/g1'); ctl(add='garbage'); cb(A, 'done'); before = coin(A)
        i = one("SELECT id FROM sanad_order_intents WHERE link='https://t.me/g1'"); msg(ADMIN, f'/placed {i} 555001')
        w = one("SELECT COUNT(*) FROM order_waiting WHERE order_id='555001'")
        return w == '1' and coin(A) == before, f'waiting={w}'
    @test('المزود غير متاح للاتصال', 'رفض الاتصال', 'لا خصم')
    def _():
        order_to_confirm(A, 'https://t.me/down1'); before = coin(A)
        ENV2 = dict(ENV, PROVIDER_1_URL='http://127.0.0.1:1/x')
        p = subprocess.Popen(['php', '-S', '127.0.0.1:8793', '-t', 'public'], cwd=ROOT, env=ENV2, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL); time.sleep(.7)
        req = urllib.request.Request('http://127.0.0.1:8793/webhook.php', json.dumps(cbu(A, 'done')).encode(), {'X-Telegram-Bot-Api-Secret-Token': SECRET})
        urllib.request.urlopen(req, timeout=30); p.terminate()
        return coin(A) == before, f'{before} {coin(A)}'
    def cron(): return sh(['php', 'app/check.php'])
    @test('متابعة: قيد التنفيذ', 'لا تغيير', 'الأرصدة والطلبات كما هي')
    def _():
        before = (coin(A), coin(B), one('SELECT COUNT(*) FROM order_waiting')); r = cron()
        return r.returncode == 0 and before == (coin(A), coin(B), one('SELECT COUNT(*) FROM order_waiting')), r.stderr[:200]
    @test('متابعة: ملغي + تشغيلان متزامنان', 'استرجاع كامل مرة واحدة', 'كل طلب مغلق يسترجع مرة')
    def _():
        owed = {u: float(one(f"SELECT COALESCE(SUM(price),0) FROM order_waiting WHERE user='{u}'")) for u in (A, B)}
        before = {u: coin(u) for u in (A, B)}; ctl(status={'status': 'Canceled'})
        th = [threading.Thread(target=cron) for _ in range(4)]; [t.start() for t in th]; [t.join() for t in th]; cron()
        got = {u: round(coin(u) - before[u], 6) for u in (A, B)}
        return all(got[u] == round(owed[u], 6) for u in owed) and one('SELECT COUNT(*) FROM order_waiting') == '0', f'owed={owed} got={got}'
    @test('متابعة: مكتمل', 'إغلاق دون استرجاع', 'order_done=Completed')
    def _():
        order_to_confirm(A, 'https://t.me/done1'); cb(A, 'done'); before = coin(A); ctl(status={'status': 'Completed'}); clear(); cron()
        return coin(A) == before and any('مكتمل' in x for x in texts(A)) and one("SELECT COUNT(*) FROM order_done WHERE type='Completed'") == '1', texts(A)[:1]
    @test('متابعة: مكتمل جزئياً', 'استرجاع المتبقي فقط', '250 من 1000 = 0.75، ومتبقٍ مبالغ لا يتجاوز السعر')
    def _():
        order_to_confirm(A, 'https://t.me/p1'); cb(A, 'done'); before = coin(A); ctl(status={'status': 'Partial', 'remains': '250'}); cron(); d1 = round(coin(A) - before, 6)
        order_to_confirm(A, 'https://t.me/p2'); cb(A, 'done'); before = coin(A); ctl(status={'status': 'Partial', 'remains': '999999'}); cron(); d2 = round(coin(A) - before, 6)
        return d1 == 0.75 and d2 == PRICE, f'{d1} {d2}'
    @test('تحويل الرصيد', 'خصم المرسل وإضافة المستلم مع العمولة', 'مجموع محفوظ ناقص العمولة')
    def _():
        price('sel', 10); a, b = coin(A), coin(B)
        cb(A, 'sendmoney'); msg(A, str(B)); msg(A, '2')
        return round(a - coin(A), 6) == 2 and round(coin(B) - b, 6) == 1.8, f'{a - coin(A)} {coin(B) - b}'
    @test('تحويلات غير صالحة', 'سالب/أكبر من الرصيد/للنفس/مجهول', 'لا تغيير')
    def _():
        a, b = coin(A), coin(B)
        for to, amt in [(B, '-5'), (B, '999999'), (A, '1'), (987654321, '1'), (B, '1e3')]:
            cb(A, 'sendmoney'); msg(A, str(to)); msg(A, amt); cb(A, 'back2')
        return (coin(A), coin(B)) == (a, b), f'{coin(A)} {coin(B)}'
    @test('حقن SQL', 'محاولات عبر الأزرار والرسائل والأوامر', 'لا تغيير في الأرصدة أو الجداول')
    def _():
        before = db('SELECT user,coin FROM users ORDER BY user')
        for p in ["usd', coin='999999", "x' OR '1'='1"]: cb(A, f'selectcoin|{p}')
        cb(A, "selcetcoll|x' OR '1'='1"); cb(A, "selcetserv|101|x'; DROP TABLE users;--")
        msg(A, '/start'); cb(A, 'selcetserv|101|#svc1'); msg(A, "https://t.me/a'),('1"); msg(ADMIN, "/get_user 1' OR '1'='1")
        cb(ADMIN, 'a:sv.addc'); msg(ADMIN, "قسم ' \" ; DROP TABLE users; --"); msg(ADMIN, "وصف'")
        stored = one("SELECT COUNT(*) FROM buttons WHERE name LIKE '%DROP TABLE%'")
        return db('SELECT user,coin FROM users ORDER BY user') == before and stored == '1', f'stored_as_text={stored}'
    @test('أقسام وخدمات من اللوحة', 'إضافة قسم فرعي وخدمة ثم حذفها', 'تظهر ثم تختفي')
    def _():
        cb(ADMIN, 'a:sv.addd:#sec1'); msg(ADMIN, 'قسم اختبار'); msg(ADMIN, 'وصف')
        d = one("SELECT code FROM divi WHERE name='قسم اختبار'")
        cb(ADMIN, f'a:sv.adds:{d}'); msg(ADMIN, 'خدمة اختبار'); msg(ADMIN, '101'); cb(ADMIN, 'a:sv.newapi:2'); msg(ADMIN, 'وصف'); msg(ADMIN, '20')
        n1 = one("SELECT COUNT(*) FROM serv WHERE name='خدمة اختبار'"); cb(ADMIN, f'a:sv.delok:d:{d}')
        n2 = one("SELECT COUNT(*) FROM serv WHERE name='خدمة اختبار'")
        return n1 == '1' and n2 == '0', f'{n1} {n2}'
    @test('الإحالة والتحقق', 'دعوة، تحقق جهة اتصال، مكافأة مرة، ثم عمولة 2%', 'مكافأة 0.5 ثم 2% من الشحن')
    def _():
        price('invite', '0.5'); N = 555555; a = coin(A)
        msg(N, f'/start {A}'); msg(N, contact={'user_id': N, 'phone_number': '967700000000'}); d1 = round(coin(A) - a, 6)
        msg(N, contact={'user_id': N, 'phone_number': '967700000000'}); d2 = round(coin(A) - a, 6); msg(N, '/start'); a2 = coin(A); fund(N, 100)
        ref = one(f"SELECT fromuser FROM users WHERE user='{N}'")
        return d1 == d2 == 0.5 and ref == str(A) and round(coin(A) - a2, 6) == 2, f'{d1} {d2} ref={ref} c={coin(A)-a2}'
    @test('رقم من دولة محظورة', 'سياسة الحظر الأصلية', 'حظر')
    def _():
        N = 666666; msg(N, f'/start {A}'); msg(N, contact={'user_id': N, 'phone_number': '12025550100'}); clear(); msg(N, '/start')
        return any('لا يمكنك' in x for x in texts(N)), texts(N)
    @test('حظر وإلغاء حظر', '/ban و /unban', 'منع ثم سماح، ولا يُحظر المدير')
    def _():
        msg(ADMIN, f'/ban {B}'); clear(); msg(B, '/start'); x = any('لا يمكنك' in t for t in texts(B))
        msg(ADMIN, f'/unban {B}'); clear(); msg(B, '/start'); y = any('مرحباً' in t for t in texts(B)); msg(ADMIN, f'/ban {ADMIN}'); clear(); msg(ADMIN, 'م')
        return x and y and bool(texts(ADMIN)), f'{x} {y}'
    @test('إيقاف وتشغيل البوت', '/stop و /run', 'رسالة تحديث للعميل ثم عودة')
    def _():
        msg(ADMIN, '/stop'); clear(); msg(A, '/start'); x = any('التحديث' in t for t in texts(A)); msg(ADMIN, '/run'); clear(); msg(A, '/start')
        return x and any('مرحباً' in t for t in texts(A)), x
    @test('ملف تفاصيل طلباتي', 'إرسال المستند ثم حذفه', 'مستند ولا ملف متبقٍ')
    def _():
        cb(A, 'mystat'); d = [c for c in calls() if c.get('method') == 'sendDocument']
        left = [f for f in os.listdir(T + '/storage/files')]
        return len(d) == 1 and 'طلب' in d[0]['data']['document']['content'] and not left, f'{len(d)} {left}'
    @test('فشل تنسيق Markdown', 'اسم يكسر التنسيق', 'إعادة الإرسال كنص عادي')
    def _():
        r = sh(['php', '-r', 'require "app/val.php"; require "app/telegram.php"; define("API_KEY",$API_KEY); $r=bot("sendMessage",["chat_id"=>1,"text"=>"BAD_MD","parse_mode"=>"markdown"]); echo $r->ok?"ok":"no";'])
        return r.stdout == 'ok' and len(calls()) == 2, f'{r.stdout} calls={len(calls())}'
    @test('cron.php محمي', 'دون السر / بالسر', '403 ثم 200')
    def _():
        def get(h):
            try: return urllib.request.urlopen(urllib.request.Request('http://127.0.0.1:8792/cron.php', headers=h), timeout=30).status
            except urllib.error.HTTPError as e: return e.code
        a, b = get({}), get({'X-Cron-Secret': ENV['CRON_SECRET']})
        return (a, b) == (403, 200), f'{a},{b}'
    @test('حماية الأسرار في السجلات', 'لا توكن ولا مفاتيح في logs', 'خالية')
    def _():
        logs = ''.join(open(os.path.join(T, 'storage/logs', f)).read() for f in os.listdir(T + '/storage/logs'))
        bad = [s for s in ['TESTTOKEN', 'KEY_SECRET', SECRET] if s in logs]
        errs = [l for l in logs.splitlines() if '[error]' in l or '[php]' in l]
        return not bad and not errs, f'أسرار={bad} أخطاء={errs[:4]} أسطر={len(logs.splitlines())}'
    @test('مطابقة السجل المالي', 'رصيد كل مستخدم = مجموع حركاته', 'لا فروقات')
    def _():
        d = db('SELECT u.user,u.coin,COALESCE(SUM(l.delta),0) FROM users u LEFT JOIN sanad_ledger l ON l.user=u.user GROUP BY u.user,u.coin HAVING ABS(u.coin-COALESCE(SUM(l.delta),0))>0.000001')
        return not d, d
    @test('النسخ الاحتياطي والاستعادة', 'نسخ ثم تخريب ثم استعادة', 'تعود الأرصدة والأعضاء')
    def _():
        before = db('SELECT user,coin FROM users ORDER BY user'); m = open(T + '/storage/data/members.txt').read()
        r = sh(['php', 'bin/backup.php', T + '/bk']); d = r.stdout.strip()
        db('DELETE FROM users'); os.remove(T + '/storage/data/members.txt')
        x = sh(['php', 'bin/restore.php', d, '--yes'])
        return x.returncode == 0 and db('SELECT user,coin FROM users ORDER BY user') == before and open(T + '/storage/data/members.txt').read() == m, (r.stderr + x.stderr)[:200] or 'مطابق'
    @test('أداء أساسي', '100 طلب /start بعشرة متوازية', 'كلها 200؛ قياس الزمن')
    def _():
        out = []; t0 = time.time()
        def w(i):
            for k in range(10): out.append(msg(700000 + i, '/start'))
        th = [threading.Thread(target=w, args=(i,)) for i in range(10)]; [t.start() for t in th]; [t.join() for t in th]
        el = time.time() - t0
        return out == [200] * 100, f'{el:.1f}s، {100/el:.0f} طلب/ث (محاكي محلي)'
    @test('زر تأكيد قديم', 'الضغط على عرض سابق بعد عرض جديد', 'رفض العرض القديم وقبول الجديد')
    def _():
        fund(A, 30); order_to_confirm(A, 'https://t.me/old_a'); old = confirm(A); msg(A, '/start'); order_to_confirm(A, 'https://t.me/new_b'); new = confirm(A); clear()
        cb(A, old); n1 = len(adds()); cb(A, new)
        return old != new and n1 == 0 and len(adds()) == 1 and adds()[0]['data']['link'] == 'https://t.me/new_b', f'{n1} {len(adds())}'
    @test('/placed برقم مستخدم', 'المدير يكرر رقم طلب موجود', 'رفض دون مساس بالطلبين')
    def _():
        order_to_confirm(A, 'https://t.me/dupid'); ctl(add='garbage'); cb(A, 'done'); ctl()
        i = one("SELECT id FROM sanad_order_intents WHERE link='https://t.me/dupid'"); existing = one("SELECT order_id FROM order_waiting WHERE api='1' LIMIT 1")
        msg(ADMIN, f'/placed {i} {existing}'); n = one(f"SELECT COUNT(*) FROM order_waiting WHERE api='1' AND order_id='{existing}'")
        st = one(f'SELECT status FROM sanad_order_intents WHERE id={i}'); msg(ADMIN, f'/refund_intent {i}')
        return n == '1' and st == 'unknown', f'{n} {st}'
    @test('لا مكافأة دعوة لعضو قديم', 'ملف الأعضاء مفقود بعد ترقية', 'لا مكافأة ثانية')
    def _():
        start_user(888888); os.remove(T + '/storage/data/members.txt'); open(T + '/storage/data/members.txt', 'w').write(f'{A}\n'); before = coin(A)
        msg(888888, f'/start {A}'); msg(888888, contact={'user_id': 888888, 'phone_number': '967711111111'})
        return coin(A) == before, f'{before} {coin(A)}'
    @test('ترقية بوت قائم', 'نقل data/ القديم دون استبدال الموجود', 'يُنقل المفقود فقط')
    def _():
        old = T + '/olddata'; os.mkdir(old); open(old + '/members.txt', 'w').write('1234567\n'); open(old + '/ban.txt', 'w').write('7654321\n')
        keep = open(T + '/storage/data/members.txt').read()
        if os.path.exists(T + '/storage/data/ban.txt'): os.remove(T + '/storage/data/ban.txt')
        r = sh(['php', 'bin/migrate.php', '--import-data=' + old])
        return r.returncode == 0 and open(T + '/storage/data/ban.txt').read() == '7654321\n' and open(T + '/storage/data/members.txt').read() == keep, r.stdout.strip()[-200:]
    if DRIVER == 'mysql':
     @test('تحويل على جدول users دون عمود id', 'توافق مع قاعدة قائمة', 'ينجح التحويل')
     def _():
         db('ALTER TABLE users DROP COLUMN id'); fund(A, 5); a, b = coin(A), coin(B); cb(A, 'sendmoney'); msg(A, str(B)); msg(A, '1')
         return round(a - coin(A), 6) == 1 and coin(B) > b, f'{a - coin(A)}'
    exec(open(os.path.join(ROOT, 'tests/panel.py'), encoding='utf-8').read())
finally:
    for p in procs: p.terminate()

passed = sum(r[4] for r in results)
print(f'\n{passed}/{len(results)} passed')
if '--report' in sys.argv:
    with open(sys.argv[sys.argv.index('--report') + 1], 'w', encoding='utf-8') as f:
        f.write(json.dumps(results, ensure_ascii=False))
shutil.rmtree(T)
sys.exit(0 if passed == len(results) else 1)
