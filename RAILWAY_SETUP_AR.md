# تشغيل سند باي على Railway (الخطة المجانية)

لا تضف بطاقة ولا تضغط Upgrade. لا يلزم حذف أي خدمة.

## 1. Volume الدائم (إلزامي)
| الإعداد | القيمة |
|---|---|
| المسار (Mount path) | `/data` |
| مربوط بـ | خدمة البوت |
| العدد | نسخة واحدة من الخدمة (Replicas = 1) |

محتواه: `sanad.sqlite` (القاعدة)، `data/` (الأعضاء والإعدادات)، `logs/`، `.webhook_secret`.
الخطة المجانية تتيح قرصاً واحداً 0.5GB. إن كان مربوطاً بخدمة أخرى فيها بيانات فلا تحذفه، وأرسل لي رسالة الخطأ.

## 2. المتغيرات
أضف `BOT_TOKEN` فقط. البقية في `railway.env.example`.

## 3أ. النشر من لوحة Railway (عبر GitHub)
1. أنشئ مستودعاً **خاصاً جديداً** (لا تعدّل المستودع الأصلي).
2. فك الحزمة وارفع محتواها كاملاً، بما فيه الملفات المخفية (`.dockerignore` و`.htaccess`). `Dockerfile` يكون في أعلى المستودع.
3. خدمة البوت ← Settings ← Source ← اربط المستودع. امسح Custom Start Command إن وُجد.
4. أضف القرص `/data` والمتغير `BOT_TOKEN`.
5. Settings ← Networking ← Generate Domain، المنفذ `8080`.
6. Deploy.

## 3ب. أو النشر من الحاسوب بـ Railway CLI (دون GitHub)
داخل المجلد الذي فككت فيه الحزمة:
```bash
npm i -g @railway/cli
railway login
railway link                          # اختر المشروع وخدمة البوت الموجودة
railway volume add --mount-path /data # مرة واحدة، وتخطَّه إن كان موجوداً
railway domain                        # مرة واحدة
railway up
```
أضف `BOT_TOKEN` من لوحة Railway (Variables) لا من سطر الأوامر، حتى لا يبقى في سجل الأوامر.

## 4. التحقق من النجاح
```bash
railway logs --build     # البناء
railway logs -n 100      # التشغيل
```
المطلوب في السجلات:
```
[sanad] database: sqlite | storage: /data
[sanad] started
[sanad] تم ضبط Webhook
[sanad] bot: @SanadBayBot        (بعد نحو دقيقتين)
[sanad] last error: none
```
الخادم من الخارج (403 هو الصحيح لأن الطلب بلا سر):
```bash
curl -s -o /dev/null -w "%{http_code}\n" https://YOUR-DOMAIN.up.railway.app/webhook.php
```
ثم أرسل `/start` إلى @SanadBayBot. النجاح: ترحيب وأزرار، وسطر `/start: Telegram قبل الرد`.
بعدها `railway restart` ثم اضغط «حسابي»: يجب أن يبقى حسابك.

## 5. أوامر من داخل الخدمة
افتح `railway ssh` ثم (شغّلها بمستخدم `www-data` حتى لا تتغير ملكية ملفات القاعدة):
```bash
# حالة Webhook
runuser -u www-data -- php /app/bin/webhook-status.php
# نسخة احتياطية داخل القرص
runuser -u www-data -- php /app/bin/backup.php /data/backups
# فحص شامل (يبقى NOT READY حتى تضيف مفتاح مزود)
runuser -u www-data -- sh -c 'WEBHOOK_SECRET=$(cat /data/.webhook_secret) php /app/bin/check-config.php'
```
النسخة داخل القرص نفسه لا تحمي من فقدانه، فنزّلها دورياً.

## 6. الأعطال
| الرسالة | الحل |
|---|---|
| `أضف المتغير BOT_TOKEN` | أضف المتغير |
| `لا يوجد Volume بمسار /data` | القسم 1 |
| `لا يوجد نطاق عام` | Generate Domain ثم أعد النشر |
| `فشل: Unauthorized` | التوكن خاطئ |
| `502` أو `Application failed to respond` | منفذ النطاق يجب أن يكون 8080 |

## حدود الخطة المجانية
تنام الخدمة عند الخمول فيتأخر أول رد، وتتوقف إن انتهت الحصة الشهرية. اختر Free بعد انتهاء التجربة.
