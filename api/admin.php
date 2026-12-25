<?php
// Admin API for the inquiry list. Password hash lives in _tl/config.php on the server only.
require __DIR__ . '/_lib.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { tl_out(405, array('ok' => false)); }
if (!isset($_SERVER['HTTP_X_TL']) || stripos(isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '', 'application/json') !== 0) { tl_out(400, array('ok' => false)); }
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('tlad');
session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'));
session_start();
$in = tl_in();
$a = isset($in['a']) && is_string($in['a']) ? $in['a'] : '';
$cfg = tl_cfg();
$has = !empty($cfg['admin_hash']);
$authed = $has && !empty($_SESSION['ok']) && isset($_SESSION['h']) && hash_equals(md5($cfg['admin_hash']), $_SESSION['h']);
$dir = tl_dir();
$ip = md5(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

function tl_login($cfg) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['h'] = md5($cfg['admin_hash']); }
// Every line after the guard, in order: a decoded inquiry, or the raw text when a line cannot be read.
function tl_lines($fp) {
    rewind($fp); $out = array(); $first = true;
    while (($l = fgets($fp)) !== false) {
        if ($first) { $first = false; continue; }
        $r = json_decode($l, true);
        if (is_array($r) && isset($r['id'])) { $out[] = $r; } elseif (trim($l) !== '') { $out[] = rtrim($l, "\n"); }
    }
    return $out;
}

if ($a === 'status') { tl_out(200, array('ok' => true, 'set' => $has, 'in' => $authed)); }
if ($a === 'setpw') { // first time only
    if ($has) { tl_out(409, array('ok' => false, 'error' => 'already_set')); }
    // If the settings file is ever lost while inquiries exist, a visitor must not be able to claim the admin page.
    // To set a new password then, put an empty file named allow-setpw into _tl/ over FTP first.
    if (is_file($dir . '/inquiries.php') && !is_file($dir . '/allow-setpw')) { tl_out(403, array('ok' => false, 'error' => 'setup_closed')); }
    $p = isset($in['p']) && is_string($in['p']) ? $in['p'] : '';
    if (strlen($p) < 8 || strlen($p) > 200) { tl_out(422, array('ok' => false, 'error' => 'short')); }
    $cfg['admin_hash'] = password_hash($p, PASSWORD_DEFAULT);
    if (!tl_save_cfg($cfg)) { tl_out(500, array('ok' => false)); }
    @unlink($dir . '/allow-setpw');
    tl_login($cfg);
    tl_out(200, array('ok' => true));
}
if ($a === 'login') {
    if (!$has) { tl_out(409, array('ok' => false, 'error' => 'not_set')); }
    $n = tl_hits($dir . '/lock.json', $ip, 5, 1); // counted before the password is checked
    if ($n >= 5) { tl_out(429, array('ok' => false, 'error' => 'locked')); }
    $p = isset($in['p']) && is_string($in['p']) ? $in['p'] : '';
    if (!password_verify($p, $cfg['admin_hash'])) { tl_out(401, array('ok' => false, 'error' => $n + 1 >= 5 ? 'locked' : 'wrong')); }
    tl_hits($dir . '/lock.json', $ip, 5, -1);
    tl_login($cfg);
    tl_out(200, array('ok' => true));
}
if ($a === 'logout') { $_SESSION = array(); session_destroy(); tl_out(200, array('ok' => true)); }
if (!$authed) { tl_out(401, array('ok' => false, 'error' => 'auth')); }

$store = $dir . '/inquiries.php';
if (!is_file($store)) { file_put_contents($store, "<?php exit; ?>\n", LOCK_EX); }
$fp = fopen($store, 'c+');
if (!$fp || !flock($fp, LOCK_EX)) { tl_out(500, array('ok' => false)); }
$rows = tl_lines($fp);
if ($a === 'set' || $a === 'del' || $a === 'seen') {
    $id = isset($in['id']) && is_string($in['id']) ? $in['id'] : '';
    $st = isset($in['st']) && in_array($in['st'], array('new', 'ing', 'done'), true) ? $in['st'] : '';
    $out = array(); $hit = false;
    foreach ($rows as $r) {
        if (!is_array($r)) { $out[] = $r; continue; }
        if ($r['id'] === $id) { $hit = true; if ($a === 'del') { continue; } if ($a === 'seen') { if (empty($r['sv'])) { date_default_timezone_set('Asia/Seoul'); $r['sv'] = date('Y-m-d H:i:s'); } } elseif ($st !== '') { $r['st'] = $st; } }
        $out[] = $r;
    }
    if (!$hit || ($a === 'set' && $st === '')) { flock($fp, LOCK_UN); tl_out(404, array('ok' => false)); }
    $buf = "<?php exit; ?>\n";
    foreach ($out as $r) { $buf .= (is_array($r) ? json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : $r) . "\n"; }
    // Keep a copy before rewriting the only file. The copy starts with the same exit guard.
    rewind($fp); $old = stream_get_contents($fp); $bak = $dir . '/inquiries.bak.php';
    if (@file_put_contents($bak, $old, LOCK_EX) !== strlen($old)) { flock($fp, LOCK_UN); tl_out(500, array('ok' => false, 'error' => 'store')); }
    ftruncate($fp, 0); rewind($fp);
    if (@fwrite($fp, $buf) !== strlen($buf) || !fflush($fp)) {
        ftruncate($fp, 0); rewind($fp); fwrite($fp, $old); fflush($fp); flock($fp, LOCK_UN);
        tl_out(500, array('ok' => false, 'error' => 'store'));
    }
    if ($a === 'del') { @file_put_contents($bak, $buf, LOCK_EX); } // a deleted inquiry must not live on in the copy
    $rows = $out;
} elseif ($a !== 'list') { flock($fp, LOCK_UN); tl_out(400, array('ok' => false)); }
flock($fp, LOCK_UN); fclose($fp);
$n = 0; $list = array();
foreach ($rows as $r) { if (!is_array($r)) { continue; } $r['no'] = ++$n; unset($r['ip']); $list[] = $r; }
tl_out(200, array('ok' => true, 'rows' => array_reverse($list)));
