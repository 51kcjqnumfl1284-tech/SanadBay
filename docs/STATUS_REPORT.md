# تقرير الحالة — 2026-12-29

**البوت الحقيقي @SanadBayBot: لم يُختبر.** لا يمكنني الدخول إلى Railway أو Telegram، ولم أنشر شيئاً.

| البند | النتيجة |
|---|---|
| اختبارات SQLite (محلياً، Telegram ومزودون محاكون) | **PASS** 50/50 |
| اختبارات MariaDB | **PASS** 51/51 |
| سكربت التشغيل مع Apache وقاعدة فارغة: Webhook و`/start` و`/help` وزر | **PASS** (محاكاة) |
| بقاء البيانات وسر Webhook بعد إعادة التشغيل، والمتابعة الدورية | **PASS** (محاكاة) |
| الرفض دون Volume أو بسر Webhook خاطئ | **PASS** |
| بناء صورة `Dockerfile` | **NOT TESTED** (Docker Hub محجوب هنا) |
| النشر على Railway | **NOT TESTED** |
| رد البوت الفعلي في Telegram | **NOT TESTED** |
| المزودون الحقيقيون والطلبات المدفوعة | **NOT TESTED** (لم تُنفذ أي عملية مالية) |
| MySQL 8 | **NOT TESTED** |
| النسخ والاستعادة على SQLite وMariaDB | **PASS** (بيانات تجريبية) |

## قاعدة البيانات
اختيرت **SQLite**: لا خدمة منفصلة تستهلك الحصة المجانية، معاملات ذرية مع قفل كتابة، وملف واحد سهل النسخ. تناسب نسخة واحدة من البوت؛ عند التوسع لأكثر من خادم انتقل إلى MySQL.

| الحاجة | مكانها |
|---|---|
| المستخدمون والأرصدة | `users` |
| الإيداع (شحن يدوي) | `sanad_ledger` بسبب `admin_charge` |
| الخصم والاسترجاع | `sanad_ledger`: `order`, `order_failed_refund`, `order_canceled`, `order_partial`, `admin_deduct` |
| التحويلات والإحالة | `sanad_ledger`: `transfer_out`, `transfer_in`, `invite_bonus`, `referral_2pct` |
| الطلبات | `sanad_order_intents`, `order_waiting`, `order_done` |
| الأقسام والخدمات | `buttons`, `divi`, `serv` |
| منع تكرار التحديثات | `sanad_processed_updates` |
| السحب | لا توجد وظيفة سحب في المشروع، فلم أنشئ لها جدولاً |
| المشرفون | `ADMIN_ID` و`EXTRA_ADMIN_IDS` |
| الإعدادات والأعضاء والحظر | ملفات في `/data/data/` كما في الأصل |
| سجل العمليات | `/data/logs/` وسجلات Railway |

الجداول مترابطة منطقياً (`user`، ثم الأقسام بالأكواد) دون مفاتيح أجنبية، كما في تصميم المشروع.
لم تكن هناك بيانات سابقة لنقلها: خطأ 503 كان يقع قبل أي حفظ في النسخة التي سلّمتها.

## كل الاختبارات
| الاختبار | SQLite | MariaDB |
|---|---|---|
| ترحيل قاعدة البيانات | PASS | PASS |
| Webhook بلا سر | PASS | PASS |
| أمر /help | PASS | PASS |
| /start دون Inline Mode | PASS | PASS |
| /start وتسجيل المستخدم | PASS | PASS |
| الأزرار دون روابط فارغة | PASS | PASS |
| القوائم والشاشات | PASS | PASS |
| إخفاء الإجماليات المالية | PASS | PASS |
| الاشتراك الإجباري | PASS | PASS |
| المحادثات الجماعية | PASS | PASS |
| لوحة المدير | PASS | PASS |
| منع انتحال المدير | PASS | PASS |
| الشحن اليدوي من المدير | PASS | PASS |
| رفض مبالغ الإدارة غير الصالحة | PASS | PASS |
| خصم الرصيد من المدير | PASS | PASS |
| تنفيذ الطلب عبر المزودين 1-6 | PASS | PASS |
| النقر المزدوج المتزامن | PASS | PASS |
| إعادة إرسال التحديث نفسه | PASS | PASS |
| منع تكرار الرابط | PASS | PASS |
| رابط واحد من مستخدمين معاً | PASS | PASS |
| تزوير رقم الخدمة في الزر | PASS | PASS |
| رصيد غير كاف عند التأكيد | PASS | PASS |
| رفض المزود | PASS | PASS |
| انقطاع أثناء الإرسال (مهلة) | PASS | PASS |
| استرجاع المدير للطلب غير المؤكد | PASS | PASS |
| استجابة تالفة ثم /placed | PASS | PASS |
| المزود غير متاح للاتصال | PASS | PASS |
| متابعة: قيد التنفيذ | PASS | PASS |
| متابعة: ملغي + تشغيلان متزامنان | PASS | PASS |
| متابعة: مكتمل | PASS | PASS |
| متابعة: مكتمل جزئياً | PASS | PASS |
| تحويل الرصيد | PASS | PASS |
| تحويلات غير صالحة | PASS | PASS |
| حقن SQL | PASS | PASS |
| أقسام وخدمات من اللوحة | PASS | PASS |
| الإحالة والتحقق | PASS | PASS |
| رقم من دولة محظورة | PASS | PASS |
| حظر وإلغاء حظر | PASS | PASS |
| إيقاف وتشغيل البوت | PASS | PASS |
| ملف تفاصيل طلباتي | PASS | PASS |
| فشل تنسيق Markdown | PASS | PASS |
| cron.php محمي | PASS | PASS |
| حماية الأسرار في السجلات | PASS | PASS |
| مطابقة السجل المالي | PASS | PASS |
| النسخ الاحتياطي والاستعادة | PASS | PASS |
| أداء أساسي | PASS | PASS |
| زر تأكيد قديم | PASS | PASS |
| /placed برقم مستخدم | PASS | PASS |
| لا مكافأة دعوة لعضو قديم | PASS | PASS |
| ترقية بوت قائم | PASS | PASS |
| تحويل على جدول users دون عمود id | لا ينطبق | PASS |
