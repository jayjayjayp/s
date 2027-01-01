<?php
/* the tools of the CMS (diagnostics, inventories) answer only someone signed in to the CMS: its cookie, checked with the key of secrets.php */
if (!function_exists('cms_signed')) { function cms_signed() { static $ok = null; if ($ok !== null) return $ok; $ok = false;
  $f = __DIR__ . '/secrets.php'; if (!is_file($f)) return false; $sec = @include $f; if (!is_array($sec) || empty($sec['key'])) return false;
  $c = explode('.', (string)($_COOKIE['cms'] ?? '')); if (count($c) !== 3 || (int)$c[0] <= time()) return false;
  return $ok = hash_equals(hash_hmac('sha256', $c[0] . '.' . $c[1], hex2bin($sec['key'])), $c[2]); } }
/* a few protections for every answer: no guessing of types, no full address sent to other sites, https only */
if (!headers_sent()) { header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: strict-origin-when-cross-origin'); if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000'); }
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us : the content of the site, from plain text files.
   Each work is a folder content/<slug>/ with a work.txt (Field: value, fields separated by a line "----").
   The texts live in the GitHub repository; this script keeps a copy here and refreshes it every minute,
   then adds what only the server knows: the pictures in /s/img and their shapes.
   Nothing to edit in this file. */

$CFG = [
  'repo'   => 'jayjayjayp/s',   // the GitHub repository with the texts
  'branch' => 'main',
  'ttl'    => 3600,          // seconds between two checks of GitHub: a net only, GitHub itself calls the site at each new version (maj.php?auto&push)
  'img'    => __DIR__ . '/img',                 // the pictures, in the site's own img/ folder
  'bunny'  => '644842',                         // the Bunny Stream library, for the posters of the films
];
$HERE  = __DIR__;
$CACHE = $HERE . '/cache';
$CONF = is_file($HERE . '/config.php') ? (include $HERE . '/config.php') : [];   /* keys, on the server only */
@mkdir($CACHE, 0755, true);

/* once (JJ, 28/12): the pictures 11 to 15 of the Journey are making-of pictures; they are only renamed, with --making- before their number */
if (!is_file("$CACHE/once-voyage-making")) {
  $v_ = 'voyage-et-rencontre-de-la-delegation-diplomatique'; $b_ = $CFG['img'] . "/$v_/jean-julien-pous--$v_"; $left_ = 0;
  foreach (range(11, 15) as $n_) if (is_file("$b_--$n_.jpg") && !file_exists("$b_--making-$n_.jpg") && !@rename("$b_--$n_.jpg", "$b_--making-$n_.jpg")) $left_++;
  if (!$left_) @touch("$CACHE/once-voyage-making");
}

/* once (JJ, 29/12): the posters of A Room of Quiet Contemplation were named with single dashes; they take the usual form, …--1a--poster.jpg, and their small sizes follow */
if (!is_file("$CACHE/once-room-posters")) {
  $v_ = 'a-room-of-quiet-contemplation'; $left_ = 0;
  foreach (glob($CFG['img'] . "/$v_/$v_-poster-*.*") ?: [] as $f_) {
    if (!preg_match('/-poster-(\d+[abc]?)\.(\w+)$/i', basename($f_), $m_)) continue;
    $old_ = pathinfo($f_, PATHINFO_FILENAME); $new_ = "jean-julien-pous--$v_--{$m_[1]}--poster"; $to_ = dirname($f_) . "/$new_.{$m_[2]}";
    if (file_exists($to_) || !@rename($f_, $to_)) { $left_++; continue; }
    foreach (glob($CFG['img'] . "/_t/*/$v_/$old_.*") ?: [] as $t_) @rename($t_, dirname($t_) . "/$new_" . substr($t_, strrpos($t_, '.')));
  }
  if (!$left_ && is_dir($CFG['img'] . "/$v_")) @touch("$CACHE/once-room-posters");
}

function get($url) {
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 8]]);
  return @file_get_contents($url, false, $ctx);
}

/* a file written whole or not at all: beside it first, then in its place; a write cut short (no room left, a process stopped) never leaves an empty text on the site */
/* the moment of a picture taken from a film is written in the JPEG itself (a comment: "jjpo t=<seconds> film=<film on Bunny>"), so it follows the file when it is
   renamed or sent again by FTP. The picture is not compressed again. */
if (!function_exists('tm_find')) {
  function tm_find($b) {   /* [where the comment starts, its length, seconds, film] or null */
    if (substr($b, 0, 2) !== "\xFF\xD8") return null;
    for ($i = 2, $n = strlen($b); $i + 4 <= $n && $b[$i] === "\xFF" && $b[$i + 1] !== "\xDA"; $i += 2 + $l) {
      $l = (ord($b[$i + 2]) << 8) | ord($b[$i + 3]); if ($l < 2) break;
      if ($b[$i + 1] === "\xFE" && preg_match('/^jjpo t=([\d.]+) film=([0-9a-f-]{36})$/', (string)substr($b, $i + 4, $l - 2), $m)) return [$i, $l + 2, (float)$m[1], $m[2]]; }
    return null; }
  function tm_read($f) { return tm_find((string)@file_get_contents($f, false, null, 0, 131072)); }
  function tm_strip($b) { $x = tm_find($b); return $x ? substr($b, 0, $x[0]) . substr($b, $x[0] + $x[1]) : $b; }
}
if (!function_exists('put_whole')) { function put_whole($dest, $txt) { @mkdir(dirname($dest), 0755, true); $tmp = $dest . '.tmp-' . bin2hex(random_bytes(4));
  if (@file_put_contents($tmp, $txt) !== strlen($txt) || !@rename($tmp, $dest)) { @unlink($tmp); return false; } return true; } }
/* 1. bring the texts from GitHub when they changed (the last good copy stays if GitHub does not answer).
   Inside a visit (index.php sets $DEFER_NET) the page never waits for GitHub: it is built from the copy here,
   and index.php runs content_sync() after the page has left; the next visit has the new texts */
$src = $HERE . '/content';
$SYM_ALL = (isset($_GET['symall']) || isset($_GET['symdbg'])) && cms_signed(); if ($SYM_ALL) @set_time_limit(180);   /* every axis at once (see sym_pass) */
function content_sync() {
  global $CFG, $CACHE;
  $src = $CACHE . '/content';
  $stamp = $CACHE . '/checked';
  if (!is_dir($src) || !file_exists($stamp) || time() - filemtime($stamp) > $CFG['ttl']) {

    @touch($stamp); $late = false;
    /* the version GitHub has just announced (cache/head) is read at its own address, which never gives an older copy */
    $ref = is_file("$CACHE/head") && time() - filemtime("$CACHE/head") < 900 && preg_match('/^[0-9a-f]{40}$/', $hd = trim((string)file_get_contents("$CACHE/head"))) ? $hd : $CFG['branch'];
    /* a copy damaged here is brought back first, straight from its file on GitHub: this does not count in the 60 questions an hour of GitHub's API */
    $name = fn($t) => sha1('blob ' . strlen($t) . "\0" . $t); $n = 0;
    foreach (@json_decode((string)@file_get_contents($CACHE . '/shas.json'), true) ?: [] as $p => $sha) { if (!preg_match('#^content/[^/]+/[^/]+\.txt$#', (string)$p) || $name((string)@file_get_contents("$CACHE/$p")) === $sha) continue;
      $t = get("https://raw.githubusercontent.com/{$CFG['repo']}/{$CFG['branch']}/$p?t=" . time()); if ($t !== false && $name($t) === $sha) put_whole("$CACHE/$p", $t); if (++$n >= 6) break; }
    $tree = json_decode(get("https://api.github.com/repos/{$CFG['repo']}/git/trees/$ref?recursive=1"), true);
    if (!$tree) $late = true;
    if ($tree && isset($tree['tree'])) {
      $shas = @json_decode(@file_get_contents($CACHE . '/shas.json'), true) ?: [];
      $seen = [];
      foreach ($tree['tree'] as $f) {
        if ($f['type'] !== 'blob' || !preg_match('#^content/[^/]+/[^/]+\.txt$#', $f['path'])) continue;
        $seen[$f['path']] = 1;
        $dest = $CACHE . '/' . $f['path'];
        $blob = fn($t) => sha1('blob ' . strlen($t) . "\0" . $t);   /* the name GitHub gives a file's content: the copy here is the right one only if it matches */
        if (($shas[$f['path']] ?? '') === $f['sha'] && file_exists($dest) && $blob((string)file_get_contents($dest)) === $f['sha']) continue;
        $txt = get("https://raw.githubusercontent.com/{$CFG['repo']}/$ref/" . $f['path'] . '?t=' . time());
        if ($txt === false || $blob($txt) !== $f['sha']) { $late = true; continue; }   /* GitHub's cache still gives the old file: tried again at the next check, never kept as the new one */
        if (!put_whole($dest, $txt)) continue;
        $shas[$f['path']] = $f['sha'];
      }
      foreach (glob($src . '/*/*.txt') ?: [] as $old) {          /* a work removed on GitHub disappears here too */
        $rel = 'content/' . substr($old, strlen($src) + 1);
        if (!isset($seen[$rel])) { @unlink($old); unset($shas[$rel]); }
      }
      put_whole($CACHE . '/shas.json', json_encode($shas));
      grille_import($tree['tree']);
      couverture_import($tree['tree']);
      tm_all($tree['tree']);
    }
    if ($late) @touch($stamp, time() - $CFG['ttl'] + 120);   /* something did not come: tried again in two minutes, not in an hour */
  }
}

/* every picture whose moment is known gets it written in itself at once, without waiting for its work to be opened in the CMS:
   stills.txt first, else the capture of grille/<name>/<second>.jpg that is that very file (first film; not Vessels of Light) */
if (!function_exists('tm_write')) {
function tm_write($f, $t, $g) { if (!preg_match('/\.jpe?g$/i', $f) || !preg_match('/^[0-9a-f-]{36}$/', $g)) return;
  $old = tm_read($f); if ($old && abs($old[2] - $t) < 0.001 && $old[3] === $g) return;
  $b = @file_get_contents($f); if ($b === false || substr($b, 0, 2) !== "\xFF\xD8") return; $b = tm_strip($b);
  $at = substr($b, 2, 2) === "\xFF\xE0" ? 4 + ((ord($b[4]) << 8) | ord($b[5])) : 2;   /* after the JFIF header, which must stay first */
  $c = 'jjpo t=' . round((float)$t, 3) . ' film=' . $g; $when = filemtime($f);
  if (put_whole($f, substr($b, 0, $at) . "\xFF\xFE" . pack('n', strlen($c) + 2) . $c . substr($b, $at))) @touch($f, $when);   /* same date: the newest of two files stays the newest */
}
}
function tm_all($tree) {
  global $CFG, $CACHE;
  if (empty($CFG['img']) || !is_dir($CFG['img'])) return;
  $stills = [];
  foreach (preg_split('/\r\n|\n|\r/', (string)@file_get_contents("$CACHE/content/_site/stills.txt")) as $l) { $p = array_map('trim', explode('|', $l)); if (count($p) >= 4 && is_numeric($p[3])) $stills[$p[0]][(int)$p[1]] = [$p[2], (float)$p[3]]; }
  $grab = []; foreach ($tree as $f) if ($f['type'] === 'blob' && preg_match('#^grille/([a-z0-9][a-z0-9-]*)/(\d+)\.jpg$#', $f['path'], $m)) $grab[$m[1]][$f['sha']] = (float)$m[2];
  foreach (glob("$CACHE/content/*/work.txt") ?: [] as $wf) {
    $slug = basename(dirname($wf)); $txt = (string)@file_get_contents($wf);
    $name = preg_match('/^IMAGES[ \t]*\r?\n\s*([a-z0-9\-]+)/m', $txt, $m) ? $m[1] : $slug;
    $first = preg_match('/^BUNNY ID[ \t]*\r?\n\s*(?:\(hidden\)\s*)?([0-9a-f-]{36})/mi', $txt, $m) ? $m[1] : '';
    $at = $name !== 'vessels-of-light' && $first !== '' ? ($grab[$name] ?? []) : [];
    if (empty($stills[$slug]) && !$at) continue;
    foreach (glob($CFG['img'] . "/$name/*.[jJ]*") ?: [] as $f) {
      if (!preg_match('/^(?:jean-julien-pous--?)?' . preg_quote($name, '/') . '(?:--|-)(\d+)[abc]?\.jpe?g$/i', basename($f), $m)) continue;
      $w = $stills[$slug][(int)$m[1]] ?? null;
      if (!$w && $at && !tm_read($f)) { $c = (string)@file_get_contents($f); $h = sha1('blob ' . strlen($c) . "\0" . $c); if (isset($at[$h])) $w = [$first, $at[$h]]; }
      if ($w) tm_write($f, $w[1], $w[0]);
    }
  }
}

/* a film's own cover, chosen by JJ or cleaned of its title (couvertures/<film id>.jpg on GitHub): copied once into img/_t/posters/
   under a name of its own (<id>-own<sha>), and shown instead of Bunny's poster; the weekly reading of Bunny never touches it */
function couverture_import($tree) {
  global $CFG, $CACHE, $WEBP;
  if (empty($CFG['img']) || !is_dir($CFG['img']) || !function_exists('imagecreatefromstring')) return;
  $own = @json_decode(@file_get_contents($CACHE . '/couvertures.json'), true) ?: []; $seen = []; $n = 0;
  foreach ($tree as $f) {
    if ($f['type'] !== 'blob' || !preg_match('#^couvertures/([0-9a-f-]{36})\.jpg$#', $f['path'], $m)) continue;
    $g = $m[1]; $stem = $g . '-own' . substr($f['sha'], 0, 8); $seen[$g] = 1; $base = $CFG['img'] . '/_t/posters/' . $stem;
    if (($own[$g] ?? '') === $stem && is_file($base . '.jpg')) continue;
    if ($n++ >= 4) break;
    $jpg = get("https://raw.githubusercontent.com/{$CFG['repo']}/{$CFG['branch']}/" . $f['path'] . '?t=' . time());
    if ($jpg === false || sha1('blob ' . strlen($jpg) . "\0" . $jpg) !== $f['sha'] || substr($jpg, 0, 3) !== "\xFF\xD8\xFF" || !($src = @imagecreatefromstring($jpg))) continue;
    $W = min(1920, imagesx($src)); $H = (int)round(imagesy($src) * $W / imagesx($src)); $im = imagecreatetruecolor($W, $H);
    imagecopyresampled($im, $src, 0, 0, 0, 0, $W, $H, imagesx($src), imagesy($src));
    @mkdir(dirname($base), 0755, true); imageinterlace($im, true);
    if (!imagejpeg($im, $base . '.jpg', 86)) continue; if (function_exists('imagewebp')) imagewebp($im, $base . '.webp', 84);
    $own[$g] = $stem;
  }
  foreach (array_keys($own) as $g) if (!isset($seen[$g])) unset($own[$g]);   /* a cover taken off GitHub: Bunny's poster again (the file stays) */
  @file_put_contents($CACHE . '/couvertures.json', json_encode($own));
}

