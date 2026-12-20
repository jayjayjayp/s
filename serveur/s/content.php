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

/* 2. read a text file: "Field: value" blocks separated by "----" */
function readtxt($file) {
  $out = [];
  foreach (preg_split('/\R-{4,}\R/', file_get_contents($file)) as $block) {
    if (!preg_match('/^\s*([A-Za-z0-9_-]+)\s*:(.*)$/s', $block, $m)) continue;
    $out[strtolower($m[1])] = trim($m[2]);
  }
  return $out;
}
function lines($s) { return array_values(array_filter(array_map('trim', preg_split('/\R/', $s ?? '')), 'strlen')); }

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
  $data['site'] = readtxt($src . '/_site/site.txt');
  foreach (['index', 'commissions'] as $k) $data['site'][$k] = lines($data['site'][$k] ?? '');
}
foreach (glob($src . '/*/work.txt') ?: [] as $file) {
  $slug = basename(dirname($file));
  $w = readtxt($file);
  $ex = array_map('intval', array_filter(array_map('trim', explode(',', $w['exclude'] ?? ''))));
  foreach (['films', 'credits', 'awards', 'screenings', 'broadcasting', 'links', 'views', 'quote'] as $k) $w[$k] = lines($w[$k] ?? '');
  $w['images'] = $w['images'] ?? '';
  $w['pictures'] = pictures($w['images'], $ex, 'jpg');
  $w['clips'] = array_column(pictures($w['images'], $ex, 'mp4'), 'n');
  $w['slug'] = $slug;
  $data['works'][$slug] = $w;
}
file_put_contents($CACHE . '/ratios.json', json_encode($ratios));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
