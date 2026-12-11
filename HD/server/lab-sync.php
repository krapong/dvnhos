<?php
declare(strict_types=1);
require_once __DIR__.'/app-store.php';

function hd_private_dir(): string {
    return getenv('HD_PRIVATE_DIR') ?: 'C:/Users/Lenovo/.codex/visualizations/2026/12/09/01a25a98-28b4-7731-852f-7b32f9605c57';
}
function hd_json_file(string $name): array {
    if(hd_app_enabled()&&hd_app_file_key($name)!==null)return hd_app_json_file($name);
    $text = file_get_contents(hd_private_dir().'/'.$name);
    if ($text === false) throw new RuntimeException('Cannot read local registry');
    return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
}
function hd_registry(): array {
    if(hd_app_enabled())return hd_app_registry();
    $source = hd_json_file('HD_registry_comparison_2026-12-10.json');
    $rows = [];
    foreach ($source['patients'] as $person) {
        if (count($person['database_matches']) !== 1) throw new RuntimeException('Ambiguous registry HN');
        $row = $person['database_matches'][0];
        if (!preg_match('/^\d+$/D', $row['hn'])) throw new RuntimeException('Invalid registry HN');
        $rows[$row['hn']] = ['hn'=>$row['hn'], 'name'=>$row['full_name']];
    }
    return $rows;
}
function hd_date_range(?string $start, ?string $end): array {
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok'));
    $year = (int)$today->format('Y') - ((int)$today->format('n') < 10 ? 1 : 0);
    $start = $start ?: "$year-10-01";
    $end = $end ?: $today->format('Y-m-d');
    foreach ([$start, $end] as $value) {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$parsed || $parsed->format('Y-m-d') !== $value) throw new InvalidArgumentException('Invalid date');
    }
    if ($start > $end || $start < '2000-01-01' || $end > $today->format('Y-m-d')) throw new InvalidArgumentException('Invalid date range');
    return [$start, $end];
}
function hd_numeric_value(?string $raw): ?float {
    if ($raw === null) return null;
    $text = trim($raw);
    // Comparators, ranges, comments and nonnumeric results are preserved, never coerced to zero.
    if (!preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/D', $text)) return null;
    $value = (float)$text;
    return is_finite($value) ? $value : null;
}
function hd_result_state(array $row): string {
    if ((int)($row['reject_type'] ?? 0) > 0) return 'rejected';
    if (trim((string)($row['result'] ?? '')) === '') return 'pending';
    return $row['head_confirm'] === 'Y' && $row['item_confirm'] === 'Y' ? 'confirmed' : 'unconfirmed';
}
function hd_lab_cache(): PDO {
    $dir = hd_private_dir().'/runtime';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cache unavailable');
    $db = new PDO('sqlite:'.$dir.'/lab-sync.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS snapshots (cache_key TEXT PRIMARY KEY, synced_at TEXT NOT NULL, payload TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS sync_log (id INTEGER PRIMARY KEY, attempted_at TEXT NOT NULL, range_start TEXT, range_end TEXT, outcome TEXT NOT NULL, result_count INTEGER, duration_ms INTEGER)');
    return $db;
}
function hd_read_cache(PDO $cache, string $key): ?array {
    $stmt = $cache->prepare('SELECT synced_at,payload FROM snapshots WHERE cache_key=?');
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR) : null;
}
function hd_mysql(): PDO {
    $password = getenv('HD_DB_PASSWORD');
    if ($password === false || $password === '') throw new RuntimeException('Database credential unavailable');
    $db = new PDO('mysql:host=10.0.11.2;port=3306;dbname=maechaem;charset=utf8mb4', 'user', $password, [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_TIMEOUT=>10,
    ]);
    // This server overrides the handshake charset; explicitly negotiate UTF-8 for results.
    $db->exec('SET NAMES utf8mb4');
    return $db;
}
function hd_fetch_labs(array $registry, string $start, string $end): array {
    $db = hd_mysql();
    $markers = implode(',', array_fill(0, count($registry), '?'));
    // Full reconciliation of the selected order-date range catches late confirmations, corrections and removals.
    $sql = "SELECT h.hn,h.lab_order_number,h.vn,h.order_date,h.order_time,h.receive_date,h.receive_time,
        h.report_date,h.report_time,h.approve_date,h.approve_time,h.confirm_report head_confirm,
        h.confirm_specimen,h.lab_head_reject_type_id reject_type,h.update_datetime head_updated_at,
        o.lab_items_code,o.lab_order_result result,o.confirm item_confirm,o.lab_result_status,
        o.update_datetime item_updated_at,o.specimen_code item_specimen_code,h.specimen_code head_specimen_code,
        CONVERT(COALESCE(NULLIF(o.lab_items_name_ref,''),i.lab_items_name) USING utf8mb4) item_name,
        CONVERT(i.lab_items_unit USING utf8mb4) unit,
        CONVERT(o.lab_items_normal_value_ref USING utf8mb4) reference_range,
        o.abnormal_result
        FROM lab_head h JOIN lab_order o ON o.lab_order_number=h.lab_order_number
        LEFT JOIN lab_items i ON i.lab_items_code=o.lab_items_code
        WHERE h.hn IN ($markers) AND h.order_date BETWEEN ? AND ?
        ORDER BY h.order_date DESC,h.order_time DESC,h.lab_order_number DESC,o.lab_items_code";
    $stmt = $db->prepare($sql);
    $stmt->execute([...array_keys($registry), $start, $end]);
    $results = [];
    while ($row = $stmt->fetch()) {
        if (count($results) >= 100000) throw new RuntimeException('Result limit exceeded; choose a shorter range');
        $row['hn'] = (string)$row['hn'];
        $row['key'] = $row['lab_order_number'].':'.$row['lab_items_code'];
        $row['patient_name'] = $registry[$row['hn']]['name'];
        $row['numeric_value'] = hd_numeric_value($row['result']);
        $row['state'] = hd_result_state($row);
        $results[] = $row;
    }
    return $results;
}
function hd_sync_labs(string $start, string $end, bool $force=false, ?callable $fetcher=null): array {
    $began = microtime(true);
    $registry = hd_registry();
    $fingerprint = hash('sha256', json_encode(array_keys($registry)));
    $key = hash('sha256', $fingerprint.'|'.$start.'|'.$end.'|v1');
    $cache = hd_lab_cache();
    $previous = hd_read_cache($cache, $key);
    $age = $previous ? time()-strtotime($previous['last_success_at']) : PHP_INT_MAX;
    if ($previous && $age < ($force ? 5 : 60)) return $previous + ['cache_hit'=>true];
    $lock = fopen(hd_private_dir().'/runtime/lab-sync.lock','c');
    if (!$lock) throw new RuntimeException('Sync lock unavailable');
    if (!flock($lock, LOCK_EX|LOCK_NB)) {
        fclose($lock);
        return array_merge($previous ?: ['results'=>[], 'last_success_at'=>null, 'start'=>$start, 'end'=>$end], ['sync_state'=>'busy', 'message'=>'กำลังซิงก์ข้อมูล กรุณารอสักครู่']);
    }
    $at = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM);
    try {
        $results = $fetcher ? $fetcher($registry,$start,$end) : hd_fetch_labs($registry,$start,$end);
        $patients = array_unique(array_column($results,'hn'));
        $payload = ['sync_state'=>'ok','source'=>'HOSxP maechaem','start'=>$start,'end'=>$end,
            'date_basis'=>'order_date','last_success_at'=>$at,'poll_seconds'=>60,
            'registry_count'=>count($registry),'patients_with_orders'=>count($patients),
            'results'=>$results,'result_count'=>count($results),
            'confirmed_count'=>count(array_filter($results,fn($r)=>$r['state']==='confirmed')),
            'registry'=>array_values($registry),
            'mapping'=>['Hct'=>[53],'Hb'=>[52],'TSAT'=>[],'Ferritin'=>[1675],'Calcium'=>[181],
                'Phosphorus'=>[1617],'iPTH'=>[1759],'Albumin'=>[167]],
            'mapping_note'=>'รหัสตรงตามชื่อใน lab_items ที่ตรวจพบ; ยังไม่รวม Hct2/Hct3/centrifuge หรือคำนวณ TSAT',
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        hd_app_store_labs($payload,$key);
        $cache->beginTransaction();
        $stmt = $cache->prepare('INSERT INTO snapshots(cache_key,synced_at,payload) VALUES(?,?,?) ON CONFLICT(cache_key) DO UPDATE SET synced_at=excluded.synced_at,payload=excluded.payload');
        $stmt->execute([$key,$at,$json]);
        $cache->prepare('INSERT INTO sync_log(attempted_at,range_start,range_end,outcome,result_count,duration_ms) VALUES(?,?,?,?,?,?)')->execute([$at,$start,$end,'ok',count($results),(int)((microtime(true)-$began)*1000)]);
        $cache->commit();
        return $payload;
    } catch (Throwable $error) {
        if ($cache->inTransaction()) $cache->rollBack();
        $cache->prepare('INSERT INTO sync_log(attempted_at,range_start,range_end,outcome,duration_ms) VALUES(?,?,?,?,?)')->execute([$at,$start,$end,'error',(int)((microtime(true)-$began)*1000)]);
        // Never return database exception text, SQL, credentials or server paths to the browser.
        return array_merge($previous ?: ['results'=>[],'last_success_at'=>null,'registry_count'=>count($registry),'start'=>$start,'end'=>$end],
            ['sync_state'=>'error','last_attempt_at'=>$at,'message'=>'เชื่อมต่อหรือซิงก์ HOSxP ไม่สำเร็จ ข้อมูลที่เห็นเป็นผลจากการซิงก์ครั้งก่อน']);
    } finally {
        flock($lock,LOCK_UN); fclose($lock);
    }
}
