<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/ : the site in one answer. This page keeps a copy of index.html from GitHub, refreshed every minute,
   and puts the texts and pictures of content.php inside it, so the visitor waits for nothing else before the first image.
   To look at a version on a branch of GitHub before it goes on the site: jjpo.us/s/index.php?b=name-of-the-branch
   Nothing to edit in this file. */
$REPO = 'jayjayjayp/s'; $TTL = 60;
$HERE = __DIR__; $CACHE = $HERE . '/cache'; @mkdir($CACHE, 0755, true);
$branch = preg_replace('/[^\w.\-\/]/', '', $_GET['b'] ?? 'main') ?: 'main';
$file = $CACHE . '/index-' . md5($branch) . '.html';
if (!is_file($file) || time() - filemtime($file) > $TTL) {
  @touch($file);                                    /* one visitor at a time asks GitHub; the others get the copy */
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 6]]);
  $h = @file_get_contents("https://raw.githubusercontent.com/$REPO/$branch/index.html?t=" . time(), false, $ctx);
  if ($h !== false && stripos($h, '<html') !== false) file_put_contents($file, $h);
}
$html = @file_get_contents($file);
if (!$html) { header('Location: index.html'); exit; }   /* GitHub never answered: the old way */

/* the texts and pictures, as content.php gives them */
ob_start(); include $HERE . '/content.php'; $json = ob_get_clean();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$json = str_replace(['</', '<!--'], ['<\/', '<\!--'], $json);   /* nothing in the texts can close the script */
$head = '<script>window.HASHROUTE=1;window.CONTENT_DATA=' . ($json ?: 'null') . '</script><meta name="robots" content="noindex,nofollow">';
echo preg_replace('/<head>/i', '<head>' . $head, $html, 1);
