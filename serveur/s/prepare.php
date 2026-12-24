<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/prepare.php : makes everything the pictures need, in advance, so that no visitor waits:
   the sizes in WebP and JPG, where the subject is in each picture, the posters of the films.
   Open it once after putting new pictures in img/ (the CMS calls it by itself after an upload).
   It works by rounds of 20 seconds and starts again by itself until everything is ready. */
$BUDGET = 20; $PENDING = 0;
@set_time_limit(60);
ob_start(); include __DIR__ . '/content.php'; ob_end_clean();
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
$n = 0; $done = 0;
foreach ($data['works'] as $w) foreach ($w['pictures'] ?? [] as $p) { $n++; if (!empty($p['f']) && isset($p['sizes'])) $done++; }
if (isset($_GET['json'])) { header('Content-Type: application/json'); echo json_encode(['pending' => $PENDING, 'pictures' => $n]); exit; }
$again = $PENDING > 0;
?><!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><?php if ($again) echo '<meta http-equiv="refresh" content="1">'; ?>
<title>Préparation des images</title>
<style>body{margin:0;padding:8vw 6vw;background:#000;color:#ddd;font:17px/1.5 Georgia,serif}b{color:#fff;font-weight:normal}</style></head><body>
<p><?php echo $again ? "Préparation en cours… <b>$done</b> images prêtes sur $n. La page continue toute seule, tu peux la laisser ouverte."
                     : "Tout est prêt : <b>$n</b> images, en toutes tailles, en WebP et en JPG."; ?></p>
</body></html>
