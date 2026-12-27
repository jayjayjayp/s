<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/prepare.php : makes everything the pictures need, in advance, so that no visitor waits:
   the sizes in WebP and JPG, where the subject is in each picture, the posters of the films.
   Open it once after putting new pictures in img/ (the CMS calls it by itself after an upload).
   It works by rounds of 20 seconds and starts again by itself until everything is ready. */
$BUDGET = 20; $PENDING = 0;
@mkdir(__DIR__ . '/cache', 0755, true); $LOCK_ = @fopen(__DIR__ . '/cache/prepare.lock', 'c'); if (!$LOCK_ || !flock($LOCK_, LOCK_EX | LOCK_NB)) { header('Content-Type: text/plain'); exit('busy'); }   /* one round at a time: a robot cannot pile them up */
@set_time_limit(60);
$INCLUDED = true; ob_start(); include __DIR__ . '/content.php'; ob_end_clean();
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
$n = 0; $done = 0;
foreach ($data['works'] as $w) foreach ($w['pictures'] ?? [] as $p) { $n++; if (!empty($p['f']) && isset($p['sizes'])) $done++; }
if (isset($_GET['json'])) { header('Content-Type: application/json'); echo json_encode(['pending' => $PENDING, 'pictures' => $n]); exit; }
$again = $PENDING > 0;
$LANG = in_array($_COOKIE['cmslang'] ?? '', ['en', 'fr', 'kr'], true) ? $_COOKIE['cmslang'] : 'en';   /* the CMS's language, English when nothing was chosen */
function tr($en, $fr, $kr) { global $LANG; return $LANG === 'fr' ? $fr : ($LANG === 'kr' ? $kr : $en); }
?><!DOCTYPE html><html lang="<?= $LANG === 'kr' ? 'ko' : $LANG ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><?php if ($again) echo '<meta http-equiv="refresh" content="1">'; ?>
<title><?= tr('Preparing the pictures', 'Préparation des images', '이미지 준비') ?></title>
<style>body{margin:0;padding:8vw 6vw;background:#000;color:#ddd;font:17px/1.5 Georgia,serif}b{color:#fff;font-weight:normal}</style></head><body>
<p><?php echo $again ? tr("Preparing… <b>$done</b> of $n pictures are ready. The page carries on by itself, you can leave it open.", "Préparation en cours… <b>$done</b> images prêtes sur $n. La page continue toute seule, tu peux la laisser ouverte.", "준비 중… 이미지 {$n}개 중 <b>{$done}</b>개가 준비되었습니다. 페이지가 알아서 계속되니 열어 두기만 하면 됩니다.")
                     : tr("Everything is ready: <b>$n</b> pictures, in every size.", "Tout est prêt : <b>$n</b> images, en toutes tailles.", "모두 준비되었습니다. 이미지 <b>{$n}</b>개, 모든 크기."); ?></p>
</body></html>