/* the cover of a film made from one of the pictures already on the server (img/<folder>/<file>), 1920 wide at the most, never touching the picture itself */
function cover_from_img($g, $file) {
  global $CFG; if (empty($CFG['img']) || !function_exists('imagecreatefromstring')) return '';
  $f = ''; foreach (array_merge(glob($CFG['img'] . '/' . $file) ?: [], glob($CFG['img'] . '/*/' . $file) ?: []) as $x) if (is_file($x)) { $f = $x; break; }
  if ($f === '' && ($bare = preg_replace('/((?:--|-))(\d+)[ab](?=\.\w+$)/i', '$1$2', $file)) !== $file) return cover_from_img($g, $bare);   /* the picture lost its letter (star taken off) */
  if ($f === '') return '';
  $stem = $g . '-img' . substr(md5($file . '@' . filemtime($f)), 0, 8); $base = $CFG['img'] . '/_t/posters/' . $stem;
  if (is_file($base . '.jpg')) return $stem;
  if (!budget() || !($src = img_open($f))) return '';
  $W = min(1920, imagesx($src)); $H = (int)round(imagesy($src) * $W / imagesx($src)); $im = imagecreatetruecolor($W, $H);
  imagecopyresampled($im, $src, 0, 0, 0, 0, $W, $H, imagesx($src), imagesy($src));
  @mkdir(dirname($base), 0755, true); imageinterlace($im, true); if (!imagejpeg($im, $base . '.jpg', 88)) return ''; if (function_exists('imagewebp')) imagewebp($im, $base . '.webp', 86);
  return $stem;
}

/* grid pictures taken from the films (grille/<images name>/<second>.jpg on GitHub): each one is copied once into the work's own
   folder of pictures, under the next free number (jean-julien-pous--<name>--N.jpg). Nothing there is ever replaced or deleted,
   and a picture already copied is never copied again (cache/grille.json). A few per check, so that no visit waits long. */
function grille_import($tree) {
  global $CFG, $CACHE;
  if (empty($CFG['img']) || !is_dir($CFG['img'])) return;
  $done = @json_decode(@file_get_contents($CACHE . '/grille.json'), true) ?: []; $todo = [];
  foreach ($tree as $f) if ($f['type'] === 'blob' && preg_match('#^grille/([a-z0-9][a-z0-9-]*)/(\d+)\.jpg$#', $f['path'], $m) && !isset($done[$f['path']])) $todo[] = [$m[1], (int)$m[2], $f];
  usort($todo, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);   /* in the order of the film */
  $n = 0;
  foreach ($todo as [$name, $sec, $f]) {
    if ($n++ >= 8) break;
    $jpg = get("https://raw.githubusercontent.com/{$CFG['repo']}/{$CFG['branch']}/" . $f['path'] . '?t=' . time());
    if ($jpg === false || sha1('blob ' . strlen($jpg) . "\0" . $jpg) !== $f['sha'] || substr($jpg, 0, 3) !== "\xFF\xD8\xFF") continue;
    $dir = $CFG['img'] . '/' . $name;
    if (!is_dir($dir)) { if (array_filter(glob($CFG['img'] . '/*' . $name . '-*') ?: [], 'is_file')) $dir = $CFG['img']; else @mkdir($dir, 0755, true); }   /* pictures already loose in img stay where the site reads them: a new folder would hide them */
    if (!is_dir($dir)) continue;
    $top = 0; $q = preg_quote($name, '/');
    foreach (array_merge(glob($dir . '/*') ?: [], glob($CFG['img'] . '/*' . $name . '-*') ?: []) as $e)
      if (preg_match('/^(?:[1-3]-)?(?:jean-julien-pous--?)?' . $q . '(?:--|-)[ABCabc]?(\d+)[abcABC]?\.\w+$/i', basename($e), $mm)) $top = max($top, (int)$mm[1]);
    foreach (array_merge(glob($dir . '/*.jpg') ?: [], glob($CFG['img'] . '/_trash/' . $name . '/*.jpg') ?: [], glob($CFG['img'] . '/_avant/' . $name . '/*.jpg') ?: []) as $e) if (filesize($e) - (tm_read($e)[1] ?? 0) === strlen($jpg) && md5(tm_strip((string)file_get_contents($e))) === md5($jpg)) { $done[$f['path']] = basename($e); continue 2; }   /* already there: a lost list never brings it in twice */
    $dest = $dir . '/jean-julien-pous--' . $name . '--' . ($top + 1) . '.jpg';
    if (file_exists($dest) || @file_put_contents($dest, $jpg, LOCK_EX) === false) continue;
    $done[$f['path']] = basename($dest);
  }
  @file_put_contents($CACHE . '/grille.json', json_encode($done));
}

if ($CFG['repo']) {
  $src = $CACHE . '/content';
  if (empty($DEFER_NET) || !is_dir($src)) content_sync(); else $SYNC_DUE = !file_exists($CACHE . '/checked') || time() - filemtime($CACHE . '/checked') > $CFG['ttl'];
}

/* 2. read a text file. A line in CAPITALS is a heading (TITLE, TYPE, TEXT, CREDITS…).
      A line that starts with FR, EN or KR belongs to that language; the lines under it, until the next
      language or heading, too (in TEXT: one paragraph per line). Empty lines are ignored. */
const KEYS = ['TITLE','CATEGORY','PLACE','TYPE','DURATION','FORMAT','YEAR','SETUP','TEXT','QUOTE','BUNNY ID','CREDITS','AWARDS','SCREENINGS',
              'BROADCASTING','LINKS','INSTALLATION VIEWS','VIEWS PHOTO','IMAGES','HIDE','STAR','OLD URL','PLAYER',
              'INDEX','COMMISSIONS','IMPORTANCE','ABOUT','ABOUT TITLE','CONTACT','COLLABORATORS','REEL SECONDS','REEL PASSAGES','REEL ONLY','REEL OFF','OFFLINE'];
