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
function b64e($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d($s) { return (string)base64_decode(strtr((string)$s, '-_', '+/')); }
function seal($plain, $key) { $iv = random_bytes(12); $c = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag); return b64e($iv . $tag . $c); }
function unseal($box, $key) { $r = b64d($box); if (strlen($r) < 28) return null;
  $p = openssl_decrypt(substr($r, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16)); return $p === false ? null : $p; }
function token_key($pw, $salt) { return hash_pbkdf2('sha256', $pw, hex2bin($salt), 200000, 32, true); }
function sign($s) { global $KEY; return hash_hmac('sha256', $s, $KEY); }
function signed_in() {
  global $READY, $SEC, $KEY, $TOKEN; static $in = null; if ($in !== null) return $in; $in = false; if (!$READY) return false;
  $c = explode('.', $_COOKIE['cms'] ?? '');
  if (!$SEC) return $in = count($c) === 2 && (int)$c[0] > time() && hash_equals(sign($c[0]), $c[1]);
  if (count($c) !== 3 || (int)$c[0] <= time() || !hash_equals(sign($c[0] . '.' . $c[1]), $c[2])) return false;
  $tk = unseal($c[1], $KEY); if ($tk === null) return false;
  $TOKEN = (string)(unseal($SEC['token'] ?? '', $tk) ?? ''); return $in = true;
}
function session_key() { global $KEY; $c = explode('.', $_COOKIE['cms'] ?? ''); return count($c) === 3 ? unseal($c[1], $KEY) : null; }
function csrf() { return sign('form|' . explode('.', $_COOKIE['cms'] ?? '')[0]); }
function check_form() { if (!hash_equals(csrf(), (string)($_POST['k'] ?? ''))) { http_response_code(403); exit('Formulaire expiré : recharge la page.'); } }
function cookie($v, $t) { setcookie('cms', $v, ['expires' => $t, 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']); }
function open_session($tk) { global $KEY; $t = time() + 60 * 86400;   /* 60 days */
  if ($tk === null) { cookie($t . '.' . sign((string)$t), $t); return; }
  $mid = seal($tk, $KEY); cookie($t . '.' . $mid . '.' . sign($t . '.' . $mid), $t); }
/* at most 5 wrong tries in a quarter of an hour, for the password and for the code, from one address */
function who() { return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|jjpo.us'), 0, 16); }
function tries() { global $CACHE; $j = json_decode((string)@file_get_contents("$CACHE/tries.json"), true); return is_array($j) ? array_values(array_filter($j, function ($x) { return is_array($x) && ($x[2] ?? 0) > time() - 900; })) : []; }
function too_many($what) { $n = 0; foreach (tries() as $x) if ($x[0] === $what && $x[1] === who()) $n++; return $n >= 5; }
function failed($what) { global $CACHE; $j = tries(); $j[] = [$what, who(), time()]; file_put_contents("$CACHE/tries.json", json_encode($j), LOCK_EX); sleep(2); }
$SLOW = "Trop d'essais : réessaie dans un quart d'heure.";

if (isset($_POST['password']) && $READY) {
  $pw = (string)$_POST['password'];
  if (too_many('password')) $err = $SLOW;
  elseif ($SEC ? password_verify($pw, $SEC['hash']) : hash_equals($OLDPASS, $pw)) { open_session($SEC ? token_key($pw, $SEC['salt']) : null); header('Location: cms.php'); exit; }
  else { failed('password'); $err = 'Mot de passe incorrect.'; }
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
  elseif (!$READY && !hash_equals(str_replace('-', '', the_code()), preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($_POST['code'] ?? ''))))) { failed('code'); $err = "Ce n'est pas le code du fichier code-installation.php."; }
  elseif ((function_exists('mb_strlen') ? mb_strlen($pw) : strlen($pw)) < 10) $err = 'Le mot de passe doit avoir au moins 10 caractères.';
  elseif ($pw !== (string)($_POST['pw2'] ?? '')) $err = 'Les deux mots de passe ne sont pas les mêmes.';
  else {
    if ($tok === '') $tok = $TOKEN;   /* left empty: the token stays the one already there */
    $salt = bin2hex(random_bytes(16)); $tk = token_key($pw, $salt);
    $new = ['hash' => password_hash($pw, PASSWORD_DEFAULT), 'salt' => $salt, 'key' => bin2hex(random_bytes(32)), 'token' => $tok === '' ? '' : seal($tok, $tk)];
    $tmp = "$SECF." . bin2hex(random_bytes(4));
    $ok_ = file_put_contents($tmp, "<?php /* Written by cms.php?setup: the CMS password (hash only) and the GitHub token (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n", LOCK_EX);
    @chmod($tmp, 0600);
    if ($ok_ && rename($tmp, $SECF)) {
      @unlink($CODEF); $SEC = $new; $KEY = hex2bin($new['key']); open_session($tk); header('Location: cms.php?saved=1'); exit;
    }
    @unlink($tmp); $err = "Le serveur n'a pas pu écrire secrets.php à côté de cms.php : vérifie que le dossier s/ accepte l'écriture.";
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
  if (!in_array($code, [200, 201]) || empty($j['content']['sha'])) return $code === 409 ? 'Le fichier a changé ailleurs entre-temps : recharge la page.' : "GitHub a refusé l'enregistrement (code $code).";
  /* the site's copy is updated at once, so that it does not wait for GitHub's cache */
  $dest = $CACHE . '/' . $path; @mkdir(dirname($dest), 0755, true); file_put_contents($dest, $text);
  $shas = @json_decode(@file_get_contents($CACHE . '/shas.json'), true) ?: []; $shas[$path] = $j['content']['sha'];
  file_put_contents($CACHE . '/shas.json', json_encode($shas));
  return '';
}

/* ---------- reading a work.txt: one heading (TITLE, HIDE…), its lines until the next heading ---------- */
const HEADS = ['TITLE','TYPE','DURATION','FORMAT','YEAR','SETUP','TEXT','QUOTE','BUNNY ID','CREDITS','AWARDS','SCREENINGS',
               'BROADCASTING','LINKS','INSTALLATION VIEWS','IMAGES','HIDE','OLD URL'];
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
  return $out ? '<br><small>PDF du ' . date('d/m/Y', $t) . ' : </small>' . implode(' · ', $out) : '<br><small>Pas encore de PDF sur le site.</small>';
}

/* ---------- actions ---------- */
$msg = ''; $ok = '';
$slug = preg_replace('/[^a-z0-9\-]/', '', $_GET['w'] ?? '');
$site = preg_replace('/[^a-z]/', '', $_GET['site'] ?? '');                 /* site, names, subtitles */
if (signed_in() && $TOKEN !== '' && $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
  $msg = 'Envoi trop lourd pour le serveur (' . ini_get('post_max_size') . ' au plus en une fois) : envoie les images en plusieurs fois.';
} elseif (signed_in() && $TOKEN !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  check_form(); $a = $_POST['a'] ?? '';
  if ($a === 'save' && ($slug || in_array($site, ['site', 'names', 'subtitles', 'portfolio', 'cv'], true))) {
    $path = $slug ? "content/$slug/work.txt" : "content/_site/$site.txt";
    $msg = write_file($path, (string)$_POST['text'], (string)$_POST['sha'] ?: null, 'CMS: ' . ($slug ?: $site));
    if (!$msg) { header('Location: cms.php?' . ($slug ? "w=$slug" : "site=$site") . '&ok=1'); exit; }
  }
  if ($a === 'new') {
    $t = trim((string)$_POST['title']); $s = slugify($t);
    if ($s === '') $msg = 'Il faut un titre.';
    else { [$exists] = read_file("content/$s/work.txt");
      if ($exists !== null) $msg = 'Cette œuvre existe déjà.';
      else { $txt = "TITLE\nEN $t\n\nTYPE\nEN \nFR \nKR \n\nDURATION\n\n\nFORMAT\n\n\nYEAR\n" . date('Y') . "\n\nTEXT\nFR \n\nEN \n\nKR \n\nBUNNY ID\n\n\nCREDITS\nFR\n\nEN\n\nKR\n\nIMAGES\n$s\n";
        $msg = write_file("content/$s/work.txt", $txt, null, "CMS: new work $s");
        if (!$msg) { @mkdir("$IMG/$s", 0755, true); header("Location: cms.php?w=$s&ok=1"); exit; } } }
  }
  if (($a === 'upload' || $a === 'pic') && $slug) {
    [$txt, $sha] = read_file("content/$slug/work.txt");
    if ($txt === null) $msg = "Je ne trouve pas cette œuvre sur GitHub.";
    else {
      $name = field($txt, 'IMAGES')[0] ?? '';
      if ($name === '') { $name = $slug; $txt = set_field($txt, 'IMAGES', $name); $msg = write_file("content/$slug/work.txt", $txt, $sha, "CMS: $slug pictures"); [$txt, $sha] = read_file("content/$slug/work.txt"); }
      $name = preg_replace('/[^a-z0-9\-]/', '', $name); $dir = "$IMG/$name"; @mkdir($dir, 0755, true);
      if ($a === 'upload') {
        $n = 0; foreach (pics($name) as $p) $n = max($n, $p['n']); $added = 0;
        $F = $_FILES['f'] ?? null;
        foreach (($F['tmp_name'] ?? []) as $i => $tmp) {
          if ($F['error'][$i] !== UPLOAD_ERR_OK) { $msg = $F['error'][$i] === UPLOAD_ERR_INI_SIZE ? 'Un fichier dépasse la taille permise par le serveur (' . ini_get('upload_max_filesize') . ').' : "Un fichier n'est pas arrivé."; continue; }
          $ext = strtolower(pathinfo($F['name'][$i], PATHINFO_EXTENSION));
          $dest = $dir . '/jean-julien-pous--' . $name . '--' . (++$n);
          if ($ext === 'mp4') { move_uploaded_file($tmp, "$dest.mp4"); $added++; continue; }
          $im = @imagecreatefromstring(file_get_contents($tmp));
          if (!$im) { $msg = $F['name'][$i] . " n'est pas une image que je sais lire (JPG, PNG ou WebP)."; $n--; continue; }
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
            if ($to !== $f) rename("$dir/$f", "$dir/$to");
          }
          if (!$msg) { header("Location: cms.php?w=$slug#p" . $p['n']); exit; }
        }
      }
    }
  }
}

/* ---------- pages ---------- */
?><!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>CMS · Jean-Julien Pous</title>
<style>
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;background:#000;color:#ccc;font:17px/1.5 Georgia,serif;padding:0 5vw 20vh;max-width:980px}
a{color:#fff;text-decoration:none}a:hover{text-decoration:underline}
header{display:flex;gap:1.2em;align-items:baseline;padding:6vw 0 4vw;flex-wrap:wrap}header b{color:#fff;font-weight:normal;font-size:20px;margin-right:auto}
h1{font-weight:normal;color:#fff;font-size:28px;margin:.5em 0 .6em}h2{font-weight:normal;color:#fff;font-size:19px;margin:2.2em 0 .6em}
.list a{display:block;padding:.55em 0;border-top:1px solid #222}.list span{color:#666;font-size:14px;margin-left:.5em}
textarea{width:100%;min-height:70vh;background:#0b0b0b;color:#eee;border:1px solid #333;padding:14px;font:16px/1.55 Georgia,serif;resize:vertical}
input[type=text],input[type=password]{width:100%;max-width:420px;background:#0b0b0b;color:#eee;border:1px solid #333;padding:12px;font:17px Georgia,serif}
button,.bt{background:none;color:#fff;border:1px solid #fff;padding:10px 18px;font:16px Georgia,serif;cursor:pointer;margin:.6em .4em .6em 0}
.bar{position:sticky;bottom:0;background:#000;padding:8px 0;border-top:1px solid #222}
.msg{color:#fff;border-left:1px solid #fff;padding-left:12px;margin:1em 0}.ok{color:#9c9}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px}
.pic{position:relative}.pic img,.pic video{width:100%;aspect-ratio:1;object-fit:cover;display:block;background:#111}
.pic.off img,.pic.off video{opacity:.25}.pic form{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}
.pic button{padding:4px 8px;margin:0;font-size:13px;border-color:#555;color:#aaa}.pic button.on{border-color:#fff;color:#fff}
.pic .n{position:absolute;top:4px;left:6px;color:#fff;font-size:13px;mix-blend-mode:difference}
small{color:#777;font-size:14px}
</style></head><body>
<header><b><a href="cms.php">Jean-Julien Pous · CMS</a></b><?php if (signed_in()) echo '<a href="./" target="_blank">Le site</a><a href="maj.php">Mettre à jour le site</a><a href="cms.php?setup">Mot de passe</a><a href="cms.php?out=1">Sortir</a>'; ?></header>
<?php
if ($SETUP && (!$READY || signed_in())) { $first = !$READY; ?>
  <form method="post" autocomplete="off"><h1><?php echo $first ? 'Installer le CMS' : 'Mot de passe et jeton'; ?></h1><?php if (!empty($err)) echo '<p class="msg">' . e($err) . '</p>'; ?>
  <?php if ($first) { ?><p>Le code d'installation est dans le fichier <b>code-installation.php</b>, à côté de cms.php sur le serveur. Ouvre-le par FTP (dans FileZilla : clic droit, Afficher/Éditer).</p>
  <p><input type="text" name="code" placeholder="XXXX-XXXX-XXXX" autocapitalize="characters" spellcheck="false"></p><?php } else { ?><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><?php } ?>
  <p>Mot de passe (10 caractères au moins)<br><input type="password" name="pw1" autocomplete="new-password"></p>
  <p>Encore une fois<br><input type="password" name="pw2" autocomplete="new-password"></p>
  <p>Jeton GitHub<?php if (!$first) echo ' <small>(laisse vide pour garder le jeton actuel)</small>'; ?><br><input type="password" name="token" autocomplete="off" spellcheck="false"><br>
  <small>Sur github.com : Settings, Developer settings, Fine-grained tokens, Generate new token. Repository access : Only select repositories, jayjayjayp/s. Permissions : Contents, Read and write.</small></p>
  <button>Enregistrer</button></form></body></html><?php exit; }
if (!signed_in()) { ?>
  <form method="post"><h1>Entrer</h1><?php if (!empty($err)) echo '<p class="msg">' . e($err) . '</p>'; ?>
  <input type="password" name="password" autocomplete="current-password" autofocus><br><button>Entrer</button></form></body></html><?php exit; }
if ($TOKEN === '') { echo '<p class="msg">Le CMS a besoin d\'un jeton GitHub pour enregistrer : <a href="cms.php?setup">ajoute-le ici</a>.</p></body></html>'; exit; }
if (isset($_GET['saved'])) echo '<p class="msg ok">Mot de passe et jeton enregistrés.</p>';
if ($msg) echo '<p class="msg">' . e($msg) . '</p>';
$k = e(csrf());

if ($slug || $site) {
  $path = $slug ? "content/$slug/work.txt" : "content/_site/$site.txt";
  [$txt, $sha] = read_file($path);
  if ($txt === null) { echo '<p class="msg">Je ne trouve pas ce fichier sur GitHub.</p>'; }
  else {
    $label = $slug ? (title_of($txt) ?: $slug) : ['site' => 'Réglages du site', 'names' => 'Noms en coréen', 'subtitles' => 'Traductions des lignes de la reel', 'portfolio' => 'Portfolio', 'cv' => 'CV'][$site] ?? $site;
    echo '<h1>' . e($label) . '</h1>';
    if (isset($_GET['err'])) echo '<p class="msg">' . e($_GET['err']) . '</p>';
    if (isset($_GET['ok'])) echo '<p class="ok">' . (isset($_GET['prep']) ? e($_GET['ok']) . ' fichier' . ($_GET['ok'] > 1 ? 's' : '') . ' ajouté' . ($_GET['ok'] > 1 ? 's' : '') . '.' : 'Enregistré. Le site est à jour.') . '</p>';
    if ($slug) echo '<p><a href="./#/' . e($slug) . '" target="_blank">Voir la page</a></p>';
    if ($site === 'portfolio' || $site === 'cv') echo '<p><small>Le script Google refait le portfolio et le CV en FR, EN et KR dans les dix minutes qui suivent un changement, puis met les PDF sur le site.</small>' . pdf_links() . '</p>';
    ?>
    <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="save"><input type="hidden" name="sha" value="<?= e($sha) ?>">
    <textarea name="text" spellcheck="true"><?= e($txt) ?></textarea>
    <div class="bar"><button>Enregistrer</button><small>Une ligne en CAPITALES est une rubrique, FR, EN ou KR au début d'une ligne en donne la langue.</small></div></form>
    <?php if ($slug) { $name = preg_replace('/[^a-z0-9\-]/', '', field($txt, 'IMAGES')[0] ?? $slug);
      $hide = array_map('intval', preg_split('/[\s,]+/', implode(',', field($txt, 'HIDE'))));
      echo '<h2>Images</h2>'; ?>
      <form method="post" enctype="multipart/form-data" id="up"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="upload">
      <input type="file" name="f[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4"><button>Ajouter</button>
      <br><small>JPG, PNG ou WebP, et de petits clips MP4. Ils sont numérotés à la suite et préparés en toutes tailles.</small></form>
      <p id="prep" class="ok"></p>
      <script>
      /* the pictures leave one at a time, made lighter in the browser first (3840 pixels at most, JPG, or PNG when the picture has transparency):
         a phone sends ten photos without waiting, and no server limit is reached */
      document.getElementById('up').addEventListener('submit',async e=>{ const fm=e.target, files=[...fm.querySelector('input[type=file]').files]; if(!files.length) return;
        e.preventDefault(); const p=document.getElementById('prep'); let n=0, last='';
        for(const f of files){ p.textContent='Envoi '+(n+1)+' sur '+files.length+'…'; let blob=f, name=f.name;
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
      <div class="grid"><?php foreach (pics($name) as $p) { $off = in_array($p['n'], $hide); ?>
        <div class="pic<?= $off ? ' off' : '' ?>" id="p<?= $p['n'] ?>"><span class="n"><?= $p['n'] ?></span>
        <?= $p['ext'] === 'mp4' ? '<video src="img/' . e($name . '/' . $p['file']) . '" muted loop playsinline preload="metadata"></video>' : '<img loading="lazy" src="' . e(thumb($name, $p['file'])) . '" alt="">' ?>
        <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="pic"><input type="hidden" name="file" value="<?= e($p['file']) ?>">
        <button name="hide" value="1"><?= $off ? 'Montrer' : 'Cacher' ?></button>
        <?php foreach (['a' => 'Pleine', 'b' => 'Grande', '' => 'Auto', 'c' => 'Petite'] as $l => $t) echo '<button name="size" value="' . $l . '"' . ($p['p'] === $l ? ' class="on"' : '') . '>' . $t . '</button>'; ?>
        </form></div>
      <?php } ?></div>
      <?php if (isset($_GET['prep'])) { ?><script>
        /* the new pictures are made in all sizes now, so that no visitor waits for them */
        (function go(){ const p=document.getElementById('prep'); p.textContent='Préparation des tailles…';
          fetch('prepare.php?json=1',{cache:'no-store'}).then(r=>r.json()).then(j=>{ if(j.pending>0) go(); else p.textContent='Les images sont prêtes.'; }).catch(()=>{ p.textContent=''; }); })();
      </script><?php } ?>
    <?php }
  }
} else {
  /* the list: the works of the index in their order, then the others */
  $site_txt = @file_get_contents($CACHE . '/content/_site/site.txt');   /* the site's own copy of the texts, kept by content.php */
  $order = []; if ($site_txt) { $in = false; foreach (preg_split('/\r\n|\n|\r/', $site_txt) as $l) { $t = trim($l); if (preg_match('/^[A-Z ]+$/', $t)) { $in = in_array($t, ['INDEX', 'COMMISSIONS']); continue; } if ($in && $t !== '') $order[] = $t; } }
  $all = []; foreach (glob($CACHE . '/content/*/work.txt') ?: [] as $f) { $s = basename(dirname($f)); $all[$s] = title_of(file_get_contents($f)) ?: $s; }
  $rest = array_diff(array_keys($all), $order); sort($rest);
  echo '<h1>Œuvres</h1><div class="list">';
  foreach (array_merge(array_intersect($order, array_keys($all)), $rest) as $s) echo '<a href="cms.php?w=' . e($s) . '">' . e($all[$s]) . (in_array($s, $order) ? '' : '<span>hors index</span>') . '</a>';
  echo '</div>';
  ?>
  <h2>Nouvelle œuvre</h2>
  <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="new"><input type="text" name="title" placeholder="Titre en anglais"><br><button>Créer</button></form>
  <h2>Réglages</h2><div class="list">
  <a href="cms.php?site=site">Réglages du site <span>ordre de l'index, à propos, contact</span></a>
  <a href="cms.php?site=names">Noms en coréen <span>pour les crédits</span></a>
  <a href="cms.php?site=subtitles">Traductions des lignes de la reel</a>
  <a href="prepare.php" target="_blank">Préparer toutes les images</a></div>
  <h2>Portfolio et CV</h2><div class="list">
  <a href="cms.php?site=portfolio">Portfolio <span>les œuvres, leurs textes et leur ordre</span></a>
  <a href="cms.php?site=cv">CV</a></div><p><?= pdf_links() ?></p>
<?php } ?>
</body></html>
