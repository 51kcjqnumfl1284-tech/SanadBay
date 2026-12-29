#!/bin/sh
# تشغيل سند باي في حاوية: تحقق، قاعدة بيانات، Webhook، متابعة دورية، ثم الخادم
set -eu
APP=${APP_DIR:-/app}
say() { echo "[sanad] $*"; }

# مسافة أو سطر زائد عند لصق التوكن يجعل Telegram يرفضه
if [ -n "${BOT_TOKEN:-}" ]; then BOT_TOKEN=$(printf %s "$BOT_TOKEN" | tr -d '[:space:]'); export BOT_TOKEN; fi

if [ -z "${BOT_TOKEN:-}" ]; then say "ERROR: أضف المتغير BOT_TOKEN"; exit 1; fi
# على Railway: القاعدة والبيانات داخل القرص الدائم /data حصراً
if [ -n "${RAILWAY_ENVIRONMENT:-}${RAILWAY_ENVIRONMENT_NAME:-}" ] && [ "${ALLOW_EPHEMERAL:-0}" != 1 ]; then
  if [ "${RAILWAY_VOLUME_MOUNT_PATH:-}" != /data ] && [ "${DB_DRIVER:-sqlite}" = sqlite ]; then
    say "ERROR: لا يوجد Volume بمسار /data. أضفه لهذه الخدمة ثم أعد النشر (attach a volume at /data)"; exit 1
  fi
  if [ -n "${RAILWAY_VOLUME_MOUNT_PATH:-}" ]; then
    # متغيرات قديمة قد توجه القاعدة إلى مساحة مؤقتة فنتجاهلها
    export SANAD_STORAGE="$RAILWAY_VOLUME_MOUNT_PATH"
    unset SQLITE_PATH
  fi
fi
export SANAD_STORAGE="${SANAD_STORAGE:-${RAILWAY_VOLUME_MOUNT_PATH:-$APP/storage}}"
# اسم البوت الفعلي من Telegram حتى تكون روابط الدعوة صحيحة
if [ -z "${BOT_USERNAME:-}" ]; then
  BOT_USERNAME=$(php -r '$r=json_decode((string)@file_get_contents("https://api.telegram.org/bot".getenv("BOT_TOKEN")."/getMe",false,stream_context_create(["http"=>["timeout"=>8]])));echo $r->result->username??"";')
fi
export BOT_USERNAME="${BOT_USERNAME:-SanadBayBot}" LOG_STDERR=1
mkdir -p "$SANAD_STORAGE/data" "$SANAD_STORAGE/files" "$SANAD_STORAGE/logs" "$SANAD_STORAGE/locks"

SECRET="${WEBHOOK_SECRET:-}"
if [ ${#SECRET} -lt 24 ]; then
  [ -s "$SANAD_STORAGE/.webhook_secret" ] || (umask 077; php -r 'echo bin2hex(random_bytes(24));' > "$SANAD_STORAGE/.webhook_secret")
  SECRET=$(cat "$SANAD_STORAGE/.webhook_secret")
fi
export WEBHOOK_SECRET="$SECRET"
chown -R www-data:www-data "$SANAD_STORAGE"
chmod 700 "$SANAD_STORAGE"
as_web() { runuser -u www-data -- "$@"; }

as_web php "$APP/bin/migrate.php" || { say "ERROR: قاعدة البيانات غير جاهزة"; exit 1; }

URL="${PUBLIC_URL:-}"
if [ -z "$URL" ] && [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then URL="https://$RAILWAY_PUBLIC_DOMAIN"; fi
if [ -n "$URL" ]; then
  # النطاق الجديد قد لا يكون جاهزاً فوراً: أعد المحاولة حتى ينجح الضبط
  ( sleep 3
    for try in 1 2 3 4 5 6; do
      if out=$(as_web php "$APP/bin/setup-webhook.php" "${URL%/}/webhook.php" 2>&1); then ok=1; else ok=0; fi
      printf '%s\n' "$out" | sed 's/^/[sanad] /'
      [ "$ok" = 1 ] && break
      sleep $((try * 10))
    done
    # ما يراه Telegram فعلياً عن الـWebhook (دون أي سر)
    sleep 90; as_web php "$APP/bin/webhook-status.php" 2>&1 | sed 's/^/[sanad] /' ) &
else
  say "WARNING: لا يوجد نطاق عام. من Settings > Networking اضغط Generate Domain ثم أعد النشر"
fi
( while true; do sleep 60; as_web php "$APP/app/check.php" || say "cron error"; done ) &

rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* 2>/dev/null || true
say "database: ${DB_DRIVER:-sqlite} | storage: $SANAD_STORAGE"
say "started"
exec "$@"
