<?php
// Site hardening block for the root .htaccess (leftover tools, headers, image cache). Admin session only.
// a=show  : print the current root .htaccess (nothing changed)
// a=apply : back up .htaccess into _tl/ and put the TL-SITE block at the top (replaces an earlier block)
// a=undo  : restore the newest backup taken by apply
// a=test  : request old/new URLs on www and non-www without following redirects, print status and Location
require __DIR__ . '/_lib.php';
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('tlad');
session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'));
session_start();
$cfg = tl_cfg();
if (!(!empty($cfg['admin_hash']) && !empty($_SESSION['ok']) && isset($_SESSION['h']) && hash_equals(md5($cfg['admin_hash']), $_SESSION['h']))) { http_response_code(404); exit; }
session_write_close();
@set_time_limit(120);
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
echo '<!doctype html><html lang="ko" translate="no"><head><meta name="google" content="notranslate"></head><body class="notranslate"><pre>';
register_shutdown_function(function () { echo '</pre></body></html>'; });
date_default_timezone_set('Asia/Seoul');
$www = dirname(__DIR__);
$dir = tl_dir();
$ht = "$www/.htaccess";
$a = isset($_GET['a']) ? $_GET['a'] : 'show';

$BLOCK = <<<'HT'
# TL-SITE BEGIN (leftover tools closed, security headers, image cache)
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule ^(g4_import|g4_import_run)\.php$ - [G]
RewriteRule ^(cuts|ending|ep1-preview)\.html$ - [G]
# old gnuboard admin and login closed (files and DB kept)
RewriteRule ^adm(/|$) - [G]
RewriteRule ^bbs/(login|login_check|logout|register|register_form|register_form_update|register_result|password|password_lost|password_lost2|member_confirm|member_leave)\.php$ - [G]
</IfModule>
<IfModule mod_headers.c>
Header always set X-Content-Type-Options "nosniff"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
<FilesMatch "^[0-9a-f]{12}\.(png|jpg)$">
Header set Cache-Control "public, max-age=31536000, immutable"
</FilesMatch>
<FilesMatch "\.mp4$">
Header set Cache-Control "public, max-age=2592000"
</FilesMatch>
</IfModule>
# TL-SITE END

HT;

function strip_block($s) { return preg_replace('/# TL-SITE BEGIN.*?# TL-SITE END\r?\n?\r?\n?/s', '', $s); }

if ($a === 'show') {
    echo "server: " . htmlspecialchars($_SERVER['SERVER_SOFTWARE']) . "\n.htaccess bytes=" . filesize($ht) . " sha1=" . sha1_file($ht) . "\n---\n" . htmlspecialchars(file_get_contents($ht)) . "\n---\nbackups: " . implode(', ', array_map('basename', glob("$dir/htaccess-site-*.bak"))) . "\n";
    exit;
}
if ($a === 'apply') {
    $cur = file_get_contents($ht);
    $bk = "$dir/htaccess-site-" . date('Ymd-His') . ".bak";
    if (file_put_contents($bk, $cur) !== strlen($cur)) { echo "STOP: backup failed\n"; exit; }
    $new = $BLOCK . strip_block($cur);
    file_put_contents($ht, $new, LOCK_EX);
    echo "backup: " . basename($bk) . " sha1=" . sha1($cur) . "\napplied: bytes " . strlen($cur) . " -> " . strlen($new) . "\nrest of file unchanged: " . (substr($new, strlen($BLOCK)) === strip_block($cur) ? 'YES' : 'NO') . "\n";
    $a = 'test';
}
if ($a === 'undo') {
    $b = glob("$dir/htaccess-site-*.bak"); sort($b);
    if (!$b) { echo "no backup\n"; exit; }
    copy(end($b), $ht); echo "restored from " . basename(end($b)) . "\n"; exit;
}
if ($a === 'test') {
    $paths = array('/', '/g4_import.php', '/g4_import_run.php', '/cuts.html', '/ending.html', '/ep1-preview.html', '/qa/write', '/qa/14', '/theme/sample82/sub/b1.php', '/adm/', '/adm/index.php', '/adm/board_list.php', '/bbs/login.php', '/bbs/login_check.php', '/bbs/register.php', '/sitemap.xml', '/robots.txt', '/api/inquiry.php', '/v/cut9b.mp4', '/img/003d5c315aff.png');
    $hosts = array('https://trendylab.co.kr', 'https://www.trendylab.co.kr');
    foreach ($hosts as $h) {
        echo "\n== $h\n";
        foreach ($paths as $p) {
            $c = curl_init($h . $p);
            curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_RANGE => '0-4000'));
            $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
            $loc = preg_match('/^Location:\s*(\S+)/mi', (string)$r, $m) ? $m[1] : '';
            $tag = preg_match('#<title>(.*?)</title>#is', (string)$r, $m) ? htmlspecialchars(mb_substr(trim($m[1]), 0, 40)) : '';
            if (stripos((string)$r, 'g5_url') !== false) { $tag .= ' OLD-GNUBOARD'; }
            $hx = array(); foreach (array('X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Cache-Control') as $hn) { if (preg_match('/^' . $hn . ':\s*(.+)$/mi', (string)$r, $mm)) { $hx[] = $hn . '=' . trim($mm[1]); } }
            echo str_pad($p, 46) . " $code" . ($loc ? " -> $loc" : '') . ($tag ? " [$tag]" : '') . ($hx ? ' {' . htmlspecialchars(implode('; ', $hx)) . '}' : '') . "\n";
        }
    }
}
