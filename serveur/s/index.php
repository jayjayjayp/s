<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/ : the site in one answer. This page keeps a copy of index.html from GitHub, refreshed every minute,
   and puts the texts and pictures of content.php inside it, so the visitor waits for nothing else before the first image.
   To look at a version on a branch of GitHub before it goes on the site: jjpo.us/s/index.php?b=name-of-the-branch
   Nothing to edit in this file. */
/* ---------- visit counts: no cookie, nothing kept in the visitor's browser, no address kept, no outside service.
   A visit is one opening of the site; a visitor, one browser on one day: a hash of its address and its browser with a word drawn
   for that day only, forgotten the next day (so a visitor who comes back another day counts again). The robots, and the visits of
   someone signed in to the CMS, are not counted. One file per day in cache/stats/ (not readable from outside). cms.php reads them
   (cms.php?stats) and sends the report by mail. ---------- */
function st_dir() { $d = __DIR__ . '/cache/stats'; if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }
function st_day($t = null) { $d = new DateTime('@' . ($t ?? time())); $d->setTimezone(new DateTimeZone('Asia/Seoul')); return $d->format('Y-m-d'); }
function st_bot($ua) { return $ua === '' || preg_match('/bot\b|bot\/|crawl|spider|slurp|yeti|daumoa|facebookexternalhit|meta-externalagent|preview|headless|lighthouse|pingdom|uptime|monitor|curl|wget|python|java\/|go-http|okhttp|httpclient|scrapy|phantom|selenium|puppeteer|playwright|embedly|kakaotalk-scrap|whatsapp\/|telegrambot|discordbot|gptbot|claude|perplexity|bytespider|petalbot|semrush|ahrefs|mj12/i', $ua); }
function st_skip() { return st_bot((string)($_SERVER['HTTP_USER_AGENT'] ?? '')) || !empty($_COOKIE['cms']) || stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false; }
function st_edit($day, $fn) {
  $f = st_dir() . "/$day.json"; $h = @fopen($f, 'c+'); if (!$h) return;
  flock($h, LOCK_EX); $j = json_decode((string)stream_get_contents($h), true); if (!is_array($j)) $j = [];
  $fn($j); ftruncate($h, 0); rewind($h); fwrite($h, json_encode($j, JSON_UNESCAPED_UNICODE)); fflush($h); flock($h, LOCK_UN); fclose($h);
}
function st_salt($day) {                 /* the word of the day; a new day: the old word is deleted and the days before keep only their number of visitors */
  $f = st_dir() . "/salt-$day";
  if (!is_file($f)) {
    foreach (glob(st_dir() . '/salt-*') ?: [] as $o) @unlink($o);
    @file_put_contents($f, bin2hex(random_bytes(16)), LOCK_EX);
    foreach (glob(st_dir() . '/2*.json') ?: [] as $o) { $d = basename($o, '.json'); if ($d !== $day) st_edit($d, function (&$j) { if (isset($j['u'])) { $j['vis'] = count($j['u']); unset($j['u']); } }); }
  }
  return (string)@file_get_contents($f);
}
function st_ref($r) {                    /* where a visitor came from: [kind, name]; kinds: s search, o social, l link */
  $h = strtolower((string)parse_url($r, PHP_URL_HOST)); $h = preg_replace('/^(www|m|l|lm|mobile)\./', '', $h);
  if ($h === '' || preg_match('/(^|\.)jjpo\.us$/', $h)) return null;
  foreach (['google' => 'Google', 'bing' => 'Bing', 'naver' => 'Naver', 'daum' => 'Daum', 'duckduckgo' => 'DuckDuckGo', 'yahoo' => 'Yahoo', 'baidu' => 'Baidu', 'ecosia' => 'Ecosia', 'yandex' => 'Yandex', 'qwant' => 'Qwant', 'zum' => 'Zum', 'perplexity' => 'Perplexity', 'chatgpt' => 'ChatGPT'] as $k => $n)
    if (preg_match('/(^|\.)' . $k . '\./', $h) && !preg_match('/^(mail|blog|cafe|map|maps|docs|drive)\./', $h)) return ['s', $n];
  foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'fb' => 'Facebook', 't.co' => 'X', 'x.com' => 'X', 'twitter' => 'X', 'linkedin' => 'LinkedIn', 'lnkd' => 'LinkedIn', 'kakao' => 'Kakao', 'youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'threads' => 'Threads', 'pinterest' => 'Pinterest', 'reddit' => 'Reddit', 'blog.naver' => 'Naver Blog', 'band.us' => 'Band', 'weibo' => 'Weibo', 'xiaohongshu' => 'Xiaohongshu', 'wechat' => 'WeChat'] as $k => $n)
    if (preg_match('/(^|\.)' . preg_quote($k, '/') . '(\.|$)/', $h)) return ['o', $n];
  return ['l', $h];
}
function st_hit($o) {                    /* one event sent by the page (index.php?hit) */
  if (st_skip() || !is_array($o)) return;
  $t = (string)($o['t'] ?? ''); $w = preg_match('/^[a-z0-9-]{1,80}$/', (string)($o['w'] ?? '')) ? $o['w'] : '';
  if (!in_array($t, ['v', 'w', 'p', 'q'], true) || ($t !== 'v' && $w === '')) return;
  $day = st_day(); $salt = st_salt($day);
  st_edit($day, function (&$j) use ($t, $w, $o, $salt) {
    $inc = function (&$a, $k, $n = 1) { if (!isset($a[$k])) $a[$k] = 0; $a[$k] += $n; };
    if ($t === 'v') {
      $j['v'] = ($j['v'] ?? 0) + 1;
      $u = substr(hash('sha256', $salt . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 12); $j['u'][$u] = 1;
      $r = st_ref((string)($o['r'] ?? '')); $land = preg_match('/^[a-z0-9-]{1,80}$/', (string)($o['e'] ?? '')) ? $o['e'] : 'reel';
      $rk = $r ? $r[0] . '|' . $r[1] : 'd|'; $inc($j['r'], $rk); if ($r && $r[0] === 'l') { if (!isset($j['rl'][$r[1]])) $j['rl'][$r[1]] = []; $inc($j['rl'][$r[1]], $land); }
      $inc($j['e'], $land);
      $z = (string)($o['z'] ?? ''); if (preg_match('#^[A-Za-z_]+(/[A-Za-z_\-+0-9]+){0,2}$#', $z)) $inc($j['c'], $z);
      $l = (string)($o['l'] ?? ''); if (in_array($l, ['en', 'fr', 'kr'], true)) $inc($j['l'], $l);
      $bl = strtolower(substr((string)($o['b'] ?? ''), 0, 2)); if (preg_match('/^[a-z]{2}$/', $bl)) $inc($j['bl'], $bl);
      $inc($j['d'], !empty($o['m']) ? 'm' : 'c');
    } elseif ($t === 'w') $inc($j['w'], $w);
    elseif ($t === 'p') $inc($j['p'], $w);
    else { $f = max(0, min(1, (float)($o['f'] ?? 0))); if (!isset($j['q'][$w])) $j['q'][$w] = [0, 0]; $j['q'][$w][0] = round($j['q'][$w][0] + $f, 3); $j['q'][$w][1]++; }
  });
}
function st_dl($name) { if (st_skip()) return; st_edit(st_day(), function (&$j) use ($name) { if (!isset($j['dl'][$name])) $j['dl'][$name] = 0; $j['dl'][$name]++; }); }
/* the counts of several days added together; from and to are days (Y-m-d, Seoul time), both included */
function st_sum($from, $to) {
  $S = ['days' => 0, 'v' => 0, 'vis' => 0, 'w' => [], 'p' => [], 'q' => [], 'r' => [], 'rl' => [], 'e' => [], 'c' => [], 'l' => [], 'bl' => [], 'd' => [], 'dl' => [], 'by' => []];
  $add = function (&$a, $b) { foreach ((array)$b as $k => $n) { if (!isset($a[$k])) $a[$k] = 0; $a[$k] += $n; } };
  for ($t = strtotime("$from 12:00"); st_day($t) <= $to; $t += 86400) { $d = st_day($t);
    $j = json_decode((string)@file_get_contents(st_dir() . "/$d.json"), true); $vis = 0; $v = 0;
    if (is_array($j)) { $v = $j['v'] ?? 0; $vis = isset($j['u']) ? count($j['u']) : ($j['vis'] ?? 0); $S['days']++;
      foreach (['w', 'p', 'r', 'e', 'c', 'l', 'bl', 'd', 'dl'] as $k) $add($S[$k], $j[$k] ?? []);
      foreach ($j['q'] ?? [] as $w => $q) { if (!isset($S['q'][$w])) $S['q'][$w] = [0, 0]; $S['q'][$w][0] += $q[0]; $S['q'][$w][1] += $q[1]; }
      foreach ($j['rl'] ?? [] as $h => $ls) { if (!isset($S['rl'][$h])) $S['rl'][$h] = []; $add($S['rl'][$h], $ls); } }
    $S['v'] += $v; $S['vis'] += $vis; $S['by'][$d] = [$v, $vis]; }
  foreach (['w', 'p', 'r', 'e', 'c', 'l', 'bl', 'd', 'dl'] as $k) arsort($S[$k]);
  return $S;
}
function st_first() { $l = glob(st_dir() . '/2*.json') ?: []; sort($l); return $l ? basename($l[0], '.json') : ''; }
/* the settings the CMS keeps on the server (report by mail, verification codes): cache/settings.json, not readable from outside, never on GitHub */
function st_settings() { $j = json_decode((string)@file_get_contents(__DIR__ . '/cache/settings.json'), true); return is_array($j) ? $j : []; }
/* countries, from the visitor's time zone (the page sends it; no address is looked up) */
function st_country($tz) {
  static $Z = ['Asia/Seoul'=>'KR','Asia/Tokyo'=>'JP','Asia/Shanghai'=>'CN','Asia/Chongqing'=>'CN','Asia/Urumqi'=>'CN','Asia/Hong_Kong'=>'HK','Asia/Macau'=>'MO','Asia/Taipei'=>'TW','Asia/Singapore'=>'SG','Asia/Bangkok'=>'TH','Asia/Ho_Chi_Minh'=>'VN','Asia/Saigon'=>'VN','Asia/Jakarta'=>'ID','Asia/Manila'=>'PH','Asia/Kolkata'=>'IN','Asia/Calcutta'=>'IN','Asia/Dubai'=>'AE','Asia/Kuala_Lumpur'=>'MY','Asia/Ulaanbaatar'=>'MN','Asia/Jerusalem'=>'IL','Asia/Tel_Aviv'=>'IL',
    'Australia/Sydney'=>'AU','Australia/Melbourne'=>'AU','Australia/Brisbane'=>'AU','Australia/Perth'=>'AU','Australia/Adelaide'=>'AU','Pacific/Auckland'=>'NZ',
    'Europe/Paris'=>'FR','Europe/Brussels'=>'BE','Europe/London'=>'GB','Europe/Berlin'=>'DE','Europe/Madrid'=>'ES','Atlantic/Canary'=>'ES','Europe/Rome'=>'IT','Europe/Amsterdam'=>'NL','Europe/Zurich'=>'CH','Europe/Lisbon'=>'PT','Europe/Vienna'=>'AT','Europe/Stockholm'=>'SE','Europe/Oslo'=>'NO','Europe/Copenhagen'=>'DK','Europe/Helsinki'=>'FI','Europe/Warsaw'=>'PL','Europe/Prague'=>'CZ','Europe/Dublin'=>'IE','Europe/Athens'=>'GR','Europe/Istanbul'=>'TR','Europe/Moscow'=>'RU','Europe/Luxembourg'=>'LU','Europe/Monaco'=>'MC','Europe/Budapest'=>'HU','Europe/Bucharest'=>'RO','Europe/Kiev'=>'UA','Europe/Kyiv'=>'UA',
    'America/New_York'=>'US','America/Chicago'=>'US','America/Denver'=>'US','America/Los_Angeles'=>'US','America/Phoenix'=>'US','America/Anchorage'=>'US','America/Detroit'=>'US','Pacific/Honolulu'=>'US','America/Toronto'=>'CA','America/Vancouver'=>'CA','America/Montreal'=>'CA','America/Edmonton'=>'CA','America/Halifax'=>'CA',
    'America/Mexico_City'=>'MX','America/Sao_Paulo'=>'BR','America/Argentina/Buenos_Aires'=>'AR','America/Buenos_Aires'=>'AR','America/Santiago'=>'CL','America/Bogota'=>'CO','America/Lima'=>'PE',
    'Africa/Johannesburg'=>'ZA','Africa/Cairo'=>'EG','Africa/Casablanca'=>'MA','Africa/Lagos'=>'NG','Africa/Abidjan'=>'CI','Africa/Dakar'=>'SN','Africa/Tunis'=>'TN','Africa/Algiers'=>'DZ',
    'Indian/Reunion'=>'RE','America/Martinique'=>'MQ','America/Guadeloupe'=>'GP','Pacific/Tahiti'=>'PF','Pacific/Noumea'=>'NC'];
  return $Z[$tz] ?? '';
}
function st_cname($c, $lang) {
  static $N = ['KR'=>['South Korea','Corée du Sud','대한민국'],'JP'=>['Japan','Japon','일본'],'CN'=>['China','Chine','중국'],'HK'=>['Hong Kong','Hong Kong','홍콩'],'MO'=>['Macau','Macao','마카오'],'TW'=>['Taiwan','Taïwan','대만'],'SG'=>['Singapore','Singapour','싱가포르'],'TH'=>['Thailand','Thaïlande','태국'],'VN'=>['Vietnam','Viêt Nam','베트남'],'ID'=>['Indonesia','Indonésie','인도네시아'],'PH'=>['Philippines','Philippines','필리핀'],'IN'=>['India','Inde','인도'],'AE'=>['United Arab Emirates','Émirats arabes unis','아랍에미리트'],'MY'=>['Malaysia','Malaisie','말레이시아'],'MN'=>['Mongolia','Mongolie','몽골'],'IL'=>['Israel','Israël','이스라엘'],
    'AU'=>['Australia','Australie','호주'],'NZ'=>['New Zealand','Nouvelle-Zélande','뉴질랜드'],'FR'=>['France','France','프랑스'],'BE'=>['Belgium','Belgique','벨기에'],'GB'=>['United Kingdom','Royaume-Uni','영국'],'DE'=>['Germany','Allemagne','독일'],'ES'=>['Spain','Espagne','스페인'],'IT'=>['Italy','Italie','이탈리아'],'NL'=>['Netherlands','Pays-Bas','네덜란드'],'CH'=>['Switzerland','Suisse','스위스'],'PT'=>['Portugal','Portugal','포르투갈'],'AT'=>['Austria','Autriche','오스트리아'],'SE'=>['Sweden','Suède','스웨덴'],'NO'=>['Norway','Norvège','노르웨이'],'DK'=>['Denmark','Danemark','덴마크'],'FI'=>['Finland','Finlande','핀란드'],'PL'=>['Poland','Pologne','폴란드'],'CZ'=>['Czechia','Tchéquie','체코'],'IE'=>['Ireland','Irlande','아일랜드'],'GR'=>['Greece','Grèce','그리스'],'TR'=>['Türkiye','Turquie','튀르키예'],'RU'=>['Russia','Russie','러시아'],'LU'=>['Luxembourg','Luxembourg','룩셈부르크'],'MC'=>['Monaco','Monaco','모나코'],'HU'=>['Hungary','Hongrie','헝가리'],'RO'=>['Romania','Roumanie','루마니아'],'UA'=>['Ukraine','Ukraine','우크라이나'],
    'US'=>['United States','États-Unis','미국'],'CA'=>['Canada','Canada','캐나다'],'MX'=>['Mexico','Mexique','멕시코'],'BR'=>['Brazil','Brésil','브라질'],'AR'=>['Argentina','Argentine','아르헨티나'],'CL'=>['Chile','Chili','칠레'],'CO'=>['Colombia','Colombie','콜롬비아'],'PE'=>['Peru','Pérou','페루'],
    'ZA'=>['South Africa','Afrique du Sud','남아프리카공화국'],'EG'=>['Egypt','Égypte','이집트'],'MA'=>['Morocco','Maroc','모로코'],'NG'=>['Nigeria','Nigeria','나이지리아'],'CI'=>["Côte d'Ivoire","Côte d'Ivoire",'코트디부아르'],'SN'=>['Senegal','Sénégal','세네갈'],'TN'=>['Tunisia','Tunisie','튀니지'],'DZ'=>['Algeria','Algérie','알제리'],
    'RE'=>['Réunion','La Réunion','레위니옹'],'MQ'=>['Martinique','Martinique','마르티니크'],'GP'=>['Guadeloupe','Guadeloupe','과들루프'],'PF'=>['French Polynesia','Polynésie française','프랑스령 폴리네시아'],'NC'=>['New Caledonia','Nouvelle-Calédonie','누벨칼레도니']];
  $i = $lang === 'fr' ? 1 : ($lang === 'kr' ? 2 : 0); return isset($N[$c]) ? $N[$c][$i] : $c;
}
function st_countries($S) { $o = []; foreach ($S['c'] as $tz => $n) { $c = st_country($tz) ?: ('~' . (explode('/', $tz)[1] ?? $tz)); $o[$c] = ($o[$c] ?? 0) + $n; } arsort($o); return $o; }
function st_title($slug) {                 /* a work's title in English, from the site's copy of the texts */
  static $T = []; if (isset($T[$slug])) return $T[$slug];
  $t = (string)@file_get_contents(__DIR__ . "/cache/content/$slug/work.txt");
  return $T[$slug] = preg_match('/^TITLE\s*\n(?:.*\n)*?\s*EN\s+(.+)$/m', $t, $m) ? trim($m[1]) : ($slug === 'about' ? 'Video artist' : ($slug === 'reel' ? 'Reel' : $slug));
}
/* the report by mail: plain text, in the language chosen in the settings */
function st_report($from, $to, $lang) {
  $tr = fn($en, $fr, $kr) => $lang === 'fr' ? $fr : ($lang === 'kr' ? $kr : $en);
  $S = st_sum($from, $to); $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
  $P = st_sum(st_day(strtotime("$from 12:00") - $days * 86400), st_day(strtotime("$from 12:00") - 86400));
  $cmp = function ($a, $b) use ($tr) { if (!$b) return ''; $d = round(($a - $b) / $b * 100); return ' (' . ($d >= 0 ? '+' : '') . $d . ' % ' . $tr('vs the period before', 'par rapport à la période d’avant', '이전 기간 대비') . ')'; };
  $dd = fn($d) => $lang === 'kr' ? str_replace('-', '.', $d) : implode('/', array_reverse(explode('-', $d)));
  $L = []; $L[] = 'jjpo.us · ' . $tr('Visits from ', 'Visites du ', '방문 ') . $dd($from) . $tr(' to ', ' au ', ' ~ ') . $dd($to); $L[] = '';
  $L[] = $tr('Visits', 'Visites', '방문') . ' : ' . $S['v'] . $cmp($S['v'], $P['v']);
  $L[] = $tr('Visitors (each day, added up)', 'Visiteurs (chaque jour, additionnés)', '방문자 (하루 단위 합계)') . ' : ' . $S['vis'] . $cmp($S['vis'], $P['vis']);
  $f = st_first(); if ($f) $L[] = $tr('Counted since ', 'Comptées depuis le ', '집계 시작일: ') . $dd($f) . '.';
  $sec = function ($title, $rows, $max = 10) use (&$L) { if (!$rows) return; $L[] = ''; $L[] = $title; $i = 0; foreach ($rows as $k => $v) { if ($i++ >= $max) break; $L[] = '  ' . $k . ' : ' . $v; } };
  $w = []; foreach ($S['w'] as $s => $n) { $q = $S['q'][$s] ?? null; $w[st_title($s)] = $n . ' ' . $tr('views', 'vues', '조회') . (($S['p'][$s] ?? 0) ? ', ' . $S['p'][$s] . ' ' . $tr('films started', 'films lancés', '영상 재생') : '') . ($q && $q[1] ? ', ' . round($q[0] / $q[1] * 100) . ' % ' . $tr('watched on average', 'regardés en moyenne', '평균 시청') : ''); }
  $sec($tr('Works most viewed', 'Œuvres les plus vues', '가장 많이 본 작품'), $w);
  $r = []; foreach ($S['r'] as $k => $n) { [$kd, $nm] = explode('|', $k, 2); $r[$kd === 'd' ? $tr('Direct (address typed, bookmark, app)', 'Accès direct (adresse tapée, favori, appli)', '직접 방문 (주소 입력, 즐겨찾기, 앱)') : $nm] = $n; }
  $sec($tr('Where the visitors came from', 'Provenance des visiteurs', '유입 경로'), $r);
  $c = []; foreach (st_countries($S) as $k => $n) $c[$k[0] === '~' ? substr($k, 1) : st_cname($k, $lang)] = $n; $sec($tr('Countries (from the time zone)', 'Pays (d’après le fuseau horaire)', '국가 (시간대 기준)'), $c);
  $sec($tr('Phone or computer', 'Téléphone ou ordinateur', '휴대폰 또는 컴퓨터'), array_combine(array_map(fn($k) => $k === 'm' ? $tr('Phone, tablet', 'Téléphone, tablette', '휴대폰, 태블릿') : $tr('Computer', 'Ordinateur', '컴퓨터'), array_keys($S['d'])), $S['d']));
  $dl = []; foreach ($S['dl'] as $k => $n) { [$a, $b] = explode('-', $k); $dl[($a === 'cv' ? 'CV' : 'Portfolio') . ' ' . strtoupper($b)] = $n; } $sec($tr('PDF downloaded', 'PDF téléchargés', 'PDF 다운로드'), $dl);
  $L[] = ''; $L[] = $tr('All the figures: ', 'Tous les chiffres : ', '자세한 통계: ') . 'https://jjpo.us/s/cms.php?stats';
  $L[] = $tr('No cookie, no address kept; robots and your own visits signed in to the CMS are not counted.', 'Sans cookie, aucune adresse gardée ; les robots et tes propres visites connectées au CMS ne sont pas comptés.', '쿠키 없이, 주소를 저장하지 않으며, 로봇과 CMS에 로그인한 본인의 방문은 세지 않습니다.');
  return [$tr('jjpo.us visits, ', 'Visites de jjpo.us, ', 'jjpo.us 방문, ') . $dd($from) . ' – ' . $dd($to), implode("\n", $L)];
}
function st_mail($to, $subject, $body) {
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  $h = 'From: jjpo.us <' . $to . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
  return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h);
}
/* the report goes by itself when it is due (the 1st of the month or Monday, from 8 in the morning, Seoul time), after a page has been sent:
   no task to set on the server. Kept in cache/report.json: the last period sent */
