<?php
/* jjpo.us : the content of the site, from plain text files.
   Each work is a folder content/<slug>/ with a work.txt (Field: value, fields separated by a line "----").
   The texts live in the GitHub repository; this script keeps a copy here and refreshes it every minute,
   then adds what only the server knows: the pictures in /s/img and their shapes.
   Nothing to edit in this file. */

$CFG = [
  'repo'   => 'jayjayjayp/s',   // the GitHub repository with the texts
  'branch' => 'main',
  'ttl'    => 60,            // seconds between two checks of GitHub
  'img'    => __DIR__ . '/img',                 // the pictures, in the site's own img/ folder
  'bunny'  => '644842',                         // the Bunny Stream library, for the posters of the films
];
$HERE  = __DIR__;
$CACHE = $HERE . '/cache';
@mkdir($CACHE, 0755, true);

function get($url) {
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 8]]);
  return @file_get_contents($url, false, $ctx);
}

/* 1. bring the texts from GitHub when they changed (the last good copy stays if GitHub does not answer) */
$src = $HERE . '/content';
if ($CFG['repo']) {
  $src = $CACHE . '/content';
  $stamp = $CACHE . '/checked';
  if (!is_dir($src) || !file_exists($stamp) || time() - filemtime($stamp) > $CFG['ttl']) {
    @touch($stamp);
    $tree = json_decode(get("https://api.github.com/repos/{$CFG['repo']}/git/trees/{$CFG['branch']}?recursive=1"), true);
    if ($tree && isset($tree['tree'])) {
      $shas = @json_decode(@file_get_contents($CACHE . '/shas.json'), true) ?: [];
      $seen = [];
      foreach ($tree['tree'] as $f) {
        if ($f['type'] !== 'blob' || !preg_match('#^content/[^/]+/[^/]+\.txt$#', $f['path'])) continue;
        $seen[$f['path']] = 1;
        $dest = $CACHE . '/' . $f['path'];
        if (($shas[$f['path']] ?? '') === $f['sha'] && file_exists($dest)) continue;
        $txt = get("https://raw.githubusercontent.com/{$CFG['repo']}/{$CFG['branch']}/" . $f['path']);
        if ($txt === false) continue;
        @mkdir(dirname($dest), 0755, true);
        file_put_contents($dest, $txt);
        $shas[$f['path']] = $f['sha'];
      }
      foreach (glob($src . '/*/*.txt') ?: [] as $old) {          /* a work removed on GitHub disappears here too */
        $rel = 'content/' . substr($old, strlen($src) + 1);
        if (!isset($seen[$rel])) { @unlink($old); unset($shas[$rel]); }
      }
      file_put_contents($CACHE . '/shas.json', json_encode($shas));
    }
  }
}

/* 2. read a text file. A line in CAPITALS is a heading (TITLE, TYPE, TEXT, CREDITS…).
      A line that starts with FR, EN or KR belongs to that language; the lines under it, until the next
      language or heading, too (in TEXT: one paragraph per line). Empty lines are ignored. */
const KEYS = ['TITLE','TYPE','DURATION','FORMAT','YEAR','SETUP','TEXT','QUOTE','BUNNY ID','CREDITS','AWARDS','SCREENINGS',
              'BROADCASTING','LINKS','INSTALLATION VIEWS','IMAGES','HIDE','OLD URL','INDEX','COMMISSIONS','ABOUT','CONTACT'];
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
/* the poster chosen for a film on Bunny: read once from Bunny's player page, kept a week */
$POSTERS = @json_decode(@file_get_contents($CACHE . '/posters.json'), true) ?: []; $NEWPOSTERS = 0;
function poster($g) {
  global $POSTERS, $NEWPOSTERS, $CFG;
  if (isset($POSTERS[$g]) && time() - $POSTERS[$g]['t'] < 7 * 86400) return $POSTERS[$g]['u'];
  if ($NEWPOSTERS++ >= 6) return $POSTERS[$g]['u'] ?? '';             /* a few at a time, so that no visit waits long */
  $h = get("https://player.mediadelivery.net/embed/{$CFG['bunny']}/$g");
  $u = ($h && (preg_match('/og:image["\']\s+content=["\']([^"\']+)/', $h, $m) || preg_match('#(https://[^"\'\s]+/' . preg_quote($g, '#') . '/thumbnail[^"\'\s]*\.jpg)#', $h, $m)))
    ? html_entity_decode($m[1]) : ($POSTERS[$g]['u'] ?? '');
  $POSTERS[$g] = ['u' => $u, 't' => time()];
  return $u;
}
function work($file) {
  $s = readtxt($file);
  $dur = implode(' ', plain($s, 'DURATION')); $fmt = implode(' ', plain($s, 'FORMAT')); $year = implode(' ', plain($s, 'YEAR'));
  $w = [];
  foreach (['EN' => 'en', 'FR' => 'fr', 'KR' => 'kr'] as $L => $l) {
    $w["title-$l"] = implode(' ', pick($s, 'TITLE', $L));
    $parts = array_filter([implode(' ', pick($s, 'TYPE', $L)), $L === 'KR' ? krtime($dur) : $dur, $fmt, $year, implode(' ', pick($s, 'SETUP', $L))], 'strlen');
    $w["subtitle-$l"] = implode(' · ', $parts);
    $w["text-$l"] = implode("\n\n", $s['TEXT'][$L] ?? []);
    $w["credits-$l"] = pick($s, 'CREDITS', $L);
  }
  /* in Korean, the names of the credits are written in Korean, from content/_site/names.txt */
  global $NAMES;
  $w['credits-kr'] = array_map(function ($line) use ($NAMES) {
    $p = strpos($line, ' - '); if ($p === false || !$NAMES) return $line;
    $who = array_map(fn($n) => $NAMES[trim($n)] ?? trim($n), preg_split('/\s*(?:,|&)\s*/', substr($line, 0, $p)));
    return implode(', ', $who) . substr($line, $p);
  }, $w['credits-kr']);
  $w['title'] = $w['title-en'];
  $w['credits'] = $w['credits-en'];
  $w['films'] = plain($s, 'BUNNY ID');
  $w['posters'] = [];
  foreach ($w['films'] as $f) { $g = trim(explode('|', $f)[0]); if ($g !== '' && ($u = poster($g))) $w['posters'][$g] = $u; }
  foreach (['awards' => 'AWARDS', 'screenings' => 'SCREENINGS', 'broadcasting' => 'BROADCASTING', 'links' => 'LINKS',
            'views' => 'INSTALLATION VIEWS', 'quote' => 'QUOTE', 'old' => 'OLD URL'] as $k => $K) $w[$k] = plain($s, $K);
  $w['images'] = plain($s, 'IMAGES')[0] ?? '';
  $w['exclude'] = array_map('intval', array_filter(array_map('trim', explode(',', implode(',', plain($s, 'HIDE')))), 'strlen'));
  return $w;
}

