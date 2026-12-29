<?php
/** php bin/webhook-status.php — حالة Webhook كما يراها Telegram */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/../app/val.php';
require __DIR__ . '/../app/telegram.php';
define('API_KEY', $API_KEY);
$me = bot('getMe'); $wh = bot('getWebhookInfo');
if (empty($me->ok) || empty($wh->ok)) { echo "تعذر الاتصال بـ Telegram\n"; exit(1); }
echo 'bot: @' . ($me->result->username ?? '?') . "\n";
echo 'webhook: ' . ($wh->result->url ?? '') . "\n";
echo 'pending updates: ' . ($wh->result->pending_update_count ?? 0) . "\n";
echo 'last error: ' . (isset($wh->result->last_error_message) ? redact($wh->result->last_error_message) . ' @ ' . date('c', $wh->result->last_error_date) : 'none') . "\n";
