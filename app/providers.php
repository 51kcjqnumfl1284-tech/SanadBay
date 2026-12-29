<?php
/** SANAD BAY - العميل المشترك للمزودين. 1-6 مدمجة، وما بعدها يضيفها المالك من اللوحة */
require_once __DIR__ . '/bootstrap.php';

/** تعديلات المالك: رقم المصدر => [name,url,key,active,deleted] */
function providers_conf() { return data_json('providers.json', true); }
function provider_save($n, array $fields) {
    $lock = sanad_lock('providers');
    $all = providers_conf();
    $all[$n] = array_merge($all[$n] ?? [], $fields);
    unset($all[$n]['deleted']);
    data_write('providers.json', json_encode((object) $all));
    flock($lock, LOCK_UN);
}
function provider_delete($n) { state_put('providers.json', (string) $n, ['deleted' => true]); }

class SmmProvider
{
    public $api_url = '';
    public $api_key = '';
    public $id = 0;
    /** true إذا تأكدنا أن آخر طلب لم يصل إلى المزود */
    public $not_sent = false;
    private $conf = [];

    public function __construct($id = null) {
        if ($id !== null) { $this->id = (int) $id; }
        $this->conf = providers_conf()[$this->id] ?? [];
        $this->api_key = (string) ($this->conf['key'] ?? env("PROVIDER_{$this->id}_KEY"));
        $url = (string) ($this->conf['url'] ?? env("PROVIDER_{$this->id}_URL"));
        if ($url !== '' && (stripos($url, 'https://') === 0 || is_testing())) { $this->api_url = $url; }
        if (!empty($this->conf['deleted'])) { $this->api_key = ''; }
    }
    public function host() { return (string) parse_url($this->api_url, PHP_URL_HOST); }
    public function name() { return (string) ($this->conf['name'] ?? ($this->host() . " (#{$this->id})")); }
    public function configured() { return $this->api_key !== '' && $this->api_url !== ''; }
    public function active() { return ($this->conf['active'] ?? true) && empty($this->conf['deleted']); }
    /** جاهز لاستقبال طلبات جديدة */
    public function usable() { return $this->active() && $this->configured(); }
    public function deleted() { return !empty($this->conf['deleted']); }

    public function order($data) { return $this->call(array_merge(['action' => 'add'], $data)); }
    public function status($order_id) { return $this->call(['action' => 'status', 'order' => $order_id]); }
    public function multiStatus($order_ids) { return $this->call(['action' => 'status', 'orders' => implode(',', (array) $order_ids)]); }
    public function services() { return $this->call(['action' => 'services']); }
    public function balance() { return $this->call(['action' => 'balance']); }

    private function call(array $post) {
        $this->not_sent = false;
        if (!$this->configured()) { $this->not_sent = true; return null; }
        $ch = curl_init($this->api_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['key' => $this->api_key] + $post),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => (int) env('PROVIDER_TIMEOUT', 25),
            CURLOPT_USERAGENT => 'SanadBay/1.0',
        ]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $this->not_sent = curl_getinfo($ch, CURLINFO_REQUEST_SIZE) == 0;
            log_event('provider', "api {$this->id} {$post['action']}: " . str_replace($this->api_key, '[KEY]', curl_error($ch)));
            curl_close($ch);
            return null;
        }
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode($raw);
        if ($json === null) { log_event('provider', "api {$this->id} {$post['action']}: invalid response HTTP $code"); }
        return $json;
    }
}

/** يعيد كائن المصدر أو null */
function provider($n) {
    if (!preg_match('/^[1-9]\d?$/', (string) $n)) { return null; }
    if ($n <= 6) {
        require_once __DIR__ . "/apifiles/$n.php";
        $class = $n == 1 ? 'Api' : "Api$n";
        $p = new $class();
    } else {
        if (!isset(providers_conf()[$n])) { return null; }
        $p = new SmmProvider($n);
    }
    return $p->deleted() ? null : $p;
}
/** رقم => مصدر */
function provider_list() {
    $ids = array_unique(array_merge(range(1, 6), array_map('intval', array_keys(providers_conf()))));
    sort($ids);
    $out = [];
    foreach ($ids as $n) { if ($p = provider($n)) { $out[$n] = $p; } }
    return $out;
}
