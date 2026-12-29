<?php
/** SANAD BAY - نسخة احتياطية في ملف واحد: قاعدة SQLite وملفات data/ معاً */
require_once __DIR__ . '/bootstrap.php';

const BACKUP_TABLES = ['users', 'order_waiting', 'order_done', 'buttons', 'divi', 'serv', 'sanad_order_intents',
    'sanad_ledger', 'sanad_requests', 'sanad_audit', 'sanad_broadcast'];
const BACKUP_FILES = ['config.json', 'data.json', 'cache.json', 'admins.json', 'providers.json', 'members.txt',
    'ban.txt', 'is_ok.txt', 'is_no.txt', 'user_one_dollar.txt', 'best_users.txt'];

/** @return string مسار ملف .sqlite.gz مؤقت (احذفه بعد الإرسال) */
function make_backup(PDO $db) {
    $tmp = SANAD_STORAGE . '/files/backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sqlite';
    $db->exec('VACUUM INTO ' . $db->quote($tmp));
    $b = new PDO('sqlite:' . $tmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $b->exec('CREATE TABLE sanad_files (name TEXT PRIMARY KEY, content BLOB)');
    $st = $b->prepare('INSERT INTO sanad_files VALUES (?, ?)');
    foreach (BACKUP_FILES as $f) { if (is_file(data_path($f))) { $st->execute([$f, data_read($f)]); } }
    $b = $st = null;
    file_put_contents("$tmp.gz", gzencode(file_get_contents($tmp), 6));
    unlink($tmp);
    return "$tmp.gz";
}

/** يفك الملف ويتحقق منه. @return array{0:?string,1:string} [مسار القاعدة المؤقتة أو null، ملخص أو سبب الرفض] */
function check_backup($gz) {
    $raw = @gzdecode($gz, 200 * 1024 * 1024);
    if ($raw === false || substr($raw, 0, 15) !== 'SQLite format 3') { return [null, 'الملف ليس نسخة احتياطية صالحة']; }
    $path = SANAD_STORAGE . '/files/restore-' . bin2hex(random_bytes(6)) . '.sqlite';
    file_put_contents($path, $raw);
    try {
        $b = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $ok = $b->query('PRAGMA integrity_check')->fetchColumn() === 'ok';
        $have = $b->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        if (!$ok || array_diff(['users', 'buttons', 'divi', 'serv', 'order_waiting', 'sanad_ledger', 'sanad_files'], $have)) {
            throw new RuntimeException('missing tables');
        }
        $summary = 'المستخدمون: ' . $b->query('SELECT COUNT(*) FROM users')->fetchColumn()
            . ' · الخدمات: ' . $b->query('SELECT COUNT(*) FROM serv')->fetchColumn()
            . ' · الأرصدة: ' . round((float) $b->query('SELECT COALESCE(SUM(coin),0) FROM users')->fetchColumn(), 4) . '$';
        $b = null;
        return [$path, $summary];
    } catch (Throwable $e) {
        $b = null;
        unlink($path);
        return [null, 'الملف تالف أو ليس من سند باي'];
    }
}

/** يستبدل محتوى الجداول داخل معاملة واحدة، ثم الملفات. سجل منع التكرار يبقى */
function restore_backup(PDO $db, $path) {
    $db->exec('ATTACH DATABASE ' . $db->quote($path) . ' AS bk');
    $db->exec('BEGIN IMMEDIATE');
    try {
        $names = $db->query("SELECT name FROM bk.sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (BACKUP_TABLES as $t) {
            if (!in_array($t, $names, true)) { continue; }
            $cols = array_intersect(
                $db->query("SELECT name FROM pragma_table_info('$t', 'main')")->fetchAll(PDO::FETCH_COLUMN),
                $db->query("SELECT name FROM pragma_table_info('$t', 'bk')")->fetchAll(PDO::FETCH_COLUMN));
            $list = '"' . implode('","', $cols) . '"';
            $db->exec("DELETE FROM main.$t");
            $db->exec("INSERT INTO main.$t ($list) SELECT $list FROM bk.$t");
        }
        $files = $db->query('SELECT name, content FROM bk.sanad_files')->fetchAll(PDO::FETCH_KEY_PAIR);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        $db->exec('DETACH DATABASE bk');
        throw $e;
    }
    $db->exec('DETACH DATABASE bk');
    foreach (BACKUP_FILES as $f) {
        if (isset($files[$f])) { data_write($f, $files[$f]); } elseif (is_file(data_path($f))) { unlink(data_path($f)); }
    }
}
