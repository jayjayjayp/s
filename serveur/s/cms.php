<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/cms.php : the site's CMS, on a phone as on a computer.
   The texts are the work.txt files of the GitHub repository: this page opens them as they are, saves them on GitHub,
   and the site shows them at once. The pictures go into img/<work>/ on this server, named and numbered by themselves.
   The password and the GitHub token are chosen on the page cms.php?setup (it opens by itself the first time).
   It also receives the PDFs of the portfolio and the CV from the Google script (tools/portfolio), with 'portfolio_key' in config.php.
   Nothing to edit in this file. */
const REPO = 'jayjayjayp/s', BRANCH = 'main';
$HERE = __DIR__; $CACHE = $HERE . '/cache'; $IMG = $HERE . '/img'; @mkdir($CACHE, 0755, true);
$CONF = is_file($HERE . '/config.php') ? (include $HERE . '/config.php') : [];
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');

/* ---------- the CMS speaks English, French or Korean: EN / FR / 한 at the top, the choice kept in a cookie for a year;
   English when nothing was chosen (never the browser's language). The texts of the works are not touched. ---------- */
const LANGS = ['en', 'fr', 'kr'];
if (isset($_GET['lang']) && in_array($_GET['lang'], LANGS, true)) {
  setcookie('cmslang', $_GET['lang'], ['expires' => time() + 365 * 86400, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
  $q = $_GET; unset($q['lang']); header('Location: cms.php' . ($q ? '?' . http_build_query($q) : '')); exit;
}
$LANG = in_array($_COOKIE['cmslang'] ?? '', LANGS, true) ? $_COOKIE['cmslang'] : 'en';
function tr($en, $fr, $kr) { global $LANG; return $LANG === 'fr' ? $fr : ($LANG === 'kr' ? $kr : $en); }
function langbar() { global $LANG; $q = $_GET; $o = [];
  foreach (['en' => 'EN', 'fr' => 'FR', 'kr' => '한'] as $l => $t) { $q['lang'] = $l; $o[] = $l === $LANG ? "<b>$t</b>" : '<a href="cms.php?' . htmlspecialchars(http_build_query($q), ENT_QUOTES) . '">' . $t . '</a>'; }
  return '<span class="lang">' . implode(' ', $o) . '</span>'; }

/* ---------- the password and the GitHub token ----------
   Chosen once on cms.php?setup and kept in secrets.php, next to this file (a .php file: the web gets nothing from it; it never goes to GitHub).
   The password is kept only as a hash (password_hash), so it can be checked but not read back. The token is encrypted with a key
   that comes from the password: secrets.php alone gives neither. A session's cookie carries that key, itself encrypted with
   the random key of secrets.php, which also signs the cookie. Choosing a new password signs everyone out.
   The first time, the page asks for a code written in code-installation.php on the server (readable only by FTP), so that nobody
   else can choose the password first; that file goes away once the password is chosen.
   An older config.php with 'cms_password' and 'github_token' keeps working as long as there is no secrets.php. */
$SECF = "$HERE/secrets.php"; $SEC = is_file($SECF) ? (include $SECF) : null; if (!is_array($SEC)) $SEC = null;
$OLDPASS = $SEC ? '' : (string)($CONF['cms_password'] ?? '');
$READY = $SEC !== null || $OLDPASS !== '';
$KEY = $SEC ? hex2bin($SEC['key']) : hash('sha256', $OLDPASS . '|jjpo.us cms');
$TOKEN = $SEC ? '' : (string)($CONF['github_token'] ?? '');   /* with secrets.php, signed_in() opens it */
$DEEPL = (string)($CONF['deepl_key'] ?? '');                    /* the DeepL key: in secrets.php too, opened like the token */
function b64e($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d($s) { return (string)base64_decode(strtr((string)$s, '-_', '+/')); }
function seal($plain, $key) { $iv = random_bytes(12); $c = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag); return b64e($iv . $tag . $c); }
function unseal($box, $key) { $r = b64d($box); if (strlen($r) < 28) return null;
  $p = openssl_decrypt(substr($r, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16)); return $p === false ? null : $p; }
function token_key($pw, $salt) { return hash_pbkdf2('sha256', $pw, hex2bin($salt), 200000, 32, true); }
function sign($s) { global $KEY; return hash_hmac('sha256', $s, $KEY); }
function signed_in() {
  global $READY, $SEC, $KEY, $TOKEN, $DEEPL; static $in = null; if ($in !== null) return $in; $in = false; if (!$READY) return false;
  $c = explode('.', $_COOKIE['cms'] ?? '');
  if (!$SEC) return $in = count($c) === 2 && (int)$c[0] > time() && hash_equals(sign($c[0]), $c[1]);
  if (count($c) !== 3 || (int)$c[0] <= time() || !hash_equals(sign($c[0] . '.' . $c[1]), $c[2])) return false;
  $tk = unseal($c[1], $KEY); if ($tk === null) return false;
  $TOKEN = (string)(unseal($SEC['token'] ?? '', $tk) ?? ''); if (!empty($SEC['deepl'])) $DEEPL = (string)(unseal($SEC['deepl'], $tk) ?? ''); return $in = true;
}
function session_key() { global $KEY; $c = explode('.', $_COOKIE['cms'] ?? ''); return count($c) === 3 ? unseal($c[1], $KEY) : null; }
function csrf() { return sign('form|' . explode('.', $_COOKIE['cms'] ?? '')[0]); }
function check_form() { if (!hash_equals(csrf(), (string)($_POST['k'] ?? ''))) { http_response_code(403); exit(tr('This form has expired: reload the page.', 'Formulaire expiré : recharge la page.', '양식이 만료되었습니다. 페이지를 새로고침해 주세요.')); } }
function cookie($v, $t) { setcookie('cms', $v, ['expires' => $t, 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']); }
function open_session($tk) { global $KEY; $t = time() + 60 * 86400;   /* 60 days */
  if ($tk === null) { cookie($t . '.' . sign((string)$t), $t); return; }
  $mid = seal($tk, $KEY); cookie($t . '.' . $mid . '.' . sign($t . '.' . $mid), $t); }
/* at most 5 wrong tries in a quarter of an hour, for the password and for the code, from one address */
function who() { return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|jjpo.us'), 0, 16); }
function tries() { global $CACHE; $j = json_decode((string)@file_get_contents("$CACHE/tries.json"), true); return is_array($j) ? array_values(array_filter($j, function ($x) { return is_array($x) && ($x[2] ?? 0) > time() - 900; })) : []; }
function too_many($what) { $n = 0; foreach (tries() as $x) if ($x[0] === $what && $x[1] === who()) $n++; return $n >= 5; }
function failed($what) { global $CACHE; $j = tries(); $j[] = [$what, who(), time()]; file_put_contents("$CACHE/tries.json", json_encode($j), LOCK_EX); sleep(2); }
$SLOW = tr('Too many tries: try again in a quarter of an hour.', "Trop d'essais : réessaie dans un quart d'heure.", '시도 횟수가 너무 많습니다. 15분 뒤에 다시 시도해 주세요.');

if (isset($_POST['password']) && $READY) {
  $pw = (string)$_POST['password'];
  if (too_many('password')) $err = $SLOW;
  elseif ($SEC ? password_verify($pw, $SEC['hash']) : hash_equals($OLDPASS, $pw)) { open_session($SEC ? token_key($pw, $SEC['salt']) : null); header('Location: cms.php'); exit; }
  else { failed('password'); $err = tr('Wrong password.', 'Mot de passe incorrect.', '비밀번호가 맞지 않습니다.'); }
}
if (isset($_GET['out'])) { cookie('', 1); header('Location: cms.php'); exit; }

/* ---------- cms.php?setup: the password and the token, the first time (with the code) or later (signed in) ---------- */
$SETUP = isset($_GET['setup']) || !$READY; $CODEF = "$HERE/code-installation.php";
function the_code() { global $CODEF; return preg_match('/:\s*([A-Z0-9-]{14})/', (string)@file_get_contents($CODEF), $m) ? $m[1] : ''; }
if (!$READY && the_code() === '') {
  $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = ''; for ($i = 0; $i < 12; $i++) $c .= $a[random_int(0, 31)];
  file_put_contents($CODEF, "<?php /* Code d'installation du CMS : " . implode('-', str_split($c, 4)) . "\n   Ce fichier s'efface tout seul une fois le mot de passe choisi. */\n"); @chmod($CODEF, 0600);
}
if ($SETUP && isset($_POST['pw1']) && (!$READY || signed_in())) {
  $pw = (string)$_POST['pw1']; $tok = trim((string)($_POST['token'] ?? ''));
  if ($READY) check_form();
  if (!$READY && too_many('code')) $err = $SLOW;
  elseif (!$READY && !hash_equals(str_replace('-', '', the_code()), preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($_POST['code'] ?? ''))))) { failed('code'); $err = tr('This is not the code in the file code-installation.php.', "Ce n'est pas le code du fichier code-installation.php.", 'code-installation.php 파일에 있는 코드와 다릅니다.'); }
  elseif ((function_exists('mb_strlen') ? mb_strlen($pw) : strlen($pw)) < 10) $err = tr('The password needs at least 10 characters.', 'Le mot de passe doit avoir au moins 10 caractères.', '비밀번호는 10자 이상이어야 합니다.');
  elseif ($pw !== (string)($_POST['pw2'] ?? '')) $err = tr('The two passwords are not the same.', 'Les deux mots de passe ne sont pas les mêmes.', '두 비밀번호가 서로 다릅니다.');
  else {
    if ($tok === '') $tok = $TOKEN;   /* left empty: the token stays the one already there */
    $salt = bin2hex(random_bytes(16)); $tk = token_key($pw, $salt);
    $new = ['hash' => password_hash($pw, PASSWORD_DEFAULT), 'salt' => $salt, 'key' => bin2hex(random_bytes(32)), 'token' => $tok === '' ? '' : seal($tok, $tk), 'deepl' => $DEEPL === '' ? '' : seal($DEEPL, $tk)];
    $tmp = "$SECF." . bin2hex(random_bytes(4));
    $ok_ = file_put_contents($tmp, "<?php /* Written by cms.php?setup: the CMS password (hash only) and the GitHub token (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n", LOCK_EX);
    @chmod($tmp, 0600);
    if ($ok_ && rename($tmp, $SECF)) {
      @unlink($CODEF); $SEC = $new; $KEY = hex2bin($new['key']); open_session($tk); header('Location: cms.php?saved=1'); exit;
    }
    @unlink($tmp); $err = tr('The server could not write secrets.php next to cms.php: check that the folder s/ can be written to.', "Le serveur n'a pas pu écrire secrets.php à côté de cms.php : vérifie que le dossier s/ accepte l'écriture.", '서버가 cms.php 옆에 secrets.php를 만들지 못했습니다. s/ 폴더에 쓰기 권한이 있는지 확인해 주세요.');
  }
}

/* ---------- the PDFs of the portfolio and the CV, sent by the Google script in pieces of 2 MB:
   cms.php?pdf=portfolio-fr&part=0&of=5, the key in the header X-Key, the piece as the body ---------- */
if (isset($_GET['pdf'])) {
  header('Content-Type: text/plain; charset=utf-8');
  $key = (string)($CONF['portfolio_key'] ?? ''); $name = (string)$_GET['pdf']; $part = (int)($_GET['part'] ?? 0); $of = (int)($_GET['of'] ?? 1);
  if ($key === '' || !hash_equals($key, (string)($_SERVER['HTTP_X_KEY'] ?? ''))) { http_response_code(403); exit('key'); }
  if (!preg_match('/^(portfolio|cv)-(fr|en|kr)$/', $name) || $part < 0 || $of < 1 || $of > 40 || $part >= $of) { http_response_code(400); exit('name'); }
  @mkdir("$HERE/files", 0755, true); $tmp = "$CACHE/pdf-$name.part";
  file_put_contents($tmp, file_get_contents('php://input'), $part ? FILE_APPEND : 0);
  if ($part === $of - 1) {
    if (file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') { @unlink($tmp); http_response_code(400); exit('pdf'); }
    rename($tmp, "$HERE/files/jean-julien-pous-$name.pdf");
  }
  exit('ok');
}

/* ---------- GitHub ---------- */
function gh($method, $path, $body = null) {
  global $TOKEN;
  $ctx = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 15,
    'header' => "User-Agent: jjpo.us cms\r\nAccept: application/vnd.github+json\r\nAuthorization: Bearer $TOKEN\r\nContent-Type: application/json\r\n",
    'content' => $body === null ? null : json_encode($body)]]);
  $r = @file_get_contents('https://api.github.com/repos/' . REPO . '/' . $path, false, $ctx);
  $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);   /* the old variable is deprecated in PHP 8.5 */
  $code = isset($hd[0]) && preg_match('/\s(\d{3})\s/', $hd[0], $m) ? (int)$m[1] : 0;
  return [$code, $r ? json_decode($r, true) : null];
}
function read_file($path) {                       /* [text, sha], or [null, null] when the file is not there */
  [$code, $j] = gh('GET', 'contents/' . $path . '?ref=' . BRANCH);
  if ($code !== 200 || !isset($j['content'])) return [null, null];
  return [base64_decode($j['content']), $j['sha']];
}
function write_file($path, $text, $sha, $msg) {
  global $CACHE;
  $text = str_replace(["\r\n", "\r"], "\n", $text);
  $body = ['message' => $msg, 'content' => base64_encode($text), 'branch' => BRANCH]; if ($sha) $body['sha'] = $sha;
  [$code, $j] = gh('PUT', 'contents/' . $path, $body);
  if (!in_array($code, [200, 201]) || empty($j['content']['sha'])) return $code === 409 ? tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.') : tr("GitHub refused to save it (code $code).", "GitHub a refusé l'enregistrement (code $code).", "GitHub에서 저장을 거부했습니다 (코드 $code).");
  /* the site's copy is updated at once, so that it does not wait for GitHub's cache */
  $dest = $CACHE . '/' . $path; @mkdir(dirname($dest), 0755, true); file_put_contents($dest, $text);
  $shas = @json_decode(@file_get_contents($CACHE . '/shas.json'), true) ?: []; $shas[$path] = $j['content']['sha'];
  file_put_contents($CACHE . '/shas.json', json_encode($shas));
  return '';
}

/* ---------- reading a work.txt: one heading (TITLE, HIDE…), its lines until the next heading ---------- */
const HEADS = ['TITLE','TYPE','DURATION','FORMAT','YEAR','SETUP','TEXT','QUOTE','BUNNY ID','CREDITS','AWARDS','SCREENINGS',
               'BROADCASTING','LINKS','INSTALLATION VIEWS','IMAGES','HIDE','OLD URL','PLAYER',
               'INDEX','COMMISSIONS','IMPORTANCE','ABOUT','CONTACT','COLLABORATORS'];   /* the last ones: in site.txt */
function field($text, $head) {
  $out = []; $in = false;
  foreach (preg_split('/\r\n|\n|\r/', $text) as $l) { $t = trim($l);
    if (in_array($t, HEADS, true)) { if ($in) break; $in = $t === $head; continue; }
    if ($in && $t !== '') $out[] = $t; }
  return $out;
}
function set_field($text, $head, $value) {        /* replaces the lines of a heading; adds the heading at the end if missing */
  $lines = preg_split('/\r\n|\n|\r/', $text); $out = []; $skip = false; $found = false;
  foreach ($lines as $l) { $t = trim($l);
    if (in_array($t, HEADS, true)) { $skip = false;
      if ($t === $head) { $found = true; $skip = true; if ($value !== '') { $out[] = $head; $out[] = $value; $out[] = ''; } continue; } }
    if (!$skip) $out[] = $l; }
  $s = rtrim(implode("\n", $out)) . "\n";
  if (!$found && $value !== '') $s .= "\n$head\n$value\n";
  return $s;
}
function title_of($text) { foreach (field($text, 'TITLE') as $l) if (preg_match('/(?:^|\s)EN\s+(.+?)(?:\s+(?:FR|KR)\s|$)/u', $l, $m)) return $m[1]; return ''; }
/* ---------- the fields of a work: each heading apart, in the language of the CMS ----------
   work.txt stays the place where everything is kept: a field changed here replaces only its own lines, the rest of the file is left as it was.
   A field changed in one language is translated into the other languages of that heading (DeepL, with the key given in the settings).
   A translation the CMS made and that was then corrected by hand is never written over: cache/translations.json keeps, for each field
   and language, the text as it was at the last translation, and whether the CMS wrote it. */
const LANGF = ['TITLE', 'TYPE', 'SETUP', 'TEXT', 'QUOTE', 'CREDITS'];        /* headings written in each language */
const ONELINE = ['TITLE', 'TYPE', 'DURATION', 'FORMAT', 'YEAR', 'BUNNY ID', 'PLAYER', 'OLD URL'];
const SHOWN = ['TITLE', 'TYPE', 'DURATION', 'FORMAT', 'YEAR', 'SETUP', 'TEXT', 'QUOTE', 'CREDITS', 'AWARDS', 'SCREENINGS', 'BROADCASTING', 'LINKS', 'BUNNY ID', 'PLAYER', 'OLD URL'];
/* the blocks of a file: for each heading, the lines of each language ('' for the lines in no language), by their number in the file */
function blocks($text) {
  $L = preg_split('/\r\n|\n|\r/', $text); $b = []; $key = null; $lang = '';
  foreach ($L as $i => $l) { $t = trim($l);
    if (in_array($t, HEADS, true)) { $key = $t; $lang = ''; $b[$key] = $b[$key] ?? ['at' => $i, 'end' => $i, 'parts' => []]; continue; }
    if ($key === null || $t === '') continue;
    $b[$key]['end'] = $i;
    if (preg_match('/^(FR|EN|KR)$/', $t, $m)) { $lang = $m[1]; $b[$key]['parts'][$lang]['lines'][] = $i; $b[$key]['parts'][$lang]['text'] = $b[$key]['parts'][$lang]['text'] ?? []; continue; }
    if (preg_match('/^(FR|EN|KR)\s+(.*)$/u', $t, $m)) {
      if ($key === 'TITLE' && preg_match_all('/(?:^|\s+)(FR|EN|KR)\s+(.+?)(?=\s+(?:FR|EN|KR)\s|$)/u', $t, $mm, PREG_SET_ORDER) && count($mm) > 1) {
        foreach ($mm as $x) { $b[$key]['parts'][$x[1]]['lines'][] = $i; $b[$key]['parts'][$x[1]]['text'][] = trim($x[2]); $b[$key]['parts'][$x[1]]['shared'] = 1; }
        $lang = end($mm)[1]; continue; }
      $lang = $m[1]; $b[$key]['parts'][$lang]['lines'][] = $i; $b[$key]['parts'][$lang]['text'][] = trim($m[2]); continue; }
    $b[$key]['parts'][$lang]['lines'][] = $i; $b[$key]['parts'][$lang]['text'][] = $t;
  }
  foreach ($b as &$x) foreach ($x['parts'] as &$p) $p['text'] = implode("\n", $p['text'] ?? []);
  return $b;
}
function part_of($text, $head, $lang) { $b = blocks($text); return isset($b[$head]['parts'][$lang]) ? $b[$head]['parts'][$lang]['text'] : null; }
/* writes one language of one heading (or the lines in no language, $lang ''), and nothing else */
function set_part($text, $head, $lang, $value) {
  $value = trim(preg_replace('/\n{2,}/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$value)));
  $new = []; foreach ($value === '' ? [] : explode("\n", $value) as $k => $v) { $v = trim($v);
    if (in_array($v, HEADS, true) || preg_match('/^(FR|EN|KR)(\s|$)/', $v)) $v = '· ' . $v;   /* a line that would read as a heading or a language keeps its place */
    $new[] = ($k === 0 && $lang !== '') ? "$lang $v" : $v; }
  if (!$new && $lang !== '') $new = [$lang];                       /* an empty language stays, empty, so that it is translated later */
  $L = preg_split('/\r\n|\n|\r/', $text); $b = blocks($text);
  if (!isset($b[$head])) { if (!array_filter($new, fn($x) => $x !== $lang)) return $text; return rtrim($text) . "\n\n$head\n" . implode("\n", $new) . "\n"; }
  $p = $b[$head]['parts'][$lang] ?? null;
  if ($p && !empty($p['shared'])) {                                /* a title in several languages on one line: one line for each */
    $all = []; foreach ($b[$head]['parts'] as $lg => $q) if ($lg !== '') $all[$lg] = $lg === $lang ? implode(' ', array_slice($new, 0, 1)) : "$lg " . $q['text'];
    if (!isset($all[$lang])) $all[$lang] = $new[0];
    $lines = []; foreach ($b[$head]['parts'] as $q) $lines = array_merge($lines, $q['lines']); $lines = array_values(array_unique($lines)); sort($lines);
    $first = $lines[0]; foreach (array_reverse($lines) as $i) array_splice($L, $i, 1);
    array_splice($L, $first, 0, array_values($all)); return implode("\n", $L);
  }
  if ($p) { $first = $p['lines'][0]; foreach (array_reverse($p['lines']) as $i) array_splice($L, $i, 1); array_splice($L, $first, 0, $new); }
  else array_splice($L, $b[$head]['end'] + 1, 0, $lang === '' ? $new : array_merge($b[$head]['parts'] && !in_array($head, ONELINE, true) ? [''] : [], $new));
  return implode("\n", $L);
}
/* DeepL: the key is kept in secrets.php, encrypted like the GitHub token */
function deepl($texts, $from, $to) {
  global $DEEPL; if ($DEEPL === '' || !$texts) return null;
  $code = fn($l, $target) => $l === 'KR' ? 'KO' : ($l === 'EN' && $target ? 'EN-GB' : $l);
  $body = json_encode(['text' => array_values($texts), 'source_lang' => $code($from, false), 'target_lang' => $code($to, true), 'preserve_formatting' => true], JSON_UNESCAPED_UNICODE);
  $host = substr($DEEPL, -3) === ':fx' ? 'api-free.deepl.com' : 'api.deepl.com';
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 20,
    'header' => "Authorization: DeepL-Auth-Key $DEEPL\r\nContent-Type: application/json\r\nUser-Agent: jjpo.us cms\r\n", 'content' => $body]]);
  $r = json_decode((string)@file_get_contents("https://$host/v2/translate", false, $ctx), true);
  if (!isset($r['translations']) || count($r['translations']) !== count($texts)) return null;
  return array_map(fn($x) => (string)$x['text'], $r['translations']);
}
function tr_state() { global $CACHE; return json_decode((string)@file_get_contents("$CACHE/translations.json"), true) ?: []; }
function tr_keep($s) { global $CACHE; file_put_contents("$CACHE/translations.json", json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX); }
/* the first time a work is opened here, what each language says now is taken as agreed */
function tr_seen(&$s, $slug, $text) { $ch = false;
  foreach (blocks($text) as $h => $b) foreach ($b['parts'] as $lg => $p) if ($lg !== '' && !isset($s["$slug|$h|$lg"])) { $s["$slug|$h|$lg"] = ['h' => md5($p['text'])]; $ch = true; }
  return $ch; }

