<?php
// Old homepage (gnuboard5) public URL clean-up. Admin session only.
// a=show  : print the current root .htaccess (nothing changed)
// a=apply : back up .htaccess into _tl/ and put the TL-OLDSITE block at the top (replaces an earlier block)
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
# TL-OLDSITE BEGIN (old gnuboard pages -> new site; old inquiry list closed)
<IfModule mod_rewrite.c>
RewriteEngine On
# old inquiry form -> new contact page
RewriteRule ^qa/write/?$ /#contact [R=301,NE,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)bo_table=qa(&|$)
RewriteRule ^bbs/write\.php$ /#contact [R=301,NE,QSD,L]
# old inquiry list, detail, posting, files, rss -> gone
RewriteRule ^qa(/.*)?$ - [G]
RewriteCond %{QUERY_STRING} (^|&)bo_table=qa(&|$)
RewriteRule ^bbs/ - [G]
RewriteRule ^rss/qa/?$ - [G]
RewriteRule ^data/file/qa(/|$) - [F]
# site-wide recent-posts and search pages can list old inquiry titles -> home
RewriteRule ^bbs/(new|search)\.php(/.*)?$ / [R=301,QSD,L]
# old pages -> matching new pages
RewriteRule ^theme/sample82/sub/a[123]\.php(/.*)?$ /#about [R=301,NE,QSD,L]
RewriteRule ^theme/sample82/sub/b1\.php(/.*)?$ /#services/seo [R=301,NE,QSD,L]
RewriteRule ^theme/sample82/sub/b2\.php(/.*)?$ /#services/cafe [R=301,NE,QSD,L]
RewriteRule ^theme/sample82/sub/b3\.php(/.*)?$ /#services/instagram [R=301,NE,QSD,L]
RewriteRule ^theme/sample82/sub/b4\.php(/.*)?$ /#services/review [R=301,NE,QSD,L]
RewriteRule ^theme/sample82/sub/b5\.php(/.*)?$ /#services/instagram [R=301,NE,QSD,L]
RewriteRule ^theme/sample82/sub/b6\.php(/.*)?$ /#services/youtube [R=301,NE,QSD,L]
RewriteRule ^(about|company|content/company)/?$ /#about [R=301,NE,QSD,L]
RewriteRule ^content/privacy/?$ /#privacy [R=301,NE,QSD,L]
RewriteRule ^content/provision/?$ / [R=301,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)co_id=company(&|$)
RewriteRule ^bbs/content\.php$ /#about [R=301,NE,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)co_id=privacy(&|$)
RewriteRule ^bbs/content\.php$ /#privacy [R=301,NE,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)co_id=provision(&|$)
RewriteRule ^bbs/content\.php$ / [R=301,QSD,L]
RewriteRule ^notice(/[0-9]+)?/?$ / [R=301,QSD,L]
RewriteRule ^client(/[0-9]+)?/?$ /#about [R=301,NE,QSD,L]
RewriteRule ^work(/[0-9]+)?/?$ /#works [R=301,NE,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)bo_table=notice(&|$)
RewriteRule ^bbs/board\.php$ / [R=301,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)bo_table=client(&|$)
RewriteRule ^bbs/board\.php$ /#about [R=301,NE,QSD,L]
RewriteCond %{QUERY_STRING} (^|&)bo_table=work(&|$)
RewriteRule ^bbs/board\.php$ /#works [R=301,NE,QSD,L]
# every other old gnuboard page -> home
RewriteRule ^bbs/ / [R=301,QSD,L]
RewriteRule ^theme(/|$) / [R=301,QSD,L]
RewriteRule ^(mobile|shop|plugin|skin|extend|lib|install)/.*\.php(/.*)?$ / [R=301,QSD,L]
RewriteCond %{THE_REQUEST} \s/+index\.php[\s?]
RewriteRule ^index\.php$ / [R=301,QSD,L]
</IfModule>
# TL-OLDSITE END

HT;

function strip_block($s) { return preg_replace('/# TL-OLDSITE BEGIN.*?# TL-OLDSITE END\r?\n?\r?\n?/s', '', $s); }

if ($a === 'show') {
    echo "server: " . htmlspecialchars($_SERVER['SERVER_SOFTWARE']) . "\n.htaccess bytes=" . filesize($ht) . " sha1=" . sha1_file($ht) . "\n---\n" . htmlspecialchars(file_get_contents($ht)) . "\n---\nbackups: " . implode(', ', array_map('basename', glob("$dir/htaccess-2*.bak"))) . "\n";
    exit;
}
if ($a === 'apply') {
    $cur = file_get_contents($ht);
    $bk = "$dir/htaccess-" . date('Ymd-His') . ".bak";
    if (file_put_contents($bk, $cur) !== strlen($cur)) { echo "STOP: backup failed\n"; exit; }
    $new = $BLOCK . strip_block($cur);
    file_put_contents($ht, $new, LOCK_EX);
    echo "backup: " . basename($bk) . " sha1=" . sha1($cur) . "\napplied: bytes " . strlen($cur) . " -> " . strlen($new) . "\nrest of file unchanged: " . (substr($new, strlen($BLOCK)) === strip_block($cur) ? 'YES' : 'NO') . "\n";
    $a = 'test';
}
if ($a === 'undo') {
    $b = glob("$dir/htaccess-2*.bak"); sort($b);
    if (!$b) { echo "no backup\n"; exit; }
    copy(end($b), $ht); echo "restored from " . basename(end($b)) . "\n"; exit;
}
if ($a === 'test') {
    $paths = array('/', '/index.php', '/qa/write', '/bbs/write.php?bo_table=qa', '/qa', '/qa/14', '/qa/124', '/bbs/board.php?bo_table=qa', '/bbs/board.php?bo_table=qa&wr_id=14', '/bbs/write_update.php?bo_table=qa', '/data/file/qa/', '/bbs/new.php', '/bbs/faq.php', '/bbs/current_connect.php', '/bbs/board.php', '/theme/sample82/', '/theme/sample82/index.php', '/theme/sample82/sub/b1.php?x=1', '/theme/sample82/sub/b1.php/', '/theme/sample82/sub/a2.php/x', '/theme/sample82/sub/b4.php/', '/theme/sample82/css/default.css', '/img/003d5c315aff.png', '/api/admin.php', '/tl-sync.php?x=1', '/bbs/search.php?stx=a', '/rss/qa',
        '/theme/sample82/sub/a1.php', '/theme/sample82/sub/a2.php', '/theme/sample82/sub/a3.php', '/theme/sample82/sub/b1.php', '/theme/sample82/sub/b2.php', '/theme/sample82/sub/b3.php', '/theme/sample82/sub/b4.php', '/theme/sample82/sub/b5.php', '/theme/sample82/sub/b6.php',
        '/about', '/company', '/content/privacy', '/notice', '/notice/1', '/client', '/work', '/work/4', '/bbs/login.php', '/adm/', '/index.html', '/api/inquiry.php');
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
            echo str_pad($p, 46) . " $code" . ($loc ? " -> $loc" : '') . ($tag ? " [$tag]" : '') . "\n";
        }
    }
}
