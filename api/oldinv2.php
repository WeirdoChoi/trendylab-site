<?php
// Read-only inventory of the old homepage (admin session only). Prints structure and counts, no personal data.
require __DIR__ . '/_lib.php';
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('tlad');
session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict'));
session_start();
$cfg = tl_cfg();
if (!(!empty($cfg['admin_hash']) && !empty($_SESSION['ok']) && isset($_SESSION['h']) && hash_equals(md5($cfg['admin_hash']), $_SESSION['h']))) { http_response_code(404); exit; }
header('Content-Type: text/html; charset=utf-8'); echo '<!doctype html><html lang="ko" translate="no"><head><meta name="google" content="notranslate"></head><body class="notranslate"><pre>'; register_shutdown_function(function(){ echo '</pre></body></html>'; }); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
$www = dirname(__DIR__);
$src = file_get_contents("$www/data/dbconfig.php"); $h=$u=$p=$n='';
foreach (array('HOST' => 'h', 'USER' => 'u', 'PASSWORD' => 'p', 'DB' => 'n') as $k => $v) { if (preg_match("/G5_MYSQL_$k'\s*,\s*'([^']*)'/", $src, $m)) { $$v = $m[1]; } }
$db = new mysqli($h, $u, $p, $n); $db->set_charset('utf8mb4');
function q($db,$s){ $r=$db->query($s); if(!$r){ return 'ERR '.$db->error; } $o=array(); while($x=$r->fetch_assoc()){$o[]=$x;} return $o; }
function pr($t,$x){ echo "\n== $t ==\n"; if(is_string($x)){echo $x."\n";return;} foreach($x as $r){ echo htmlspecialchars(json_encode($r, JSON_UNESCAPED_UNICODE))."\n"; } }
pr('qa posts/comments', q($db,"SELECT wr_is_comment, COUNT(*) c, MIN(wr_datetime) a, MAX(wr_datetime) b, SUM(wr_option LIKE '%secret%') secret, SUM(wr_file>0) withfile, SUM(wr_reply<>'') replies FROM g5_write_qa GROUP BY wr_is_comment"));
$cols=array('ca_name','wr_subject','wr_content','wr_name','wr_email','wr_homepage','wr_link1','wr_link2','mb_id','wr_1','wr_2','wr_3','wr_4','wr_5','wr_6','wr_7','wr_8','wr_9','wr_10');
$sel=array(); foreach($cols as $c){ $sel[]="SUM($c<>'') `$c`"; $sel[]="MAX(CHAR_LENGTH($c)) `len_$c`"; }
pr('qa nonempty per column (posts)', q($db,"SELECT ".implode(',',$sel)." FROM g5_write_qa WHERE wr_is_comment=0"));
pr('qa ca_name values', q($db,"SELECT ca_name, COUNT(*) c FROM g5_write_qa GROUP BY ca_name"));
pr('qa board config', q($db,"SELECT bo_table,bo_subject,bo_skin,bo_read_level,bo_list_level,bo_write_level,bo_use_secret,bo_use_email,bo_upload_count,bo_1_subj,bo_2_subj,bo_3_subj,bo_4_subj,bo_5_subj,bo_6_subj,bo_7_subj,bo_8_subj,bo_9_subj,bo_10_subj,bo_count_write,bo_count_comment FROM g5_board"));
pr('files by board', q($db,"SELECT bo_table, COUNT(*) c, SUM(bf_filesize) bytes FROM g5_board_file GROUP BY bo_table"));
$fl=q($db,"SELECT bo_table,wr_id,bf_no,bf_file,bf_filesize,bf_datetime FROM g5_board_file WHERE bo_table='qa'");
$ok=0;$miss=0; foreach($fl as $f){ if(is_file("$www/data/file/qa/".$f['bf_file'])) $ok++; else $miss++; }
echo "\nqa files on disk: ok=$ok missing=$miss\n";
$d="$www/data/file/qa"; $cnt=0;$sz=0; if(is_dir($d)){ foreach(scandir($d) as $f){ if(is_file("$d/$f")){$cnt++;$sz+=filesize("$d/$f");} } } echo "data/file/qa dir files=$cnt bytes=$sz\n";
foreach(array('data/file','data/file/qa','data') as $x){ echo "$x/.htaccess: ".(is_file("$www/$x/.htaccess")?str_replace("\n",' | ',file_get_contents("$www/$x/.htaccess")):'none')."\n"; }
pr('menu', q($db,"SELECT * FROM tl_dir_menu"));
pr('content', q($db,"SELECT co_id, co_subject, co_seo_title FROM g5_content"));
pr('boards public subjects', q($db,"SELECT 'notice' t, wr_id, wr_subject FROM g5_write_notice WHERE wr_is_comment=0 UNION ALL SELECT 'work', wr_id, wr_subject FROM g5_write_work WHERE wr_is_comment=0"));
pr('client count', q($db,"SELECT COUNT(*) c, MIN(wr_id) a, MAX(wr_id) b FROM g5_write_client WHERE wr_is_comment=0"));
pr('qa id range', q($db,"SELECT MIN(wr_id) a, MAX(wr_id) b FROM g5_write_qa"));
pr('config', q($db,"SELECT cf_title, cf_email_use, cf_email_wr_super_admin, cf_email_wr_board_admin, cf_email_wr_write, cf_email_wr_comment_all, cf_sms_use FROM g5_config"));
echo "\ntheme sub: ".implode(' ', array_diff(scandir("$www/theme/sample82/sub"),array('.','..')))."\n";
echo "html dir: ".(is_dir("$www/theme/sample82/html")?implode(' ', array_diff(scandir("$www/theme/sample82/html"),array('.','..'))):'')."\n";
echo "\nindex.php:\n".htmlspecialchars(file_get_contents("$www/index.php"))."\n";
