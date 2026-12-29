<?php
#قاعدة البيانات: SQLite (افتراضياً عند غياب اسم قاعدة MySQL) أو MySQL/MariaDB
require_once __DIR__ . '/bootstrap.php';
$db_name = env('DB_NAME', env('MYSQLDATABASE'));
$driver = env('DB_DRIVER', $db_name !== '' ? 'mysql' : 'sqlite');

if ($driver === 'sqlite') {
    umask(0077);
    $db = new PDO('sqlite:' . env('SQLITE_PATH', SANAD_STORAGE . '/sanad.sqlite'), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 15, // انتظار قفل الكتابة
    ]);
    if (!$db->query("SELECT 1 FROM sqlite_master WHERE name='sanad_processed_updates'")->fetch()) {
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec(file_get_contents(SANAD_ROOT . '/database/schema.sqlite.sql'));
    }
    $db->exec('PRAGMA synchronous=FULL'); // لا تضيع معاملة مؤكدة عند انقطاع الخادم
} else {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = mysqli_connect(
      env('DB_HOST', env('MYSQLHOST', 'localhost')),
      env('DB_USER', env('MYSQLUSER')),         #اسم المستخدم
      env('DB_PASSWORD', env('MYSQLPASSWORD')), #كلمة المرور
      $db_name,                                 #قاعدة البيانات
      (int) env('DB_PORT', env('MYSQLPORT', '3306'))
    );
    mysqli_set_charset($db, 'utf8mb4');
}
