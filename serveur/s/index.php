<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/ : the site in one answer. This page keeps a copy of index.html from GitHub, refreshed every minute,
   and puts the texts and pictures of content.php inside it, so the visitor waits for nothing else before the first image.
   To look at a version on a branch of GitHub before it goes on the site: jjpo.us/s/index.php?b=name-of-the-branch
   Nothing to edit in this file. */
$REPO = 'jayjayjayp/s'; $TTL = 60;
$HERE = __DIR__; $CACHE = $HERE . '/cache'; @mkdir($CACHE, 0755, true);
/* the portfolio and the CV in PDF, at short addresses: /s/portfolio/ and /s/cv/ in English, /s/portfolio/fr/, /s/cv/kr/... in the other languages.
   Each is a folder holding one line of PHP that asks this page; this page makes them when they are missing (no .htaccess needed) */
foreach (['portfolio', 'cv'] as $k) foreach (['', 'fr', 'en', 'kr'] as $l) {
  $d = "$HERE/$k" . ($l ? "/$l" : '');
  if (!is_file("$d/index.php") && (is_dir($d) || @mkdir($d, 0755, true)))
    @file_put_contents("$d/index.php", "<?php \$_GET['pdf'] = '$k-" . ($l ?: 'en') . "'; require dirname(__DIR__" . ($l ? ', 2' : '') . ") . '/index.php';\n");
}
/* index.php?pdf=portfolio-fr (portfolio or cv, fr, en or kr): the copy of the PDF kept with the site's code on GitHub (pdf/), refreshed every ten minutes;
   the file the Google script put in files/ only if GitHub cannot be reached */
if (isset($_GET['pdf'])) {
  if (!preg_match('/^(portfolio|cv)-(fr|en|kr)$/', (string)$_GET['pdf'], $m)) { http_response_code(404); exit; }
  $name = 'Jean-Julien-Pous-' . ($m[1] === 'cv' ? 'CV' : 'Portfolio') . '-' . strtoupper($m[2]) . '.pdf';
  $f = "$CACHE/pdf-{$m[1]}-{$m[2]}.pdf";
  if (!is_file($f) || time() - filemtime($f) > 600) {
    @touch($f);
    $b = @file_get_contents("https://raw.githubusercontent.com/$REPO/main/pdf/$name", false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 20]]));
    if ($b !== false && strncmp($b, '%PDF-', 5) === 0) file_put_contents($f, $b);
  }
  if (!is_file($f) || filesize($f) < 5) $f = "$HERE/files/jean-julien-pous-{$m[1]}-{$m[2]}.pdf";
  if (!is_file($f)) { header('Location: https://raw.githubusercontent.com/' . $REPO . '/main/pdf/' . $name); exit; }
  header('Content-Type: application/pdf');
  header('Content-Disposition: attachment; filename="' . $name . '"');
  header('Content-Length: ' . filesize($f));
  header('Cache-Control: no-cache');
  readfile($f); exit;
}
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
    $url = 'https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/prepare.php?json=1';   /* a fixed host: never one that a visitor's request names */
    @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40, 'header' => "User-Agent: jjpo.us\r\n"]]));
  }
}
