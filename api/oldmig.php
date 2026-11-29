<?php
// Old homepage (gnuboard5) inquiry migration into the new admin list. Admin session only.
// a=backup  : full DB dump + qa json + data/file zip into _tl/oldbak-*/ (nothing is changed)
// a=dry     : counts only
// a=run     : imports old qa posts (needs a backup first). New inquiries keep their exact lines. No mail is sent.
// a=verify  : counts and integrity check against the snapshot taken by run
require __DIR__ . '/_lib.php';
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('tlad');
session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'));
session_start();
$cfg = tl_cfg();
if (!(!empty($cfg['admin_hash']) && !empty($_SESSION['ok']) && isset($_SESSION['h']) && hash_equals(md5($cfg['admin_hash']), $_SESSION['h']))) { http_response_code(404); exit; }
session_write_close();
@set_time_limit(300);
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
echo '<!doctype html><html lang="ko" translate="no"><head><meta name="google" content="notranslate"></head><body class="notranslate"><pre>';
register_shutdown_function(function () { echo '</pre></body></html>'; });
date_default_timezone_set('Asia/Seoul');
$www = dirname(__DIR__);
$dir = tl_dir();
$store = $dir . '/inquiries.php';
$a = isset($_GET['a']) ? $_GET['a'] : 'dry';

function db_open($www) {
    $src = file_get_contents("$www/data/dbconfig.php"); $h = $u = $p = $n = '';
    foreach (array('HOST' => 'h', 'USER' => 'u', 'PASSWORD' => 'p', 'DB' => 'n') as $k => $v) { if (preg_match("/G5_MYSQL_$k'\s*,\s*'([^']*)'/", $src, $m)) { $$v = $m[1]; } }
    $db = new mysqli($h, $u, $p, $n); $db->set_charset('utf8mb4'); return $db;
}
function old_posts($db) {
    $o = array(); $r = $db->query("SELECT * FROM g5_write_qa WHERE wr_is_comment=0 ORDER BY wr_datetime, wr_id");
    while ($x = $r->fetch_assoc()) { $o[] = $x; } return $o;
}
function store_lines($store) {
    if (!is_file($store)) { return array("<?php exit; ?>\n", array()); }
    $all = file($store); $head = array_shift($all); return array($head, $all);
}
function is_old_line($l) { $j = json_decode($l, true); return is_array($j) && isset($j['src']) && $j['src'] === 'old'; }
function txt($s) { $s = preg_replace('#<br\s*/?>#i', "\n", (string)$s); $s = strip_tags($s); $s = html_entity_decode($s, ENT_QUOTES, 'UTF-8'); return trim(str_replace("\r", '', $s)); }
function latest_bak($dir) { $b = glob($dir . '/oldbak-*', GLOB_ONLYDIR); sort($b); return $b ? end($b) : ''; }

