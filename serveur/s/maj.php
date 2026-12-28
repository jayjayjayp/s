<?php
date_default_timezone_set('Asia/Seoul'); ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page */
/* jjpo.us/s/maj.php : updates the site's PHP files from GitHub (jayjayjayp/s, branch main, folder serveur/s), from the CMS.
   Only for someone signed in to the CMS. It shows the version installed, the version on GitHub and the files that change,
   and waits for a click. Only these files are ever written: index.php, content.php, prepare.php, cms.php.
   Never config.php, secrets.php, code-installation.php, img/, cache/, nor this file itself, so that it always stays
   to put the previous version back, even if a new cms.php does not work. This file is replaced by cms.php (cms.php?maj,
   the « Update the site » link), with the same checks; it answers MAJ-PAGE-OK in every page so that cms.php can check it.
   It speaks English, French or Korean, as the CMS (the cmslang cookie), English when nothing was chosen.
   Before writing: each file is downloaded whole (its size checked), starts with <?php and has a valid PHP syntax;
   if one fails, nothing is replaced. The old files are kept in maj-sauvegarde/ (closed to the web); each file is written
   to a temporary file and then renamed. After the update, content.php must answer with valid data and index.php with the
   page, otherwise the previous version comes back by itself.
   The site also updates itself: at each new version, GitHub (.github/workflows/site.yml) calls maj.php?auto&push=<version>; as a net,
   should that call be lost, content.php calls maj.php?auto once an hour at most. It installs the last version of GitHub with the same checks (and the same way back if the site no longer answers). Every version replaced is kept
   (the last twenty), and this page lists them: one click puts any of them back. Going back pauses the automatic updates
   until « Resume » is clicked, so that the next check does not undo it.
   Nothing to edit in this file. */
const REPO = 'jayjayjayp/s', BRANCH = 'main', DIR = 'serveur/s/', FILES = ['index.php', 'content.php', 'prepare.php', 'cms.php'], KEEP = 20;
$HERE = __DIR__; $BAK = "$HERE/maj-sauvegarde"; $CACHE = "$HERE/cache";
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header('X-Frame-Options: DENY');

/* ---------- English, French or Korean, the same choice as the CMS ---------- */
const LANGS = ['en', 'fr', 'kr'];
if (isset($_GET['lang']) && in_array($_GET['lang'], LANGS, true)) {
  setcookie('cmslang', $_GET['lang'], ['expires' => time() + 365 * 86400, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
  header('Location: maj.php'); exit;
}
$LANG = in_array($_COOKIE['cmslang'] ?? '', LANGS, true) ? $_COOKIE['cmslang'] : 'en';
function tr($en, $fr, $kr) { global $LANG; return $LANG === 'fr' ? $fr : ($LANG === 'kr' ? $kr : $en); }
function langbar() { global $LANG; $o = []; foreach (['en' => 'EN', 'fr' => 'FR', 'kr' => '한'] as $l => $t) $o[] = $l === $LANG ? "<b>$t</b>" : '<a href="maj.php?lang=' . $l . '">' . $t . '</a>'; return '<span class="lang">' . implode(' ', $o) . '</span>'; }

/* ---------- signed in to the CMS? (the same cookie as cms.php, checked here on its own, so that this page works without cms.php) ---------- */
$CONF = is_file("$HERE/config.php") ? (include "$HERE/config.php") : []; if (!is_array($CONF)) $CONF = [];
$SEC = is_file("$HERE/secrets.php") ? (include "$HERE/secrets.php") : null; if (!is_array($SEC)) $SEC = null;
$OLDPASS = $SEC ? '' : (string)($CONF['cms_password'] ?? '');
$KEY = $SEC ? hex2bin($SEC['key']) : hash('sha256', $OLDPASS . '|jjpo.us cms');
function sign($s) { global $KEY; return hash_hmac('sha256', $s, $KEY); }
function signed_in() {
  global $SEC, $OLDPASS; if (!$SEC && $OLDPASS === '') return false;
  $c = explode('.', $_COOKIE['cms'] ?? '');
  if (!$SEC) return count($c) === 2 && (int)$c[0] > time() && hash_equals(sign($c[0]), $c[1]);
  return count($c) === 3 && (int)$c[0] > time() && hash_equals(sign($c[0] . '.' . $c[1]), $c[2]);
}
function csrf() { return sign('form|' . explode('.', $_COOKIE['cms'] ?? '')[0]); }
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ---------- GitHub, over HTTPS with its certificate checked ---------- */
function get($url, &$len = null) {
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us maj\r\nAccept: application/vnd.github+json\r\n", 'timeout' => 20, 'ignore_errors' => true],
    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
  $body = @file_get_contents($url, false, $ctx); $code = 0; $len = null;
  foreach ((function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? [])) ?: [] as $h) { if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1]; if (preg_match('/^Content-Length:\s*(\d+)/i', $h, $m)) $len = (int)$m[1]; }
  return $code === 200 && $body !== false ? $body : null;
}
/* the last version as git itself reads it: true to the second, and without the limit of the API */
function head_sha() { return preg_match('#([0-9a-f]{40}) refs/heads/' . preg_quote(BRANCH, '#') . '\n#', (string)get('https://github.com/' . REPO . '/info/refs?service=git-upload-pack'), $m) ? $m[1] : null; }
/* [version, date, message]. The API keeps its answers for a minute, and answers 60 questions an hour at most: it only gives the date and the message, when it speaks of the same version */
function latest() { $h = head_sha(); $j = json_decode((string)get('https://api.github.com/repos/' . REPO . '/commits/' . ($h ?: BRANCH)), true);
  if (is_array($j) && preg_match('/^[0-9a-f]{40}$/', $j['sha'] ?? '') && (!$h || $h === $j['sha'])) return [$j['sha'], $j['commit']['committer']['date'] ?? '', strtok((string)($j['commit']['message'] ?? ''), "\n")];
  return [$h, '', '']; }