function readtxt($file) {
  $s = []; $key = null; $lang = null;
  foreach (preg_split('/\r\n|\n|\r/', file_get_contents($file)) as $l) {
    $l = trim($l);
    if ($l === '') continue;
    if (in_array($l, KEYS, true)) { $key = $l; $lang = null; $s[$key] = $s[$key] ?? ['' => []]; continue; }
    if ($key === null) continue;
    if (preg_match('/^(FR|EN|KR)$/', $l, $m)) { $lang = $m[1]; continue; }
    /* in TITLE, several languages may share a line: "EN Vessels of Light KR 그릇에 빛난다" */
    $parts = preg_split('/(?:^|\s+)(FR|EN|KR)\s+/u', $l, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    if (preg_match('/^(FR|EN|KR)\s+(.*)$/u', $l, $m)) {
      if ($key === 'TITLE') { for ($i = 0; $i + 1 < count($parts); $i += 2) { $lang = $parts[$i]; $s[$key][$lang][] = trim($parts[$i + 1]); } }
      else { $lang = $m[1]; $s[$key][$lang][] = trim($m[2]); }
      continue;
    }
    $s[$key][$lang ?? ''][] = $l;
  }
  return $s;
}
function pick($s, $key, $lang) {           /* a language, else English, else French, else without language */
  $x = $s[$key] ?? [];
  foreach ([$lang, 'EN', 'FR', 'KR', ''] as $l) if (!empty($x[$l])) return $x[$l];
  return [];
}
function plain($s, $key) { $x = $s[$key] ?? []; return array_merge(...array_values($x ?: [[]])); }
function krtime($d) {                     /* 4mn30 -> 4분 30초, 45s -> 45초 */
  return preg_replace_callback('/(\d+)mn(\d*)|(\d+)s\b/', function ($m) {
    if (!empty($m[3])) return $m[3] . '초';
    return $m[1] . '분' . ($m[2] !== '' ? ' ' . intval($m[2]) . '초' : '');
  }, $d);
}
function clock($d) {                      /* on the English and French pages: 4mn38 -> 4:38, 45s -> 0:45; a whole number of minutes stays in words, 4 min (JJ, 1/1/27) */
  return preg_replace_callback('/(\d+)mn(\d*)|(\d+)s\b/', function ($m) {
    if (!empty($m[3])) return sprintf('0:%02d', $m[3]);
    return $m[2] !== '' ? sprintf('%d:%02d', $m[1], $m[2]) : $m[1] . ' min';
  }, $d);
}
/* the poster chosen for a film on Bunny: read once from Bunny's player page, kept a week */
$POSTERS = @json_decode(@file_get_contents($CACHE . '/posters.json'), true) ?: []; $NEWPOSTERS = 0;
function poster($g) {
  global $POSTERS, $NEWPOSTERS, $CFG;
  if (isset($POSTERS[$g]) && time() - $POSTERS[$g]['t'] < 7 * 86400) return $POSTERS[$g]['u'];
  if (!empty($GLOBALS['DEFER_NET']) || $NEWPOSTERS++ >= (isset($GLOBALS['BUDGET']) ? 200 : 6)) { $GLOBALS['PENDING'] = ($GLOBALS['PENDING'] ?? 0) + 1; return $POSTERS[$g]['u'] ?? ''; }             /* a few at a time, so that no visit waits long */
  $h = get("https://player.mediadelivery.net/embed/{$CFG['bunny']}/$g");
  $u = ($h && (preg_match('/og:image["\']\s+content=["\']([^"\']+)/', $h, $m) || preg_match('#(https://[^"\'\s]+/' . preg_quote($g, '#') . '/thumbnail[^"\'\s]*\.jpg)#', $h, $m)))
    ? html_entity_decode($m[1]) : ($POSTERS[$g]['u'] ?? '');
  $POSTERS[$g] = ['u' => $u, 't' => time()];
  return $u;
}
/* Bunny gives the posters in 3840 pixels; a copy 1920 wide is kept here in img/_t/posters/, in JPG and WebP */
function localposter($g, $u) {
  global $CFG, $WEBP;
  $base = $CFG['img'] . '/_t/posters/' . preg_replace('/[^\w\-]/', '', $g) . '-' . substr(md5($u), 0, 6);
  if (is_file($base . '.jpg') && (!$WEBP || is_file($base . '.webp'))) return basename($base);
  if (!budget() || !function_exists('imagecreatefromstring')) return '';
  $bin = get($u); $zz = $bin ? @getimagesizefromstring($bin) : false; if (!$zz || !img_fits($zz[0], $zz[1], strlen($bin)) || !($src = @imagecreatefromstring($bin))) return '';
  $W = min(1920, imagesx($src)); $H = (int)round(imagesy($src) * $W / imagesx($src)); $im = imagecreatetruecolor($W, $H);
  imagecopyresampled($im, $src, 0, 0, 0, 0, $W, $H, imagesx($src), imagesy($src));
  @mkdir(dirname($base), 0755, true); imageinterlace($im, true); imagejpeg($im, $base . '.jpg', 82); if ($WEBP) imagewebp($im, $base . '.webp', 80);
  return basename($base);
}
/* SETUP, as written in the CMS ("2D-3D animation, … · Floor 12×6m, wall 6×3m, drain 7×2m · Quadraphonic sound, black and white"):
   the sizes alone ("12×6 m + 6×3 m + 7×2 m"), the technique apart; the screens' names, their description and the sound are not shown */
function setup_split($setup) {
  $sizes = []; $tech = [];
  foreach (array_filter(array_map('trim', explode(' · ', $setup)), 'strlen') as $p) {
    if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*[×x]\s*(\d+(?:[.,]\d+)?)\s*m\b/u', $p, $m, PREG_SET_ORDER)) { foreach ($m as $x) $sizes[] = $x[1] . '×' . $x[2] . ' m'; continue; }
    if (preg_match('/\bsound\b|\bson\b|사운드|음향|curved screen|écran incurvé|곡면|mirror|miroir|거울|black and white|noir et blanc|흑백/iu', $p)) continue;
    $tech[] = $p;
  }
  return [implode(' + ', $sizes), implode(' · ', $tech)];
}
function work($file) {
  $s = readtxt($file);
  $dur = implode(' ', plain($s, 'DURATION')); $fmt = implode(' ', plain($s, 'FORMAT')); $year = implode(' ', plain($s, 'YEAR'));
  $w = [];
  if (plain($s, 'OFFLINE')) $w['offline'] = 1;   /* in the portfolio only: not on the site, not in the reel */
  foreach (['EN' => 'en', 'FR' => 'fr', 'KR' => 'kr'] as $L => $l) {
    $w["title-$l"] = implode(' ', pick($s, 'TITLE', $L));
    [$sizes, $tech] = setup_split(implode(' ', pick($s, 'SETUP', $L)));
    $parts = array_filter([implode(' ', pick($s, 'TYPE', $L)), $sizes, $L === 'KR' ? krtime($dur) : clock($dur), $year], 'strlen');
    $w["subtitle-$l"] = implode(' · ', $parts);   /* the line under the title: type · sizes · duration · year (JJ, 26/12); the resolution, the screens' names and the sound stay in the file, not on the page */
    $w["tech-$l"] = $tech;                         /* the technique, alone on the next line */
    $w["subtitle-full-$l"] = implode(' · ', array_filter([implode(' ', pick($s, 'TYPE', $L)), $L === 'KR' ? krtime($dur) : clock($dur), $fmt, $year, implode(' ', pick($s, 'SETUP', $L))], 'strlen'));   /* everything, as before, to go back easily */
    $w["category-$l"] = implode(' ', $s['CATEGORY'][$L] ?? []); $w["place-$l"] = implode(' ', $s['PLACE'][$L] ?? []);   /* the two lines under the title: what it is, where (written in each language, else the clip's name) */
    $w["text-$l"] = implode("\n\n", $s['TEXT'][$L] ?? []);
    $w["credits-$l"] = pick($s, 'CREDITS', $L);
    $w["viewsby-$l"] = implode(' ', $s['VIEWS PHOTO'][$L] ?? []);   /* who took the installation views, written under them */
    /* for the portfolio: a few lines under the title (where, when), and a short text; else the site's own */
  }
  /* in Korean, the names of the credits are written in Korean, from content/_site/names.txt */
  global $NAMES;
  $w['credits-kr'] = array_map(function ($line) use ($NAMES) {
    $p = strpos($line, ' - '); if (!$NAMES) return $line; if ($p === false) return $NAMES[trim($line)] ?? $line;   /* a name alone on its line (Afterimage: Emmanuel Wolfs, under With) */
    $who = array_map(fn($n) => $NAMES[trim($n)] ?? trim($n), preg_split('/\s*(?:,|&)\s*/', substr($line, 0, $p)));
    return implode(', ', $who) . substr($line, $p);
  }, $w['credits-kr']);
  $w['title'] = $w['title-en'];
  $w['credits'] = $w['credits-en'];
  $w['films'] = plain($s, 'BUNNY ID');
  $w['player'] = strtolower(trim(implode(' ', plain($s, 'PLAYER'))));   /* 'tabs': all the films of the work in one player, one tab each */
  $w['posters'] = []; $w['plocal'] = []; static $OWN = null; if ($OWN === null) $OWN = @json_decode(@file_get_contents($GLOBALS['CACHE'] . '/couvertures.json'), true) ?: [];
  static $HANDC = null; if ($HANDC === null) { $HANDC = []; foreach (preg_split('/\R/', (string)@file_get_contents($GLOBALS['CACHE'] . '/content/_site/couvertures.txt')) as $l) if (preg_match('/^([0-9a-f-]{36})\s+([\w.-]+\.(?:jpe?g|png))\s*$/i', trim($l), $m)) $HANDC[$m[1]] = $m[2]; }
  foreach ($HANDC as $g_ => $file_) if (!isset($OWN[$g_]) && ($st_ = cover_from_img($g_, $file_))) $OWN[$g_] = $st_;   /* a film's cover taken from one of JJ's own pictures on the server (content/_site/couvertures.txt: <film id> <file>) */
  foreach ($w['films'] as $f) { $g = trim(explode('|', $f)[0]); if (preg_match('/^[0-9a-f-]{30,}$/i', $g) && ($u = poster($g))) { $w['posters'][$g] = $u; if (isset($OWN[$g]) && is_file($GLOBALS['CFG']['img'] . '/_t/posters/' . $OWN[$g] . '.jpg')) $w['plocal'][$g] = $OWN[$g]; elseif ($n = localposter($g, $u)) $w['plocal'][$g] = $n; } }   /* JJ's own cover first */
  foreach (['awards' => 'AWARDS', 'screenings' => 'SCREENINGS', 'broadcasting' => 'BROADCASTING', 'links' => 'LINKS',
            'views' => 'INSTALLATION VIEWS', 'quote' => 'QUOTE', 'old' => 'OLD URL'] as $k => $K) $w[$k] = plain($s, $K);
  /* prizes, screenings and broadcast may be written per language (FR / EN / KR), like the credits */
  foreach (['awards' => 'AWARDS', 'screenings' => 'SCREENINGS', 'broadcasting' => 'BROADCASTING', 'quote' => 'QUOTE'] as $k => $K) {
    if (count(array_diff(array_keys($s[$K] ?? []), [''])) === 0) continue;
    foreach (['EN' => 'en', 'FR' => 'fr', 'KR' => 'kr'] as $L => $l) $w["$k-$l"] = pick($s, $K, $L);
    $w[$k] = $w["$k-en"];
  }
  $w['images'] = plain($s, 'IMAGES')[0] ?? '';
  /* a picture is named by its number, or by its file when it has none of the usual kind (poster, photograph, installation view, making of) */
  $toks = fn($H) => array_values(array_filter(array_map('trim', explode(',', implode(',', plain($s, $H)))), 'strlen'));
  $w['exclude'] = array_map('intval', array_values(array_filter($toks('HIDE'), 'ctype_digit'))); $w['hidef'] = array_values(array_filter($toks('HIDE'), fn($t) => !ctype_digit($t))); $w['starf'] = array_values(array_filter($toks('STAR'), fn($t) => !ctype_digit($t)));
  $w['star'] = array_map('intval', array_values(array_filter($toks('STAR'), 'ctype_digit')));   /* the pictures JJ marked important: always in the grid's draw */
  return $w;
}

/* 3. the pictures of a work: /s/img/jean-julien-pous-<images>-NN.jpg, minus the excluded ones, with their shape */
$ratios = @json_decode(@file_get_contents($CACHE . '/ratios.json'), true) ?: [];
/* the pictures of a work are in img/<images>/ (one folder per work); the old flat img/ still works */
function imgdir($name) { global $CFG; return ($name && is_dir($CFG['img'] . "/$name")) ? "$name/" : ''; }
/* the pictures of a work, in img/<images>/ :  jean-julien-pous--<images>--1a.jpg
   the number is the picture's number (its order in the film); the letter after it, optional, its priority:
   a full width, b large, c small; no letter, the site chooses the size.
   The older names (jean-julien-pous-<images>-07.jpg, <images>-07.jpg, 1-<images>-07.jpg) and the old flat img/ still work. */
/* the pictures in several sizes, made here once from the JPG, PNG or WebP put in img/: img/_t/<width>/<folder>/<name>.webp,
   and .jpg for the browsers that do not read WebP (.png when the picture has transparency, which is kept).
   Each visitor gets the smallest size that fills its square on its screen. WebP is about a sixth lighter than JPG.
   A few pictures are made at each visit, so that no visit waits long. */
const PICEXT = 'jpe?g|png|webp';
/* a picture with transparency (a PNG or a WebP with an alpha channel): read from its first bytes, without opening it */
function alpha_of($f) {
  $h = @file_get_contents($f, false, null, 0, 65536); if (!$h || strlen($h) < 30) return false;
  if (substr($h, 0, 8) === "\x89PNG\r\n\x1a\n") { $t = ord($h[25]); if ($t === 4 || $t === 6) return true;
    $i = strpos($h, 'IDAT'); $r = strpos($h, 'tRNS'); return $r !== false && ($i === false || $r < $i); }   /* a palette with a transparent colour */
  if (substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP') {
    if (substr($h, 12, 4) === 'VP8X') return (ord($h[20]) & 0x10) > 0;
    if (substr($h, 12, 4) === 'VP8L') return ((unpack('V', substr($h, 21, 4))[1] >> 28) & 1) > 0; }
  return false;
}
/* opening a picture never brings PHP down: its size is read first; one too large for the memory left is read reduced by Imagick
   (2400 wide), or set aside (cache/toobig.json) and shown nowhere until it can be prepared; the page and the other pictures go on */
function mem_left() { static $tried = false; if (!$tried) { $tried = true; @ini_set('memory_limit', '1024M'); }
  $l = trim((string)ini_get('memory_limit')); if ($l === '' || $l === '-1') return 4 << 30; $n = (int)$l; $u = strtolower(substr($l, -1));
  $n *= $u === 'g' ? 1 << 30 : ($u === 'm' ? 1 << 20 : ($u === 'k' ? 1 << 10 : 1)); return $n - memory_get_usage(true); }
function img_fits($w, $h, $bytes = 0) { return $w * $h * 5.2 + $bytes * 2 + (24 << 20) < mem_left(); }
function toobig($f, $why) { global $CACHE; $j = @json_decode(@file_get_contents($CACHE . '/toobig.json'), true) ?: []; $k = basename($f); if (($j[$k]['why'] ?? '') !== $why) { $j[$k] = ['why' => $why, 't' => date('c')]; @file_put_contents($CACHE . '/toobig.json', json_encode($j)); } }
function img_open($f) {
  $z = @getimagesize($f); if (!$z) return false;
  if (img_fits($z[0], $z[1], (int)@filesize($f))) { $b = @file_get_contents($f); return $b ? @imagecreatefromstring($b) : false; }
  if (class_exists('Imagick')) { try { $m = new Imagick(); $m->setOption('jpeg:size', '2400x2400'); $m->readImage($f); $m->thumbnailImage(min(2400, $z[0]), 0); $m->setImageFormat('png'); $b = $m->getImageBlob(); $m->clear();
      $z2 = @getimagesizefromstring($b); if ($z2 && img_fits($z2[0], $z2[1], strlen($b))) return @imagecreatefromstring($b); } catch (\Throwable $e) {} }
  toobig($f, $z[0] . 'x' . $z[1]); return false; }
/* a picture made smaller, its transparency kept */
function img_scaled($src, $w, $h, $alpha) {
  $im = imagecreatetruecolor($w, $h);
  if ($alpha) { imagealphablending($im, false); imagesavealpha($im, true); imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); }
  imagecopyresampled($im, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
  return $im;
}
const SIZES = [480, 960, 1600, 2400];
/* once: the PNGs converted on 29/12 before img/_src/ come back from img/_trash/, to be converted again (quality 80) */
if (empty($DEFER_NET)) foreach (glob($CFG['img'] . '/_trash/*/*.png') ?: [] as $x_) if (preg_match('/^20261229-\d{6}-(.*(?:space|view).*)\.png$/i', basename($x_), $m_)) {
  $to_ = $CFG['img'] . '/' . basename(dirname($x_)) . '/' . $m_[1]; if (!is_file("$to_.png") && @rename($x_, "$to_.png")) { touch("$to_.png"); @unlink("$to_.jpg"); } }
/* an installation view sent as a PNG becomes a JPG of the same name (JJ, 29/12), unless parts of it are really transparent; the PNG is set aside
   in img/_src/<work>/, never deleted. Returns the file to use. Done by the CMS only, never during a visit. */
function png_to_jpg($f) {
  global $CFG;
  $jpg = preg_replace('/\.png$/i', '.jpg', $f);
  $move = function ($x, $where) use ($CFG) { $d = $CFG['img'] . "/$where/" . basename(dirname($x)); if (!is_dir($d)) @mkdir($d, 0755, true);
    $to = "$d/" . basename($x); if (is_file($to)) $to = "$d/" . date('Ymd-His') . '-' . basename($x); return @rename($x, $to); };
  $put_aside = fn($x) => $move($x, '_src');
  if (is_file($jpg) && filemtime($jpg) >= filemtime($f)) return $put_aside($f) ? $jpg : $f;   /* the same PNG sent again */
  $z = @getimagesize($f); if (!$z || $z[2] !== IMAGETYPE_PNG || !img_fits($z[0], $z[1], (int)@filesize($f)) || !budget()) return $f;   /* too large to open whole: left as it is */
  $b = (string)@file_get_contents($f); $im = @imagecreatefromstring($b); if (!$im) return $f;
  if (!imageistruecolor($im)) imagepalettetotruecolor($im);
  if (alpha_of($f)) for ($y = 0; $y < $z[1]; $y++) for ($x = 0; $x < $z[0]; $x++) if ((imagecolorat($im, $x, $y) >> 24) & 127) return $f;   /* really transparent: stays a PNG */
  $tmp = $jpg . '.tmp-' . getmypid(); $ok = false;
  if (class_exists('Imagick')) { try { $m = new Imagick(); $m->readImageBlob($b); $m->setImageBackgroundColor('black'); $m->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE); $m->setImageFormat('jpeg'); $m->setImageCompressionQuality(80); $ok = $m->writeImage('jpeg:' . $tmp); $m->clear(); } catch (\Throwable $e) {} }   /* keeps the colour profile */
  if (!$ok) { if (strpos($b, 'iCCP') !== false) return $f; imageinterlace($im, true); $ok = imagejpeg($im, $tmp, 80); }   /* without Imagick, a picture with its own colour profile is left alone */
  if (!$ok || (is_file($jpg) && !$move($jpg, '_trash')) || !@rename($tmp, $jpg)) { @unlink($tmp); return $f; }
  @chmod($jpg, 0644); $put_aside($f); return $jpg;
}
$T0 = microtime(true); $WEBP = function_exists('imagewebp');
/* seconds a visit may spend making sizes (prepare.php gives itself more); what is left for later is counted in $PENDING */
function budget() { global $T0, $BUDGET, $PENDING; $ok = microtime(true) - $T0 < ($BUDGET ?? 4); if (!$ok) $PENDING = ($PENDING ?? 0) + 1; return $ok; }
function sizes($f, $rel, $alpha = false) {
  global $CFG, $WEBP;
  $out = []; $z = @getimagesize($f); if (!$z) return $out;
  $when = max((int)filemtime($f), (int)@filectime($f));   /* when it came on this server too: a picture put by FTP over another keeps its own, older, date */
  $todo = []; $old = []; $fb = $alpha ? '.png' : '.jpg';                        /* the size for browsers without WebP */
  foreach (SIZES as $w) {
    if ($w > $z[0]) break;   /* never larger than the picture itself; at its own width too, much lighter than the original */
    $base = preg_replace('/\.\w+$/', '', $CFG['img'] . "/_t/$w/$rel");
    if (is_file($base . $fb) && filemtime($base . $fb) >= $when && (!$WEBP || is_file($base . '.webp'))) $out[] = $w;
    else { $todo[] = $w; if (is_file($base . $fb)) $old[] = $w; }
  }
  if ($todo && budget() && function_exists('imagecreatefromstring') && ($src = img_open($f))) {
    foreach ($todo as $w) {
      $im = img_scaled($src, $w, (int)round($z[1] * $w / $z[0]), $alpha);
      $base = preg_replace('/\.\w+$/', '', $CFG['img'] . "/_t/$w/$rel"); @mkdir(dirname($base), 0755, true);
      if ($alpha) imagepng($im, $base . '.png', 6);
      else { imageinterlace($im, true); imagejpeg($im, $base . '.jpg', 82); }   /* progressive: the picture comes whole, then sharpens */
      if ($WEBP) imagewebp($im, $base . '.webp', 80);                  /* WebP keeps the transparency */
      $out[] = $w;
    }
    sort($out);
  } elseif ($old) { $out = array_merge($out, $old); sort($out); }   /* no time now: the size of before stays until the new one is made */
  return $out;
}
/* where the subject is in a picture, how much of it it fills, and how light it is: read once from a small copy of the picture.
   fx, fy: the centre of the subject (0 to 1, from the left and from the top); fill: the share of the frame the subject covers;
   box: the frame around the subject (left, top, right, bottom); l: the mean lightness (0 black, 1 white). The background is taken as the colour of the edges; the subject is what differs from it.
   A transparent part counts as the black of the page, where it will be seen. */
/* the left-right axis of a symmetric picture (a pavilion, a door, a round window), for one screen of it (x0..x1, shares of the width):
   [axis as a share of that screen, score, score against the median]. The contours are compared, mirrored, more than the values,
   so that a shot held by hand or lit from one side still counts; only an axis between 35 and 65 % of the screen (JJ, December 27) */