/* 3. the pictures of a work: /s/img/jean-julien-pous-<images>-NN.jpg, minus the excluded ones, with their shape */
$ratios = @json_decode(@file_get_contents($CACHE . '/ratios.json'), true) ?: [];
function pictures($name, $exclude, $ext) {
  global $CFG, $ratios;
  $out = [];
  if (!$name) return $out;
  foreach (glob($CFG['img'] . "/jean-julien-pous-$name-*.$ext") ?: [] as $f) {
    if (preg_match("/-$name-(space|view|making)-/", basename($f))) continue;    /* installation views and making-of are apart */
    if (!preg_match('/-(\d+)\.' . $ext . '$/', $f, $m)) continue;
    $n = (int)$m[1];
    if (in_array($n, $exclude)) continue;
    $item = ['n' => $n];
    if ($ext === 'jpg') {
      $key = basename($f) . '@' . filemtime($f);
      if (!isset($ratios[$key])) { $s = @getimagesize($f); $ratios[$key] = $s ? round($s[0] / $s[1], 3) : 1.778; }
      $item['r'] = $ratios[$key];
    }
    $out[] = $item;
  }
  usort($out, fn($a, $b) => $a['n'] <=> $b['n']);
  return $out;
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
  $data['site'] = ['index' => plain($t, 'INDEX'), 'commissions' => plain($t, 'COMMISSIONS'), 'contact' => array_map(
    fn($c) => strpos($c, '@') !== false && strpos($c, 'http') !== 0 && strpos($c, 'mail:') !== 0 ? 'mail:' . base64_encode(strrev($c)) : $c,   /* no address in clear in the page */
    plain($t, 'CONTACT'))];
  foreach (['FR' => 'fr', 'EN' => 'en', 'KR' => 'kr'] as $L => $l) $data['site']["about-$l"] = implode("\n\n", $t['ABOUT'][$L] ?? []);
}
foreach (glob($src . '/*/work.txt') ?: [] as $file) {
  $slug = basename(dirname($file));
  $w = work($file);
  $w['pictures'] = pictures($w['images'], $w['exclude'], 'jpg');
  $w['clips'] = array_column(pictures($w['images'], $w['exclude'], 'mp4'), 'n');
  /* installation views: -space-NN.jpg (or -view-NN.jpg), full width after the description.
     making-of: -making-NN.jpg and -making-NN.mp4 (short clips), after the film, in number order. */
  foreach (['installation' => ['{space,view}', 'jpg'], 'making' => ['making', '{jpg,mp4}']] as $k => [$tag, $ext]) {
    $w[$k] = [];
    foreach (glob($CFG['img'] . "/jean-julien-pous-{$w['images']}-$tag-*.$ext", GLOB_BRACE) ?: [] as $f) {
      $e = ['file' => basename($f)];
      if (substr($f, -4) === '.jpg') {
        $key = basename($f) . '@' . filemtime($f);
        if (!isset($ratios[$key])) { $z = @getimagesize($f); $ratios[$key] = $z ? round($z[0] / $z[1], 3) : 1.5; }
        $e['r'] = $ratios[$key];
      }
      $w[$k][] = $e;
    }
    usort($w[$k], fn($x, $y) => strcmp(preg_replace('/\.\w+$/', '', $x['file']), preg_replace('/\.\w+$/', '', $y['file'])));
  }
  $w['slug'] = $slug;
  $data['works'][$slug] = $w;
}
file_put_contents($CACHE . '/ratios.json', json_encode($ratios));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