/* ---------- the pictures of a work, in img/<name>/ ---------- */
function pics($name) {
  global $IMG; $out = [];
  if (!$name || !is_dir("$IMG/$name")) return $out;
  foreach (scandir("$IMG/$name") as $b)   /* only the files of the work's folder itself: a folder put inside it is never read */
    if (is_file("$IMG/$name/$b") && preg_match('/^(?:jean-julien-pous--?)?' . preg_quote($name, '/') . '(?:--|-)(\d+)([abc]?)\.(jpe?g|png|webp|mp4)$/i', $b, $m)) {
      $x = ['file' => $b, 'n' => (int)$m[1], 'p' => strtolower($m[2]), 'ext' => strtolower($m[3])];
      $k = ($x['ext'] === 'mp4' ? 'v' : 'i') . $x['n'];   /* the same number twice (a JPG and a PNG): the newer one, as on the site */
      if (!isset($out[$k]) || filemtime("$IMG/$name/$b") > filemtime("$IMG/$name/" . $out[$k]['file'])) $out[$k] = $x;
    }
  $out = array_values($out); usort($out, fn($a, $b) => $a['n'] <=> $b['n']);
  return $out;
}
function thumb($name, $f) {                       /* the 480 size when it is made, else the picture itself */
  global $IMG; $t = "_t/480/$name/" . preg_replace('/\.\w+$/', '', $f);
  foreach (['.jpg', '.png', '.webp'] as $x) if (is_file("$IMG/$t$x")) return "img/$t$x";
  return "img/$name/$f";
}
/* a picture with transparency: some pixel not fully opaque, looked for on a small copy */
function has_alpha($im) {
  $w = imagesx($im); $h = imagesy($im); $k = min(1, 96 / max($w, $h)); $W = max(1, (int)round($w * $k)); $H = max(1, (int)round($h * $k));
  $s = imagecreatetruecolor($W, $H); imagealphablending($s, false); imagesavealpha($s, true);
  imagefill($s, 0, 0, imagecolorallocatealpha($s, 0, 0, 0, 127)); imagecopyresampled($s, $im, 0, 0, 0, 0, $W, $H, $w, $h);
  for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) if ((imagecolorat($s, $x, $y) >> 24) & 127) return true;
  return false;
}
function slugify($s) {
  $s = strtolower(trim(@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
  return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function pdf_links() {                            /* the PDFs on the site, with the day they were made */
  global $HERE; $out = []; $t = 0;
  foreach (['portfolio', 'cv'] as $k) foreach (['fr', 'en', 'kr'] as $l) { $f = "$HERE/files/jean-julien-pous-$k-$l.pdf"; if (!is_file($f)) continue;
    $t = max($t, filemtime($f)); $out[] = '<a href="files/' . basename($f) . '?v=' . filemtime($f) . '" target="_blank">' . ($k === 'cv' ? 'CV' : 'Portfolio') . ' ' . strtoupper($l) . '</a>'; }
  return $out ? '<br><small>' . tr('PDF of ', 'PDF du ', 'PDF 날짜 ') . date('d/m/Y', $t) . ' : </small>' . implode(' · ', $out) : '<br><small>' . tr('No PDF on the site yet.', 'Pas encore de PDF sur le site.', '아직 사이트에 PDF가 없습니다.') . '</small>';
}

/* ---------- cms.php?maj: the page that updates the site (maj.php) cannot replace itself, so this page does it, then opens it.
   It takes maj.php from GitHub (the last version of main), only if it differs from the one on the server, and only when it is
   whole, starts with <?php, has a valid PHP syntax and is the update page (its MAJ-PAGE mark). The old one is kept in
   maj-sauvegarde/maj.php.bak; the new one is written to a temporary file and renamed; if it then does not answer with its mark,
   the old one comes back by itself. A link from the header only, with the form key, for someone signed in. ---------- */
function raw_get($url) {
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us cms\r\nAccept: application/vnd.github+json\r\n", 'timeout' => 20, 'ignore_errors' => true], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
  $body = @file_get_contents($url, false, $ctx); $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);
  $code = 0; $len = null; foreach ($hd as $h) { if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1]; if (preg_match('/^Content-Length:\s*(\d+)/i', $h, $m)) $len = (int)$m[1]; }
  return $code === 200 && $body !== false && ($len === null || strlen($body) === $len) ? $body : null;
}
function new_maj() {
  global $HERE; $f = "$HERE/maj.php"; $bak = "$HERE/maj-sauvegarde";
  $j = json_decode((string)raw_get('https://api.github.com/repos/' . REPO . '/commits/' . BRANCH), true);
  if (!is_array($j) || !preg_match('/^[0-9a-f]{40}$/', $j['sha'] ?? '')) return;
  $code = raw_get('https://raw.githubusercontent.com/' . REPO . '/' . $j['sha'] . '/serveur/s/maj.php');
  if ($code === null || strlen($code) < 200 || strlen($code) > 2000000 || strncmp($code, '<?php', 5) !== 0 || strpos($code, 'MAJ-PAGE-OK') === false) return;
  if (is_file($f) && hash_file('sha256', $f) === hash('sha256', $code)) return;
  try { token_get_all($code, TOKEN_PARSE); } catch (\Throwable $x) { return; }
  if (!is_dir($bak)) @mkdir($bak, 0700, true); @file_put_contents("$bak/.htaccess", "Require all denied\nDeny from all\n");
  if (is_file($f) && !copy($f, "$bak/maj.php.bak")) return;
  $put = function ($c) use ($f) { $tmp = $f . '.maj-' . bin2hex(random_bytes(4)); if (file_put_contents($tmp, $c, LOCK_EX) !== strlen($c)) { @unlink($tmp); return false; }
    @chmod($tmp, 0644); if (!rename($tmp, $f)) { @unlink($tmp); return false; } if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true); return true; };
  if (!$put($code)) return;
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us cms\r\n", 'timeout' => 30]]);
  $h = (string)@file_get_contents('https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/maj.php?check=' . time(), false, $ctx);   /* a fixed host: never one that a visitor's request names */
  if (strpos($h, 'MAJ-PAGE-OK') === false && is_file("$bak/maj.php.bak")) $put(file_get_contents("$bak/maj.php.bak"));
}
if (isset($_GET['maj']) && signed_in() && hash_equals(csrf(), (string)($_GET['k'] ?? ''))) { @set_time_limit(90); new_maj(); header('Location: maj.php'); exit; }

