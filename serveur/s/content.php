<?php
/* jjpo.us : the content of the site, from plain text files.
   Each work is a folder content/<slug>/ with a work.txt (Field: value, fields separated by a line "----").
   The texts live in the GitHub repository; this script keeps a copy here and refreshes it every minute,
   then adds what only the server knows: the pictures in /files/img and their shapes.
   Nothing to edit in this file. */

$CFG = [
  'repo'   => 'jayjayjayp/s',   // the GitHub repository with the texts
  'branch' => 'main',
  'ttl'    => 60,            // seconds between two checks of GitHub
  'img'    => dirname(__DIR__) . '/files/img',   // where the pictures are on the server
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

/* 2. read a text file: sections that start with a line [name], one item per line, empty lines ignored.
      Inside [en], [fr], [kr]: the title, then the subtitle ("-" if none), then one paragraph per line. */
function readtxt($file) {
  $sec = ['_' => []]; $cur = '_';
  foreach (preg_split('/\r\n|\n|\r/', file_get_contents($file)) as $l) {
    $l = trim($l);
    if ($l === '') continue;
    if (preg_match('/^\[([a-z0-9-]+)\]$/i', $l, $m)) { $cur = strtolower($m[1]); $sec[$cur] = $sec[$cur] ?? []; continue; }
    $sec[$cur][] = $l;
  }
  return $sec;
}
function work($file) {
  $s = readtxt($file);
  $w = [];
  foreach (['en', 'fr', 'kr'] as $l) {
    $x = $s[$l] ?? [];
    $t = array_shift($x) ?? '';
    $sub = array_shift($x) ?? '';
    $w["title-$l"] = $t;
    $w["subtitle-$l"] = $sub === '-' ? '' : $sub;
    $w["text-$l"] = implode("\n\n", $x);
    $w["credits-$l"] = $s["credits-$l"] ?? [];
  }
  $w['title'] = $w['title-en'] ?: ($w['title-fr'] ?: $w['title-kr']);
  $w['credits'] = $w['credits-en'];
  foreach (['films', 'awards', 'screenings', 'broadcasting', 'links', 'views', 'quote', 'old'] as $k) $w[$k] = $s[$k] ?? [];
  $w['images'] = ''; $w['exclude'] = [];
  foreach ($s['images'] ?? [] as $l) {
    if (preg_match('/^hide\s*:(.*)$/i', $l, $m)) $w['exclude'] = array_map('intval', array_filter(array_map('trim', explode(',', $m[1])), 'strlen'));
    elseif (!$w['images']) $w['images'] = $l;
  }
  return $w;
}

/* 3. the pictures of a work: /files/img/jean-julien-pous-<images>-NN.jpg, minus the excluded ones, with their shape */
$ratios = @json_decode(@file_get_contents($CACHE . '/ratios.json'), true) ?: [];
function pictures($name, $exclude, $ext) {
  global $CFG, $ratios;
  $out = [];
  if (!$name) return $out;
  foreach (glob($CFG['img'] . "/jean-julien-pous-$name-*.$ext") ?: [] as $f) {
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

/* 4. everything together */
$data = ['site' => [], 'works' => []];
if (file_exists($src . '/_site/site.txt')) {
  $t = readtxt($src . '/_site/site.txt');
  $data['site'] = ['index' => $t['index'] ?? [], 'commissions' => $t['commissions'] ?? [], 'contact' => $t['contact'] ?? []];
  foreach (['fr', 'en', 'kr'] as $l) $data['site']["about-$l"] = implode("\n\n", $t["about-$l"] ?? []);
}
foreach (glob($src . '/*/work.txt') ?: [] as $file) {
  $slug = basename(dirname($file));
  $w = work($file);
  $w['pictures'] = pictures($w['images'], $w['exclude'], 'jpg');
  $w['clips'] = array_column(pictures($w['images'], $w['exclude'], 'mp4'), 'n');
  $w['slug'] = $slug;
  $data['works'][$slug] = $w;
}
file_put_contents($CACHE . '/ratios.json', json_encode($ratios));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