function symaxis2($src, $x0 = 0.0, $x1 = 1.0) {
  $sw = imagesx($src); $sh = imagesy($src); $cx = (int)round($x0 * $sw); $cw = max(8, (int)round(($x1 - $x0) * $sw));
  $W = 128; $H = max(8, min(200, (int)round($sh * $W / $cw)));
  $im = imagecreatetruecolor($W, $H); imagecopyresampled($im, $src, 0, 0, $cx, 0, $W, $H, $cw, $sh);
  $L = []; for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) { $c = imagecolorat($im, $x, $y); $L[$y][$x] = (($c >> 16 & 255) * .3 + ($c >> 8 & 255) * .59 + ($c & 255) * .11) / 255; }
  imagedestroy($im);
  $E = []; for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) $E[$y][$x] = abs($L[$y][min($W - 1, $x + 1)] - $L[$y][max(0, $x - 1)]) + abs($L[min($H - 1, $y + 1)][$x] - $L[max(0, $y - 1)][$x]);
  $best = 9; $at = -1; $all = [];
  for ($a2 = (int)round($W * .7); $a2 <= (int)round($W * 1.3); $a2++) { $ax = $a2 / 2; $odd = $a2 % 2;
    $K = (int)floor(min($ax, $W - 1 - $ax)); if ($K < $W * .25) continue; $num = 0; $den = 0;
    for ($k = 1; $k <= $K; $k++) { $p1 = (int)round($ax - $k + ($odd ? .5 : 0)); $p2 = (int)round($ax + $k - ($odd ? .5 : 0)); if ($p1 < 0 || $p2 >= $W) break;
      $wt = exp(-pow($k / ($W * .25), 2));
      for ($y = 0; $y < $H; $y++) { $e1 = $E[$y][$p1]; $e2 = $E[$y][$p2]; $num += $wt * abs($e1 - $e2); $den += $wt * ($e1 + $e2); } }
    if ($den <= 1e-6) continue; $sc = $num / $den; $all[] = $sc; if ($sc < $best) { $best = $sc; $at = ($ax + .5) / $W; } }
  if (!$all) return [-1, 9, 9];
  sort($all); $med = $all[intdiv(count($all), 2)];
  return [round($at, 3), round($best, 3), round($best / max(1e-6, $med), 3)];
}
/* is it symmetric enough to be held on its axis? (the two limits can be tried in content.php?symdbg=<work>&t1=..&t2=..) */
function sym_ok($r) { $t1 = isset($_GET['t1']) ? (float)$_GET['t1'] : .42; $t2 = isset($_GET['t2']) ? (float)$_GET['t2'] : .8;
  return $r[0] >= .35 && $r[0] <= .65 && $r[1] < $t1 && $r[2] < $t2; }
/* the axes written by hand (content/_site/axes.txt): "afterimage 2.1 0.5" (picture 2, its first screen), "afterimage 4 none" */
function sym_hand() { static $A = null; global $src; if ($A !== null) return $A; $A = [];
  foreach (@file($src . '/_site/axes.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l_) if (preg_match('/^\s*([a-z0-9-]+)\s+(\d+(?:\.\d)?)\s+(none|hide|0?\.\d+|1)\s*$/', $l_, $m_)) $A[$m_[1] . ' ' . $m_[2]] = $m_[3] === 'none' ? -1 : ($m_[3] === 'hide' ? -2 : (float)$m_[3]);   /* hide: that screen of a split picture is never shown alone */
  return $A; }
/* each picture, each of its screens: its axis (or -1). All of them at once with ?symall or ?symdbg, a few at a time otherwise */
function sym_pass(&$items, $dir, $name) {
  global $LOOKS, $NEWLOOKS, $SYM_ALL; $AXES = sym_hand();
  foreach ($items as &$it) { if (empty($it['file'])) continue; $f = $dir . $it['file']; if (!is_file($f)) continue;
    $key = $it['file'] . '@' . filemtime($f); $b = isset($it['cuts']) ? array_merge([0], $it['cuts'], [1]) : [0, 1]; $axs = []; $src = null;
    for ($i = 0; $i < count($b) - 1; $i++) { $k = "sym2:$key:" . implode(',', [$b[$i], $b[$i + 1]]);
      if (!isset($LOOKS[$k]) && (!empty($SYM_ALL) || budget()) && function_exists('imagecreatefromstring')) { if (!$src) $src = img_open($f); if ($src) { $LOOKS[$k] = symaxis2($src, $b[$i], $b[$i + 1]); $NEWLOOKS++; } }
      $r = $LOOKS[$k] ?? null; $a = $r && sym_ok($r) ? $r[0] : -1;
      $hand = count($b) > 2 ? ($AXES["$name {$it['n']}." . ($i + 1)] ?? null) : ($AXES["$name {$it['n']}"] ?? null); if ($hand !== null) $a = $hand;
      $axs[] = $a; $it['symr'][] = $r; }
    if ($src) imagedestroy($src);
    if (count($b) > 2) { if (max($axs) > 0 || in_array(-2, $axs, true)) $it['axs'] = $axs; } elseif ($axs[0] > 0) $it['ax'] = $axs[0]; }
  unset($it);
}
/* a fingerprint of a picture (64 bits, as 16 hex digits): two pictures of the same shot have close fingerprints */
function dhash($f) { $src = img_open($f); if (!$src) return '';
  $im = imagecreatetruecolor(9, 8); imagecopyresampled($im, $src, 0, 0, 0, 0, 9, 8, imagesx($src), imagesy($src)); imagedestroy($src); $bits = '';
  for ($y = 0; $y < 8; $y++) for ($x = 0; $x < 8; $x++) { $a = imagecolorat($im, $x, $y); $b = imagecolorat($im, $x + 1, $y);
    $la = ($a >> 16 & 255) + ($a >> 8 & 255) + ($a & 255); $lb = ($b >> 16 & 255) + ($b >> 8 & 255) + ($b & 255); $bits .= $la > $lb ? '1' : '0'; }
  imagedestroy($im); $h = ''; foreach (str_split($bits, 4) as $q) $h .= dechex(bindec($q)); return $h; }
/* a picture's look in 32x18 grey, brought to the same brightness and contrast: two pictures of the same shot are close even with a title written over one */
function zvec($f) { $src = img_open($f); if (!$src) return '';
  $im = imagecreatetruecolor(32, 18); imagecopyresampled($im, $src, 0, 0, 0, 0, 32, 18, imagesx($src), imagesy($src)); imagedestroy($src); $v = [];
  for ($y = 0; $y < 18; $y++) for ($x = 0; $x < 32; $x++) { $c = imagecolorat($im, $x, $y); $v[] = (($c >> 16 & 255) * 3 + ($c >> 8 & 255) * 6 + ($c & 255)) / 10; }
  imagedestroy($im); $o = $v; sort($o); $med = $o[288]; $dev = array_map(fn($x) => abs($x - $med), $v); sort($dev); $mad = max(2, $dev[288] * 1.48);   /* the middle and the usual spread: a title written over a part does not move them */
  return base64_encode(pack('c*', ...array_map(fn($x) => max(-127, min(127, (int)round(($x - $med) / $mad * 16))), $v))); }
function zdist($a, $b) { $A = unpack('c*', (string)base64_decode($a)); $B = unpack('c*', (string)base64_decode($b)); if (count($A) !== 576 || count($B) !== 576) return 9;
  $d = []; for ($i = 1; $i <= 576; $i++) if (max(abs($A[$i]), abs($B[$i])) > 16) $d[] = min(abs($A[$i] - $B[$i]) / 16, 4);   /* only where one of the two has something to see */
  if (count($d) < 80) return 9; sort($d); $d = array_slice($d, 0, (int)(count($d) * .75)); return array_sum($d) / count($d); }   /* the closest three quarters: a title over a part does not count */   /* the middle of the differences: a title over a part of the picture does not count */
if (!function_exists('pic_tag')) { function pic_tag($b) {   /* [name without the tag, tag, kind]: a word typed by JJ at the end, …--13--poster.jpg (letters and dashes only) */
  if (!preg_match('/^(.*\d[abcABC]?)--([a-z]+(?:-[a-z]+)*)(\.\w+)$/i', $b, $m)) return [$b, '', ''];
  $t = strtolower($m[2]); $k = $t === 'making' || $t === 'making-of' ? 'making' : (in_array($t, ['space', 'view', 'in-space'], true) ? 'space' : ($t === 'poster' || $t === 'affiche' ? 'poster' : ''));
  return [$m[1] . $m[3], $t, $k]; } }
function dham($a, $b) { if (strlen($a) !== 16 || strlen($b) !== 16) return 64; $n = 0; for ($i = 0; $i < 16; $i++) { $x = hexdec($a[$i]) ^ hexdec($b[$i]); $n += substr_count(decbin($x), '1'); } return $n; }
/* the poster first (JJ, December 27): the film's own poster on Bunny, or a picture of the same shot, opens the grid, never last beside the player;
   a picture named ...--affiche-... or ...--poster-... (the poster of the film or of the exhibition) comes before it */
function poster_marks(&$w) {
  global $CFG, $LOOKS, $NEWLOOKS, $SYM_ALL;
  $dir = $CFG['img'] . '/' . ($w['dir'] ?? ''); $g = trim(explode('|', (string)($w['films'][0] ?? ''))[0]); $pl = $w['plocal'][$g] ?? ''; $ph = '';
  if ($pl && is_file($pf = $CFG['img'] . '/_t/posters/' . $pl . '.jpg')) { $k = 'pz:' . $pl; if (!isset($LOOKS[$k]) && (!empty($SYM_ALL) || budget())) { $LOOKS[$k] = zvec($pf); $NEWLOOKS++; } $ph = $LOOKS[$k] ?? ''; }
  foreach ($w['pictures'] as &$p) { if (preg_match('/--(affiche|poster)\b|[-_](affiche|poster)[-_]?\d*[abc]?\.\w+$/i', $p['file'] ?? '')) { $p['aff'] = 1; $p['s'] = 1; if (empty($p['p'])) $p['p'] = 1; continue; }   /* a poster: first, starred, large */
    if ($ph === '' || isset($p['cuts'])) continue; $f = $dir . $p['file']; if (!is_file($f)) continue; $k = 'zv:' . $p['file'] . '@' . filemtime($f);
    if (!isset($LOOKS[$k]) && (!empty($SYM_ALL) || budget())) { $LOOKS[$k] = zvec($f); $NEWLOOKS++; }
    if (isset($LOOKS[$k]) && $LOOKS[$k] !== '' && zdist($LOOKS[$k], $ph) < .5) $p['poster'] = 1; }
  unset($p);
}
function looks($f) {
  $src = img_open($f); if (!$src) return null;
  $W = 64; $H = max(4, (int)round(imagesy($src) * $W / imagesx($src)));
  $im = imagecreatetruecolor($W, $H); imagecopyresampled($im, $src, 0, 0, 0, 0, $W, $H, imagesx($src), imagesy($src));
  $L = []; $edge = []; $sum = 0;
  for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) {
    $c = imagecolorat($im, $x, $y); $l = (($c >> 16 & 255) * .3 + ($c >> 8 & 255) * .59 + ($c & 255) * .11) / 255;
    $L[$y][$x] = $l; $sum += $l;
    if ($x < 2 || $y < 2 || $x >= $W - 2 || $y >= $H - 2) $edge[] = $l;
  }
 
  sort($edge); $bg = $edge[intdiv(count($edge), 2)];
  $S = []; $max = 0;
  for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) {
    $g = abs($L[$y][min($W - 1, $x + 1)] - $L[$y][max(0, $x - 1)]) + abs($L[min($H - 1, $y + 1)][$x] - $L[max(0, $y - 1)][$x]);
    $s = abs($L[$y][$x] - $bg) + .5 * $g; $S[$y][$x] = $s; if ($s > $max) $max = $s;
  }
  $wx = $wy = $wt = 0; $on = 0; $x0 = $W; $y0 = $H; $x1 = $y1 = 0;
  for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) {
    $w = $S[$y][$x] ** 2; $wx += $w * ($x + .5); $wy += $w * ($y + .5); $wt += $w;
    if ($max > 0 && $S[$y][$x] > .35 * $max) { $on++; $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x + 1); $y1 = max($y1, $y + 1); }
  }
  $l = round($sum / ($W * $H), 3);
  if ($wt <= 0 || !$on) return ['fx' => .5, 'fy' => .5, 'box' => [0, 0, 1, 1], 'fill' => 1, 'l' => $l];
  return ['fx' => round($wx / $wt / $W, 3), 'fy' => round($wy / $wt / $H, 3),                       /* the centre of the subject */
          'box' => [round($x0 / $W, 3), round($y0 / $H, 3), round($x1 / $W, 3), round($y1 / $H, 3)],  /* the frame around it */
          'fill' => round($on / ($W * $H), 3), 'l' => $l];
}
$LOOKS = @json_decode(@file_get_contents($CACHE . '/looks.json'), true) ?: []; $NEWLOOKS = 0;
register_shutdown_function(function () { global $LOOKS, $NEWLOOKS, $CACHE; if ($NEWLOOKS) @file_put_contents($CACHE . '/looks.json', json_encode($LOOKS)); });
/* $ext: 'img' for the pictures (JPG, PNG or WebP), 'mp4' for the clips */
/* twice the same picture of the grid, byte for byte, under two numbers (JJ, 28/12): one stays (one marked a, b, c first, else the
   lowest number), the others are put aside in img/_trash/<work>/, never erased */
function dedupe($dir, $aside, $name) {
  $re = '/^(?:[1-3]-)?(?:jean-julien-pous--?)?' . preg_quote($name, '/') . '(?:--|-)[abc]?(\d+)([abc]?)\.(?:jpe?g|png|webp)$/i'; $by = [];
  foreach (scandir($dir) ?: [] as $b) if (preg_match($re, $b, $m) && is_file("$dir/$b")) $by[filesize("$dir/$b") - (tm_read("$dir/$b")[1] ?? 0)][] = [$m[2] === '' ? 1 : 0, (int)$m[1], $b];
  foreach ($by as $group) { if (count($group) < 2) continue; sort($group); $seen = [];
    foreach ($group as [, , $b]) { $c = @file_get_contents("$dir/$b"); if ($c === false) continue; $h = md5(tm_strip($c)); if (!isset($seen[$h])) { $seen[$h] = 1; continue; }
      if (!is_dir($aside)) @mkdir($aside, 0755, true); @rename("$dir/$b", "$aside/" . date('Ymd-His') . "-$b"); } } }
