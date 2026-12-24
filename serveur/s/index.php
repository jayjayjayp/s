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

/* the texts and pictures, as content.php gives them. A visit never waits for pictures being prepared (their sizes, where their subject is):
   it gets at once what is ready, and what is left is made after the page is sent (see the end) */
$BUDGET = 0.3;
ob_start(); include $HERE . '/content.php'; $json = ob_get_clean();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$json = str_replace(['</', '<!--'], ['<\/', '<\!--'], $json);   /* nothing in the texts can close the script */
$head = '<script>window.HASHROUTE=1;window.CONTENT_DATA=' . ($json ?: 'null') . '</script><meta name="robots" content="noindex,nofollow">';
echo preg_replace('/<head>/i', '<head>' . $head, $html, 1);

/* after the page has left: if pictures are still to prepare, prepare.php works on them for a while (at most once a minute), and no visitor waits */
if (!empty($PENDING) && function_exists('fastcgi_finish_request')) {
  $stamp = $CACHE . '/prepare-stamp';
  if (!is_file($stamp) || time() - filemtime($stamp) > 60) {
    @touch($stamp); fastcgi_finish_request(); @ignore_user_abort(true); @set_time_limit(60);
    $url = (($_SERVER['HTTPS'] ?? '') && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/prepare.php?json=1';
    @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40, 'header' => "User-Agent: jjpo.us\r\n"]]));
  }
}
