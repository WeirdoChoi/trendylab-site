<?php
// Read-only inventory of the old homepage (admin session only). Prints structure and counts, no personal data.
require __DIR__ . '/_lib.php';
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('tlad');
session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'));
session_start();
$cfg = tl_cfg();
if (!(!empty($cfg['admin_hash']) && !empty($_SESSION['ok']) && isset($_SESSION['h']) && hash_equals(md5($cfg['admin_hash']), $_SESSION['h']))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
$www = dirname(__DIR__);
echo "www top-level:\n";
foreach (scandir($www) as $f) { if ($f === '.' || $f === '..') continue; echo '  ' . $f . (is_dir("$www/$f") ? '/' : ' (' . filesize("$www/$f") . ')') . "\n"; }
foreach (array('.htaccess', '_old_backup/.htaccess') as $h) { if (is_file("$www/$h")) { echo "\n--- $h ---\n" . file_get_contents("$www/$h") . "\n"; } }
$cands = array('data/dbconfig.php', '.env', 'config.php', 'common.php', 'lib/config.php', 'app/config/database.php', 'config/database.php', 'qa/config.php');
echo "\nconfig candidates:\n"; foreach ($cands as $c) { echo "  $c: " . (is_file("$www/$c") ? 'yes' : 'no') . "\n"; }
foreach (array('qa', 'bbs', 'adm', 'data', 'theme', 'theme/sample82', 'data/file', 'data/qa', 'skin', 'plugin', 'company', 'about', 'notice') as $d) {
  if (is_dir("$www/$d")) { $x = array_slice(array_diff(scandir("$www/$d"), array('.', '..')), 0, 40); echo "\n$d/: " . implode(' ', $x) . "\n"; }
}
// DB
$h = $u = $p = $n = null;
if (is_file("$www/data/dbconfig.php")) {
  $src = file_get_contents("$www/data/dbconfig.php");
  foreach (array('HOST' => 'h', 'USER' => 'u', 'PASSWORD' => 'p', 'DB' => 'n') as $k => $v) { if (preg_match("/G5_MYSQL_$k'\s*,\s*'([^']*)'/", $src, $m)) { $$v = $m[1]; } }
  if (preg_match("/G5_TABLE_PREFIX'\s*,\s*'([^']*)'/", $src, $m)) { echo "\ng5 prefix: {$m[1]}\n"; }
}
if (!$n && is_file("$www/.env")) { $e = file_get_contents("$www/.env"); foreach (array('DB_HOST' => 'h', 'DB_USERNAME' => 'u', 'DB_PASSWORD' => 'p', 'DB_DATABASE' => 'n') as $k => $v) { if (preg_match("/^$k=(.*)$/m", $e, $m)) { $$v = trim($m[1], " \"'\r"); } } }
if (!$n) { echo "\nDB: config not found\n"; exit; }
$db = @new mysqli($h, $u, $p, $n);
if ($db->connect_errno) { echo "\nDB connect failed: " . $db->connect_errno . "\n"; exit; }
$db->set_charset('utf8mb4');
echo "\nDB ok (name length " . strlen($n) . ")\ntables:\n";
$r = $db->query('SHOW TABLE STATUS');
while ($t = $r->fetch_assoc()) {
  $c = $db->query('SELECT COUNT(*) c FROM `' . $t['Name'] . '`')->fetch_assoc()['c'];
  echo '  ' . $t['Name'] . ' rows=' . $c . "\n";
}
foreach (array('qa', 'write', 'inquiry', 'counsel', 'contact', 'board_file', 'qa_config', 'board') as $k) {
  $r = $db->query("SHOW TABLES LIKE '%" . $k . "%'");
  while ($t = $r->fetch_row()) { $cols = array(); $q = $db->query('SHOW COLUMNS FROM `' . $t[0] . '`'); while ($c = $q->fetch_assoc()) { $cols[] = $c['Field']; } echo "\ncols {$t[0]}: " . implode(',', $cols) . "\n"; }
}