/* a picture of a photo series (tag "photo", or an older …--photo-1.jpg): not from the film, so it has no moment and comes before the film's pictures (JJ, 28/12) */
if (!function_exists('is_photo')) { function is_photo($f) { return (bool)preg_match('/--photos?(?:-?\d+[abc]?(?:--[a-z-]+)?)?\.\w+$/i', $f); } }
function pictures($name, $exclude, $ext, $names = []) {
  global $CFG, $ratios, $LOOKS, $NEWLOOKS;
  $out = []; $seen = [];
  if (!$name) return $out;
  $dir = imgdir($name); $q = preg_quote($name, '/'); $img = $ext === 'img'; $re = $img ? '(' . PICEXT . ')' : '(mp4)';
  if ($img && $dir !== '') dedupe($CFG['img'] . '/' . $dir, $CFG['img'] . '/_trash/' . $name, $name);
  /* only the files of the work's folder itself: a folder put inside it is never read (glob does not go down into it, and is_file leaves out a folder whose name looks like a picture) */
  $files = array_filter(glob($CFG['img'] . "/" . $dir . ($dir !== '' ? '*.*' : "*$name-*.*")) ?: [], 'is_file');   /* in the work's own folder, every file, whatever its name (27/12) */ $loose = 0;
  usort($files, fn($x, $y) => filemtime($y) <=> filemtime($x));   /* the newest first: of two files with the same number (a JPG and a PNG), the newer one stays */
  foreach ($files as $f) { if (($pm = @fileperms($f)) !== false && !($pm & 0004)) @chmod($f, 0644);   /* sent by FTP without the right to be read: refused to every visitor (403) */
    $b = basename($f); if (in_array($b, $names, true)) continue;
    $whole = $b; [$b, $tag_, $kind_] = pic_tag($b); if ($kind_ === 'making' || $kind_ === 'space') continue;   /* read without its tag */
    if ($img && preg_match('/^(?:jean-julien-pous--?)?' . $q . '--(?:affiche|poster)-?\d*[abc]?\.' . $re . '$/i', $b)) $b_ = $b; else $b_ = '';
    if ($img && $b_ === '' && preg_match('/^(?:jean-julien-pous--?)?' . $q . '--photo-?(\d+)([abc])?\.' . $re . '$/i', $b, $mp)) { $m = [0, '', '', (string)(100 + (int)$mp[1]), $mp[2] ?? '']; $b_ = '+'; }   /* JJ's photographs of the work (…--photo-1a.jpg): in the grid after the pictures of the film */   /* JJ's own poster of the film (…--poster-1.jpg): a picture of the grid, number 0, before all the others */
    if ($b_ === '+') {} elseif ($b_ !== '') $m = [0, '', '', '0', '']; elseif (!preg_match('/^(?:([1-3])-)?(?:jean-julien-pous--?)?' . $q . '(?:--|-)([ABCabc])?(\d+)([abcABC])?\.' . $re . '$/i', $b, $m)) {
      if ($dir === '' || !preg_match('/\.' . $re . '$/i', $b) || preg_match('/(?:^|[-_ ])(space|view|making)(?:[-_ ]|\d)/i', $b) || $b[0] === '.') continue;   /* installation views and making-of keep their own place */
      $m = [0, '', '', '0', '']; $nn = preg_match_all('/\d+/', preg_replace('/\.\w+$/', '', $b), $dg) ? (int)end($dg[0]) : 0; $loose++;
      $m[3] = $nn > 0 && $nn < 100 ? (string)($nn + 0.5) : (string)(200 + $loose); }   /* any other name: just after the picture of the same number (6q after 6), or at the end */   /* installation views and making-of are apart */
    $n = strpos((string)$m[3], '.') !== false ? (float)$m[3] : (int)$m[3];
    $l = ($m[4] ?? '') !== '' ? $m[4] : $m[2];                                   /* 1a, and the earlier A1 */
    $m[1] = $l !== '' ? (string)(stripos('abc', $l) + 1) : $m[1];
    if (in_array($n, $exclude)) continue;
    if (isset($seen[(string)$n])) continue; $seen[(string)$n] = 1;
    $b = $whole; $item = ['n' => $n, 'file' => $b, 'p' => (int)$m[1]];
    if ($img) {
      $key = $b . '@' . filemtime($f);
      if (!isset($ratios[$key]) || !isset($ratios['px:' . $key]) || !isset($ratios['a:' . $key])) { $s = @getimagesize($f); $ratios[$key] = $s ? round($s[0] / $s[1], 3) : 1.778; $ratios['px:' . $key] = $s ? (int)$s[0] : 0; $ratios['a:' . $key] = alpha_of($f) ? 1 : 0; }
      $item['r'] = $ratios[$key];
      if ($ratios['px:' . $key]) $item['px'] = $ratios['px:' . $key];   /* its width in pixels: the site never shows it larger */
      if ($ratios['a:' . $key]) $item['a'] = 1;                          /* it has transparency: its sizes are PNG, not JPG */
      $item['sizes'] = sizes($f, $dir . $b, !empty($item['a']));
      if (($item['px'] ?? 0) > 2600) { if (!$item['sizes']) continue; $item['px'] = max($item['sizes']); $item['nb'] = 1; }   /* a very large original is never sent to a visitor: its largest size stands for it, and until its sizes are made it is not shown */
      if (!isset($LOOKS[$key]) && budget() && function_exists('imagecreatefromstring')) { $LOOKS[$key] = looks($f); $NEWLOOKS++; }   /* a few at a time, so that no visit waits long */
      if (!empty($LOOKS[$key])) { $k = $LOOKS[$key]; $item['f'] = $k['box']; $item['fill'] = $k['fill']; $item['l'] = $k['l']; }
    }
    if ($img && is_photo($b)) $item['ph'] = 1;
    elseif ($img && ($tm_ = tm_read($f))) { $item['t'] = $tm_[2]; $item['g'] = $tm_[3]; }
    $out[] = $item;
  }
  usort($out, fn($a, $b) => $a['n'] <=> $b['n']);
  if ($img) { splits($out, $CFG['img'] . '/' . $dir); sym_pass($out, $CFG['img'] . '/' . $dir, $name); }
  return $out;
}

/* the pictures taken from the films follow the films (the first film, then the next, each in its time). Only they move, among their own places:
   the others (no known moment, photographs) stay where their number puts them. 'o' is the place in the order; 'n' stays the name of the picture */
function film_order(&$w) {
  $films = []; foreach ((array)($w['films'] ?? []) as $i => $f) { $g = preg_replace('/^\(hidden\)\s*/i', '', trim((string)$f)); $films[trim(explode('|', $g)[0])] = $i; }
  $slots = []; $timed = [];
  foreach ($w['pictures'] as $i => $p) { if (isset($p['g'], $films[$p['g']])) { $slots[] = $i; $timed[] = [$films[$p['g']], $p['t'], $i]; } unset($w['pictures'][$i]['g']); }
  foreach ($w['pictures'] as $i => $p) if (!empty($p['ph'])) { $w['pictures'][$i]['o'] = $p['n'] - 100000; unset($w['pictures'][$i]['ph']); }   /* a photo series: before the film's pictures, in its own numbers */
  sort($timed);
  foreach ($timed as $k => [, , $i]) if ($i !== $slots[$k]) $w['pictures'][$i]['o'] = $w['pictures'][$slots[$k]]['n'];
}

/* split screens: some pictures are two or three screens side by side (Winter Time). The site must never crop across the line
   between two screens, so it looks for these lines: among the pictures of a work that have the same wide size (three at least),
   a column where the picture jumps from one image to another on almost every row, at the same place in all of them.
   The places found (fractions of the width) go in 'cuts'; they are kept in cache/seams.json. */
$SEAMS = @json_decode(@file_get_contents($CACHE . '/seams.json'), true) ?: []; $NEWSEAMS = false;
register_shutdown_function(function () { global $SEAMS, $NEWSEAMS, $CACHE; if ($NEWSEAMS) @file_put_contents($CACHE . '/seams.json', json_encode($SEAMS)); });
function splits(&$items, $dir) {
  global $SEAMS, $NEWSEAMS;
  if (!function_exists('imagecreatefromstring')) return;
  $groups = [];
  foreach ($items as $i => $it) { if (($it['r'] ?? 0) < 2.2) continue; $f = $dir . $it['file']; $z = @getimagesize($f); if (!$z) continue;
    $groups[$z[0] . 'x' . $z[1]][] = $i; }
  foreach ($groups as $size => $idx) {
    if (count($idx) < 3) continue;
    $z_ = explode('x', $size); if (abs($z_[0] / max(1, $z_[1]) - 3) < .03) { foreach ($idx as $i) $items[$i]['cuts'] = [.3333, .6667]; continue; }   /* three square screens (Afterimage): they meet at the thirds */
    $key = 'v2' . md5(implode('|', array_map(fn($i) => $items[$i]['file'] . '@' . filemtime($dir . $items[$i]['file']), $idx)));
    if (!isset($SEAMS[$key])) { $SEAMS[$key] = seams(array_map(fn($i) => $dir . $items[$i]['file'], $idx)); $NEWSEAMS = true; }
    if ($SEAMS[$key]) foreach ($idx as $i) $items[$i]['cuts'] = $SEAMS[$key];
  }
}
function seams($files) {
  $W = 500; $tot = array_fill(0, $W - 1, 0.0); $n = 0; $each = [];
  foreach ($files as $f) {
    $src = img_open($f); if (!$src) continue;
    $H = max(8, (int)round(imagesy($src) * $W / imagesx($src)));
    $im = imagecreatetruecolor($W, $H); imagecopyresampled($im, $src, 0, 0, 0, 0, $W, $H, imagesx($src), imagesy($src));
    $g = []; $hist = array_fill(0, 256, 0);
    for ($y = 0; $y < $H; $y++) { $prev = null;
      for ($x = 0; $x < $W; $x++) { $c = imagecolorat($im, $x, $y); $l = (($c >> 16 & 255) * 3 + ($c >> 8 & 255) * 6 + ($c & 255)) / 10;
        if ($prev !== null) { $d = abs($l - $prev); $g[$y][$x - 1] = $d; $hist[min(255, (int)$d)]++; } $prev = $l; } }
   
    $half = $H * ($W - 1) / 2; $acc = 0; $med = 0; for ($k = 0; $k < 256; $k++) { $acc += $hist[$k]; if ($acc >= $half) { $med = $k; break; } }
    $one = []; for ($x = 0; $x < $W - 1; $x++) { $s = 0;
      for ($y = 0; $y < $H; $y++) { $nb = max($x > 0 ? $g[$y][$x - 1] : 0, $x < $W - 2 ? $g[$y][$x + 1] : 0); $s += max(0, $g[$y][$x] - $nb); }   /* a step that stands out against its neighbours */
      $one[$x] = $s / $H / ($med + 1); $tot[$x] += $one[$x]; }
    $each[] = $one; $n++;
  }
  if (!$n) return [];
  foreach ($tot as &$v) $v /= $n; unset($v);
  $sorted = $tot; sort($sorted); $med = $sorted[intdiv(count($sorted), 2)];
  $cand = [];
  for ($x = (int)($W * .1); $x < (int)($W * .9); $x++) {
    $v = $tot[$x]; if ($v < 1.8 || $v < 5 * $med) continue;
    $loc = true; for ($k = max(0, $x - 6); $k <= min($W - 2, $x + 6); $k++) if ($tot[$k] > $v) { $loc = false; break; }
    /* the line must be seen in most of the pictures one by one: a single one with a hard edge (a brush, a post) is not two screens (Breath, Song of the Stones) */
    if ($loc) { $votes = 0; foreach ($each as $one) if (max($one[$x - 1], $one[$x], $one[$x + 1]) >= 1.8) $votes++; if ($votes >= .6 * $n) $cand[] = [$x, $v]; }
  }
  usort($cand, fn($a, $b) => $b[1] <=> $a[1]);
  $cuts = [];
  foreach ($cand as [$x, $v]) { $f = round(($x + 1) / $W, 4); foreach ($cuts as $c) if (abs($c - $f) < .15) continue 2; $cuts[] = $f; if (count($cuts) >= 3) break; }
  sort($cuts); return $cuts;
}

