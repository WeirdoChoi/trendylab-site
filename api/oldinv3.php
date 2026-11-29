<?php
require __DIR__ . '/_lib.php';
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('tlad');
session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'));
session_start();
$cfg = tl_cfg();
if (!(!empty($cfg['admin_hash']) && !empty($_SESSION['ok']) && isset($_SESSION['h']) && hash_equals(md5($cfg['admin_hash']), $_SESSION['h']))) { http_response_code(404); exit; }
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
echo '<!doctype html><html lang="ko" translate="no"><head><meta name="google" content="notranslate"></head><body class="notranslate"><pre>';
$www = dirname(__DIR__);
$dirs = array("$www/theme/sample82/skin/board/online", "$www/skin/board/online", "$www/theme/sample82/skin/board/basic");
foreach ($dirs as $d) {
  if (!is_dir($d)) { echo "no $d\n"; continue; }
  echo "== $d: " . implode(' ', array_diff(scandir($d), array('.', '..'))) . "\n";
  foreach (array('write.skin.php', 'view.skin.php', 'write_update.skin.php', 'write_update.tail.skin.php') as $f) {
    if (!is_file("$d/$f")) continue;
    echo "--- $f (lines with wr_ / label / name=) ---\n";
    foreach (file("$d/$f") as $i => $l) { if (preg_match('/wr_[0-9]|wr_subject|wr_name|wr_email|label|<th|name="|mail|sms/i', $l)) echo ($i + 1) . ': ' . htmlspecialchars(rtrim($l)) . "\n"; }
  }
}
echo "\n--- theme/sample82/tail.php & head.php links ---\n";
foreach (array("$www/theme/sample82/head.php", "$www/theme/sample82/tail.php") as $f) { if (is_file($f)) { preg_match_all('/href="([^"]+)"/', file_get_contents($f), $m); echo basename($f) . ': ' . htmlspecialchars(implode(' ', array_unique($m[1]))) . "\n"; } }
echo '</pre></body></html>';
