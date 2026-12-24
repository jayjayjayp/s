<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page */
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
   Nothing to edit in this file. */
const REPO = 'jayjayjayp/s', BRANCH = 'main', DIR = 'serveur/s/', FILES = ['index.php', 'content.php', 'prepare.php', 'cms.php'];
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
function latest() { $j = json_decode((string)get('https://api.github.com/repos/' . REPO . '/commits/' . BRANCH), true); return is_array($j) && preg_match('/^[0-9a-f]{40}$/', $j['sha'] ?? '') ? [$j['sha'], $j['commit']['committer']['date'] ?? ''] : [null, '']; }
/* the files of one version, all checked; an error message instead if one of them is not right */
function fetch_all($sha) {
  $out = [];
  foreach (FILES as $f) {
    $code = get('https://raw.githubusercontent.com/' . REPO . "/$sha/" . DIR . $f, $len);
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
  $j = json_decode((string)@file_get_contents($base . 'content.php?maj=' . time(), false, $ctx), true);
  if (!is_array($j) || empty($j['works'])) return tr('content.php no longer gives the data of the site.', 'content.php ne donne plus les données du site.', 'content.php가 사이트 데이터를 더 이상 주지 않습니다.');
  $h = (string)@file_get_contents($base . 'index.php?maj=' . time(), false, $ctx);
  if (strpos($h, 'CONTENT_DATA') === false) return tr('index.php no longer gives the page.', 'index.php ne donne plus la page.', 'index.php가 페이지를 더 이상 주지 않습니다.');
  return '';
}
function restore($dir) { $n = 0; foreach (FILES as $f) if (is_file("$dir/$f.bak") && put($GLOBALS['HERE'] . "/$f", file_get_contents("$dir/$f.bak"))) $n++; return $n; }

$msg = ''; $ok = '';
if (signed_in() && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals(csrf(), (string)($_POST['k'] ?? ''))) { http_response_code(403); exit(tr('This form has expired: reload the page.', 'Formulaire expiré : recharge la page.', '양식이 만료되었습니다. 페이지를 새로고침해 주세요.')); }
  @set_time_limit(120);
  if (!is_dir($BAK)) @mkdir($BAK, 0700, true);
  @file_put_contents("$BAK/.htaccess", "Require all denied\nDeny from all\n");   /* closed to the web */
  if (($_POST['do'] ?? '') === 'update' && preg_match('/^[0-9a-f]{40}$/', (string)($_POST['sha'] ?? ''))) {
    $sha = $_POST['sha']; $new = fetch_all($sha);
    if (is_string($new)) $msg = tr('Nothing was replaced. ', "Rien n'a été remplacé. ", '아무것도 바뀌지 않았습니다. ') . $new;
    else {
      $dir = "$BAK/" . date('Ymd-His') . '-' . bin2hex(random_bytes(2)); @mkdir($dir, 0700, true); $saved = true;
      foreach (FILES as $f) if (is_file("$HERE/$f") && !copy("$HERE/$f", "$dir/$f.bak")) $saved = false;
      @file_put_contents("$dir/version.json", json_encode(installed()));
      if (!$saved) { foreach (glob("$dir/*") ?: [] as $x) @unlink($x); @rmdir($dir); $msg = tr('Nothing was replaced: I could not keep a copy of the current files.', "Rien n'a été remplacé : je n'ai pas pu garder une copie des fichiers actuels.", '아무것도 바뀌지 않았습니다. 지금 파일의 사본을 남기지 못했습니다.'); }
      else {
        $done = []; foreach ($new as $f => $code) { if (!put("$HERE/$f", $code)) break; $done[] = $f; }
        $bad = count($done) < count($new) ? tr('a file could not be written.', "un fichier n'a pas pu être écrit.", '파일 하나를 쓰지 못했습니다.') : healthy();
        if ($bad) { restore($dir); foreach (glob("$dir/*") ?: [] as $x) @unlink($x); @rmdir($dir); $msg = tr('The update was cancelled and the previous version put back: ', "La mise à jour a été annulée et l'ancienne version remise : ", '업데이트를 취소하고 이전 버전으로 되돌렸습니다. ') . $bad; }
        else { file_put_contents("$BAK/version.json", json_encode(['sha' => $sha, 'at' => date('c')])); $ok = tr('The site is up to date (version ', 'Le site est à jour (version ', '사이트가 최신 버전입니다 (버전 ') . substr($sha, 0, 7) . ').'; }
      }
      foreach (array_slice(backups(), 10) as $old) { foreach (glob("$old/*") ?: [] as $x) @unlink($x); @rmdir($old); }   /* the last ten copies are kept */
    }
  } elseif (($_POST['do'] ?? '') === 'back' && ($b = backups())) {
    $dir = $b[0]; $n = restore($dir); $v = json_decode((string)@file_get_contents("$dir/version.json"), true);
    file_put_contents("$BAK/version.json", json_encode(is_array($v) ? $v : []));
    foreach (glob("$dir/*") ?: [] as $x) @unlink($x); @rmdir($dir);
    $ok = tr("Previous version put back ($n files).", "Version précédente remise ($n fichiers).", "이전 버전으로 되돌렸습니다 (파일 {$n}개).");
  }
}
?><!DOCTYPE html><!-- MAJ-PAGE-OK --><html lang="<?= $LANG === 'kr' ? 'ko' : $LANG ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= tr('Update the site', 'Mettre à jour le site', '사이트 업데이트') ?> · Jean-Julien Pous</title>
<style>body{margin:0;background:#000;color:#ccc;font:17px/1.5 Georgia,serif;padding:6vw 5vw 20vh;max-width:820px}a{color:#fff}
h1{font-weight:normal;color:#fff;font-size:28px;margin:0 0 .8em}button{background:none;color:#fff;border:1px solid #fff;padding:10px 18px;font:16px Georgia,serif;cursor:pointer;margin:.6em .4em .6em 0}
button.quiet{border-color:#555;color:#aaa}.msg{color:#fff;border-left:1px solid #fff;padding-left:12px;margin:1em 0}.ok{color:#9c9}ul{padding-left:1.2em}small{color:#777}
.lang{float:right;font-size:15px;color:#777}.lang b{color:#fff;font-weight:normal}.lang a{color:#999;margin:0 .15em}</style></head><body>
<p><?= langbar() ?><a href="cms.php">← CMS</a></p><h1><?= tr('Update the site', 'Mettre à jour le site', '사이트 업데이트') ?></h1>
<?php
if (!signed_in()) { echo '<p>' . tr('Sign in to the <a href="cms.php">CMS</a> first.', 'Connecte-toi d\'abord au <a href="cms.php">CMS</a>.', '먼저 <a href="cms.php">CMS</a>에 로그인해 주세요.') . '</p></body></html>'; exit; }
if ($msg) echo '<p class="msg">' . e($msg) . '</p>'; if ($ok) echo '<p class="msg ok">' . e($ok) . '</p>';
$k = e(csrf()); $have = installed(); [$sha, $when] = latest();
echo '<p>' . tr('Version installed: ', 'Version installée : ', '설치된 버전: ') . '<b>' . ($have ? e(substr($have['sha'], 0, 7)) . ' <small>(' . e(substr($have['at'], 0, 10)) . ')</small>' : tr('unknown (files sent by FTP)', 'inconnue (fichiers envoyés par FTP)', '알 수 없음 (FTP로 보낸 파일)')) . '</b><br>';
echo tr('Version on GitHub: ', 'Version sur GitHub : ', 'GitHub 버전: ') . '<b>' . ($sha ? e(substr($sha, 0, 7)) . ' <small>(' . e(substr($when, 0, 10)) . ')</small>' : tr('GitHub is not answering for now', 'GitHub ne répond pas pour l\'instant', 'GitHub이 지금 응답하지 않습니다')) . '</b></p>';
if ($sha) {
  $new = fetch_all($sha);
  if (is_string($new)) echo '<p class="msg">' . tr('This version cannot be installed: ', 'Cette version ne peut pas être installée : ', '이 버전은 설치할 수 없습니다. ') . e($new) . '</p>';
  else {
    $ch = []; foreach ($new as $f => $code) if (!is_file("$HERE/$f") || hash_file('sha256', "$HERE/$f") !== hash('sha256', $code)) $ch[] = $f;
    if (!$ch) echo '<p>' . tr('The files on the server are already those of this version.', 'Les fichiers du serveur sont déjà ceux de cette version.', '서버의 파일이 이미 이 버전입니다.') . '</p>';
    else { echo '<p>' . tr('Files that change:', 'Fichiers qui changent :', '바뀌는 파일:') . '</p><ul>'; foreach ($ch as $f) echo '<li>' . e($f) . ' <small>(' . strlen($new[$f]) . tr(' bytes', ' octets', '바이트') . ')</small></li>'; echo '</ul>';
      echo '<form method="post"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="do" value="update"><input type="hidden" name="sha" value="' . e($sha) . '"><button>' . tr('Update', 'Mettre à jour', '업데이트') . '</button></form>'; }
  }
}
if ($b = backups()) echo '<form method="post"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="do" value="back"><button class="quiet">' . tr('Go back to the previous version', 'Revenir à la version précédente', '이전 버전으로 되돌리기') . '</button> <small>' . tr('copy of ', 'copie du ', '사본 ') . e(preg_replace('/^(\d{4})(\d\d)(\d\d)-(\d\d)(\d\d).*/', $LANG === 'kr' ? '$1.$2.$3 $4:$5' : ($LANG === 'fr' ? '$3/$2/$1 à $4 h $5' : '$3/$2/$1, $4:$5'), basename($b[0]))) . '</small></form>';
echo '<p><small>' . tr('Only index.php, content.php, prepare.php and cms.php are replaced. config.php, secrets.php and the pictures are never touched.', 'Seuls index.php, content.php, prepare.php et cms.php sont remplacés. config.php, secrets.php et les images ne sont jamais touchés.', 'index.php, content.php, prepare.php, cms.php만 바뀝니다. config.php, secrets.php, 이미지는 절대 건드리지 않습니다.') . '</small></p>';
?></body></html>