register_shutdown_function(function () { global $POSTERS, $NEWPOSTERS, $CACHE; if ($NEWPOSTERS) @file_put_contents($CACHE . '/posters.json', json_encode($POSTERS)); });
/* 4. everything together */
$data = ['site' => [], 'works' => []];
$NAMES = [];                                            /* Latin name = 한글 */
foreach (@file($src . '/_site/names.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
  if (strpos($l, '=') === false) continue; [$a, $b] = array_map('trim', explode('=', $l, 2)); if ($a !== '' && $b !== '') $NAMES[$a] = $b;
}
if (file_exists($src . '/_site/site.txt')) {
  $t = readtxt($src . '/_site/site.txt');
  $data['site'] = ['index' => plain($t, 'INDEX'), 'reelonly' => plain($t, 'REEL ONLY'), 'reeloff' => plain($t, 'REEL OFF'),   /* in the reel without the index; in the index without the reel */ 'commissions' => plain($t, 'COMMISSIONS'), 'contact' => array_map(
    fn($c) => strpos($c, '@') !== false && strpos($c, 'http') !== 0 && strpos($c, 'mail:') !== 0 ? 'mail:' . base64_encode(strrev($c)) : $c,   /* no address in clear in the page */
    plain($t, 'CONTACT'))];
  /* the address leaves mixed with a key drawn at each answer, so it is never twice the same and no usual decoder finds it (unmail in index.html) */
  $data['site']['contact'] = array_map(function ($c) { if (strpos($c, 'mail:') !== 0) return $c; $m = (string)base64_decode(substr($c, 5)); $k = random_bytes(8); $o = '';
    for ($i = 0; $i < strlen($m); $i++) $o .= chr((ord($m[$i]) ^ ord($k[$i % 8]) ^ ($i * 37 + 11)) & 255); return 'm~' . bin2hex($k . $o); }, $data['site']['contact']);
  /* IMPORTANCE: one line per work, "slug stars", 0 to 3 stars (3: the works of this year, which open the reel; 0: rare in the reel, not hidden); set in the CMS list */
  $data['site']['importance'] = [];
  foreach (plain($t, 'IMPORTANCE') as $l) if (preg_match('/^([a-z0-9-]+)\s+([0-3])$/', trim($l), $m)) $data['site']['importance'][$m[1]] = (int)$m[2];
  /* REEL SECONDS: how long each passage of the reel plays, the same for all (10 when not set), set in the CMS */
  $data['site']['passlen'] = max(3, min(30, (int)(plain($t, 'REEL SECONDS')[0] ?? 0) ?: 10));
  $data['site']['passoff'] = trim(plain($t, 'REEL PASSAGES')[0] ?? '') === 'clips';   /* REEL PASSAGES clips: the reel plays the old 5-second clips (a switch in the CMS) */
  foreach (['FR' => 'fr', 'EN' => 'en', 'KR' => 'kr'] as $L => $l) { $data['site']["about-$l"] = implode("\n\n", $t['ABOUT'][$L] ?? []); $data['site']["abouttitle-$l"] = trim(implode(' ', $t['ABOUT TITLE'][$L] ?? [])); }
  /* COLLABORATORS: one line each, "Name | address"; on the Korean page the name as names.txt writes it in 한글 */
  $data['site']['collab'] = [];
  foreach (plain($t, 'COLLABORATORS') as $l) { [$n, $u] = array_map('trim', explode('|', $l, 2) + [1 => '']);
    if ($n !== '') $data['site']['collab'][] = ['n' => $n, 'kr' => $NAMES[$n] ?? $n, 'u' => preg_match('~^https://~', $u) ? $u : '']; }
}
/* the CV, content/_site/cv.txt: FR, EN, KR on a line alone, then the first line says who; a line without | is a part
   (Installations, Awards…), a line with | is a row: year | work | place */
if (isset($_GET['portfolio']) && file_exists($src . '/_site/cv.txt')) {   /* only for the portfolio (?portfolio): the pages do not need it */
  $lang = null; $cv = [];
  foreach (preg_split('/\r\n|\n|\r/', file_get_contents($src . '/_site/cv.txt')) as $l) { $l = trim($l); if ($l === '') continue;
    if (preg_match('/^(FR|EN|KR)$/', $l)) { $lang = strtolower($l); $cv[$lang] = ['intro' => '', 'parts' => []]; continue; }
    if (!$lang) continue;
    if ($cv[$lang]['intro'] === '') { $cv[$lang]['intro'] = $l; continue; }
    if (strpos($l, '|') === false) { $cv[$lang]['parts'][] = ['title' => $l, 'rows' => []]; continue; }
    if (!$cv[$lang]['parts']) $cv[$lang]['parts'][] = ['title' => '', 'rows' => []];
    $cv[$lang]['parts'][count($cv[$lang]['parts']) - 1]['rows'][] = array_map('trim', explode('|', $l)); }
  foreach ($cv as $l => $c) $data['site']["cv-$l"] = $c;
}
/* the short addresses of the portfolio and the CV in PDF */
foreach (['portfolio', 'cv'] as $k) foreach (['fr', 'en', 'kr'] as $l)   /* short addresses, served by index.php (see there): portfolio/, portfolio/fr/... */
  $data['site']['pdf']["$k-$l"] = $k . '/' . ($l === 'en' ? '' : "$l/");
$data['site']['webp'] = $WEBP;                          /* the sizes of the pictures exist in WebP too */
/* the still of a clip (made in the CMS, img/_t/clips/): its address under img/, when it is newer than the clip */
function clip_frame($dir, $file) { global $CFG; $rel = '_t/clips/' . $dir . preg_replace('/\.mp4$/i', '.jpg', $file); $m = (int)@filemtime($CFG['img'] . '/' . $rel);
  return $m && $m >= (int)@filemtime($CFG['img'] . '/' . $dir . $file) ? $rel . '?v=' . $m : ''; }
$SQ = [];   /* the square crops chosen in the CMS (content/_site/squares.txt: work | number | x | y) */
foreach (@file($src . '/_site/squares.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) { $c = array_map('trim', explode('|', $l)); if (count($c) === 4) $SQ[$c[0]][is_numeric($c[1]) ? (int)$c[1] : $c[1]] = [(float)$c[2], (float)$c[3]]; }
/* the works, with everything read from their pictures, are kept in cache/works.ser: a visit takes them from there and never reads the
   pictures itself. They are built again outside visits (index.php?refresh, prepare.php, content.php), and at once for JJ signed in to the CMS.
   When a text or a folder of pictures has changed, the visit gets the copy: the CMS builds the new one. The reel is still drawn at each visit */
function works_sig() { global $CFG, $src; $o = [];
  foreach (array_merge(glob($src . '/*/*.txt') ?: [], [$CFG['img']], glob($CFG['img'] . '/*', GLOB_ONLYDIR) ?: [], glob($CFG['img'] . '/_t/clips/*', GLOB_ONLYDIR) ?: []) as $f) $o[] = $f . ':' . (int)@filemtime($f);
  return md5(implode('|', $o)); }
$WF = $CACHE . '/works.ser'; $CODE = md5_file(__FILE__); $kept = false;
if (!empty($DEFER_NET) && !(function_exists('cms_signed') && cms_signed())) {
  $k = @unserialize((string)@file_get_contents($WF), ['allowed_classes' => false]);
  if (is_array($k) && ($k['code'] ?? '') === $CODE && !empty($k['works'])) {
    $data['works'] = $k['works']; $kept = true;
    if (!empty($k['pending'])) $PENDING = ($PENDING ?? 0) + $k['pending'];
  }
}
if (!$kept) {
$sig_ = works_sig(); $before_ = $PENDING ?? 0;
foreach (glob($src . '/*/work.txt') ?: [] as $file) {
  $slug = basename(dirname($file));
  $w = work($file);
  $w['pictures'] = pictures($w['images'], $w['exclude'], 'img', $w['hidef']);
  foreach ($w['pictures'] as &$pic) if (in_array($pic['n'], $w['star']) || in_array($pic['file'], $w['starf'], true)) $pic['s'] = 1; unset($pic);
  /* two states only (JJ, 28/12): ordinary, or full width = the star. The former marks a and b are stars too */
  foreach ($w['pictures'] as &$pic) if (!empty($pic['s']) || in_array($pic['p'], [1, 2], true)) { $pic['s'] = 1; $pic['p'] = 1; } unset($pic);
  unset($w['star']);
  foreach ($w['pictures'] as &$pic) if (isset($SQ[$slug][$pic['n']])) $pic['sq'] = $SQ[$slug][$pic['n']]; unset($pic);
  $w['dir'] = imgdir($w['images']);
  poster_marks($w);
  film_order($w);
  $w['clips'] = pictures($w['images'], $w['exclude'], 'mp4', $w['hidef']);
  foreach ($w['clips'] as &$c_) if (is_array($c_) && !empty($c_['file']) && ($s_ = clip_frame($w['dir'], $c_['file'])) !== '') $c_['frame'] = $s_; unset($c_);
  /* installation views: -space-NN.jpg (or -view-NN.jpg), full width after the description.
     making-of: -making-NN.jpg and -making-NN.mp4 (short clips), after the film, in number order. */
  foreach (['installation' => ['{space,view}', 'jpg'], 'making' => ['making', '{jpg,jpeg,png,webp,mp4,JPG,JPEG,PNG}']] as $k => [$tag, $ext]) {
    $w[$k] = [];
    $own = imgdir($w['images']) !== '';   /* in the work's own folder, any name that ends in -space-1.jpg (or .png, .webp) counts, whatever comes before */
    foreach (glob($CFG['img'] . "/" . imgdir($w['images']) . ($own ? '' : "*{$w['images']}") . "*$tag*." . ($k === 'installation' ? '{jpg,jpeg,png,webp,JPG,JPEG,PNG}' : $ext), GLOB_BRACE) ?: [] as $f) { if (!is_file($f) || in_array(basename($f), $w['hidef'], true)) continue;   /* never a folder */ if ($k === 'installation' && empty($DEFER_NET) && preg_match('/\.png$/i', $f)) $f = png_to_jpg($f); if (($pm = @fileperms($f)) !== false && !($pm & 0004)) @chmod($f, 0644);
      [, $tg_, $kd_] = pic_tag(basename($f));
      if ($tg_ !== '') { if ($kd_ !== ($k === 'making' ? 'making' : 'space')) continue; }
      elseif (!preg_match('/^(?:jean-julien-pous--?)?' . preg_quote($w['images'], '/') . '(?:--|-)(space|view|making)(?:--|-)[ABCabc]?\d+[abcABC]?\.\w+$/', basename($f))
        && !($own && preg_match('/^[\w.\-]{0,120}(?:--|-|_)(space|view|making)(?:--|-|_)?[ABCabc]?\d+[abcABC]?\.(jpe?g|png|webp|mp4)$/i', basename($f)))) continue;
      $e = ['file' => basename($f)];
      if (preg_match('/\.(jpe?g|png|webp)$/i', $f)) {
        $key = basename($f) . '@' . filemtime($f);
        if (!isset($ratios[$key])) { $z = @getimagesize($f); $ratios[$key] = $z ? round($z[0] / $z[1], 3) : 1.5; }
        $e['r'] = $ratios[$key]; if ($z_ = @getimagesize($f)) $e['w'] = $z_[0];   /* its own width: never shown larger */
        if (alpha_of($f)) $e['a'] = 1; $e['sizes'] = sizes($f, $w['dir'] . basename($f), !empty($e['a']));   /* lighter copies for the page; the file itself only when the picture is opened */
      }
      if ($k === 'making' && isset($SQ[$slug][$e['file']])) $e['sq'] = $SQ[$slug][$e['file']];
      elseif (($s_ = clip_frame($w['dir'], $e['file'])) !== '') $e['frame'] = $s_;
      $w[$k][] = $e;
    }
    usort($w[$k], fn($x, $y) => (in_array($y['file'], $w['starf'], true) <=> in_array($x['file'], $w['starf'], true)) ?: (int)preg_replace('/^.*?(\d+)[a-cA-C]?\.\w+$/', '$1', pic_tag($x['file'])[0]) <=> (int)preg_replace('/^.*?(\d+)[a-cA-C]?\.\w+$/', '$1', pic_tag($y['file'])[0]));
  }
  unset($w['hidef'], $w['starf']); $w['slug'] = $slug;
  $data['works'][$slug] = $w;
}
file_put_contents($CACHE . '/ratios.json', json_encode($ratios));
put_whole($WF, serialize(['code' => $CODE, 'sig' => $sig_, 't' => time(), 'pending' => ($PENDING ?? 0) - $before_, 'works' => $data['works']]));
}

if (!isset($_GET['portfolio'])) $data['works'] = array_filter($data['works'], fn($w) => empty($w['offline']));

/* a row of the CV tied to a work (cv.txt: "@folder" for its title, "=" for its year or its place) takes them from the work */
foreach (['fr', 'en', 'kr'] as $l) if (isset($data['site']["cv-$l"])) foreach ($data['site']["cv-$l"]['parts'] as $i => $p) foreach ($p['rows'] as $j => $r) {
  if (!preg_match('/^@([a-z0-9-]+)(.*)$/u', $r[1] ?? '', $m)) continue;
  $w = $data['works'][$m[1]] ?? [];
  $r[1] = (($w["title-$l"] ?? '') ?: ($w['title-en'] ?? '') ?: $m[1]) . $m[2];
  if (($r[0] ?? '') === '=') $r[0] = preg_match('/\b(19|20)\d\d\b/', (string)(($w['subtitle-full-en'] ?? '') ?: ($w['subtitle-en'] ?? '')), $y) ? $y[0] : '';
  if (($r[2] ?? '') === '=') $r[2] = (string)($w["place-$l"] ?? '');
  $data['site']["cv-$l"]['parts'][$i]['rows'][$j] = $r;
}

/* the portfolio, content/_site/portfolio.txt, drawn by folio.js (CMS tab Portfolio, PDFs made by GitHub).
   First INTRO, ABOUT, ABOUT 2, QUOTE (the cover and the second page). Then WORK <folder> starts a page
   (WORK a + b + c: one page for three works, each then under PART <folder>); under it TITLE, INFO, TEXT
   with FR / EN / KR lines as in work.txt, VIEW (the line of the link), IMAGE <number> (else the first picture) and WIDE <number> (a second page,
   the picture alone). RESEARCH starts a page of research: TITLE, TEXT, NOTES, PICTURE (files of img/portfolio/).
   SOURCE, under a page or a part: the exact picture of that page in JJ's own decks, one per line
   (file of content/_site/portfolio/ | place on the page in % | crop in %), kept for the decks made later. */
function portfolio($file) {
  $front = []; $pages = []; $cur = &$front; $key = null; $lang = null;
  $heads = ['TITLE', 'INFO', 'TEXT', 'VIEW', 'IMAGE', 'WIDE', 'INTRO', 'ABOUT', 'ABOUT 2', 'QUOTE', 'NOTES', 'PICTURE', 'SOURCE'];
  foreach (preg_split('/\r\n|\n|\r/', file_get_contents($file)) as $l) { $l = trim($l); if ($l === '') continue;
    $res = preg_match('/^RESEARCH(?:\s+([a-z0-9-]+))?$/', $l, $r);
    if ($res || preg_match('/^WORK\s+(.+)$/', $l, $m)) {
      unset($cur); $pages[] = $res ? ['kind' => 'research', 'works' => isset($r[1]) ? [$r[1]] : [], 'parts' => []] : ['works' => array_map('trim', explode('+', $m[1])), 'parts' => []];
      $cur = &$pages[count($pages) - 1]; $key = null; continue; }
    if (preg_match('/^PART\s+(\S+)$/', $l, $m) && isset($cur['parts'])) { $cur['parts'][] = ['slug' => $m[1]]; $key = null; continue; }
    if (in_array($l, $heads, true)) { $key = str_replace(' ', '', strtolower($l)); $lang = null; continue; }
    if ($key === null) continue;
    if (!empty($cur['parts'])) $at = &$cur['parts'][count($cur['parts']) - 1]; else $at = &$cur;
    if ($key === 'image' || $key === 'wide') $at[$key] = (int)$l;
    elseif ($key === 'picture') $at['pictures'][] = 'img/portfolio/' . basename($l);
    elseif ($key === 'source') $at['source'][] = $l;
    else { if (preg_match('/^(FR|EN|KR)\s+(.*)$/u', $l, $m)) { $lang = strtolower($m[1]); $l = trim($m[2]); } if ($lang) $at[$key][$lang][] = $l; }
    unset($at);
  }
  unset($cur);
  return ['front' => $front, 'pages' => $pages];
}
/* the picture of a work for the portfolio: the size 2400 of picture n (or the first), else the poster of its film; with its ratio */
function pfimage($slug, $n = 0) {
  global $data;
  $w = $data['works'][$slug] ?? null; if (!$w) return null;
  foreach ($w['pictures'] as $p) if (!$n || $p['n'] === $n) {
    $s = $p['sizes'] ?? []; $px = in_array(2400, $s) ? 2400 : ($s ? max($s) : 0);
    return ['src' => $px ? "img/_t/$px/" . $w['dir'] . preg_replace('/\.\w+$/', '', $p['file']) . (empty($p['a']) ? '.jpg' : '.png') : 'img/' . $w['dir'] . $p['file'], 'r' => $p['r']];
  }
  foreach ($w['plocal'] ?? [] as $stem) return ['src' => "img/_t/posters/$stem.jpg", 'r' => 1.778];
  return null;
}
/* every selected work is in the portfolio: one without its page in portfolio.txt gets one, made from its own texts, placed by year */
function portfolio_complete($pages, $add = []) {
  global $data;
  $have = []; foreach ($pages as $pg) { foreach ($pg['works'] ?? [] as $s) $have[$s] = 1; foreach ($pg['parts'] ?? [] as $pt) $have[$pt['slug']] = 1; }
  $year = fn($s) => preg_match('/\b(19|20)\d\d\b/', (string)($data['works'][$s]['subtitle-full-en'] ?? $data['works'][$s]['subtitle-en'] ?? ''), $m) ? (int)$m[0] : 0;
  $plain = fn($t) => trim(str_replace(['**', '*'], '', preg_replace('/\[([^\]]+)\]\((?:https?:\/\/|mailto:)[^\s)]+\)/u', '$1', (string)$t)));
  foreach (array_merge($data['site']['index'] ?? [], $add) as $s) { $w = $data['works'][$s] ?? null; if (!$w || isset($have[$s])) continue; $have[$s] = 1;
    $pg = ['works' => [$s], 'parts' => [], 'title' => [], 'info' => [], 'text' => []]; $y = $year($s);
    foreach (['fr', 'en', 'kr'] as $l) {
      $t = $plain($w["title-$l"] ?? $w['title'] ?? $s); if ($l === 'kr' && !empty($w['title-en']) && $w['title-en'] !== $t) $t .= ' ' . $w['title-en'];
      $pg['title'][$l] = [$t . ($y ? " ($y)" : '')];
      $sub = trim(preg_replace('/(\s*·\s*)?\b(19|20)\d\d\b/u', '', (string)($w["subtitle-$l"] ?? '')), " ·");
      $pg['info'][$l] = array_values(array_filter([str_replace(' · ', ', ', $sub), $plain($w["place-$l"] ?? '')]));
      $pg['text'][$l] = array_values(array_filter(array_map($plain, preg_split('/\r\n|\n|\r/', (string)($w["text-$l"] ?? ''))))); }
    $at = count($pages);
    foreach ($pages as $i => $q) { $first = $q['works'][0] ?? null; if (($q['kind'] ?? '') === 'research' || ($first && $year($first) > $y)) { $at = $i; break; } }
    array_splice($pages, $at, 0, [$pg]);
  }
  return $pages;
}
if (isset($_GET['portfolio']) && file_exists($src . '/_site/portfolio.txt')) {
  $data['site']['portfolio'] = portfolio($src . '/_site/portfolio.txt');
  $folio = json_decode((string)@file_get_contents($src . '/_site/folio.txt'), true) ?: [];   /* what the CMS tab Portfolio changed: order, works added or off, texts, pictures */
  $data['site']['folio'] = $folio ?: new stdClass();
  $data['site']['portfolio']['pages'] = portfolio_complete($data['site']['portfolio']['pages'], (array)($folio['add'] ?? []));
  foreach ($data['site']['portfolio']['pages'] as &$pg) { if (empty($pg['works'])) continue;
    $pg['img'] = pfimage($pg['works'][0], $pg['image'] ?? 0);
    if (!empty($pg['wide'])) $pg['wideimg'] = pfimage($pg['works'][0], $pg['wide']);
    foreach ($pg['parts'] as &$pt) $pt['img'] = pfimage($pt['slug'], $pt['image'] ?? 0);
    unset($pt);
  }
  unset($pg);
  /* the exact pictures of JJ's decks (SOURCE), cut once as there (content/_site/portfolio/cut/), with their place on the page in % */
  $cut = function (&$at) { foreach ($at['source'] ?? [] as $l) if (preg_match('/^([\w.\-]+\.jpg)\s*\|.*?place x (-?[\d.]+) y (-?[\d.]+) largeur ([\d.]+) hauteur ([\d.]+)/u', $l, $m))
    $at['cut'][] = ['src' => 'https://raw.githubusercontent.com/jayjayjayp/s/main/content/_site/portfolio/cut/' . $m[1], 'x' => (float)$m[2], 'y' => (float)$m[3], 'w' => (float)$m[4], 'h' => (float)$m[5], 'alone' => strpos($l, 'page suivante') !== false]; };
  foreach ($data['site']['portfolio']['pages'] as &$pg) { $cut($pg); if (!empty($pg['parts'])) { foreach ($pg['parts'] as &$pt) $cut($pt); unset($pt); } }
  unset($pg);
}


/* 5. the reel: the clips on Bunny's storage, drawn anew at each visit.
   The list of clips is kept in cache/clips.json for a day; a read that fails is noted in cache/clips.fail (the CMS then warns);
   content.php?refresh=clips reads it again from Bunny (at most once a minute).
   The storage key is in config.php, which lives only on the server, never on GitHub. */
function clipList() {
  global $CACHE, $CONF;
  $f = $CACHE . '/clips.json'; $old = @json_decode(@file_get_contents($f), true);
  $want = isset($_GET['refresh']) && $_GET['refresh'] === 'clips' && (!$old || time() - ($old['t'] ?? 0) > 60);
  if ($old && !$want && time() - ($old['t'] ?? 0) < 86400) return $old['files'];
  if ($old && !empty($GLOBALS['DEFER_NET'])) { $GLOBALS['SYNC_DUE'] = true; return $old['files']; }   /* a visit never waits for Bunny */
  if (empty($CONF['bunny_storage_key'])) return $old['files'] ?? [];
  $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true,
    'header' => "AccessKey: {$CONF['bunny_storage_key']}\r\naccept: application/json\r\n"]]);
  $host = $CONF['bunny_storage_host'] ?? 'storage.bunnycdn.com'; $zone = $CONF['bunny_storage_zone'] ?? 'jjpous-clips';
  $list = @json_decode(@file_get_contents("https://$host/$zone/", false, $ctx), true);
  if (!is_array($list) || isset($list['HttpCode'])) { @touch($CACHE . '/clips.fail'); return $old['files'] ?? []; }   /* Bunny does not answer: the last list stays */
  $files = [];
  foreach ($list as $o) if (empty($o['IsDirectory']) && isset($o['ObjectName'])) $files[] = $o['ObjectName'];
  @file_put_contents($f, json_encode(['t' => time(), 'files' => $files], JSON_UNESCAPED_UNICODE)); @unlink($CACHE . '/clips.fail');
  return $files;
}
/* the names of the clips: <importance>-<section>-<ProjectName>-<Subtitle>-<n>.mp4, read as get_videos.php read them */
function clipTitle($str) {
  if (!mb_check_encoding($str, 'UTF-8')) $str = mb_convert_encoding($str, 'UTF-8', mb_detect_encoding($str) ?: 'ISO-8859-1');
  $str = preg_replace('/(?<!^)(\p{Lu})/u', ' $1', $str) ?? $str;
  $str = preg_replace('/,(\S)/', ', $1', $str) ?? $str;
  $low = ['de', 'et', 'le', 'la', 'les', 'un', 'une', 'du', 'des', 'en', 'pour', 'par', 'dans', "\u{00e0}", 'a'];
  $proper = ['Akamagaseki', 'Amagaseki', 'Seoul', 'Busan', 'Korea', 'National', 'Museum', 'History', 'Pierre'];
  $minor = ['a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'in', 'is', 'of', 'on', 'or', 'the', 'to', 'with', "l'", "d'", "n'", "s'", "c'", "j'", "m'", "t'", "qu'"];
  $ucf = fn($w) => mb_strtoupper(mb_substr($w, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($w, 1, null, 'UTF-8');
  $out = [];
  foreach (explode(',', $str) as $seg) {
    $seg = trim($seg);
    $fr = preg_match('/[\x{00e9}\x{00e8}\x{00e0}\x{00f9}\x{00e7}\x{00e2}\x{00ea}\x{00ee}\x{00f4}\x{00fb}\x{00eb}\x{00ef}\x{00fc}\x{00c2}\x{00ca}\x{00ce}\x{00d4}\x{00db}\x{00c0}]/u', $seg) || preg_match('/\b(de|et|la|le|du|en)\b/i', $seg);
    $words = explode(' ', mb_strtolower($seg, 'UTF-8')); $w2 = [];
    foreach ($words as $i => $w) {
      if ($fr) {
        $p = null; foreach ($proper as $n) if ($w === mb_strtolower($n, 'UTF-8')) { $p = $n; break; }
        $w2[] = $p ?? ($i === 0 ? $ucf($w) : $w);
      } else $w2[] = (in_array($w, $low) && $i !== 0) ? $w : (($i === 0 || !in_array($w, $minor)) ? $ucf($w) : $w);
    }
    $out[] = implode(' ', $w2);
  }
  $r = preg_replace('/\s+/', ' ', implode(', ', $out)) ?? '';
  $lc = mb_strtolower($r, 'UTF-8');
  if (mb_strpos($lc, 'nuit') !== false && (mb_strpos($lc, 'amagaseki') !== false || mb_strpos($lc, 'akamagaseki') !== false)) $r = "Une Nuit \u{00e0} Akamagaseki";
  if (mb_strpos($lc, 'contem plation') !== false) $r = str_ireplace('Contem Plation', 'Contemplation', $r);
  return preg_replace("/\s+'(\p{L})/u", "'$1", $r) ?? $r;
}
function clipSlug($str) {
  $str = iconv('UTF-8', 'ASCII//TRANSLIT', $str);
  $str = strtolower(preg_replace('/(?!^)[A-Z]/', '-$0', $str) ?? $str);
  $str = str_replace(["'", ','], '', $str);
  $str = preg_replace('/[^a-z0-9-]/', '', preg_replace('/[\s_]+/', '-', $str)) ?? $str;
  return trim(preg_replace('/-+/', '-', $str), '-');
}
/* the reel's order (JJ, 27/12): a 3-star work opens it and another is fourth, 2-star works second and third, then 2, 1 and 0 stars mixed freely
   (four 1, one 0), and a 2 closes it. Which works take these places changes at each visit. $first: the work that must open it, if already chosen */
function arrange($works, $star, $first = null) {
  $q = [[], [], [], []]; shuffle($works);
  foreach ($works as $s) if ($s !== $first) $q[max(0, min(3, (int)$star($s)))][] = $s;
  $mix = [1, 1, 1, 1, 0]; shuffle($mix);
  $slots = array_merge([3, 2, 2, 3], $mix, [2]);
  $near = [[0, 1, 2], [1, 0, 2], [2, 1, 0], [3, 2, 1, 0]]; $out = [];
  if ($first !== null) { $out[] = $first; array_shift($slots); }
  foreach ($slots as $want) foreach ($near[$want] as $k) if ($q[$k]) { $out[] = array_shift($q[$k]); break; }
  return array_slice(array_merge($out, $q[0], $q[1], $q[2], $q[3]), 0, 10);
}
function reel() {
  $keep = ['2030-1500'];                                   /* titles with a hyphen that must not be cut */
  $clips = [];
  foreach (clipList() as $file) {
    $map = []; $name = $file;
    foreach ($keep as $i => $t) if (strpos($name, $t) !== false) { $map["__T{$i}__"] = $t; $name = str_replace($t, "__T{$i}__", $name); }
    if (!preg_match('/^(\d)-([^-]+)-([^-]+)(?:-(.+))?-\d+\.mp4$/i', $name, $m)) continue;
    foreach ([2, 3, 4] as $g) if (isset($m[$g])) $m[$g] = strtr($m[$g], $map);
    $sub = isset($m[4]) ? preg_replace('/-\d+$/', '', $m[4]) : '';
    $clips[] = ['base_filename' => preg_replace('/\.mp4$/i', '', $file), 'importance' => (int)$m[1], 'section' => $m[2],
                'projectName' => clipTitle($m[3]), 'subtitle' => $sub ? clipTitle($sub) : '',
                'link' => 'https://jjpo.us/' . strtolower($m[2]) . '/' . clipSlug($m[3])];
  }
  $GLOBALS['ALLCLIPS'] = $clips;
  /* only the clips of the works of the index are drawn (not the commissions, not the works left out) */
  global $data;
  $norm = fn($x) => preg_replace('/[^a-z0-9]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', (string)$x)));
  $known = [];
  $inreel = array_diff(array_unique(array_merge($data['site']['index'] ?? [], $data['site']['reelonly'] ?? [])), $data['site']['reeloff'] ?? []);   /* the hidden works in the reel only are drawn too */
  foreach ($inreel as $slug) {
    $w = $data['works'][$slug] ?? null; if (!$w) continue;
    $known[$norm($slug)] = 1;
    foreach ($w['old'] ?? [] as $o) $known[$norm(basename(trim($o, '/')))] = 1;
    foreach (['title', 'title-en', 'title-fr'] as $k) if (!empty($w[$k])) $known[$norm($w[$k])] = 1;
  }
  if ($known) $clips = array_values(array_filter($clips, fn($c) => isset($known[$norm(basename($c['link']))]) || isset($known[$norm($c['projectName'])])));
  /* the draw: 10 different works, in the order of arrange().
     The stars come from the CMS (IMPORTANCE in site.txt); a work not set there takes the number of its clip name (0: 2 stars, 1: 1, 2 and 3: 0) */
  $slugOf = [];
  foreach ($inreel as $slug) { $w = $data['works'][$slug] ?? null; if (!$w) continue;
    foreach (array_merge([$slug], array_map(fn($o) => basename(trim($o, '/')), $w['old'] ?? []), array_filter([$w['title'] ?? '', $w['title-en'] ?? '', $w['title-fr'] ?? ''])) as $k) $slugOf[$norm($k)] = $slug; }
  $by = [];
  foreach ($clips as $c) { $s = $slugOf[$norm(basename($c['link']))] ?? $slugOf[$norm($c['projectName'])] ?? null; if ($s) $by[$s][] = $c; }
  $GLOBALS['CLIPBY'] = $by;   /* the clips only, for reelp() */
  $passonly = [];
  foreach ($inreel as $s) if (!isset($by[$s]) && !empty($data['site']['passages'][$s]) && !empty($data['works'][$s]))   /* no clip, but passages of its film: drawn by its stars like the others */
    { $by[$s] = [['base_filename' => '', 'importance' => 1, 'projectName' => (string)($data['works'][$s]['title'] ?? $s), 'subtitle' => '', 'link' => 'https://jjpo.us/installations/' . $s, 'passonly' => 1]]; $passonly[$s] = 1; }
  $stars = [];
  foreach ($by as $s => $list) $stars[$s] = $data['site']['importance'][$s] ?? [0 => 2, 1 => 1, 2 => 0, 3 => 0][min(array_map(fn($c) => $c['importance'], $list))] ?? 1;
  $order = arrange(array_keys($by), fn($s) => $stars[$s]);
  $out = []; foreach ($order as $s) $out[] = $by[$s][array_rand($by[$s])];   /* one of its clips */
  foreach ($out as $i => $c) if (!empty($c['passonly'])) {   /* and, for a browser that plays no passage (iPhone), a clip of a work with as many stars that is not in the reel */
    $me = $order[$i]; $free = array_values(array_filter(array_keys($by), fn($s) => !isset($passonly[$s]) && !in_array($s, $order, true) && $stars[$s] === $stars[$me]));
    if ($free) { $s = $free[array_rand($free)]; $order[] = $s; $out[$i]['alt'] = $by[$s][array_rand($by[$s])]; }
  }
  $GLOBALS['CLIPSTARS'] = $stars;
  return $out;
}
/* the passages of the films shown in the reel: content/_site/passages.txt, "work | start in seconds | length in seconds | film | noir" (film: its Bunny id,
   or empty for the work's first film), a line each, as many as wanted for a work; the reel plays them right in the film, no clip file */
/* the lines JJ chose to hide on the edges of a film (cms.php writes content/_site/trim.txt): film => [top, right, bottom, left, width, height] */
$TR_ = []; foreach (@file($src . '/_site/trim.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) { $c = array_map('trim', explode('|', $l)); if (count($c) === 7 && preg_match('/^[0-9a-f-]{36}$/', $c[0])) $TR_[$c[0]] = array_map('intval', array_slice($c, 1)); }
$data['site']['trim'] = (object)$TR_;
$data['site']['passages'] = [];
$PL = @file($src . '/_site/passages.txt', FILE_IGNORE_NEW_LINES) ?: [];
foreach ($PL as $l) { $l = trim($l); if ($l === '' || $l[0] === '#') continue; if (preg_match('/^(off|non|aucun)$/i', $l)) $PL = []; break; }
if (!empty($data['site']['passoff'])) $PL = [];
foreach ($PL as $l) {
  $p = array_map('trim', explode('|', $l)); if (count($p) < 2 || !preg_match('/^[a-z0-9-]+$/', $p[0]) || !is_numeric($p[1])) continue;
  $g = preg_match('/^[0-9a-f-]{36}$/', $p[3] ?? '') ? $p[3] : '';
  if (preg_match('/^\d{1,2}$/', $p[3] ?? '')) { $f = (string)(((array)($data['works'][$p[0]]['films'] ?? []))[(int)$p[3] - 1] ?? '');   /* 2: the work's second film (BUNNY ID), whatever its id: a film put back on Bunny keeps its passages */
    $f = trim(preg_replace('/^\(hidden\)\s*/i', '', trim(explode('|', $f)[0]))); if (!preg_match('/^[0-9a-f-]{36}$/', $f)) continue; $g = $f; }
  if ($g === '') foreach ((array)($data['works'][$p[0]]['films'] ?? []) as $f) { $f = trim(explode('|', (string)$f)[0]); if (preg_match('/^[0-9a-f-]{36}$/', $f)) { $g = $f; break; } }
  if ($g !== '') $data['site']['passages'][$p[0]][] = [round((float)$p[1], 2), $data['site']['passlen'] ?? 10, $g,   /* one length for the whole reel (REEL SECONDS) */ preg_match('/^(noir|black)$/i', $p[4] ?? '') ? 1 : 0,
    is_file($CFG['img'] . '/_t/passages/' . ($sn = $p[0] . '-' . str_replace('.', '_', (string)round((float)$p[1], 2)) . '.jpg')) ? $sn : '',
    preg_replace('/[^\w,.\-À-ÿ\']/u', '', $p[5] ?? ''), preg_match('/^[xy]\d{1,3}$/', $p[6] ?? '') ? $p[6] : '', strpos($p[5] ?? '', '~') === 0 ? 1 : 0];   /* ~clip: it takes that clip's place, but its picture is not the same (no still taken from it) */   /* x40: the part of a wider film the clip showed, 40 % from its left (y: from its top) */   /* the 5-second clip it lengthens, if it comes from one: drawn with that clip */   /* its first picture, if the CMS made it: under the passage while it comes */   /* noir: the words over this passage in black (a passage white nearly all over) */
}

$data['reel'] = reel();
/* every clip's subtitle (not only the drawn ones), so that every work page can show it */
$data['clips'] = []; $seen = [];
foreach ($GLOBALS['ALLCLIPS'] ?? [] as $c) if (!isset($seen[$c['link']])) { $seen[$c['link']] = 1; $data['clips'][] = ['link' => $c['link'], 'projectName' => $c['projectName'], 'subtitle' => $c['subtitle']]; }
/* the translations of these subtitles: content/_site/subtitles.txt, "English | français | 한국어" */
$data['site']['subtitles'] = [];
foreach (@file($src . '/_site/subtitles.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
  $p = array_map('trim', explode('|', $l)); if (count($p) === 3 && $p[0] !== '') $data['site']['subtitles'][] = $p;
}
/* the reel drawn from the films (no clip file): 10 works, in the order of arrange(), as the clips are drawn;
   each plays one of its passages, drawn at random. No 5-second clip file is ever drawn: only the films (JJ, 29/12); the first one is always
   a passage with its first picture, which the page announces at once (index.php) */
function reelp() {
  global $data;
  $P = $data['site']['passages'] ?? []; if (!$P) return [];
  $stars = $GLOBALS['CLIPSTARS'] ?? [];
  $items = [];
  foreach (array_diff(array_unique(array_merge($data['site']['index'] ?? [], $data['site']['reelonly'] ?? [])), $data['site']['reeloff'] ?? []) as $s) {   /* the works chosen, and the hidden ones put in the reel only */
    if (empty($data['works'][$s])) continue; $it = [];
    foreach ($P[$s] ?? [] as $i => $p) $it[] = ['s' => $s, 'p' => $i];
    if ($it) $items[$s] = $it;
  }
  $star = fn($s) => $data['site']['importance'][$s] ?? $stars[$s] ?? 1;
  $still = fn($s) => array_values(array_filter($items[$s], fn($x) => isset($x['p']) && ($P[$s][$x['p']][4] !== '')));
  $works = array_keys($items); $can = array_values(array_filter($works, fn($s) => $still($s)));
  $tops = array_values(array_filter($can, fn($s) => $star($s) === 3));
  $first = $tops ? $tops[array_rand($tops)] : null;   /* if no 3-star work has a first picture, a 3-star work opens it all the same */
  $order = arrange($works, $star, $first);
  $out = [];
  foreach ($order as $i => $s) { $c = $i === 0 && $still($s) ? $still($s) : $items[$s]; $out[] = $c[array_rand($c)]; }
  return $out;
}
$data['reelp'] = reelp();
/* content.php?symdbg=<work>: a board of every picture and screen of a work with the axis found (white: kept, grey: refused, and its two scores) */
if (isset($_GET['symdbg']) && cms_signed() && preg_match('/^[a-z0-9-]{1,80}$/', (string)$_GET['symdbg']) && function_exists('imagecreatetruecolor')) {
  $w_ = $data['works'][$_GET['symdbg']] ?? null; $dir_ = $CFG['img'] . '/' . ($w_['dir'] ?? ''); $cells = [];
  foreach ((array)($w_['pictures'] ?? []) as $p_) { $b_ = isset($p_['cuts']) ? array_merge([0], $p_['cuts'], [1]) : [0, 1];
    for ($i = 0; $i < count($b_) - 1; $i++) $cells[] = [$p_, $b_[$i], $b_[$i + 1], $i, count($b_) > 2]; }
  $TW = 300; $TH = 200; $cols = 4; $rows = max(1, (int)ceil(count($cells) / $cols)); $out_ = imagecreatetruecolor($cols * ($TW + 8), $rows * ($TH + 26));
  $wh = imagecolorallocate($out_, 255, 255, 255); $gr = imagecolorallocate($out_, 110, 110, 110); $rd = imagecolorallocate($out_, 255, 40, 40);
  foreach ($cells as $c => [$p_, $x0, $x1, $i, $multi]) { $src_ = img_open($dir_ . $p_['file']); if (!$src_) continue; $sw_ = imagesx($src_); $sh_ = imagesy($src_);
    $cw_ = ($x1 - $x0) * $sw_; $sc_ = min($TW / $cw_, $TH / $sh_); $dw = (int)($cw_ * $sc_); $dh = (int)($sh_ * $sc_); $ox = ($c % $cols) * ($TW + 8); $oy = intdiv($c, $cols) * ($TH + 26);
    imagecopyresampled($out_, $src_, $ox, $oy, (int)($x0 * $sw_), 0, $dw, $dh, (int)$cw_, $sh_); imagedestroy($src_);
    $r_ = $p_['symr'][$i] ?? [-1, 9, 9]; $kept = $multi ? (($p_['axs'][$i] ?? -1) > 0) : (($p_['ax'] ?? -1) > 0); $a_ = $multi ? ($p_['axs'][$i] ?? $r_[0]) : ($p_['ax'] ?? $r_[0]);
    if ($a_ > 0) { $lx = $ox + (int)($a_ * $dw); imageline($out_, $lx, $oy, $lx, $oy + $dh, $kept ? $rd : $gr); }
    imagestring($out_, 3, $ox + 2, $oy + $TH + 6, $p_['n'] . ($multi ? '.' . ($i + 1) : '') . '  a ' . $r_[0] . '  s ' . $r_[1] . '  r ' . $r_[2] . ($kept ? '  KEPT' : ''), $kept ? $wh : $gr); }
  header('Content-Type: image/png'); header('Cache-Control: no-store'); imagepng($out_); exit; }
/* content.php?toobig: the pictures set aside for being too large, and what the server can do (memory, Imagick) */
if (isset($_GET['toobig']) && cms_signed()) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $ml0 = ini_get('memory_limit'); mem_left();
  echo json_encode(['memory_limit_before' => $ml0, 'memory_limit_now' => ini_get('memory_limit'), 'imagick' => class_exists('Imagick'), 'set_aside' => @json_decode(@file_get_contents($CACHE . '/toobig.json'), true) ?: (object)[]]); exit; }
/* content.php?coverhunt[=<film id>]: for each film's cover, the closest pictures among those of the site (the works' folders, never the folders inside them)
   and of the old site (files/gimgs): to find a cover's own picture without its title. Read only; text out */
if (isset($_GET['coverhunt']) && cms_signed() && function_exists('imagecreatetruecolor')) { header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); @set_time_limit(300);
  $want = preg_match('/^[0-9a-f-]{36}$/', (string)$_GET['coverhunt']) ? $_GET['coverhunt'] : '';
  $cand = []; foreach (glob($CFG['img'] . '/*', GLOB_ONLYDIR) ?: [] as $d_) { if (basename($d_)[0] === '_') continue; foreach (glob($d_ . '/*.{jpg,jpeg,png,JPG}', GLOB_BRACE) ?: [] as $f_) $cand[] = $f_; }
  foreach (glob($CFG['img'] . '/*.{jpg,jpeg,png,JPG}', GLOB_BRACE) ?: [] as $f_) $cand[] = $f_;
  foreach (glob(dirname(__DIR__) . '/files/gimgs/*.{jpg,jpeg,png,JPG}', GLOB_BRACE) ?: [] as $f_) $cand[] = $f_;
  $t0_ = microtime(true); $zs = [];
  foreach ($cand as $f_) { $k_ = 'zf:' . $f_ . '@' . filemtime($f_); if (!isset($LOOKS[$k_]) && microtime(true) - $t0_ < 240) { $LOOKS[$k_] = zvec($f_); $NEWLOOKS++; } if (!empty($LOOKS[$k_])) $zs[$f_] = $LOOKS[$k_]; }
  echo count($zs) . ' / ' . count($cand) . " pictures compared\n";
  foreach ($data['works'] as $sl_ => $w_) foreach ((array)($w_['posters'] ?? []) as $g_ => $u_) { if ($want && $g_ !== $want) continue;
    $pf_ = $CFG['img'] . '/_t/posters/' . preg_replace('/[^\w\-]/', '', $g_) . '-' . substr(md5($u_), 0, 6) . '.jpg'; if (!is_file($pf_)) continue; $pz = zvec($pf_); $best = [];
    foreach ($zs as $f_ => $z_) { $dd_ = zdist($z_, $pz); if ($dd_ < .6) $best[$f_] = $dd_; } asort($best);
    echo "$sl_ $g_: " . ($best ? implode('  ', array_map(fn($f_, $dd_) => str_replace([$CFG['img'] . '/', dirname(__DIR__) . '/'], ['img/', ''], $f_) . ' ' . round($dd_, 2), array_keys(array_slice($best, 0, 3, true)), array_slice($best, 0, 3, true))) : '-') . "\n"; }
  exit; }
/* content.php?posterboard: every film's cover as the site shows it, with its work and film id (to find the ones with a title written over) */
if (isset($_GET['posterboard']) && cms_signed() && function_exists('imagecreatetruecolor')) {
  $cells = []; foreach ($data['works'] as $sl_ => $w_) foreach ((array)($w_['plocal'] ?? []) as $g_ => $st_) $cells[] = [$sl_, $g_, $st_];
  $pg_ = max(0, (int)$_GET['posterboard'] - 1); $cells = array_slice($cells, $pg_ * 24, 24);
  $TW = 288; $TH = 162; $cols = 4; $rows = max(1, (int)ceil(count($cells) / $cols)); $out_ = imagecreatetruecolor($cols * ($TW + 8), $rows * ($TH + 30)); $wh = imagecolorallocate($out_, 255, 255, 255);
  foreach ($cells as $c => [$sl_, $g_, $st_]) { $src_ = img_open($CFG['img'] . '/_t/posters/' . $st_ . '.jpg'); if (!$src_) continue; $ox = ($c % $cols) * ($TW + 8); $oy = intdiv($c, $cols) * ($TH + 30);
    imagecopyresampled($out_, $src_, $ox, $oy, 0, 0, $TW, $TH, imagesx($src_), imagesy($src_)); imagestring($out_, 3, $ox + 2, $oy + $TH + 2, $sl_ . (strpos($st_, '-own') ? ' (own)' : ''), $wh); imagestring($out_, 2, $ox + 2, $oy + $TH + 15, $g_, $wh); imagedestroy($src_); }
  header('Content-Type: image/png'); header('Cache-Control: no-store'); imagepng($out_); exit; }
/* content.php?symall: every work at once; the axes kept, as text to copy (work n[.screen] axis) */
if (isset($_GET['symall']) && cms_signed()) { header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
  foreach ($data['works'] as $sl_ => $w_) foreach ((array)($w_['pictures'] ?? []) as $p_) {
    if (isset($p_['axs'])) foreach ($p_['axs'] as $i => $a_) { if ($a_ > 0) echo "$sl_ {$p_['n']}." . ($i + 1) . " $a_\n"; }
    elseif (isset($p_['ax'])) echo "$sl_ {$p_['n']} {$p_['ax']}\n";
    if (!empty($p_['poster']) || !empty($p_['aff'])) echo "POSTER $sl_ {$p_['n']}" . (!empty($p_['aff']) ? ' (affiche)' : '') . "\n"; }
  exit; }
foreach ($data['works'] as &$w_) foreach ($w_['pictures'] as &$p_) unset($p_['symr']); unset($w_, $p_);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

/* the clips of the grids play (JJ, 28/12): the old rules at the root of jjpo.us refuse every MP4 outside files/vids/; the folder of the pictures
   alone lets them through (no script runs there, as before; the other rules of the root do not change) */
if (is_file($h_ = $CFG['img'] . '/.htaccess') && strpos($t_ = (string)@file_get_contents($h_), '# BEGIN clips') === false && $t_ !== '')
  @file_put_contents($h_, rtrim($t_) . "\n\n# BEGIN clips\n<FilesMatch \"\\.mp4$\">\n  RewriteEngine On\n  RewriteRule ^ - [L]\n</FilesMatch>\n# END clips\n", LOCK_EX);
/* 6. the site updates itself: after the answer is sent, once an hour at most (a net: GitHub calls it itself at each new version), a short call to maj.php?auto, which installs
   the last version of GitHub when there is a new one (checked, and taken back if the site no longer answers after it).
   Never during maj.php's own check of the site (?maj), nor for the portfolio script. */
if (!isset($_GET['maj']) && !isset($_GET['portfolio']) && is_file($HERE . '/maj.php')) {
  $ping = $CACHE . '/maj-ping';
  if (!empty($INCLUDED)) { if (time() - (int)@filemtime($ping) > 3600) $MAJ_DUE = true; }   /* inside index.php or prepare.php: they call it after their own answer (here, the answer would be cut and the visitor would get these data instead of the page) */
  elseif (time() - (int)@filemtime($ping) > 3600 && @touch($ping)) {
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us auto\r\n", 'timeout' => 3], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    @file_get_contents('https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/maj.php?auto=1', false, $ctx);   /* a fixed host: never one that a visitor's request names */
  }
}