/* ---------- the reel's clips on Bunny: is the storage key in config.php, and did Bunny answer? (the key itself is never shown) ---------- */
function bunny_state() {
  global $CONF, $CACHE; $link = ' <a href="https://dash.bunny.net/storage" target="_blank" rel="noopener">' . tr('Bunny storage', 'Stockage Bunny', 'Bunny 스토리지') . '</a>';
  if (empty($CONF['bunny_storage_key'])) return tr("The reel cannot read its clips: the Bunny storage key is missing from config.php ('bunny_storage_key', the read-only password of FTP & API Access).", "La reel ne peut pas lire ses clips : la clé du stockage Bunny manque dans config.php ('bunny_storage_key', le mot de passe en lecture seule de FTP & API Access).", "릴이 클립을 읽을 수 없습니다. config.php에 Bunny 스토리지 키('bunny_storage_key', FTP & API Access의 읽기 전용 비밀번호)가 없습니다.") . $link;
  $j = json_decode((string)@file_get_contents("$CACHE/clips.json"), true); $n = is_array($j) ? count($j['files'] ?? []) : 0;
  if (!$n) return tr('Bunny has not answered with the storage key of config.php yet: check it.', "Bunny n'a pas encore répondu avec la clé de config.php : vérifie-la.", 'config.php의 키로 Bunny가 아직 응답하지 않았습니다. 키를 확인해 주세요.') . $link;
  return tr("Bunny: $n clips read on ", "Bunny : $n clips lus le ", "Bunny: 클립 {$n}개, 읽은 날짜 ") . date('d/m/Y', (int)$j['t']) . '.';
}

/* ---------- the pencil on the site: a page of the site asks, in the same browser, whether the CMS is open, and gets the words of the work to correct ---------- */
if (isset($_GET['edit'])) {
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
  $sl = preg_replace('/[^a-z0-9\-]/', '', (string)$_GET['edit']);
  if (!signed_in() || $TOKEN === '' || $sl === '') { echo '{"ok":false}'; exit; }
  $about = $sl === 'about';   /* the Video artist page: its text and its regular collaborators, in site.txt */
  [$txt, $sha] = read_file($about ? 'content/_site/site.txt' : "content/$sl/work.txt"); if ($txt === null) { echo '{"ok":false}'; exit; }
  $f = []; foreach ($about ? ['ABOUT', 'COLLABORATORS'] : ['TITLE', 'TEXT', 'QUOTE', 'CREDITS', 'AWARDS', 'SCREENINGS', 'BROADCASTING'] as $h)
    foreach (['FR', 'EN', 'KR', ''] as $lg) { $v = part_of($txt, $h, $lg); if ($v !== null) $f[$h][$lg === '' ? '-' : $lg] = $v; }   /* '-': the lines in no language */
  echo json_encode(['ok' => true, 'k' => csrf(), 'sha' => $sha, 'f' => $f, 'deepl' => $DEEPL !== ''], JSON_UNESCAPED_UNICODE); exit;
}