if ($a === 'backup') {
    $db = db_open($www);
    $bd = $dir . '/oldbak-' . date('Ymd-His'); mkdir($bd, 0700);
    $f = fopen("$bd/db.sql", 'w'); $tables = 0; $rows = 0;
    fwrite($f, "-- gnuboard DB backup " . date('c') . "\nSET NAMES utf8mb4;\n");
    $r = $db->query('SHOW TABLES');
    while ($t = $r->fetch_row()) {
        $t = $t[0]; $tables++;
        $c = $db->query("SHOW CREATE TABLE `$t`")->fetch_row();
        fwrite($f, "\nDROP TABLE IF EXISTS `$t`;\n" . $c[1] . ";\n");
        $q = $db->query("SELECT * FROM `$t`", MYSQLI_USE_RESULT);
        while ($x = $q->fetch_row()) {
            $v = array(); foreach ($x as $y) { $v[] = $y === null ? 'NULL' : "'" . $db->real_escape_string($y) . "'"; }
            fwrite($f, "INSERT INTO `$t` VALUES (" . implode(',', $v) . ");\n"); $rows++;
        }
        $q->free();
    }
    fclose($f);
    $qa = old_posts($db);
    file_put_contents("$bd/qa.json", json_encode($qa, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $fc = $db->query("SELECT * FROM g5_board_file")->fetch_all(MYSQLI_ASSOC);
    file_put_contents("$bd/board_file.json", json_encode($fc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $z = new ZipArchive(); $z->open("$bd/data_file.zip", ZipArchive::CREATE); $nf = 0;
    $base = "$www/data/file";
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $p) { if ($p->isFile()) { $z->addFile($p->getPathname(), substr($p->getPathname(), strlen($base) + 1)); $nf++; } }
    $z->close();
    if (is_file($store)) { copy($store, "$bd/inquiries_before.php"); }
    file_put_contents("$bd/.htaccess", "Require all denied\n");
    echo "backup dir: " . basename($bd) . "\n";
    echo "db.sql: tables=$tables rows=$rows bytes=" . filesize("$bd/db.sql") . " sha1=" . sha1_file("$bd/db.sql") . "\n";
    echo "qa.json: posts=" . count($qa) . " bytes=" . filesize("$bd/qa.json") . "\n";
    echo "board_file.json: rows=" . count($fc) . "\n";
    echo "data_file.zip: files=$nf bytes=" . filesize("$bd/data_file.zip") . "\n";
    // check the zip opens and holds the same count
    $z = new ZipArchive(); echo "zip reopen: " . ($z->open("$bd/data_file.zip") === true ? 'ok entries=' . $z->numFiles : 'FAIL') . "\n";
    exit;
}

$db = db_open($www);
$qa = old_posts($db);
list($head, $lines) = store_lines($store);
$newLines = array_values(array_filter($lines, function ($l) { return trim($l) !== '' && !is_old_line($l); }));
$oldLines = array_values(array_filter($lines, function ($l) { return trim($l) !== '' && is_old_line($l); }));
echo "old board posts (g5_write_qa): " . count($qa) . "\n";
echo "new admin list now: total=" . (count($newLines) + count($oldLines)) . " new-site=" . count($newLines) . " already-imported-old=" . count($oldLines) . "\n";
echo "latest backup: " . (latest_bak($dir) ? basename(latest_bak($dir)) : 'none') . "\n";

if ($a === 'run') {
    if (!latest_bak($dir)) { echo "STOP: make a backup first\n"; exit; }
    $fp = fopen($store, 'c+'); if (!$fp || !flock($fp, LOCK_EX)) { echo "STOP: lock\n"; exit; }
    rewind($fp); $all = array(); while (($l = fgets($fp)) !== false) { $all[] = $l; }
    $head = $all ? array_shift($all) : "<?php exit; ?>\n";
    $keep = array(); $have = array();
    foreach ($all as $l) { if (trim($l) === '') continue; $keep[] = $l; $j = json_decode($l, true); if (is_array($j) && isset($j['oid'])) { $have[$j['oid']] = 1; } }
    $snap = sha1(implode('', array_filter($keep, function ($l) { return !is_old_line($l); })));
    $SV = array('wr_1', 'wr_2', 'wr_3', 'wr_4');
    $add = array();
    foreach ($qa as $x) {
        if (isset($have[(int)$x['wr_id']])) continue;
        $s = array(); foreach ($SV as $k) { if (trim($x[$k]) !== '') $s[] = txt($x[$k]); }
        $r = array('mode' => 'old', 'b' => txt($x['wr_subject']), 'n' => '', 'r' => '', 't' => txt($x['wr_5']), 'e' => txt($x['wr_email']),
            'm' => txt($x['wr_content']), 's' => $s, 'id' => 'old-' . (int)$x['wr_id'], 'at' => $x['wr_datetime'], 'ip' => $x['wr_ip'],
            'st' => 'done', 'src' => 'old', 'oid' => (int)$x['wr_id']);
        $add[] = json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
    }
    $oldKeep = array_values(array_filter($keep, 'is_old_line')); $newKeep = array_values(array_filter($keep, function ($l) { return !is_old_line($l); }));
    $buf = $head . implode('', $oldKeep) . implode('', $add) . implode('', $newKeep);
    ftruncate($fp, 0); rewind($fp); fwrite($fp, $buf); fflush($fp); flock($fp, LOCK_UN); fclose($fp);
    file_put_contents($dir . '/oldmig.json', json_encode(array('at' => date('c'), 'added' => count($add), 'new_sha1' => $snap, 'new_count' => count($newKeep))));
    echo "imported now: " . count($add) . " (no mail sent; nothing written to the old DB)\n";
    list($head, $lines) = store_lines($store);
    $newLines = array_values(array_filter($lines, function ($l) { return trim($l) !== '' && !is_old_line($l); }));
    $oldLines = array_values(array_filter($lines, function ($l) { return trim($l) !== '' && is_old_line($l); }));
    $a = 'verify';
}
if ($a === 'verify') {
    $m = is_file($dir . '/oldmig.json') ? json_decode(file_get_contents($dir . '/oldmig.json'), true) : null;
    echo "\nVERIFY\nold board posts: " . count($qa) . " | imported old rows: " . count($oldLines) . " | " . (count($qa) === count($oldLines) ? 'MATCH' : 'MISMATCH') . "\n";
    $ids = array(); foreach ($oldLines as $l) { $j = json_decode($l, true); $ids[$j['oid']] = 1; }
    $miss = 0; foreach ($qa as $x) { if (!isset($ids[(int)$x['wr_id']])) $miss++; }
    echo "old posts missing in admin list: $miss | duplicates: " . (count($oldLines) - count($ids)) . "\n";
    if ($m) { echo "new-site rows: before=" . $m['new_count'] . " now=" . count($newLines) . " | unchanged lines: " . (sha1(implode('', $newLines)) === $m['new_sha1'] ? 'YES' : (count($newLines) > $m['new_count'] ? 'new inquiries arrived since (check below)' : 'NO')) . "\n"; }
    $empty = array('b' => 0, 't' => 0, 'e' => 0, 'm' => 0); foreach ($oldLines as $l) { $j = json_decode($l, true); foreach ($empty as $k => $v) { if ($j[$k] === '') $empty[$k]++; } }
    echo "empty fields in imported rows: " . json_encode($empty) . " (old board had email in 148 of 166)\n";
    echo "attachments on old qa board: " . $db->query("SELECT COUNT(*) FROM g5_board_file WHERE bo_table='qa'")->fetch_row()[0] . "\n";
}