/* the files of one version, all checked; an error message instead if one of them is not right */
/* what an update is doing, step by step, for the tooltip of the update sign in the CMS */
function step($k, $run = null) { global $CACHE; $f = "$CACHE/maj-steps.json"; $j = $run === null ? json_decode((string)@file_get_contents($f), true) : null;
  if (!is_array($j)) $j = ['run' => (string)$run, 'steps' => []]; $j['steps'][] = [$k, round(microtime(true), 2)]; @file_put_contents($f, json_encode($j), LOCK_EX); }
function fetch_all($sha) {
  $out = [];
  foreach (FILES as $f) {
    step("get:$f"); $code = get('https://raw.githubusercontent.com/' . REPO . "/$sha/" . DIR . $f, $len);
    if ($code === null) return "$f : " . tr('GitHub did not answer.', "GitHub n'a pas répondu.", 'GitHub이 응답하지 않았습니다.');
    if ($len !== null && strlen($code) !== $len) return "$f : " . tr('the file arrived incomplete.', 'fichier arrivé incomplet.', '파일이 다 오지 않았습니다.');
    if (strlen($code) < 200 || strlen($code) > 2000000) return "$f : " . tr('unusual size (', 'taille anormale (', '크기가 이상합니다 (') . strlen($code) . tr(' bytes).', ' octets).', '바이트).');
    if (strncmp($code, '<?php', 5) !== 0) return "$f : " . tr('does not start with <?php.', 'ne commence pas par <?php.', '<?php로 시작하지 않습니다.');
    try { token_get_all($code, TOKEN_PARSE); } catch (\Throwable $x) { return "$f : " . tr('PHP syntax error, line ', 'erreur de syntaxe PHP, ligne ', 'PHP 문법 오류, ') . $x->getLine() . tr('.', '.', '번째 줄.'); }
    $out[$f] = $code;
  }
  return $out;
}
function installed() { global $BAK; $j = json_decode((string)@file_get_contents("$BAK/version.json"), true); return is_array($j) ? $j : []; }
function backups() { global $BAK; $l = glob("$BAK/2*", GLOB_ONLYDIR) ?: []; rsort($l); return $l; }
function forget($f) { if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true); }
function put($path, $code) { $tmp = $path . '.maj-' . bin2hex(random_bytes(4)); if (file_put_contents($tmp, $code, LOCK_EX) !== strlen($code)) { @unlink($tmp); return false; }
  @chmod($tmp, 0644); if (!rename($tmp, $path)) { @unlink($tmp); return false; } forget($path); return true; }