function st_report_due() {
  $C = st_settings(); $f = $C['report'] ?? ''; $to = (string)($C['report_to'] ?? '');
  if (!in_array($f, ['month', 'week'], true) || !filter_var($to, FILTER_VALIDATE_EMAIL)) return;
  $now = new DateTime('now', new DateTimeZone('Asia/Seoul')); if ((int)$now->format('G') < 8) return;
  if ($f === 'month') { $key = $now->format('Y-m'); $a = (clone $now)->modify('first day of last month')->format('Y-m-d'); $b = (clone $now)->modify('last day of last month')->format('Y-m-d'); }
  else { $mon = (clone $now)->modify('monday this week'); $key = $mon->format('o-\WW'); $a = (clone $mon)->modify('-7 days')->format('Y-m-d'); $b = (clone $mon)->modify('-1 day')->format('Y-m-d'); }
  $rf = __DIR__ . '/cache/report.json'; $h = @fopen($rf, 'c+'); if (!$h || !flock($h, LOCK_EX | LOCK_NB)) return;
  $R = json_decode((string)stream_get_contents($h), true) ?: [];
  if (($R['sent'] ?? '') === "$f:$key" || (($R['tried'] ?? 0) > time() - 3600 && ($R['try_key'] ?? '') === "$f:$key")) { flock($h, LOCK_UN); fclose($h); return; }
  [$sub, $body] = st_report($a, $b, $C['report_lang'] ?? 'fr');
  $ok = st_mail($to, $sub, $body); $R = $ok ? ['sent' => "$f:$key", 'at' => time()] : $R + ['tried' => time(), 'try_key' => "$f:$key"];
  ftruncate($h, 0); rewind($h); fwrite($h, json_encode($R)); flock($h, LOCK_UN); fclose($h);
}
if (defined('STATS_LIB')) return;          /* cms.php takes the functions above, and nothing else of this page */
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
/* index.php?hit: one event of the visit counts, sent by the page (see st_hit) */
if (isset($_GET['hit'])) { if ($_SERVER['REQUEST_METHOD'] === 'POST') st_hit(json_decode((string)file_get_contents('php://input', false, null, 0, 4000), true)); http_response_code(204); exit; }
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
  st_dl("{$m[1]}-{$m[2]}");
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
$BUDGET = 0.3; $INCLUDED = true;
ob_start(); include $HERE . '/content.php'; $json = ob_get_clean();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$json = str_replace(['</', '<!--'], ['<\/', '<\!--'], $json);   /* nothing in the texts can close the script */
$head = '<script>window.HASHROUTE=1;window.CONTENT_DATA=' . ($json ?: 'null') . '</script><meta name="robots" content="noindex,nofollow">';
/* where the page sends its visit counts, and the codes that prove to Google and Naver that the site is JJ's (set in the CMS settings) */
$head .= '<meta name="hit" content="' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/index.php?hit=1">';
foreach (['google' => 'google-site-verification', 'naver' => 'naver-site-verification'] as $k => $nm) { $c = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)(st_settings()["verify_$k"] ?? '')); if ($c !== '') $head .= '<meta name="' . $nm . '" content="' . $c . '">'; }
echo preg_replace('/<head>/i', '<head>' . $head, $html, 1);

/* after the page has left: the report by mail, when it is due */
if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); @ignore_user_abort(true); st_report_due(); }
/* after the page has left: the site's own update (maj.php?auto), at most every ten minutes, as content.php asked */
if (!empty($MAJ_DUE) && @touch($CACHE . '/maj-ping') && function_exists('fastcgi_finish_request')) {
  @file_get_contents('https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/maj.php?auto=1', false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us auto\r\n", 'timeout' => 3]]));   /* a fixed host: never one that a visitor's request names */
}
/* after the page has left: if pictures are still to prepare, prepare.php works on them for a while (at most once a minute), and no visitor waits */
if (!empty($PENDING) && function_exists('fastcgi_finish_request')) {
  $stamp = $CACHE . '/prepare-stamp';
  if (!is_file($stamp) || time() - filemtime($stamp) > 60) {
    @touch($stamp); fastcgi_finish_request(); @ignore_user_abort(true); @set_time_limit(60);
    $url = 'https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/prepare.php?json=1';   /* a fixed host: never one that a visitor's request names */
    @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40, 'header' => "User-Agent: jjpo.us\r\n"]]));
  }
}
