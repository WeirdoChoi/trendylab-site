<?php
// Receives an inquiry from the site forms, stores it on the server and e-mails a notice.
require __DIR__ . '/_lib.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { tl_out(405, array('ok' => false)); }
$in = tl_in();
if (!$in) { tl_out(400, array('ok' => false, 'error' => 'bad_request')); }
if (!empty($in['hp'])) { tl_out(200, array('ok' => true)); } // hidden field filled in: a bot

$SV = array('cafe' => '카페 침투 / 커뮤니티', 'seo' => '네이버 SEO', 'review' => '체험단', 'instagram' => '인스타그램', 'youtube' => '유튜브', 'x' => 'X (트위터)', 'tiktok' => '틱톡', 'threads' => '스레드', 'imc' => '종합 마케팅');
$r = array(
    'mode' => (isset($in['mode']) && $in['mode'] === 'profile') ? 'profile' : 'project',
    'b' => tl_str($in, 'b', 100), 'n' => tl_str($in, 'n', 60), 'r' => tl_str($in, 'r', 30),
    't' => tl_str($in, 't', 40), 'e' => tl_str($in, 'e', 120), 'm' => tl_str($in, 'm', 4000, true),
    's' => array(),
);
if (isset($in['s']) && is_array($in['s'])) {
    foreach ($in['s'] as $k) { if (is_string($k) && isset($SV[$k]) && !in_array($SV[$k], $r['s'], true)) { $r['s'][] = $SV[$k]; } }
}
if ($r['e'] !== '' && !filter_var($r['e'], FILTER_VALIDATE_EMAIL)) { tl_out(422, array('ok' => false, 'error' => 'email')); }
if ($r['t'] === '' && $r['e'] === '') { tl_out(422, array('ok' => false, 'error' => 'contact')); }

$dir = tl_dir();
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
// at most 5 inquiries per address in 10 minutes
if (tl_hits($dir . '/rate.json', md5($ip), 5, 1) >= 5) { tl_out(429, array('ok' => false, 'error' => 'too_many')); }

date_default_timezone_set('Asia/Seoul');
$r['id'] = date('ymdHis') . '-' . substr(md5(uniqid('', true)), 0, 6);
$r['at'] = date('Y-m-d H:i:s');
$r['ip'] = $ip;
$r['st'] = 'new';
$store = $dir . '/inquiries.php';
// Append under a lock. If the disk is full, take the partial line back out and report the failure.
$fp = @fopen($store, 'c+');
if (!$fp || !flock($fp, LOCK_EX)) { tl_out(500, array('ok' => false, 'error' => 'store')); }
fseek($fp, 0, SEEK_END);
$size = ftell($fp);
$line = json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
if ($size === 0) { $line = "<?php exit; ?>\n" . $line; }
else { fseek($fp, -1, SEEK_END); if (fgetc($fp) !== "\n") { $line = "\n" . $line; } fseek($fp, 0, SEEK_END); }
$ok = @fwrite($fp, $line) === strlen($line) && fflush($fp);
if (!$ok) { ftruncate($fp, $size); }
flock($fp, LOCK_UN); fclose($fp);
if (!$ok) { tl_out(500, array('ok' => false, 'error' => 'store')); }

$cfg = tl_cfg();
$sent = false;
if (!empty($cfg['mail_to'])) {
    $kind = $r['mode'] === 'profile' ? '회사소개서 요청' : '문의';
    $subject = '[트랜디랩 홈페이지] ' . $kind . ': ' . ($r['b'] !== '' ? $r['b'] : '(브랜드명 없음)') . ($r['n'] !== '' ? ' / ' . $r['n'] : '');
    $body = "홈페이지에서 " . $kind . "이 접수되었습니다.\n\n"
        . "접수 시각: " . $r['at'] . "\n"
        . "브랜드/회사: " . $r['b'] . "\n"
        . "담당자: " . $r['n'] . ($r['r'] !== '' ? ' (' . $r['r'] . ')' : '') . "\n"
        . "연락처: " . $r['t'] . "\n"
        . "이메일: " . $r['e'] . "\n"
        . "관심 서비스: " . implode(', ', $r['s']) . "\n\n"
        . "문의 내용:\n" . $r['m'] . "\n";
    // No From header on purpose: mail claiming a trendylab.co.kr sender from this server is dropped by the
    // recipient's mail service, while the server's own default sender is delivered (tested 2026-11-15).
    $h = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n";
    if ($r['e'] !== '') { $h .= "Reply-To: " . $r['e'] . "\r\n"; }
    $sent = @mail($cfg['mail_to'], '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($body)), $h);
}
tl_out(200, array('ok' => true, 'mail' => $sent));