/* the site answers as it should: content.php gives its data, index.php the page */
function healthy() {
  $base = 'https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';   /* a fixed host: never one that a visitor's request names */
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us maj\r\n", 'timeout' => 40], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
  step('chk:content'); $j = json_decode((string)@file_get_contents($base . 'content.php?maj=' . time(), false, $ctx), true);
  if (!is_array($j) || empty($j['works'])) return tr('content.php no longer gives the data of the site.', 'content.php ne donne plus les données du site.', 'content.php가 사이트 데이터를 더 이상 주지 않습니다.');
  step('chk:index'); $h = (string)@file_get_contents($base . 'index.php?maj=' . time(), false, $ctx);
  if (strpos($h, 'CONTENT_DATA') === false) return tr('index.php no longer gives the page.', 'index.php ne donne plus la page.', 'index.php가 페이지를 더 이상 주지 않습니다.');
  return '';
}
function restore($dir) { $n = 0; foreach (FILES as $f) if (is_file("$dir/$f.bak") && put($GLOBALS['HERE'] . "/$f", file_get_contents("$dir/$f.bak"))) $n++; return $n; }

/* the automatic updates: paused or not, and the last check */
function state() { global $BAK; $j = json_decode((string)@file_get_contents("$BAK/auto.json"), true); return is_array($j) ? $j : []; }
function set_state($k, $v) { global $BAK; $s = state(); $s[$k] = $v; @file_put_contents("$BAK/auto.json", json_encode($s), LOCK_EX); }
/* what happened, the last fifty events: [time, how (auto, manual, back), version, message, result] */
function logit($how, $sha, $m, $res) { global $BAK; $l = json_decode((string)@file_get_contents("$BAK/log.json"), true); if (!is_array($l)) $l = [];
  array_unshift($l, [time(), $how, substr((string)$sha, 0, 7), mb_substr((string)$m, 0, 140), $res]); @file_put_contents("$BAK/log.json", json_encode(array_slice($l, 0, 50), JSON_UNESCAPED_UNICODE), LOCK_EX); }
