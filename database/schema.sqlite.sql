-- SANAD BAY — مخطط SQLite (يُنشأ تلقائياً عند أول تشغيل). آمن للتكرار.
BEGIN;
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  "user" TEXT NOT NULL UNIQUE,
  coin REAL NOT NULL DEFAULT 0,
  spent REAL NOT NULL DEFAULT 0,
  charge REAL NOT NULL DEFAULT 0,
  mycoin TEXT NOT NULL DEFAULT 'usd',
  fromuser TEXT NOT NULL DEFAULT 'None',
  coinfromuser REAL NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS order_waiting (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  "user" TEXT NOT NULL,
  caption TEXT NOT NULL,
  ms_user INTEGER,
  ms_channel INTEGER,
  order_id TEXT NOT NULL,
  api TEXT NOT NULL,
  price REAL NOT NULL,
  num_order INTEGER NOT NULL,
  link TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_order_waiting_1 ON order_waiting (api, order_id);
CREATE INDEX IF NOT EXISTS ix_order_waiting_2 ON order_waiting (link);
CREATE TABLE IF NOT EXISTS order_done (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  "user" TEXT NOT NULL,
  type TEXT NOT NULL,
  caption TEXT NOT NULL,
  api TEXT NOT NULL,
  price REAL NOT NULL,
  order_id TEXT NOT NULL,
  remains REAL NOT NULL DEFAULT 0,
  num_order INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_order_done_1 ON order_done ("user");
CREATE INDEX IF NOT EXISTS ix_order_done_2 ON order_done (type);
CREATE TABLE IF NOT EXISTS buttons (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL,
  name TEXT NOT NULL,
  caption TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_buttons_1 ON buttons (code);
CREATE TABLE IF NOT EXISTS divi (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL,
  name TEXT NOT NULL,
  codedivi TEXT NOT NULL,
  caption TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_divi_1 ON divi (code);
CREATE INDEX IF NOT EXISTS ix_divi_2 ON divi (codedivi);
CREATE TABLE IF NOT EXISTS serv (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL,
  name TEXT NOT NULL,
  codeserv TEXT NOT NULL,
  num TEXT NOT NULL,
  api TEXT NOT NULL,
  caption TEXT NOT NULL,
  precent REAL NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS ix_serv_1 ON serv (code);
CREATE INDEX IF NOT EXISTS ix_serv_2 ON serv (codeserv);
CREATE TABLE IF NOT EXISTS sanad_order_intents (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  "user" TEXT NOT NULL,
  api TEXT NOT NULL,
  serv_num TEXT NOT NULL,
  link TEXT NOT NULL,
  active_link TEXT UNIQUE,
  quantity INTEGER NOT NULL,
  price REAL NOT NULL,
  status TEXT NOT NULL,
  provider_order_id TEXT,
  caption TEXT,
  error TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_sanad_order_intents_1 ON sanad_order_intents (status);
CREATE INDEX IF NOT EXISTS ix_sanad_order_intents_2 ON sanad_order_intents (api, provider_order_id);
CREATE TABLE IF NOT EXISTS sanad_ledger (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  "user" TEXT NOT NULL,
  delta REAL NOT NULL,
  balance_after REAL NOT NULL,
  reason TEXT NOT NULL,
  ref TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_sanad_ledger_1 ON sanad_ledger ("user");
CREATE INDEX IF NOT EXISTS ix_sanad_ledger_2 ON sanad_ledger (ref);
CREATE TABLE IF NOT EXISTS sanad_processed_updates (
  update_id INTEGER PRIMARY KEY,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS sanad_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  type TEXT NOT NULL,
  "user" TEXT NOT NULL,
  amount REAL NOT NULL,
  method TEXT NOT NULL DEFAULT '',
  proof TEXT NOT NULL DEFAULT '',
  file_id TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL,
  admin TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS ix_sanad_requests_1 ON sanad_requests (status, type);
CREATE TABLE IF NOT EXISTS sanad_audit (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  actor TEXT NOT NULL,
  action TEXT NOT NULL,
  detail TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS sanad_broadcast (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  from_chat TEXT NOT NULL,
  message_id INTEGER NOT NULL,
  status TEXT NOT NULL,
  cursor_user TEXT NOT NULL DEFAULT '',
  sent INTEGER NOT NULL DEFAULT 0,
  failed INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
COMMIT;