/* ---------- actions ---------- */
$msg = ''; $ok = '';
$slug = preg_replace('/[^a-z0-9\-]/', '', $_GET['w'] ?? '');
$site = preg_replace('/[^a-z]/', '', $_GET['site'] ?? '');                 /* site, names, subtitles */
if (signed_in() && $TOKEN !== '' && $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
  $msg = tr('Too heavy for the server (' . ini_get('post_max_size') . ' at most at once): send the pictures in several goes.', 'Envoi trop lourd pour le serveur (' . ini_get('post_max_size') . ' au plus en une fois) : envoie les images en plusieurs fois.', '한 번에 보내기에는 너무 큽니다 (최대 ' . ini_get('post_max_size') . '). 이미지를 여러 번에 나누어 보내 주세요.');
} elseif (signed_in() && $TOKEN !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  check_form(); $a = $_POST['a'] ?? '';
  if ($a === 'deepl') {                          /* the DeepL key, encrypted in secrets.php like the GitHub token */
    $dk = trim((string)($_POST['deepl'] ?? '')); $tk = session_key();
    if (!$SEC || $tk === null) $msg = tr('Sign out and in again first.', "Sors puis entre à nouveau d'abord.", '먼저 로그아웃한 뒤 다시 로그인해 주세요.');
    else { $new = $SEC; $new['deepl'] = $dk === '' ? '' : seal($dk, $tk); $tmp = "$SECF." . bin2hex(random_bytes(4));
      $okw = file_put_contents($tmp, "<?php /* Written by cms.php?setup: the CMS password (hash only), the GitHub token and the DeepL key (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n"); @chmod($tmp, 0600);
      if ($okw && rename($tmp, $SECF)) {
        $SEC = $new; $DEEPL = $dk; header('Location: cms.php?setup&deepl=' . ($dk === '' ? 0 : (deepl(['Bonjour'], 'FR', 'EN') ? 1 : 2))); exit; }
      @unlink($tmp); $msg = tr('The server could not write secrets.php.', "Le serveur n'a pas pu écrire secrets.php.", '서버에서 secrets.php를 쓸 수 없습니다.'); }
  }
  if ($a === 'fields' && !$slug && $site === 'site' && !empty($_POST['ajax'])) {   /* the pencil on the Video artist page: its text (ABOUT) and its collaborators, saved as written, nothing translated */
    $json = function ($a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null) $json(['ok' => false, 'msg' => tr('I cannot find the site settings on GitHub.', 'Je ne trouve pas les réglages du site sur GitHub.', 'GitHub에서 사이트 설정을 찾을 수 없습니다.')]);
    if ($sha !== (string)($_POST['sha'] ?? '')) $json(['ok' => false, 'msg' => tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.')]);
    $new = $txt; $norm = fn($v) => trim(preg_replace('/\n{2,}/', "\n", preg_replace('/[ \t]+\n/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$v))));
    foreach ((array)($_POST['f'] ?? []) as $h => $byl) { if (!in_array($h, ['ABOUT', 'COLLABORATORS'], true) || !is_array($byl)) continue;
      foreach ($byl as $lg => $v) { $lg = $lg === '-' ? '' : (string)$lg; if (!in_array($lg, ['', 'FR', 'EN', 'KR'], true)) continue;
        if ($norm(part_of($new, $h, $lg) ?? '') !== $norm($v)) $new = set_part($new, $h, $lg, $norm($v)); } }
    if ($new === $txt) $json(['ok' => true, 'same' => true]);
    $msg = write_file('content/_site/site.txt', $new, $sha, 'CMS: Video artist page');
    $json($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'tr' => [], 'todo' => []]);
  }
  if ($a === 'fields' && $slug) {               /* the fields of a work, in the language of the CMS; the other languages follow where asked */
    $path = "content/$slug/work.txt"; [$txt, $sha] = read_file($path);
    if ($txt === null) $msg = tr('I cannot find this work on GitHub.', 'Je ne trouve pas cette œuvre sur GitHub.', 'GitHub에서 이 작품을 찾을 수 없습니다.');
    elseif ($sha !== (string)($_POST['sha'] ?? '') && !empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'msg' => tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.')], JSON_UNESCAPED_UNICODE); exit; }
    elseif ($sha !== (string)($_POST['sha'] ?? '')) $msg = tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.');
    else {
      $s = tr_state(); tr_seen($s, $slug, $txt); $new = $txt; $changed = []; $done = []; $todo = [];
      $norm = fn($v) => trim(preg_replace('/\n{2,}/', "\n", preg_replace('/[ \t]+\n/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$v))));
      foreach ((array)($_POST['f'] ?? []) as $h => $byl) { if (!in_array($h, HEADS, true) || !is_array($byl)) continue;
        foreach ($byl as $lg => $v) { $lg = $lg === '-' ? '' : (string)$lg;   /* '-': the lines in no language */ if (!in_array($lg, ['', 'FR', 'EN', 'KR'], true)) continue;
          $cur = part_of($new, $h, $lg); if ($norm($cur ?? '') === $norm($v)) continue;
          $new = set_part($new, $h, $lg, $norm($v)); if ($lg === '') continue;
          $k = "$slug|$h|$lg"; $was = $s[$k] ?? [];
          $s[$k] = ['h' => md5((string)part_of($new, $h, $lg))] + (!empty($was['auto']) || !empty($was['hand']) ? ['hand' => 1] : []);   /* a translation corrected by hand stays as it is */
          $tt = empty($_POST['ajax']) ? (array)($_POST['t'][$h][$lg] ?? [])
              : (!empty($was['auto']) || !empty($was['hand']) ? [] : array_values(array_filter(['FR', 'EN', 'KR'], fn($o) => empty($s["$slug|$h|$o"]['hand']))));   /* the pencil: a correction of a translation stays there; otherwise the other languages follow, except those corrected by hand */
          foreach ($tt as $o) { if (!in_array($o, ['FR', 'EN', 'KR'], true) || $o === $lg || part_of($new, $h, $o) === null) continue; $changed[] = [$h, $lg, $o]; } } }
      foreach ($changed as [$h, $lg, $o]) {
        $src = (string)part_of($new, $h, $lg); if ($src === '') continue;
        $out = deepl(explode("\n", str_replace('· ', '', $src)), $lg, $o);
        if ($out === null) { $s["$slug|$h|$o"] = ($s["$slug|$h|$o"] ?? []) + ['todo' => $lg]; $s["$slug|$h|$o"]['todo'] = $lg; $todo[$o] = 1; continue; }
        $new = set_part($new, $h, $o, implode("\n", $out)); $s["$slug|$h|$o"] = ['h' => md5((string)part_of($new, $h, $o)), 'auto' => 1]; $done[$o] = 1; }
      $ajax = !empty($_POST['ajax']); $json = function ($a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
      if ($new === $txt) { if ($ajax) $json(['ok' => true, 'same' => true]); header("Location: cms.php?w=$slug&ok=0"); exit; }
      $msg = write_file($path, $new, $sha, "CMS: $slug");
      if ($ajax) { if (!$msg) tr_keep($s); $json($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'tr' => array_keys($done), 'todo' => array_keys($todo)]); }
      if (!$msg) { tr_keep($s); header("Location: cms.php?w=$slug&ok=1" . ($done ? '&tr=' . implode(',', array_keys($done)) : '') . ($todo ? '&todo=' . implode(',', array_keys($todo)) : '')); exit; }
    }
  }
  if ($a === 'stars') {                           /* the importance of a work in the reel, 0 to 3 stars, kept in site.txt (IMPORTANCE) */
    $w = preg_replace('/[^a-z0-9\-]/', '', (string)($_POST['w'] ?? '')); $n = max(0, min(3, (int)($_POST['n'] ?? 0)));
    [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null || $w === '') $msg = tr('I cannot find the site settings on GitHub.', 'Je ne trouve pas les réglages du site sur GitHub.', 'GitHub에서 사이트 설정을 찾을 수 없습니다.');
    else { $st = []; foreach (field($txt, 'IMPORTANCE') as $l) if (preg_match('/^([a-z0-9-]+)\s+([0-3])$/', $l, $m)) $st[$m[1]] = (int)$m[2];
      $was = $st[$w] ?? 1; $st[$w] = $n === $was ? $n - 1 : $n; if ($st[$w] < 0) $st[$w] = 0;   /* a tap on the last star lit takes one off */
      ksort($st); $msg = write_file('content/_site/site.txt', set_field($txt, 'IMPORTANCE', implode("\n", array_map(fn($k, $v) => "$k $v", array_keys($st), $st))), $sha, "CMS: $w " . $st[$w] . ' stars');
      if (!$msg) { header('Location: cms.php#s-' . $w); exit; } }
  }
  if ($a === 'todo') {                            /* the translations that waited (no key, or DeepL did not answer), for every work */
    $s = tr_state(); $by = []; foreach ($s as $k => $v) if (!empty($v['todo'])) { [$w, $h, $o] = explode('|', $k); $by[$w][] = [$h, $o, $v['todo']]; }
    $n = 0; $left = 0;
    foreach ($by as $w => $list) { $path = "content/$w/work.txt"; [$txt, $sha] = read_file($path); if ($txt === null) continue; $new = $txt;
      foreach ($list as [$h, $o, $lg]) { $src = (string)part_of($new, $h, $lg); $out = $src === '' ? [] : deepl(explode("\n", str_replace('· ', '', $src)), $lg, $o);
        if ($out === null) { $left++; continue; }
        if ($out) { $new = set_part($new, $h, $o, implode("\n", $out)); $s["$w|$h|$o"] = ['h' => md5((string)part_of($new, $h, $o)), 'auto' => 1]; $n++; } else unset($s["$w|$h|$o"]['todo']); }
      if ($new !== $txt && ($e = write_file($path, $new, $sha, "CMS: $w translations"))) { $msg = $e; break; } }
    tr_keep($s); if (!$msg) { header('Location: cms.php?trn=' . $n . '&left=' . $left); exit; }
  }
  if ($a === 'save' && ($slug || in_array($site, ['site', 'names', 'subtitles', 'portfolio', 'cv'], true))) {
    $path = $slug ? "content/$slug/work.txt" : "content/_site/$site.txt";
    $msg = write_file($path, (string)$_POST['text'], (string)$_POST['sha'] ?: null, 'CMS: ' . ($slug ?: $site));
    if (!$msg) { header('Location: cms.php?' . ($slug ? "w=$slug" : "site=$site") . '&ok=1'); exit; }
  }
  if ($a === 'new') {
    $t = trim((string)$_POST['title']); $s = slugify($t);
    if ($s === '') $msg = tr('A title is needed.', 'Il faut un titre.', '제목이 필요합니다.');
    else { [$exists] = read_file("content/$s/work.txt");
      if ($exists !== null) $msg = tr('This work already exists.', 'Cette œuvre existe déjà.', '이미 있는 작품입니다.');
      else { $txt = "TITLE\nEN $t\n\nTYPE\nEN \nFR \nKR \n\nDURATION\n\n\nFORMAT\n\n\nYEAR\n" . date('Y') . "\n\nTEXT\nFR \n\nEN \n\nKR \n\nBUNNY ID\n\n\nCREDITS\nFR\n\nEN\n\nKR\n\nIMAGES\n$s\n";
        $msg = write_file("content/$s/work.txt", $txt, null, "CMS: new work $s");
        if (!$msg) { @mkdir("$IMG/$s", 0755, true); header("Location: cms.php?w=$s&ok=1"); exit; } } }
  }
  if (($a === 'upload' || $a === 'pic') && $slug) {
    [$txt, $sha] = read_file("content/$slug/work.txt");
    if ($txt === null) $msg = tr('I cannot find this work on GitHub.', 'Je ne trouve pas cette œuvre sur GitHub.', 'GitHub에서 이 작품을 찾을 수 없습니다.');
    else {
      $name = field($txt, 'IMAGES')[0] ?? '';
      if ($name === '') { $name = $slug; $txt = set_field($txt, 'IMAGES', $name); $msg = write_file("content/$slug/work.txt", $txt, $sha, "CMS: $slug pictures"); [$txt, $sha] = read_file("content/$slug/work.txt"); }
      $name = preg_replace('/[^a-z0-9\-]/', '', $name); $dir = "$IMG/$name"; @mkdir($dir, 0755, true);
      if ($a === 'upload') {
        $n = 0; foreach (pics($name) as $p) $n = max($n, $p['n']); $added = 0;
        $F = $_FILES['f'] ?? null;
        foreach (($F['tmp_name'] ?? []) as $i => $tmp) {
          if ($F['error'][$i] !== UPLOAD_ERR_OK) { $msg = $F['error'][$i] === UPLOAD_ERR_INI_SIZE ? tr('A file is larger than the server allows (' . ini_get('upload_max_filesize') . ').', 'Un fichier dépasse la taille permise par le serveur (' . ini_get('upload_max_filesize') . ').', '서버가 허용하는 크기(' . ini_get('upload_max_filesize') . ')보다 큰 파일이 있습니다.') : tr('A file did not arrive.', "Un fichier n'est pas arrivé.", '파일 하나가 도착하지 않았습니다.'); continue; }
          $ext = strtolower(pathinfo($F['name'][$i], PATHINFO_EXTENSION));
          $dest = $dir . '/jean-julien-pous--' . $name . '--' . (++$n);
          if ($ext === 'mp4') { move_uploaded_file($tmp, "$dest.mp4"); $added++; continue; }
          $im = @imagecreatefromstring(file_get_contents($tmp));
          if (!$im) { $msg = $F['name'][$i] . tr(' is not a picture I can read (JPG, PNG or WebP).', " n'est pas une image que je sais lire (JPG, PNG ou WebP).", ': 읽을 수 없는 이미지입니다 (JPG, PNG, WebP만 가능).'); $n--; continue; }
          if (!imageistruecolor($im)) imagepalettetotruecolor($im);
          $w = imagesx($im); $h = imagesy($im); $alpha = has_alpha($im);   /* a transparent PNG or WebP stays transparent, in PNG */
          if ($w > 3840) { $W = 3840; $H = (int)round($h * $W / $w); $s2 = imagecreatetruecolor($W, $H);
            if ($alpha) { imagealphablending($s2, false); imagesavealpha($s2, true); imagefill($s2, 0, 0, imagecolorallocatealpha($s2, 0, 0, 0, 127)); }
            imagecopyresampled($s2, $im, 0, 0, 0, 0, $W, $H, $w, $h); $im = $s2; }
          if ($alpha) { imagealphablending($im, false); imagesavealpha($im, true); imagepng($im, "$dest.png", 6); }
          else imagejpeg($im, "$dest.jpg", 90);
          $added++;
        }
        if ($added) { header("Location: cms.php?w=$slug&ok=" . $added . "&prep=1"); exit; }
      }
      if ($a === 'pic') {                          /* hide or show a picture, or change its size on the planche */
        $f = basename((string)$_POST['file']); $p = array_values(array_filter(pics($name), fn($x) => $x['file'] === $f))[0] ?? null;
        if ($p) {
          if (isset($_POST['hide'])) {
            $hide = array_filter(array_map('intval', preg_split('/[\s,]+/', implode(',', field($txt, 'HIDE')))));
            $hide = in_array($p['n'], $hide) ? array_diff($hide, [$p['n']]) : array_merge($hide, [$p['n']]); sort($hide);
            $msg = write_file("content/$slug/work.txt", set_field($txt, 'HIDE', implode(', ', $hide)), $sha, "CMS: $slug hide");
          }
          if (isset($_POST['size'])) {
            $l = in_array($_POST['size'], ['a', 'b', 'c'], true) ? $_POST['size'] : '';
            $to = 'jean-julien-pous--' . $name . '--' . $p['n'] . $l . '.' . $p['ext'];
            if ($to !== $f && rename("$dir/$f", "$dir/$to")) {
              $a0 = preg_replace('/\.\w+$/', '', $f); $b0 = preg_replace('/\.\w+$/', '', $to);   /* the sizes already made follow the picture */
              foreach (glob("$IMG/_t/*/$name/" . $a0 . '.*') ?: [] as $t) @rename($t, dirname($t) . '/' . $b0 . substr($t, strrpos($t, '.')));
            }
          }
          if (!$msg) { header("Location: cms.php?w=$slug#p" . $p['n']); exit; }
        }
      }
    }
  }
}

/* ---------- pages ---------- */
?><!DOCTYPE html><html lang="<?= $LANG === 'kr' ? 'ko' : $LANG ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>CMS · Jean-Julien Pous</title>
<style>
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;background:#000;color:#ccc;font:17px/1.5 Georgia,serif;padding:0 5vw 20vh;max-width:980px}
a{color:#fff;text-decoration:none}a:hover{text-decoration:underline}
header{display:flex;gap:1.2em;align-items:baseline;padding:6vw 0 4vw;flex-wrap:wrap}header b{color:#fff;font-weight:normal;font-size:20px;margin-right:auto}
h1{font-weight:normal;color:#fff;font-size:28px;margin:.5em 0 .6em}h2{font-weight:normal;color:#fff;font-size:19px;margin:2.2em 0 .6em}
.list a{display:block;padding:.55em 0;border-top:1px solid #222}.list .row{display:flex;align-items:center;gap:.6em;border-top:1px solid #222}.list .row a{flex:1;border-top:0}
.stars{display:flex;flex:none}.stars button{all:unset;cursor:pointer;font-size:22px;line-height:1;padding:10px 4px;color:#333}.stars button.on{color:#ffc400}.list span{color:#666;font-size:14px;margin-left:.5em}
textarea{width:100%;min-height:70vh;background:#0b0b0b;color:#eee;border:1px solid #333;padding:14px;font:16px/1.55 Georgia,serif;resize:vertical}
input[type=text],input[type=password]{width:100%;max-width:420px;background:#0b0b0b;color:#eee;border:1px solid #333;padding:12px;font:17px Georgia,serif}
button,.bt{background:none;color:#fff;border:1px solid #fff;padding:10px 18px;font:16px Georgia,serif;cursor:pointer;margin:.6em .4em .6em 0}
.bar{position:sticky;bottom:0;background:#000;padding:8px 0;border-top:1px solid #222}
.msg{color:#fff;border-left:1px solid #fff;padding-left:12px;margin:1em 0}.ok{color:#9c9}
.planche{position:relative;margin:8px 0 4px}.planche .cell,.planche .tz{position:absolute;overflow:hidden}
.planche .tz{color:#777;font-size:13px;line-height:1.3;padding:2px 0}
.planche .cell{cursor:pointer;background:#111}.planche .cell img,.planche .cell video{width:100%;height:100%;object-fit:cover;display:block}
.planche .cell.big::after{content:'';position:absolute;inset:0;background:rgba(255,196,0,.28);pointer-events:none}
.planche .tag{position:absolute;top:4px;right:6px;background:#000;color:#ffc400;font-size:12px;padding:0 4px}
.planche .hd{position:absolute;bottom:4px;right:4px;padding:2px 6px;margin:0;font-size:12px;background:#000;border-color:#555;color:#aaa;opacity:0}
.planche .cell:hover .hd,.planche .cell:focus-within .hd{opacity:1}@media (hover:none){.planche .hd{opacity:.8}}
.fields .fld{margin:0 0 18px}.fields label{display:block;color:#888;font-size:14px}.fields .fld>label{display:inline}
.fields input[type=text]{max-width:none}.fields textarea{min-height:0}.fields .also{font-size:14px;color:#888;margin-top:4px}.fields .also label{display:inline;margin-right:10px}
.fields .todo{color:#ffc400;font-size:13px}.fields .auto{color:#666;font-size:13px}
.hid{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px}.pic{position:relative}
.pic img,.pic video{width:100%;aspect-ratio:1;object-fit:cover;display:block;background:#111;opacity:.35}
.pic .hd{margin-top:4px;padding:4px 8px;font-size:13px;border-color:#555;color:#aaa}
.n{position:absolute;top:4px;left:6px;color:#fff;font-size:13px;mix-blend-mode:difference}
small{color:#777;font-size:14px}
.lang{font-size:15px;color:#777}.lang b{color:#fff;font-weight:normal}.lang a{color:#999;margin:0 .15em}
</style></head><body>
<header><b><a href="cms.php">Jean-Julien Pous · CMS</a></b><?php if (signed_in()) echo '<a href="./" target="_blank">' . tr('The site', 'Le site', '사이트') . '</a><a href="cms.php?maj&amp;k=' . csrf() . '">' . tr('Update the site', 'Mettre à jour le site', '사이트 업데이트') . '</a><a href="cms.php?setup">' . tr('Password', 'Mot de passe', '비밀번호') . '</a><a href="cms.php?out=1">' . tr('Sign out', 'Sortir', '로그아웃') . '</a>'; echo langbar(); ?></header>
<?php
if ($SETUP && (!$READY || signed_in())) { $first = !$READY; ?>
  <form method="post" autocomplete="off"><h1><?php echo $first ? tr('Install the CMS', 'Installer le CMS', 'CMS 설치') : tr('Password and token', 'Mot de passe et jeton', '비밀번호와 토큰'); ?></h1><?php if (!empty($err)) echo '<p class="msg">' . e($err) . '</p>'; ?>
  <?php if ($first) { ?><p><?= tr('The installation code is in the file <b>code-installation.php</b>, next to cms.php on the server. Open it by FTP (in FileZilla: right click, View/Edit).', "Le code d'installation est dans le fichier <b>code-installation.php</b>, à côté de cms.php sur le serveur. Ouvre-le par FTP (dans FileZilla : clic droit, Afficher/Éditer).", '설치 코드는 서버에서 cms.php 옆에 있는 <b>code-installation.php</b> 파일에 있습니다. FTP로 열어 주세요 (FileZilla에서 오른쪽 클릭, 보기/편집).') ?></p>
  <p><input type="text" name="code" placeholder="XXXX-XXXX-XXXX" autocapitalize="characters" spellcheck="false"></p><?php } else { ?><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><?php } ?>
  <p><?= tr('Password (10 characters at least)', 'Mot de passe (10 caractères au moins)', '비밀번호 (10자 이상)') ?><br><input type="password" name="pw1" autocomplete="new-password"></p>
  <p><?= tr('Once again', 'Encore une fois', '한 번 더') ?><br><input type="password" name="pw2" autocomplete="new-password"></p>
  <p><?= tr('GitHub token', 'Jeton GitHub', 'GitHub 토큰') ?><?php if (!$first) echo ' <small>' . tr('(leave empty to keep the current token)', '(laisse vide pour garder le jeton actuel)', '(비워 두면 지금 토큰을 그대로 씁니다)') . '</small>'; ?><br><input type="password" name="token" autocomplete="off" spellcheck="false"><br>
  <small><a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener"><?= tr('Make a token on GitHub', 'Faire un jeton sur GitHub', 'GitHub에서 토큰 만들기') ?></a> · <?= tr('Repository access: Only select repositories, jayjayjayp/s. Permissions: Contents, Read and write. Then Generate token, and paste it here.', 'Repository access : Only select repositories, jayjayjayp/s. Permissions : Contents, Read and write. Puis Generate token, et colle-le ici.', 'Repository access는 Only select repositories, jayjayjayp/s, Permissions는 Contents, Read and write로 고른 뒤 Generate token을 누르고 여기에 붙여 넣어 주세요.') ?></small></p>
  <button><?= tr('Save', 'Enregistrer', '저장') ?></button></form>
  <?php if (!$first && $SEC) { $dg = $_GET['deepl'] ?? null; ?>
  <form method="post" autocomplete="off" id="deepl"><h2><?= tr('DeepL key', 'Clé DeepL', 'DeepL 키') ?></h2><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><input type="hidden" name="a" value="deepl">
  <?php if ($dg !== null) echo '<p class="' . ($dg === '2' ? 'msg' : 'ok') . '">' . ($dg === '0' ? tr('Key removed.', 'Clé retirée.', '키를 지웠습니다.') : ($dg === '1' ? tr('Key saved, DeepL answers.', 'Clé enregistrée, DeepL répond.', '키를 저장했고 DeepL이 응답합니다.') : tr('Key saved, but DeepL refused it: check it.', "Clé enregistrée, mais DeepL l'a refusée : vérifie-la.", '키를 저장했지만 DeepL이 거부했습니다. 확인해 주세요.'))) . '</p>'; ?>
  <p><?= $DEEPL !== '' ? tr('A key is saved. Paste a new one to replace it, or leave empty and save to remove it.', 'Une clé est enregistrée. Colle une nouvelle clé pour la remplacer, ou laisse vide et enregistre pour la retirer.', '키가 저장되어 있습니다. 새 키를 붙여 넣어 바꾸거나, 비워 두고 저장하면 지워집니다.') : tr('It translates a field changed in one language into the others. The free DeepL API is enough (500,000 characters a month).', "Elle traduit un champ modifié dans une langue vers les autres. L'API DeepL gratuite suffit (500 000 caractères par mois).", '한 언어에서 바꾼 항목을 다른 언어로 번역합니다. 무료 DeepL API로 충분합니다 (월 50만 자).') ?><br>
  <input type="password" name="deepl" autocomplete="off" spellcheck="false"><br><small><a href="https://www.deepl.com/your-account/keys" target="_blank" rel="noopener"><?= tr('Your keys on DeepL', 'Tes clés sur DeepL', 'DeepL의 내 키') ?></a></small></p>
  <button><?= tr('Save', 'Enregistrer', '저장') ?></button></form><?php } ?>
  </body></html><?php exit; }
if (!signed_in()) { ?>
  <form method="post"><h1><?= tr('Sign in', 'Entrer', '로그인') ?></h1><?php if (!empty($err)) echo '<p class="msg">' . e($err) . '</p>'; ?>
  <input type="password" name="password" autocomplete="current-password" autofocus><br><button><?= tr('Sign in', 'Entrer', '로그인') ?></button></form></body></html><?php exit; }
if ($TOKEN === '') { echo '<p class="msg">' . tr('The CMS needs a GitHub token to save: <a href="cms.php?setup">add it here</a>.', 'Le CMS a besoin d\'un jeton GitHub pour enregistrer : <a href="cms.php?setup">ajoute-le ici</a>.', 'CMS에서 저장하려면 GitHub 토큰이 필요합니다. <a href="cms.php?setup">여기에서 추가해 주세요</a>.') . '</p></body></html>'; exit; }
if (isset($_GET['saved'])) echo '<p class="msg ok">' . tr('Password and token saved.', 'Mot de passe et jeton enregistrés.', '비밀번호와 토큰을 저장했습니다.') . '</p>';
if ($msg) echo '<p class="msg">' . e($msg) . '</p>';
$k = e(csrf());

if ($slug || $site) {
  $path = $slug ? "content/$slug/work.txt" : "content/_site/$site.txt";
  [$txt, $sha] = read_file($path);
  if ($txt === null) { echo '<p class="msg">' . tr('I cannot find this file on GitHub.', 'Je ne trouve pas ce fichier sur GitHub.', 'GitHub에서 이 파일을 찾을 수 없습니다.') . '</p>'; }
  else {
    $label = $slug ? (title_of($txt) ?: $slug) : ['site' => tr('Site settings', 'Réglages du site', '사이트 설정'), 'names' => tr('Names in Korean', 'Noms en coréen', '한국어 이름'), 'subtitles' => tr('Translations of the reel lines', 'Traductions des lignes de la reel', '릴 문구 번역'), 'portfolio' => tr('Portfolio', 'Portfolio', '포트폴리오'), 'cv' => tr('CV', 'CV', '이력서')][$site] ?? $site;
    echo '<h1>' . e($label) . '</h1>';
    if (isset($_GET['err'])) echo '<p class="msg">' . e($_GET['err']) . '</p>';
    if (($_GET['ok'] ?? '') === '0') { echo '<p class="ok">' . tr('Nothing changed.', "Rien n'a changé.", '바뀐 것이 없습니다.') . '</p>'; unset($_GET['ok']); }
    if (isset($_GET['ok'])) { $nf = (int)$_GET['ok']; echo '<p class="ok">' . (isset($_GET['prep']) ? tr($nf . ' file' . ($nf > 1 ? 's' : '') . ' added.', $nf . ' fichier' . ($nf > 1 ? 's' : '') . ' ajouté' . ($nf > 1 ? 's' : '') . '.', '파일 ' . $nf . '개를 추가했습니다.') : tr('Saved. The site is up to date.', 'Enregistré. Le site est à jour.', '저장했습니다. 사이트에 바로 반영됩니다.')) . '</p>'; }
    if ($slug) echo '<p><a href="./#/' . e($slug) . '" target="_blank">' . tr('See the page', 'Voir la page', '페이지 보기') . '</a></p>';
    if ($site === 'portfolio' || $site === 'cv') echo '<p><small>' . tr('The Google script remakes the portfolio and the CV in FR, EN and KR within ten minutes of a change, then puts the PDFs on the site.', 'Le script Google refait le portfolio et le CV en FR, EN et KR dans les dix minutes qui suivent un changement, puis met les PDF sur le site.', '내용을 바꾸면 10분 안에 Google 스크립트가 포트폴리오와 이력서를 FR, EN, KR로 다시 만들어 사이트에 PDF를 올립니다.') . '</small>' . pdf_links() . '</p>';
    ?>
    <?php if ($slug) { $name = preg_replace('/[^a-z0-9\-]/', '', field($txt, 'IMAGES')[0] ?? $slug);
      $hide = array_map('intval', preg_split('/[\s,]+/', implode(',', field($txt, 'HIDE'))));
      echo '<h2>' . tr('Pictures', 'Images', '이미지') . '</h2>'; ?>
      <form method="post" enctype="multipart/form-data" id="up"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="upload">
      <input type="file" name="f[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4"><button><?= tr('Add', 'Ajouter', '추가') ?></button>
      <br><small><?= tr('JPG, PNG or WebP, and short MP4 clips. They are numbered after the others and prepared in every size.', 'JPG, PNG ou WebP, et de petits clips MP4. Ils sont numérotés à la suite et préparés en toutes tailles.', 'JPG, PNG, WebP 이미지와 짧은 MP4 클립. 뒤에 이어서 번호가 붙고 모든 크기로 준비됩니다.') ?></small></form>
      <p id="prep" class="ok"></p>
      <script>
      /* the pictures leave one at a time, made lighter in the browser first (3840 pixels at most, JPG, or PNG when the picture has transparency):
         a phone sends ten photos without waiting, and no server limit is reached */
      const T=<?= json_encode(['send' => tr('Sending', 'Envoi', '보내는 중'), 'of' => tr('of', 'sur', '/'), 'prep' => tr('Preparing the sizes…', 'Préparation des tailles…', '크기별 이미지를 준비하는 중…'), 'ready' => tr('The pictures are ready.', 'Les images sont prêtes.', '이미지가 준비되었습니다.')], JSON_UNESCAPED_UNICODE) ?>;
      document.getElementById('up').addEventListener('submit',async e=>{ const fm=e.target, files=[...fm.querySelector('input[type=file]').files]; if(!files.length) return;
        e.preventDefault(); const p=document.getElementById('prep'); let n=0, last='';
        for(const f of files){ p.textContent=T.send+' '+(n+1)+' '+T.of+' '+files.length+'…'; let blob=f, name=f.name;
          if(/^image\//.test(f.type)&&window.createImageBitmap){ try{ const b=await createImageBitmap(f), k=Math.min(1,3840/b.width), c=document.createElement('canvas');
              c.width=Math.round(b.width*k); c.height=Math.round(b.height*k); c.getContext('2d').drawImage(b,0,0,c.width,c.height);
              const t=document.createElement('canvas'), q=Math.min(1,96/Math.max(b.width,b.height)); t.width=Math.max(1,Math.round(b.width*q)); t.height=Math.max(1,Math.round(b.height*q));
              const tc=t.getContext('2d'); tc.drawImage(b,0,0,t.width,t.height); const px=tc.getImageData(0,0,t.width,t.height).data; let alpha=false;
              for(let i=3;i<px.length;i+=4) if(px[i]<255){ alpha=true; break; }   /* a transparent picture stays transparent: PNG */
              blob=await new Promise(ok=>c.toBlob(ok,alpha?'image/png':'image/jpeg',.92)); name=name.replace(/\.\w+$/,'')+(alpha?'.png':'.jpg'); }catch(err){ blob=f; } }
          const d=new FormData(); d.append('k',fm.k.value); d.append('a','upload'); d.append('f[]',blob,name);
          const r=await fetch(location.href,{method:'POST',body:d}); const t=await r.text(); const m=t.match(/class="msg">([^<]*)/); if(m){ last=m[1]; } else n++; }
        location.href=location.pathname+location.search.replace(/[?&](ok|prep)=[^&]*/g,'')+'&ok='+n+'&prep=1'+(last?'&err='+encodeURIComponent(last):''); });
      </script>
      <?php $looks = @json_decode(@file_get_contents($CACHE . '/looks.json'), true) ?: []; $items = []; $hidden = [];
        foreach (pics($name) as $p) { $f = "$IMG/$name/" . $p['file']; $it = ['n' => $p['n'], 'file' => $p['file'], 'p' => $p['p'], 'clip' => $p['ext'] === 'mp4' ? 1 : 0,
            'u' => $p['ext'] === 'mp4' ? 'img/' . $name . '/' . $p['file'] : thumb($name, $p['file']), 'r' => 1.7778];
          if (!$it['clip'] && ($z = @getimagesize($f))) { $it['r'] = round($z[0] / $z[1], 3); $it['px'] = $z[0]; }
          $lk = $looks[$p['file'] . '@' . @filemtime($f)] ?? null; if ($lk) { $it['l'] = $lk['l']; $it['fill'] = $lk['fill']; }
          if (in_array($p['n'], $hide)) $hidden[] = $it; else $items[] = $it; } ?>
      <form method="post" id="pf"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="pic"><input type="hidden" name="file"><input type="hidden" name="size" disabled><input type="hidden" name="hide" value="1" disabled></form>
      <p><small><?= tr('Tap a picture to make it larger on the page, tap again to put it back. Here, all the pictures; on the site, beyond 8, a draw at each visit (the large ones always), in the order of the film:', "Appuie sur une image pour la grandir sur la page, appuie encore pour la remettre. Ici, toutes les images ; sur le site, au-delà de 8, un tirage à chaque visite (les grandes toujours), dans l'ordre du film :", '이미지를 누르면 페이지에서 크게, 다시 누르면 원래대로 돌아갑니다. 여기에는 모든 이미지가 보이고, 사이트에서는 8장이 넘으면 방문할 때마다 일부를 골라 (크게 표시한 것은 항상) 영상 순서대로 보여줍니다.') ?> <a href="#grid" id="redraw"><?= tr('another draw', 'un autre tirage', '다른 배치') ?></a></small></p>
      <div id="grid" class="planche"></div>
      <?php if ($hidden) { ?><h3><?= tr('Hidden', 'Cachées', '숨김') ?></h3><div class="hid"><?php foreach ($hidden as $it) { ?>
        <div class="pic off" id="p<?= $it['n'] ?>"><?= $it['clip'] ? '<video src="' . e($it['u']) . '" muted playsinline preload="metadata"></video>' : '<img loading="lazy" src="' . e($it['u']) . '" alt="">' ?>
        <button type="button" class="hd" data-f="<?= e($it['file']) ?>"><?= tr('Show', 'Montrer', '보이기') ?></button></div>
      <?php } ?></div><?php } ?>
      <script>
      /* the planche as the site lays it out on this screen (index.html, planche): the same shapes and the same two rules
         (never larger than its pixels, never a standing picture in a lying square), then scaled to fit here */
      (function(){ const ITEMS=<?= json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>, TITLE=<?= json_encode(title_of($txt) ?: $slug, JSON_UNESCAPED_UNICODE) ?>;
        const L=<?= json_encode(['hide' => tr('Hide', 'Cacher', '숨기기'), 'big' => tr('Large', 'Grande', '크게'), 'full' => tr('Full width', 'Pleine largeur', '전체 폭'), 'small' => tr('Small', 'Petite', '작게')], JSON_UNESCAPED_UNICODE) ?>;
        const box=document.getElementById('grid'), form=document.getElementById('pf');
        const send=(file,size,hide)=>{ form.file.value=file; form.size.disabled=hide; form.hide.disabled=!hide; if(!hide) form.size.value=size; form.submit(); };
        document.querySelectorAll('.hd').forEach(b=>b.onclick=()=>send(b.dataset.f,'',true));
        const SHAPES={ wide:[[3,1,.32],[2,1,.28],[1,1,.16],[2,2,.12],[3,2,.12]], land:[[2,1,.30],[1,1,.24],[3,2,.16],[2,2,.16],[3,1,.07],[1,2,.07]],
          sq:[[1,1,.5],[2,2,.4],[2,1,.1]], tall:[[1,2,.55],[1,1,.35],[2,3,.10]] }, TIGHT=.3;
        const kindOf=r=> r>=2.4?'wide' : r>=1.3?'land' : r>0.77?'sq' : 'tall';
        const seeded=a=>()=>{ a|=0; a=a+0x6D2B79F5|0; let t=Math.imul(a^a>>>15,1|a); t=t+Math.imul(t^t>>>7,61|t)^t; return ((t^t>>>14)>>>0)/4294967296; };
        const clamp=(x,a,b)=>Math.max(a,Math.min(b,x));
        let seed=<?= crc32($slug) % 100000 ?>;
        function draw(){ box.innerHTML=''; 
          /* the site's screen: this window's width */
          const VW=innerWidth, VH=innerHeight, portrait=VW<VH*0.95, M=Math.round(clamp((portrait?0.075:0.045)*VW,18,88)), G=Math.round(clamp(0.0045*VW,4,10));
          const C= VW>=1440?6 : VW>=1100?5 : VW>=760?4 : VW>=420?3 : 2, Wd= C<4? VW : VW-2*M, U=(Wd-(C-1)*G)/C, S1=k=>k*U+(k-1)*G, dpr=Math.max(1,devicePixelRatio||1);
          const items=ITEMS.map(x=>({...x,m:x.p,p:x.p==='a'?1:x.p==='b'?2:x.p==='c'?3:0}));
          /* as on the site: a clip and a picture with the same number are one (the picture is the clip's poster); everything in the order of the film */
          items.filter(x=>x.clip).forEach(c=>{ const k=items.findIndex(x=>!x.clip&&x.n===c.n); if(k<0) return; c.r=items[k].r; items.splice(k,1); });
          const all=items.sort((a,b)=>a.n-b.n), ranked=all.some(x=>x.p), first=ranked? null : all.find(x=>!x.clip); if(first) first.lead=1;
          const sense=(it,w,h)=> it.clip||w===h&&w===1 || (it.r<.95? w<=h : it.r>1.05? w>=h : w===h);
          const sharp=(it,w,h)=> !!it.clip||!it.px|| dpr*Math.max(S1(w)/it.px,S1(h)/(it.px/it.r))<=1.05;
          const fine=(it,w,h)=> sense(it,w,h)&&sharp(it,w,h), bandH=b=>Math.max(1,Math.round(C/(b.r||1.78)));
          const few= C<4 && all.length<=8, wideEnough=x=> x.clip || !x.px || x.px>=S1(C);
          const bands= few? all.filter(x=>sense(x,C,bandH(x))&&wideEnough(x)) : all.filter(x=>x.p===1&&fine(x,C,bandH(x))), list=all.filter(x=>!bands.includes(x)), zone=[C>=5?3 : C===4?2 : C, C>=4?2:1];
          /* as on the site: a full-width picture that comes first in the film goes right under the title */
          const leads=bands.filter(b=>!list.some(x=>x.n<b.n)).sort((a,b)=>a.n-b.n), leadEnd=leads.reduce((t,b)=>t+bandH(b),zone[1]), rest=bands.filter(b=>!leads.includes(b));
          function lay(rnd){ const occ=[], big=new Set(), placed=[]; const at=(r,c)=>occ[r]&&occ[r][c];
            const set=(r,c,w,h,id)=>{ for(let y=r;y<r+h;y++){ occ[y]=occ[y]||[]; for(let x=c;x<c+w;x++) occ[y][x]=id; } };
            const free=(r,c,w,h)=>{ if(c+w>C) return false; for(let y=r;y<r+h;y++) for(let x=c;x<c+w;x++) if(at(y,x)) return false; return true; };
            const nearBig=(r,c,w,h)=>{ for(let y=r-1;y<=r+h;y++) for(let x=c-1;x<=c+w;x++) if(y>=0&&x>=0&&x<C&&big.has(at(y,x))) return true; return false; };
            set(0,0,zone[0],zone[1],'T'); { let top=zone[1]; leads.forEach((b,k)=>{ const h=bandH(b); set(top,0,C,h,'L'+k); placed.push({it:b,r:top,c:0,w:C,h,band:2}); top+=h; }); } const hole=()=>{ for(let r=0;;r++) for(let c=0;c<C;c++) if(!at(r,c)) return [r,c]; }; 
let prev='';
      /* a picture marked large (or the first one) that finds no room to be large here waits: the next ordinary picture takes its place, so that a large one is never shown small for want of room */
      const want=x=>x.lead||x.p===2||x.p===1, q=list.slice(), waits=new Map(); let i=0;
      { const cut=q.length-C-1; if(cut>0){ const t=q.slice(cut).filter(want); t.forEach(x=>q.splice(q.indexOf(x),1)); q.splice(Math.min(cut,q.length),0,...t); } }   /* nor at the very end, where the last line is a single row; with few pictures, nothing moves: the order of the film */
      while(q.length){ const [r,c]=hole(); const left=q.length; let it=q[0];
        const choose=(it,near)=>{
          let opts=SHAPES[kindOf(it.r)].map(([w,h,p])=>[Math.min(w,C),Math.min(h,C),p]);
          if(it.fill>TIGHT){ const near=opts.filter(([w,h])=>{ const q=S1(w)/S1(h); return Math.max(q/it.r,it.r/q)<1.45; }); if(near.length) opts=near; }   /* a picture filled by its subject keeps its shape: never a square that cuts it */
          if(it.lead||it.p===2||it.p===1){ const bigs=opts.filter(([w,h])=>w*h>=4&&w<=C&&fine(it,w,h)); opts= bigs.length? bigs : opts; }
          if(it.p===3){ const sm=opts.filter(([w,h])=>w*h<=2); opts= sm.length? sm : [[1,1,1]]; }
          if(left<=C&&!want(it)) opts=opts.filter(([w,h])=>h===1);            /* the last pictures close the grid on one line */
          opts=opts.filter(([w,h])=>fine(it,w,h)); if(!opts.length) opts=[[1,1,1]];
          let ok=opts.filter(([w,h])=>free(r,c,w,h) && (near || !(w*h>=4 && nearBig(r,c,w,h)))); ok.canBig=opts.some(([w,h])=>w*h>=4);   /* could it be large anywhere? if not (too few pixels), it never waits */
          return ok; };
        let ok=choose(it);
        if(want(it)&&ok.canBig&&!ok.some(([w,h])=>w*h>=4)&&left>C+1&&(waits.get(it)||0)<6){ const j=q.findIndex((x,k)=>k>0&&!want(x)); if(j>0){ waits.set(it,(waits.get(it)||0)+1); q.unshift(q.splice(j,1)[0]); it=q[0]; ok=choose(it); } }
        if(want(it)&&!ok.some(([w,h])=>w*h>=4)){ const nb=choose(it,1).filter(([w,h])=>w*h>=4); if(nb.length) ok=nb; }   /* last resort: large beside another large, rather than small */
        q.shift();
        if(!ok.length) ok=[[1,1,1]];
        const wt=ok.map(([w,h,p])=> p*((w+'x'+h)===prev?0.3:1)); let x=rnd()*wt.reduce((a,b)=>a+b,0), k=0; while(k<ok.length-1&&(x-=wt[k])>0) k++;
        const [sw,sh]=ok[k], id='i'+(i++); set(r,c,sw,sh,id); if(sw*sh>=4) big.add(id); prev=sw+'x'+sh; placed.push({it,r,c,w:sw,h:sh}); }
            const rows=Math.max(zone[1],occ.length), lr=rows-1; let end=0; for(let c=0;c<C;c++) if(at(lr,c)) end=c+1;
            if(end<C&&end>0){ const pl=placed.filter(p=>p.r===lr&&p.h===1&&p.c+p.w===end).pop(); if(pl&&fine(pl.it,pl.w+C-end,1)){ pl.w+=C-end; end=C; } }
            const missed=placed.filter(p=>!p.band&&want(p.it)&&p.w*p.h<4).length;
            return {placed,rows,gap:end? C-end : 0,score:(end? C-end : 0)+3*missed}; }
          let best=null; for(let k=0;k<30;k++){ const t=lay(seeded(seed+k*7919)); if(!best||t.score<best.score) best=t; if(!t.score) break; }
          let {placed,rows}=best;
          if(rest.length){ const crosses=r=>placed.some(p=>p.r<r&&p.r+p.h>r)||(r<zone[1]); const cuts=[]; for(let r=leadEnd;r<=rows;r++) if(!crosses(r)) cuts.push(r);
            const at2=rest.map(b=>{ const nx=placed.filter(p=>p.it.n>b.n).sort((a,c)=>a.r-c.r)[0], row=nx? nx.r : rows; const ok=cuts.filter(c=>c<=row); return ok.length? ok[ok.length-1] : (cuts[0]!=null? cuts[0] : rows); });
            const sh=rest.map((b,i)=>[at2[i],bandH(b),b]).sort((a,b)=>a[0]-b[0]); let add=0;
            sh.forEach(([cut,h,b])=>{ placed.forEach(p=>{ if(p.r>=cut+add&&!p.band) p.r+=h; }); placed.push({it:b,r:cut+add,c:0,w:C,h,band:1}); add+=h; }); rows+=add; }
          /* drawn at the width of this column, in proportion */
          const k=box.clientWidth/Wd, u=U*k, g=Math.max(2,G*k), X=c=>c*(u+g), S=n=>n*u+(n-1)*g;
          box.style.height=(rows*u+(rows-1)*g)+'px';
          const t=document.createElement('div'); t.className='tz'; t.textContent=TITLE; Object.assign(t.style,{left:0,top:0,width:S(zone[0])+'px',height:S(zone[1])+'px'}); box.appendChild(t);
          placed.forEach(p=>{ const it=p.it, c=document.createElement('div'); c.className='cell'+(it.p===1||it.p===2?' big':''); c.id='p'+it.n;
            Object.assign(c.style,{left:X(p.c)+'px',top:X(p.r)+'px',width:S(p.w)+'px',height:S(p.h)+'px'});
            c.innerHTML=(it.clip? '<video muted loop playsinline autoplay preload="metadata"></video>' : '<img alt="" loading="lazy">')+'<span class="n">'+it.n+'</span>'
              +(it.p? '<span class="tag">'+(it.p===1?L.full:it.p===2?L.big:L.small)+'</span>' : '')+'<button type="button" class="hd">'+L.hide+'</button>';
            c.firstChild.src=it.u; c.title=it.file;
            c.onclick=e=>{ if(e.target.classList.contains('hd')) send(it.file,'',true); else send(it.file, it.p? '' : 'b', false); };
            box.appendChild(c); }); }
        draw(); { const h=location.hash&&document.getElementById(location.hash.slice(1)); if(h) h.scrollIntoView({block:'center'}); }   /* back on the picture just changed */
        let rz; addEventListener('resize',()=>{ clearTimeout(rz); rz=setTimeout(draw,200); });
        document.getElementById('redraw').onclick=e=>{ e.preventDefault(); seed=Math.floor(Math.random()*1e5); draw(); };
      })();
      </script>
      <?php if (isset($_GET['prep'])) { ?><script>
        /* the new pictures are made in all sizes now, so that no visitor waits for them */
        (function go(){ const p=document.getElementById('prep'); p.textContent=T.prep;
          fetch('prepare.php?json=1',{cache:'no-store'}).then(r=>r.json()).then(j=>{ if(j.pending>0) go(); else p.textContent=T.ready; }).catch(()=>{ p.textContent=''; }); })();
      </script><?php } ?>
    <?php } ?>
    <?php if ($slug && !isset($_GET['raw'])) {   /* the fields, in the language of the CMS */
      $TL = strtoupper($LANG); $B = blocks($txt); $S = tr_state(); if (tr_seen($S, $slug, $txt)) tr_keep($S);
      $NAMES = ['TITLE' => tr('Title', 'Titre', '제목'), 'TYPE' => tr('Type', 'Type', '형식'), 'DURATION' => tr('Duration', 'Durée', '길이'), 'FORMAT' => tr('Format', 'Format', '포맷'),
        'YEAR' => tr('Year', 'Année', '연도'), 'SETUP' => tr('Setup', 'Dispositif', '설치 구성'), 'TEXT' => tr('Text', 'Texte', '글'), 'QUOTE' => tr('Quote', 'Citation', '인용'),
        'CREDITS' => tr('Credits', 'Crédits', '크레딧'), 'AWARDS' => tr('Awards', 'Prix', '수상'), 'SCREENINGS' => tr('Screenings', 'Projections', '상영'), 'BROADCASTING' => tr('Broadcasting', 'Diffusion', '방송'),
        'LINKS' => tr('Links', 'Liens', '링크'), 'BUNNY ID' => tr('Bunny video', 'Vidéo Bunny', 'Bunny 영상'), 'PLAYER' => tr('Player', 'Lecteur', '플레이어'), 'OLD URL' => tr('Old address', 'Ancienne adresse', '예전 주소')];
      $LN = ['FR' => 'FR', 'EN' => 'EN', 'KR' => 'KR'];
      if (isset($_GET['tr'])) echo '<p class="ok">' . tr('Translated into ', 'Traduit en ', '번역: ') . e($_GET['tr']) . '.</p>';
      if (isset($_GET['todo'])) echo '<p class="msg">' . ($DEEPL === '' ? tr('The other languages will follow: ', 'Les autres langues suivront : ', '다른 언어는 곧 이어집니다: ') . e($_GET['todo']) . '.' : tr('DeepL did not answer: ', "DeepL n'a pas répondu : ", 'DeepL이 응답하지 않았습니다: ') . e($_GET['todo']) . tr(' marked to translate.', ' marqué à traduire.', ' 번역 대기로 표시했습니다.')) . '</p>'; ?>
    <form method="post" class="fields"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="fields"><input type="hidden" name="sha" value="<?= e($sha) ?>">
    <?php foreach (SHOWN as $h) { $b = $B[$h] ?? null; $langs = $b ? array_values(array_filter(array_keys($b['parts']), 'strlen')) : [];
        if (!$b && !in_array($h, ['TITLE', 'TYPE', 'TEXT', 'DURATION', 'YEAR'], true)) continue;
        $isl = $langs || in_array($h, LANGF, true); $one = in_array($h, ONELINE, true);
        echo '<div class="fld"><label>' . e($NAMES[$h] ?? $h) . '</label>';
        if ($isl) { $mine = $b['parts'][$TL]['text'] ?? null; $ph = $mine === null ? ($b['parts']['EN']['text'] ?? (($b['parts'][$langs[0] ?? '']['text'] ?? ''))) : '';
          $st = $S["$slug|$h|$TL"] ?? []; $others = array_values(array_diff($langs, [$TL]));
          if (!empty($st['todo'])) echo ' <span class="todo">' . tr('to translate from ', 'à traduire depuis ', '번역 대기: ') . e($st['todo']) . '</span>';
          elseif (!empty($st['auto'])) echo ' <span class="auto">' . tr('translated by DeepL', 'traduit par DeepL', 'DeepL 번역') . '</span>';
          $name = 'f[' . e($h) . '][' . $TL . ']';
          echo $one ? '<input type="text" name="' . $name . '" value="' . e($mine ?? '') . '" placeholder="' . e($ph) . '">'
                    : '<textarea name="' . $name . '" rows="' . max(2, min(18, substr_count((string)$mine, "\n") * 2 + (int)(mb_strlen((string)$mine) / 70) + 2)) . '" placeholder="' . e($ph) . '">' . e($mine ?? '') . '</textarea>';
          if ($others && $mine !== null) {   /* where the change goes: ticked, the languages the CMS translated or that are empty; the ones written by hand stay as they are unless ticked */
            echo '<div class="also">' . tr('Also translate into', 'Traduire aussi en', '함께 번역') . ' ';
            foreach ($others as $o) { $so = $S["$slug|$h|$o"] ?? []; $txo = $b['parts'][$o]['text'];
              $on = ($txo === '' || !empty($so['auto']) || !empty($so['todo'])) && empty($st['auto']) && empty($st['hand']);
              echo '<label><input type="checkbox" name="t[' . e($h) . '][' . $TL . '][]" value="' . $o . '"' . ($on ? ' checked' : '') . '> ' . $o . (!$on && $txo !== '' ? ' <small>' . tr('(written by hand)', '(écrit à la main)', '(직접 작성)') . '</small>' : '') . '</label> '; }
            echo '</div>'; }
          if (isset($b['parts']['']) && $b['parts']['']['text'] !== '') echo '<textarea name="f[' . e($h) . '][-]" rows="3">' . e($b['parts']['']['text']) . '</textarea><small>' . tr('in every language', 'dans toutes les langues', '모든 언어 공통') . '</small>';
        } else { $v = $b['parts']['']['text'] ?? ''; $name = 'f[' . e($h) . '][-]';
          echo $one ? '<input type="text" name="' . $name . '" value="' . e($v) . '">' : '<textarea name="' . $name . '" rows="' . max(2, min(14, substr_count($v, "\n") + 2)) . '">' . e($v) . '</textarea>'; }
        echo '</div>'; } ?>
    <div class="bar"><button><?= tr('Save', 'Enregistrer', '저장') ?></button><small><a href="cms.php?w=<?= e($slug) ?>&amp;raw=1"><?= tr('Raw text (advanced)', 'Texte brut (avancé)', '원본 텍스트 (고급)') ?></a></small></div></form>
    <script>/* the translation line shows once the field is changed */
      document.querySelectorAll('.fields .fld').forEach(f=>{ const a=f.querySelector('.also'), i=f.querySelector('input[type=text],textarea'); if(!a||!i) return; a.hidden=true; i.addEventListener('input',()=>{ a.hidden=false; },{once:true}); });</script>
    <?php } else { ?>
    <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="save"><input type="hidden" name="sha" value="<?= e($sha) ?>">
    <textarea name="text" spellcheck="true"><?= e($txt) ?></textarea>
    <div class="bar"><button><?= tr('Save', 'Enregistrer', '저장') ?></button><small><?= tr('A line in CAPITALS is a heading; FR, EN or KR at the start of a line gives its language.', "Une ligne en CAPITALES est une rubrique, FR, EN ou KR au début d'une ligne en donne la langue.", '대문자로 된 줄은 항목 제목이고, 줄 앞의 FR, EN, KR은 그 줄의 언어입니다.') ?></small></div></form><?php if ($slug) echo '<p><small><a href="cms.php?w=' . e($slug) . '">' . tr('Back to the fields', 'Revenir aux champs', '항목으로 돌아가기') . '</a></small></p>'; } ?>
    <?php
  }
} else {
  /* the list: the works of the index in their order, then the others */
  $site_txt = @file_get_contents($CACHE . '/content/_site/site.txt');   /* the site's own copy of the texts, kept by content.php */
  $order = []; if ($site_txt) { $in = false; foreach (preg_split('/\r\n|\n|\r/', $site_txt) as $l) { $t = trim($l); if (preg_match('/^[A-Z ]+$/', $t)) { $in = in_array($t, ['INDEX', 'COMMISSIONS']); continue; } if ($in && $t !== '') $order[] = $t; } }
  $all = []; foreach (glob($CACHE . '/content/*/work.txt') ?: [] as $f) { $s = basename(dirname($f)); $all[$s] = title_of(file_get_contents($f)) ?: $s; }
  $rest = array_diff(array_keys($all), $order); sort($rest);
  /* the version of the site, and a link to the earlier ones */
  $V = json_decode((string)@file_get_contents($HERE . '/maj-sauvegarde/version.json'), true); $AU = json_decode((string)@file_get_contents($HERE . '/maj-sauvegarde/auto.json'), true);
  echo '<p class="ver"><small>' . (!empty($AU['paused']) ? tr('Automatic updates paused', 'Mises à jour automatiques en pause', '자동 업데이트 일시 정지') : tr('The site updates itself', 'Le site se met à jour tout seul', '사이트가 스스로 업데이트됩니다'))
    . (!empty($V['sha']) ? ' · ' . tr('version ', 'version ', '버전 ') . e(substr($V['sha'], 0, 7)) . (!empty($V['at']) ? ' (' . e(substr($V['at'], 0, 10)) . ')' : '') : '')
    . ' · <a href="cms.php?maj&amp;k=' . csrf() . '">' . tr('History', 'Historique', '기록') . '</a></small></p>';
  if (isset($_GET['trn'])) echo '<p class="ok">' . tr('Translated: ', 'Traduits : ', '번역 완료: ') . (int)$_GET['trn'] . ((int)($_GET['left'] ?? 0) ? tr(', still waiting: ', ', encore en attente : ', ', 남은 것: ') . (int)$_GET['left'] : '') . '</p>';
  $TD = []; foreach (tr_state() as $kk => $vv) if (!empty($vv['todo'])) $TD[explode('|', $kk)[0]] = 1;
  if ($TD) echo '<form method="post" class="ver"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="todo"><small>' . tr('To translate: ', 'À traduire : ', '번역 대기: ') . e(implode(', ', array_map(fn($w) => $all[$w] ?? $w, array_keys($TD)))) . '</small> '
    . ($DEEPL === '' ? '<small>' . tr('they will follow', 'elles suivront', '곧 이어집니다') . '</small>' : '<button>' . tr('Translate now', 'Traduire maintenant', '지금 번역') . '</button>') . '</form>';
  echo '<h1>' . tr('Works', 'Œuvres', '작품') . '</h1><p><small>' . tr('Stars: how often a work comes in the reel. 3 for the works of this year, which open it; 0, rare, never hidden.', "Étoiles : la place d'une œuvre dans la reel. 3 pour les œuvres de l'année, qui l'ouvrent ; 0, rare, jamais cachée.", '별: 릴에 작품이 나오는 정도. 3은 올해 작품으로 릴을 엽니다. 0은 드물게 나오며 숨겨지지 않습니다.') . '</small></p><div class="list">';
  $ST = []; foreach (preg_split('/\r\n|\n|\r/', (string)$site_txt) as $l) if (preg_match('/^([a-z0-9-]+)\s+([0-3])$/', trim($l), $m)) $ST[$m[1]] = (int)$m[2];
  foreach (array_merge(array_intersect($order, array_keys($all)), $rest) as $s) { $n = $ST[$s] ?? 1;
    echo '<div class="row" id="s-' . e($s) . '"><form method="post" class="stars"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="stars"><input type="hidden" name="w" value="' . e($s) . '">';
    for ($i = 1; $i <= 3; $i++) echo '<button name="n" value="' . $i . '"' . ($i <= $n ? ' class="on"' : '') . ' aria-label="' . $i . '">★</button>';
    echo '</form><a href="cms.php?w=' . e($s) . '">' . e($all[$s]) . (in_array($s, $order) ? '' : '<span>' . tr('not in the index', 'hors index', '목록에 없음') . '</span>') . '</a></div>'; }
  echo '</div>';
  ?>
  <h2><?= tr('New work', 'Nouvelle œuvre', '새 작품') ?></h2>
  <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="new"><input type="text" name="title" placeholder="<?= tr('Title in English', 'Titre en anglais', '영어 제목') ?>"><br><button><?= tr('Create', 'Créer', '만들기') ?></button></form>
  <h2><?= tr('Settings', 'Réglages', '설정') ?></h2><div class="list">
  <a href="cms.php?site=site"><?= tr('Site settings', 'Réglages du site', '사이트 설정') ?> <span><?= tr('order of the index, about, contact', "ordre de l'index, à propos, contact", '목록 순서, 소개, 연락처') ?></span></a>
  <a href="cms.php?site=names"><?= tr('Names in Korean', 'Noms en coréen', '한국어 이름') ?> <span><?= tr('for the credits', 'pour les crédits', '크레딧용') ?></span></a>
  <a href="cms.php?site=subtitles"><?= tr('Translations of the reel lines', 'Traductions des lignes de la reel', '릴 문구 번역') ?></a>
  <a href="prepare.php" target="_blank"><?= tr('Prepare all the pictures', 'Préparer toutes les images', '모든 이미지 준비') ?></a></div>
  <p><small><?= bunny_state() ?></small></p>
  <h2><?= tr('Portfolio and CV', 'Portfolio et CV', '포트폴리오와 이력서') ?></h2><div class="list">
  <a href="cms.php?site=portfolio"><?= tr('Portfolio', 'Portfolio', '포트폴리오') ?> <span><?= tr('the works, their texts and their order', 'les œuvres, leurs textes et leur ordre', '작품, 글, 순서') ?></span></a>
  <a href="cms.php?site=cv"><?= tr('CV', 'CV', '이력서') ?></a></div><p><?= pdf_links() ?></p>
<?php } ?>
</body></html>