function prepare_bak() { global $BAK; if (!is_dir($BAK)) @mkdir($BAK, 0700, true); @file_put_contents("$BAK/.htaccess", "Require all denied\nDeny from all\n"); }
/* a copy of the files as they are now, with their version; the folder, or null */
function keep_current() {
  global $BAK, $HERE; $dir = "$BAK/" . date('Ymd-His') . '-' . bin2hex(random_bytes(2)); @mkdir($dir, 0700, true);
  foreach (FILES as $f) if (is_file("$HERE/$f") && !copy("$HERE/$f", "$dir/$f.bak")) { foreach (glob("$dir/*") ?: [] as $x) @unlink($x); @rmdir($dir); return null; }
  @file_put_contents("$dir/version.json", json_encode(installed(), JSON_UNESCAPED_UNICODE)); return $dir;
}
function prune() { foreach (array_slice(backups(), KEEP) as $old) { foreach (glob("$old/*") ?: [] as $x) @unlink($x); @rmdir($old); } }
function drop($dir) { foreach (glob("$dir/*") ?: [] as $x) @unlink($x); @rmdir($dir); }
/* installs one version of GitHub; '' when done, else why nothing changed */
function install($sha, $m, $how) {
  global $HERE, $BAK; $new = fetch_all($sha);
  if (is_string($new)) { logit($how, $sha, $m, $new); return tr('Nothing was replaced. ', "Rien n'a été remplacé. ", '아무것도 바뀌지 않았습니다. ') . $new; }
  step('keep'); $dir = keep_current();
  if (!$dir) { logit($how, $sha, $m, 'no copy'); return tr('Nothing was replaced: I could not keep a copy of the current files.', "Rien n'a été remplacé : je n'ai pas pu garder une copie des fichiers actuels.", '아무것도 바뀌지 않았습니다. 지금 파일의 사본을 남기지 못했습니다.'); }
  step('write'); $done = 0; foreach ($new as $f => $code) { if (!put("$HERE/$f", $code)) break; $done++; }
  $bad = $done < count($new) ? tr('a file could not be written.', "un fichier n'a pas pu être écrit.", '파일 하나를 쓰지 못했습니다.') : healthy();
  if ($bad) { restore($dir); drop($dir); logit($how, $sha, $m, $bad); return tr('The update was cancelled and the previous version put back: ', "La mise à jour a été annulée et l'ancienne version remise : ", '업데이트를 취소하고 이전 버전으로 되돌렸습니다. ') . $bad; }
  file_put_contents("$BAK/version.json", json_encode(['sha' => $sha, 'at' => date('c'), 'msg' => $m], JSON_UNESCAPED_UNICODE));
  logit($how, $sha, $m, 'ok'); prune(); return '';
}
/* puts back the version kept in one folder of the history; the version of now is kept first, so that one can come back to it */
function go_back($dir) {
  global $BAK; $cur = keep_current();
  if (!$cur) return tr('Nothing was changed: I could not keep a copy of the current files.', "Rien n'a été changé : je n'ai pas pu garder une copie des fichiers actuels.", '아무것도 바뀌지 않았습니다. 지금 파일의 사본을 남기지 못했습니다.');
  $v = json_decode((string)@file_get_contents("$dir/version.json"), true); $v = is_array($v) ? $v : [];
  restore($dir); $bad = healthy();
  if ($bad) { restore($cur); drop($cur); logit('back', $v['sha'] ?? '', $v['msg'] ?? '', $bad); return tr('That version no longer works with the site, so nothing changed: ', "Cette version ne marche plus avec le site, rien n'a changé : ", '그 버전은 사이트와 맞지 않아 아무것도 바뀌지 않았습니다. ') . $bad; }
  file_put_contents("$BAK/version.json", json_encode($v, JSON_UNESCAPED_UNICODE));
  set_state('paused', true); logit('back', $v['sha'] ?? '', $v['msg'] ?? '', 'ok'); prune(); return '';
}

/* after a push: the page (index.html), the texts and the switch of the site are taken at once, from that very version (its address never gives an older copy) */
function refresh_copies($sha) { global $CACHE;
  $h = get('https://raw.githubusercontent.com/' . REPO . "/$sha/index.html"); if ($h !== null && stripos($h, '<html') !== false && strlen($h) > 1000) put("$CACHE/index-" . md5(BRANCH) . '.html', $h);
  @file_put_contents("$CACHE/head", $sha, LOCK_EX); @unlink("$CACHE/latest.json"); foreach (["$CACHE/checked", "$CACHE/racine/github.txt"] as $f) if (is_file($f)) @touch($f, 1);
  @file_get_contents('https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/content.php?maj=' . time(), false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us maj\r\n", 'timeout' => 60]])); }   /* content.php brings the texts */
/* maj.php?auto: called by GitHub at each new version (with push) or by content.php, without being signed in. It can only take the last version
   of GitHub, checked, and never the PHP files while the updates are paused. A call with push must name a version that exists and was not
   the last one named. No limit per hour (JJ, 28/12). */
if (isset($_GET['progress']) && signed_in()) { header('Content-Type: application/json; charset=utf-8'); $j = json_decode((string)@file_get_contents("$CACHE/maj-steps.json"), true);
  echo json_encode((is_array($j) ? $j : ['run' => '', 'steps' => []]) + ['now' => round(microtime(true), 2)]); exit; }
if (isset($_GET['auto'])) {
  header('Content-Type: text/plain; charset=utf-8'); ignore_user_abort(true); @set_time_limit(120); prepare_bak();
  $lock = @fopen("$BAK/auto.lock", 'c'); if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit('busy');
  $s = state(); $push = (string)($_GET['push'] ?? '');
  if ($push !== '') { if (!preg_match('/^[0-9a-f]{40}$/', $push)) exit('bad'); if (($s['push'] ?? '') === $push) exit('same');
    if (get('https://raw.githubusercontent.com/' . REPO . "/$push/racine.txt") === null) exit('unknown'); }
  elseif (time() - (int)($s['checked'] ?? 0) < 600) exit('wait');
  set_state('checked', time());
  if ($push !== '' && !empty($s['paused'])) { $sha = head_sha() ?: latest()[0]; if (!$sha) exit('github'); refresh_copies($sha); set_state('push', $push); exit('paused, texts done'); }
  if (!empty($s['paused'])) exit('paused');
  [$sha, $when, $m] = latest(); if (!$sha) exit('github');
  $have = installed(); if (($have['sha'] ?? '') === $sha) { if ($push !== '' && $push !== $sha) exit('older'); if ($push !== '') { refresh_copies($sha); set_state('push', $push); } exit('same'); }
  $new = fetch_all($sha); if (is_string($new)) { logit('auto', $sha, $m, $new); exit('bad'); }
  $ch = false; foreach ($new as $f => $code) if (!is_file("$HERE/$f") || hash_file('sha256', "$HERE/$f") !== hash('sha256', $code)) $ch = true;
  $end = function ($w) use ($push, $sha) { if ($push !== '') { refresh_copies($sha); set_state('push', $push); } exit($w); };
  if (!$ch) { file_put_contents("$BAK/version.json", json_encode(['sha' => $sha, 'at' => $have['at'] ?? date('c'), 'msg' => $m], JSON_UNESCAPED_UNICODE)); $end('same files'); }
  $r = install($sha, $m, 'auto'); $r === '' ? $end('ok') : exit('cancelled');
}

$msg = ''; $ok = '';
if (signed_in() && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals(csrf(), (string)($_POST['k'] ?? ''))) { http_response_code(403); exit(tr('This form has expired: reload the page.', 'Formulaire expiré : recharge la page.', '양식이 만료되었습니다. 페이지를 새로고침해 주세요.')); }
  @set_time_limit(120); prepare_bak(); $do = (string)($_POST['do'] ?? '');
  if ($do === 'latest' && isset($_GET['json'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');   /* the update sign of the CMS */
    step('ask', preg_replace('/\D/', '', (string)($_POST['run'] ?? ''))); [$sha, $when, $mm] = latest(); if (!$sha) { echo json_encode(['ok' => false, 'msg' => tr('GitHub did not answer: try again.', 'GitHub n’a pas répondu : réessaie.', 'GitHub 응답 없음: 다시 시도해 주세요.')]); exit; }
    $have = installed(); if (($have['sha'] ?? '') === $sha) { echo json_encode(['ok' => true, 'same' => true]); exit; }
    $r = install($sha, $mm, 'manual'); echo json_encode($r === '' ? ['ok' => true, 'sha' => substr($sha, 0, 7)] : ['ok' => false, 'msg' => $r], JSON_UNESCAPED_UNICODE); exit; }
  if ($do === 'update' && preg_match('/^[0-9a-f]{40}$/', (string)($_POST['sha'] ?? ''))) {
    $r = install($_POST['sha'], (string)($_POST['m'] ?? ''), 'manual');
    if ($r) $msg = $r; else $ok = tr('The site is up to date (version ', 'Le site est à jour (version ', '사이트가 최신 버전입니다 (버전 ') . substr($_POST['sha'], 0, 7) . ').';
  } elseif ($do === 'back') {
    $want = basename((string)($_POST['dir'] ?? '')); $dir = null; foreach (backups() as $b) if (basename($b) === $want) $dir = $b;
    if (!$dir) $msg = tr('This version is no longer in the history.', "Cette version n'est plus dans l'historique.", '이 버전은 더 이상 기록에 없습니다.');
    elseif ($r = go_back($dir)) $msg = $r;
    else $ok = tr('That version is back. The automatic updates are paused, so that they do not undo it.', 'Cette version est remise. Les mises à jour automatiques sont en pause, pour ne pas la défaire.', '그 버전으로 되돌렸습니다. 자동 업데이트가 되돌린 것을 덮어쓰지 않도록 일시 정지했습니다.');
  } elseif ($do === 'pause') { set_state('paused', true); $ok = tr('Automatic updates paused.', 'Mises à jour automatiques en pause.', '자동 업데이트를 일시 정지했습니다.'); }
  elseif ($do === 'resume') { set_state('paused', false); set_state('checked', 0); $ok = tr('Automatic updates resumed: the next visit to the site checks GitHub.', 'Mises à jour automatiques reprises : la prochaine visite du site vérifie GitHub.', '자동 업데이트를 다시 켰습니다. 다음 방문 때 GitHub을 확인합니다.'); }
}
?><!DOCTYPE html><!-- MAJ-PAGE-OK --><html lang="<?= $LANG === 'kr' ? 'ko' : $LANG ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= tr('Update the site', 'Mettre à jour le site', '사이트 업데이트') ?> · Jean-Julien Pous</title>
<style>body{margin:0;background:#000;color:#ccc;font:17px/1.5 Georgia,serif;padding:6vw 5vw 20vh;max-width:820px}a{color:#fff}
h1{font-weight:normal;color:#fff;font-size:28px;margin:0 0 .8em}button{background:none;color:#fff;border:1px solid #fff;padding:10px 18px;font:16px Georgia,serif;cursor:pointer;margin:.6em .4em .6em 0}
button.quiet{border-color:#555;color:#aaa}.msg{color:#fff;border-left:1px solid #fff;padding-left:12px;margin:1em 0}.ok{color:#9c9}ul{padding-left:1.2em}small{color:#777}
.lang{float:right;font-size:15px;color:#777}.lang b{color:#fff;font-weight:normal}.lang a{color:#999;margin:0 .15em}h2{font-weight:normal;color:#fff;font-size:20px;margin:1.6em 0 .4em}.hist{list-style:none;padding:0}.hist li{margin:.7em 0}.hist button{padding:4px 12px;font-size:14px;margin:.2em 0 0}summary{cursor:pointer;color:#aaa;margin-top:1.5em}</style></head><body>
<p><?= langbar() ?><a href="cms.php">← CMS</a></p><h1><?= tr('Update the site', 'Mettre à jour le site', '사이트 업데이트') ?></h1>
<?php
if (!signed_in()) { echo '<p>' . tr('Sign in to the <a href="cms.php">CMS</a> first.', 'Connecte-toi d\'abord au <a href="cms.php">CMS</a>.', '먼저 <a href="cms.php">CMS</a>에 로그인해 주세요.') . '</p></body></html>'; exit; }
if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; if ($ok) echo '<p class="msg ok">' . e($ok) . '</p>';
$k = e(csrf()); $have = installed(); $st = state(); [$sha, $when, $m] = latest();
function day($t) { global $LANG; return $LANG === 'kr' ? date('Y.m.d H:i', $t) : ($LANG === 'fr' ? date('d/m/Y à H\hi', $t) : date('d/m/Y, H:i', $t)); }
function vers($v) { return $v && !empty($v['sha']) ? '<b>' . e(substr($v['sha'], 0, 7)) . '</b>' . (!empty($v['msg']) ? ' <small>' . e(mb_substr($v['msg'], 0, 110)) . '</small>' : '') : '<small>' . tr('version unknown (files sent by FTP)', 'version inconnue (fichiers envoyés par FTP)', '알 수 없는 버전 (FTP로 보낸 파일)') . '</small>'; }
$form = function ($do, $label, $extra = '', $cls = '') use ($k) { return '<form method="post" style="display:inline"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="do" value="' . $do . '">' . $extra . '<button' . ($cls ? ' class="' . $cls . '"' : '') . '>' . $label . '</button></form>'; };
/* automatic updates */
echo '<p>' . (!empty($st['paused'])
  ? tr('Automatic updates: <b>paused</b>.', 'Mises à jour automatiques : <b>en pause</b>.', '자동 업데이트: <b>일시 정지</b>.') . ' ' . $form('resume', tr('Resume', 'Reprendre', '다시 켜기'))
  : tr('Automatic updates: <b>on</b>. GitHub tells the site at each new version, which is installed at once.', 'Mises à jour automatiques : <b>activées</b>. GitHub prévient le site à chaque nouvelle version, installée aussitôt.', '자동 업데이트: <b>켜짐</b>. 새 버전이 올라오면 GitHub이 사이트에 알리고 바로 설치됩니다.') . ' ' . $form('pause', tr('Pause', 'Mettre en pause', '일시 정지'), '', 'quiet'))
  . (!empty($st['checked']) ? '<br><small>' . tr('Last check: ', 'Dernière vérification : ', '마지막 확인: ') . e(day((int)$st['checked'])) . '</small>' : '') . '</p>';
/* now */
echo '<h2>' . tr('Now', 'Maintenant', '현재') . '</h2><p>' . vers($have) . (!empty($have['at']) ? ' <small>· ' . tr('installed ', 'installée le ', '설치 ') . e(day(strtotime($have['at']))) . '</small>' : '') . '</p>';
if ($sha && ($have['sha'] ?? '') !== $sha) {
  $new = fetch_all($sha);
  if (is_string($new)) echo '<p class="msg">' . tr('The version on GitHub cannot be installed: ', 'La version sur GitHub ne peut pas être installée : ', 'GitHub의 버전은 설치할 수 없습니다. ') . e($new) . '</p>';
  else echo '<p>' . tr('Newer on GitHub: ', 'Plus récente sur GitHub : ', 'GitHub의 새 버전: ') . vers(['sha' => $sha, 'msg' => $m]) . '<br>' . $form('update', tr('Install now', 'Installer maintenant', '지금 설치'), '<input type="hidden" name="sha" value="' . e($sha) . '"><input type="hidden" name="m" value="' . e($m) . '">') . '</p>';
} elseif (!$sha) echo '<p><small>' . tr('GitHub is not answering for now.', "GitHub ne répond pas pour l'instant.", 'GitHub이 지금 응답하지 않습니다.') . '</small></p>';
/* the history: every version replaced, newest first, each one can come back */
$bs = backups();
echo '<h2>' . tr('Earlier versions', 'Versions précédentes', '이전 버전') . '</h2>';
if (!$bs) echo '<p><small>' . tr('None yet: each version replaced will be kept here.', 'Aucune pour l\'instant : chaque version remplacée sera gardée ici.', '아직 없습니다. 바뀐 버전은 모두 여기에 남습니다.') . '</small></p>';
else { echo '<ul class="hist">';
  foreach ($bs as $b) { $v = json_decode((string)@file_get_contents("$b/version.json"), true); $t = preg_match('/^(\d{8}-\d{6})/', basename($b), $mm) ? DateTime::createFromFormat('Ymd-His', $mm[1])->getTimestamp() : 0;
    echo '<li>' . vers(is_array($v) ? $v : []) . '<br><small>' . tr('replaced ', 'remplacée le ', '교체 ') . e(day($t)) . '</small> ' . $form('back', tr('Put back', 'Remettre', '되돌리기'), '<input type="hidden" name="dir" value="' . e(basename($b)) . '">', 'quiet') . '</li>'; }
  echo '</ul>'; }
/* what happened */
$log = json_decode((string)@file_get_contents("$BAK/log.json"), true);
if (is_array($log) && $log) { $how = ['auto' => tr('automatic', 'automatique', '자동'), 'manual' => tr('by hand', 'à la main', '수동'), 'back' => tr('going back', 'retour en arrière', '되돌리기')];
  echo '<details><summary>' . tr('Journal', 'Journal', '기록') . '</summary><ul class="hist">';
  foreach (array_slice($log, 0, 20) as $x) echo '<li><small>' . e(day((int)$x[0])) . ' · ' . e($how[$x[1]] ?? $x[1]) . ' · ' . e($x[2]) . ' · ' . ($x[4] === 'ok' ? 'OK' : e($x[4])) . '</small></li>';
  echo '</ul></details>'; }
echo '<p><small>' . tr('Only index.php, content.php, prepare.php and cms.php are replaced. config.php, secrets.php and the pictures are never touched. The texts and pictures of the works are not concerned: they come from GitHub as they are.', 'Seuls index.php, content.php, prepare.php et cms.php sont remplacés. config.php, secrets.php et les images ne sont jamais touchés. Les textes et images des œuvres ne sont pas concernés : ils viennent de GitHub tels quels.', 'index.php, content.php, prepare.php, cms.php만 바뀝니다. config.php, secrets.php, 이미지는 절대 건드리지 않습니다. 작품의 글과 이미지는 해당되지 않습니다. GitHub에서 그대로 옵니다.') . '</small></p>';
?></body></html>
