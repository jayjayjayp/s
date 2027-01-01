<?php
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */

/* the tools of the CMS (diagnostics, inventories) answer only someone signed in to the CMS: its cookie, checked with the key of secrets.php */
if (!function_exists('cms_signed')) { function cms_signed() { static $ok = null; if ($ok !== null) return $ok; $ok = false;
  $f = __DIR__ . '/secrets.php'; if (!is_file($f)) return false; $sec = @include $f; if (!is_array($sec) || empty($sec['key'])) return false;
  $c = explode('.', (string)($_COOKIE['cms'] ?? '')); if (count($c) !== 3 || (int)$c[0] <= time()) return false;
  return $ok = hash_equals(hash_hmac('sha256', $c[0] . '.' . $c[1], hex2bin($sec['key'])), $c[2]); } }
/* a few protections for every answer: no guessing of types, no full address sent to other sites, https only */
if (!headers_sent()) { header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: strict-origin-when-cross-origin'); if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000'); }
/* jjpo.us/s/ : the site in one answer. This page keeps a copy of index.html from GitHub, refreshed at each new version (GitHub calls maj.php?auto&push), and once an hour as a net,
   and puts the texts and pictures of content.php inside it, so the visitor waits for nothing else before the first image.
   To look at a version on a branch of GitHub before it goes on the site: jjpo.us/s/index.php?b=name-of-the-branch
   Nothing to edit in this file. */
/* ---------- visit counts: no cookie, nothing kept in the visitor's browser, no address kept, no outside service.
   A visit is one opening of the site; a visitor, one browser on one day: a hash of its address and its browser with a word drawn
   for that day only, forgotten the next day (so a visitor who comes back another day counts again). The robots, and the visits of
   someone signed in to the CMS, are not counted. One file per day in cache/stats/ (not readable from outside). cms.php reads them
   (cms.php?stats) and sends the report by mail. ---------- */
function guard_dirs() { $root = dirname(__DIR__); $f = __DIR__ . '/cache/guard.txt'; if (is_file($f) && time() - filemtime($f) < 86400) return; @touch($f);
  $noexec = "# written by the site: no script runs in this folder\n<FilesMatch \"\\.(php|phtml|phar|php\\d|pht|cgi|pl|py|sh)$\">\n  Require all denied\n</FilesMatch>\nOptions -ExecCGI\n";
  foreach ([__DIR__ . '/img', $root . '/img', $root . '/files'] as $d) if (is_dir($d) && !is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", $noexec);
  foreach ([__DIR__ . '/cache', __DIR__ . '/maj-sauvegarde'] as $d) if (is_dir($d) && !is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\nDeny from all\n");
  /* the files of keys and settings answer nobody from outside (they show nothing anyway, being PHP) */
  $h = __DIR__ . '/.htaccess'; $t = is_file($h) ? (string)file_get_contents($h) : '';
  if (strpos($t, '# BEGIN private files') === false) @file_put_contents($h, rtrim($t) . "\n\n# BEGIN private files\n<FilesMatch \"^(secrets|config|code-installation)\\.php$\">\n  Require all denied\n</FilesMatch>\n# END private files\n", LOCK_EX); }
guard_dirs();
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
/* ---------- for the search engines: each page (the home, the Video artist page, each work) in each language has its own address, title,
   description, picture, links to its other languages, and its words in the first answer, before any script: what a search engine reads
   without running the page. The visitor sees nothing of it: the page's script takes it away at once and draws the site as always ---------- */
function seo_txt($s) { $s = preg_replace('/\{[crj]\}/', '', (string)$s); $s = preg_replace('/\[([^\]]+)\]\((?:https?:\/\/|mailto:)[^\s)]+\)/u', '$1', (string)$s); return trim(preg_replace('/\s+/u', ' ', str_replace(['*', '_'], '', $s))); }
function seo_cut($s, $n = 158) { $s = seo_txt($s); if (mb_strlen($s) <= $n) return $s; $c = mb_substr($s, 0, $n); $p = mb_strrpos($c, ' '); return rtrim(mb_substr($c, 0, $p ?: $n), ' ,;:.') . '…'; }
function seo_url($base, $l, $p) { return 'https://jjpo.us' . $base . ($l === 'en' || $l === '' ? '' : "$l/") . ($p !== '' ? "$p/" : ''); }
function seo($json, $page, $lang, $base) {
  $D = json_decode((string)$json, true); if (!is_array($D)) return ['', '', ''];
  $W = $D['works'] ?? []; $S = $D['site'] ?? []; $l = $lang ?: 'en'; $hl = ['en' => 'en', 'fr' => 'fr', 'kr' => 'ko'];
  if ($page !== '' && $page !== 'about' && !isset($W[$page])) $page = '';
  $e = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8'); $tx = fn($w, $k) => $w["$k-$l"] ?? $w["$k-en"] ?? $w[$k] ?? '';
  $name = $l === 'kr' ? '장줄리앙 푸스' : 'Jean-Julien Pous';
  $img = function ($w) use ($base) { foreach ($w['pictures'] ?? [] as $p) { if (empty($p['file'])) continue; $sz = array_values(array_filter($p['sizes'] ?? [], fn($x) => $x <= 1600));
      return 'https://jjpo.us/s/img/' . ($sz ? '_t/' . end($sz) . '/' . ($w['dir'] ?? '') . preg_replace('/\.\w+$/', '.jpg', $p['file']) : ($w['dir'] ?? '') . $p['file']); } return ''; };
  $HOME = ['en' => ['Jean-Julien Pous · video artist, video installations, films, animation', 'Jean-Julien Pous, French video artist and filmmaker based between France and Korea: video installations, films and animation for museums, including the National Museum of Korea.'],
           'fr' => ['Jean-Julien Pous · artiste vidéo, installations vidéo, films, animation', 'Jean-Julien Pous, artiste vidéo et réalisateur français, entre la France et la Corée : installations vidéo, films et animation pour des musées, dont le Musée national de Corée.'],
           'kr' => ['장줄리앙 푸스 · 영상 작가, 미디어아트, 비디오 설치, 영상, 애니메이션', '장줄리앙 푸스(Jean-Julien Pous), 프랑스와 한국을 오가는 프랑스 영상 작가. 국립중앙박물관 등 박물관을 위한 비디오 설치, 영상, 애니메이션, 미디어아트.']];
  $ABOUT = ['en' => 'Video artist', 'fr' => 'Artiste vidéo', 'kr' => '영상 작가'];
  foreach ($ABOUT as $k_ => $v_) if (!empty($S["abouttitle-$k_"])) $ABOUT[$k_] = $S["abouttitle-$k_"];   /* the title as corrected with the pencil */
  $person = ['@type' => 'Person', '@id' => 'https://jjpo.us/#person', 'name' => 'Jean-Julien Pous', 'alternateName' => ['장줄리앙 푸스', '布晓光'], 'url' => 'https://jjpo.us/', 'jobTitle' => ['en' => 'Video artist and filmmaker', 'fr' => 'Artiste vidéo et réalisateur', 'kr' => '영상 작가'][$l], 'nationality' => 'French', 'knowsLanguage' => ['fr', 'en', 'ko', 'zh'], 'sameAs' => array_values(array_filter($S['contact'] ?? [], fn($c) => strpos($c, 'http') === 0))];
  $ld = [$person];
  if ($page === '') { [$title, $desc] = $HOME[$l]; $image = ''; foreach ($S['index'] ?? [] as $s) if (isset($W[$s]) && ($image = $img($W[$s]))) break; }
  elseif ($page === 'about') { $title = $ABOUT[$l] . ' · ' . $name; $desc = seo_cut(explode("\n", (string)($S["about-$l"] ?? ''))[0] . ' ' . (explode("\n\n", (string)($S["about-$l"] ?? ''))[1] ?? '')); $image = ''; $ld[0] += ['description' => seo_cut($S["about-$l"] ?? '', 300)]; }
  else { $w = $W[$page]; $t = seo_txt($tx($w, 'title')); $type = seo_txt(explode(' · ', (string)$tx($w, 'subtitle'))[0]); if (preg_match('/installation|설치/iu', (string)$tx($w, 'category'))) $type = ['en' => 'Video installation', 'fr' => 'Installation vidéo', 'kr' => '비디오 설치'][$l] ?? $type;   /* the page shows Installation or Single channel; the search engines keep the words people search with */ $title = $t . ($type !== '' ? ', ' . mb_strtolower(mb_substr($type, 0, 1)) . mb_substr($type, 1) : '') . ' · ' . $name;
    $desc = seo_cut(explode("\n\n", (string)$tx($w, 'text'))[0]); $f0 = explode(' | ', (string)(($w['films'] ?? [])[0] ?? ''))[0]; $image = $img($w) ?: (preg_match('/^[0-9a-f-]{36}$/', $f0) ? ($w['posters'][$f0] ?? '') : ''); $year = preg_match('/\b(19|20)\d{2}\b/', (string)$tx($w, 'subtitle'), $m) ? $m[0] : '';
    $by = ''; foreach ((array)($w["credits-$l"] ?? $w['credits'] ?? []) as $c) if (preg_match('/^(Commissioned by|Production :|.+제공$)/u', $c)) $by = $c;
    $art = ['@type' => 'VisualArtwork', 'name' => $t, 'url' => seo_url($base, $l, $page), 'creator' => ['@id' => 'https://jjpo.us/#person'], 'description' => seo_cut($tx($w, 'text'), 500), 'inLanguage' => $hl[$l]] + ($type !== '' ? ['artform' => $type] : []) + ($year ? ['dateCreated' => $year] : []) + ($image ? ['image' => $image] : []);
    $ld[] = $art;
    $film = explode(' | ', (string)(($w['films'] ?? [])[0] ?? ''))[0];
    if (preg_match('/^[0-9a-f-]{36}$/', $film)) $ld[] = ['@type' => 'VideoObject', 'name' => $t, 'description' => seo_cut($tx($w, 'text'), 300), 'thumbnailUrl' => ($w['posters'][$film] ?? 'https://vz-50877253-d2a.b-cdn.net/' . $film . '/thumbnail.jpg'), 'embedUrl' => 'https://iframe.mediadelivery.net/embed/644842/' . $film, 'creator' => ['@id' => 'https://jjpo.us/#person']] + ($year ? ['dateCreated' => $year] : []); }
  $own = $image; if ($image === '') $image = 'https://jjpo.us/s/img/jean-julien-pous-voyage-et-rencontre-de-la-delegation-diplomatique-01.jpg';   /* the picture for a link shared without one of its own: the one index.html gives */
  $url = seo_url($base, $l, $page);
  $h = '<title>' . $e($title) . '</title><meta name="description" content="' . $e($desc) . '"><link rel="canonical" href="' . $e($url) . '">';
  foreach ($hl as $k => $code) $h .= '<link rel="alternate" hreflang="' . $code . '" href="' . $e(seo_url($base, $k, $page)) . '">';
  $h .= '<link rel="alternate" hreflang="x-default" href="' . $e(seo_url($base, 'en', $page)) . '">';
  $h .= '<meta property="og:title" content="' . $e($title) . '"><meta property="og:description" content="' . $e($desc) . '"><meta property="og:url" content="' . $e($url) . '"><meta property="og:image" content="' . $e($image) . '"><meta property="og:locale" content="' . ['en' => 'en_US', 'fr' => 'fr_FR', 'kr' => 'ko_KR'][$l] . '">';
  $h .= '<script type="application/ld+json">' . str_replace('</', '<\/', json_encode(['@context' => 'https://schema.org', '@graph' => $ld], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</script>';
  /* the words of the page, as the site shows them, for whoever reads it without running the script */
  $alt = fn($w, $n) => seo_txt($tx($w, 'title')) . (preg_match('/\b(19|20)\d{2}\b/', (string)$tx($w, 'subtitle'), $m) ? " ({$m[0]})" : '') . ', Jean-Julien Pous' . ($n ? ', ' . ['en' => 'image', 'fr' => 'image', 'kr' => '이미지'][$l] . ' ' . $n : '');
  $b = '<main id="ssr" lang="' . $hl[$l] . '"><p><a href="' . $e(seo_url($base, $l, '')) . '">' . $e($name) . '</a></p>';
  if ($page === '') { $b .= '<h1>' . $e($name) . '</h1><p>' . $e($desc) . '</p>'; }
  elseif ($page === 'about') { $b .= '<h1>' . $e($ABOUT[$l]) . '</h1>'; foreach (preg_split('/\n+/', (string)($S["about-$l"] ?? '')) as $pp) if (trim($pp) !== '') $b .= '<p>' . $e(seo_txt($pp)) . '</p>'; }
  else { $w = $W[$page]; $b .= '<article><h1>' . $e(seo_txt($tx($w, 'title'))) . '</h1><p>' . $e(seo_txt($tx($w, 'subtitle'))) . '</p>' . ($own ? '<img loading="lazy" src="' . $e($own) . '" alt="' . $e($alt($w, 1)) . '">' : '');
    foreach (preg_split('/\n+/', (string)$tx($w, 'text')) as $pp) if (trim($pp) !== '') $b .= '<p>' . $e(seo_txt($pp)) . '</p>';
    $cr = (array)($w["credits-$l"] ?? $w['credits'] ?? []); if ($cr) { $b .= '<h2>' . ['en' => 'Credits', 'fr' => 'Crédits', 'kr' => '크레딧'][$l] . '</h2><ul>'; foreach ($cr as $c) $b .= '<li>' . $e($c) . '</li>'; $b .= '</ul>'; }
    $b .= '</article>'; }
  $b .= '<nav><ul><li><a href="' . $e(seo_url($base, $l, 'about')) . '">' . $e($ABOUT[$l]) . '</a></li>';
  foreach ($S['index'] ?? [] as $s) if (isset($W[$s])) $b .= '<li><a href="' . $e(seo_url($base, $l, $s)) . '">' . $e(seo_txt($tx($W[$s], 'title'))) . '</a></li>';
  $b .= '</ul><p>' . implode(' · ', array_map(fn($k) => '<a href="' . $e(seo_url($base, $k, $page)) . '" hreflang="' . $hl[$k] . '">' . strtoupper($k === 'kr' ? '한' : $k) . '</a>', array_keys($hl))) . '</p></nav></main>'
    . '<script>document.getElementById("ssr").remove()</script>';   /* the visitor never sees it: the site draws itself as always */
  return [$h, $b, ($page !== '' || $lang !== '') ? json_encode(['p' => $page, 'l' => $l]) : ''];
}
/* the addresses of every page and language, made once an hour where they are missing: a folder with one line of PHP (no .htaccess needed) */
function seo_dirs($json, $base, $here) {
  $stamp = "$here/cache/seo-dirs"; if (is_file($stamp) && time() - filemtime($stamp) < 3600) return; @touch($stamp);
  $D = json_decode((string)$json, true); if (!is_array($D) || empty($D['works'])) return;
  $pages = array_merge(['', 'about'], array_keys($D['works'])); $V = '/* seo-1 */';
  foreach (['en', 'fr', 'kr'] as $l) foreach ($pages as $p) { if (in_array($p, ['img', 'cache', 'files', 'portfolio', 'cv', 'content', 'fr', 'kr', 'en', 'maj-sauvegarde'], true)) continue;
    $rel = ($l === 'en' ? '' : "$l/") . ($p !== '' ? $p : ''); if ($rel === '') continue; $d = "$here/" . rtrim($rel, '/'); $depth = substr_count(rtrim($rel, '/'), '/') + 1;
    $code = "<?php $V \$PAGE = " . var_export($p, true) . "; \$PAGE_LANG = '$l'; \$PAGE_BASE = " . var_export($base, true) . "; require dirname(__DIR__" . ($depth > 1 ? ", $depth" : '') . ") . '/index.php';\n";
    if ((is_dir($d) || @mkdir($d, 0755, true)) && @file_get_contents("$d/index.php") !== $code) @file_put_contents("$d/index.php", $code); }
}
/* the folders of the pages (s/breath/, s/fr/breath/…, one line of PHP each) are no longer made: one rule in s/.htaccess sends those addresses to this page,
   which reads the page from the address. Once the rule is written and checked, the folders made by seo_dirs go away: only a folder holding nothing
   but that exact line (never img, content, files, cache, portfolio, cv or any other). What went and what stayed: index.php?seoclean */
const SC_BEGIN = '# BEGIN pages du nouveau site sans dossiers (ecrit par index.php)';
const SC_END = '# END pages du nouveau site sans dossiers';
function seo_clean($here) {
  $stamp = "$here/cache/seo-clean"; if (is_file($stamp) && time() - filemtime($stamp) < 3600) return; @touch($stamp);
  $base = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/') . '/'; if (!preg_match('#^/[a-z0-9/_.\-]*$#i', $base) || $base === '/') return;
  $log = function($a) use ($here) { @file_put_contents("$here/cache/seo-clean.log", json_encode(['at' => date('c')] + $a, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)); };
  $ht = "$here/.htaccess"; $cur = (string)@file_get_contents($ht);
  if (strpos($cur, SC_BEGIN) === false) { if ($cur === '' && is_file($ht)) { $log(['error' => 'cannot read .htaccess']); return; }
    @file_put_contents("$here/cache/htaccess-avant-" . date('Ymd-His') . '.txt', $cur);
    $blk = SC_BEGIN . "\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase $base\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^((fr|kr|en)/)?([a-z0-9-]+/?)?$ index.php [L]\n</IfModule>\n" . SC_END . "\n";
    if (@file_put_contents($ht, rtrim($cur) . "\n\n" . $blk, LOCK_EX) === false) { $log(['error' => 'cannot write .htaccess']); return; } }
  [$st] = rt_get($base . 'fr/zz-verification-adresse/'); if ($st !== 200 && $st !== 302) { $log(['error' => "the rule does not answer ($st): nothing removed"]); return; }
  $re = '#^<\?php /\* seo-1 \*/ \$PAGE = \'[a-z0-9-]*\'; \$PAGE_LANG = \'(en|fr|kr)\'; \$PAGE_BASE = \'[^\'\\\\]*\'; require dirname\(__DIR__(, [23])?\) \. \'/index\.php\';\n$#';
  $keep = ['img', 'cache', 'files', 'portfolio', 'cv', 'content', 'maj-sauvegarde', 'pdf', 'docs', 'tools', 'fr', 'kr', 'en'];
  $gone = []; $left = [];
  $one = function($d) use ($re, $here, &$gone) { if (is_link($d) || !is_dir($d)) return false; $L = @scandir($d); if (!is_array($L)) return false; $L = array_values(array_diff($L, ['.', '..']));
    if ($L !== ['index.php'] || !preg_match($re, (string)@file_get_contents("$d/index.php"))) return false;
    if (@unlink("$d/index.php") && @rmdir($d)) { $gone[] = substr($d, strlen($here) + 1); return true; } return false; };
  foreach (['', 'fr', 'kr', 'en'] as $l) { $root = $l ? "$here/$l" : $here; if (!is_dir($root) || is_link($root)) continue;
    foreach ((array)@scandir($root) as $n) { if ($n === '.' || $n === '..' || (!$l && in_array($n, $keep, true)) || !preg_match('/^[a-z0-9-]{1,80}$/', $n) || !is_dir("$root/$n")) continue;
      if (!$one("$root/$n")) $left[] = ($l ? "$l/" : '') . $n; } }
  foreach (['fr', 'kr', 'en'] as $l) if (is_dir("$here/$l") && !$one("$here/$l")) $left[] = $l;
  $prev = json_decode((string)@file_get_contents("$here/cache/seo-clean.log"), true);
  $log(['gone' => array_merge((array)($prev['gone'] ?? []), $gone), 'gone_now' => count($gone), 'left' => $left]); }
/* index.php?sitemap: the list of the pages for the search engines, each with its three languages */
function seo_sitemap($json, $base) {
  $D = json_decode((string)$json, true); $pages = array_merge(['', 'about'], array_values(array_filter($D['site']['index'] ?? [], fn($s) => isset($D['works'][$s]))));
  $o = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
  foreach ($pages as $p) foreach (['en', 'fr', 'kr'] as $l) { $o .= '<url><loc>' . htmlspecialchars(seo_url($base, $l, $p)) . '</loc>';
    foreach (['en' => 'en', 'fr' => 'fr', 'kr' => 'ko'] as $k => $c) $o .= '<xhtml:link rel="alternate" hreflang="' . $c . '" href="' . htmlspecialchars(seo_url($base, $k, $p)) . '"/>';
    $o .= "</url>\n"; }
  return $o . '</urlset>';
}
/* ---------- which site jjpo.us shows: the new one (this folder, s/) or the old one (Indexhibit).
   The new one is a block of lines at the top of the root .htaccess, between the two lines RT_BEGIN and RT_END; Indexhibit's own lines stay
   under it as they are, and no file of Indexhibit is touched. Back to the old site = the block goes away (by the CMS, by racine.txt on GitHub,
   or by hand over FTP: remove the lines from BEGIN to END, or put back the dated copy .htaccess-avant-nouveau-site-...). ---------- */
const RT_BEGIN = "# BEGIN nouveau site jjpo.us (dossier s/). Pour remettre l'ancien site : enlever ces lignes jusqu'a END.";
const RT_END = '# END nouveau site jjpo.us';
function rt_file() { return dirname(__DIR__) . '/.htaccess'; }
function rt_now() { return strpos((string)@file_get_contents(rt_file()), RT_BEGIN) !== false ? 'new' : 'old'; }
/* the addresses the new site answers (its pages, and the old addresses of its works), kept by rt_auto from the data of the site.
   Every other address stays with Indexhibit: a work that is not on the new site keeps its old page, so that no link sent before is lost */
function rt_pages() { $j = json_decode((string)@file_get_contents(__DIR__ . '/cache/racine/pages.json'), true); return is_array($j) && !empty($j['slugs']) ? $j : null; }
function rt_block() {
  $P = rt_pages(); $q = fn($a) => implode('|', array_map(fn($x) => preg_quote($x, '/'), $a));
  $b = RT_BEGIN . "\n<IfModule mod_rewrite.c>\nRewriteEngine On\n"
    . "# the old test address (jjpo.us/s/) leads to the site, at the root\nRewriteCond %{REQUEST_URI} ^/s/(index\\.html)?$\nRewriteRule ^ / [R=302,L]\n"
    . "# the home page, robots.txt and sitemap.xml: the page of the new site (s/index.php)\nRewriteRule ^(robots\\.txt|sitemap\\.xml)?$ s/index.php [L]\n"
    . "# the portfolio and the CV in PDF\nRewriteRule ^(portfolio|cv)/?$ s/$1/index.php [L]\nRewriteRule ^(portfolio|cv)/(fr|en|kr)/?$ s/$1/$2/index.php [L]\n"
    . "# the CMS, at a short address\nRewriteRule ^cms(\\.php)?/?$ /s/cms.php [R=302,NC,L]\n";
  if (!$P) return $b . "# every other address that is not a file or a folder: the page of the new site\n"
    . "RewriteRule ^cms(\\.php)?/?$ /s/cms.php [R=302,NC,L]\nRewriteRule ^index\\.php$ s/index.php [L]\nRewriteCond %{REQUEST_URI} !^/(s|ndxzstudio|ndxzsite|files)(/|$)\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^ s/index.php [L]\n</IfModule>\n" . RT_END . "\n";
  $sl = $q($P['slugs']); $old = array_values(array_filter((array)($P['old'] ?? []), fn($o) => preg_match('#^[a-z0-9/-]{1,120}$#', $o)));
  $u = fn($re) => "RewriteCond %{REQUEST_URI} !^/s/\nRewriteCond %{THE_REQUEST} ^\\S+\\s/$re/?(\\?\\S*)?\\s\nRewriteRule ^ s/index.php [L]\n";   /* on the address as the browser asked it (the server reads /index/ as index.php before these lines) */
  return $b . "# the pages of the new site, in its three languages\n" . $u('(fr|kr|en)') . $u("((fr|kr|en)/)?(about|index|$sl)")
    . "# the old addresses of the works that are on the new site, and the old lists of works: the new site sends them to their new address\n"
    . $u("((fr|kr|en)/)?(installations|commissions|museums)/($sl)") . ($old ? $u('(' . $q($old) . ')') : '') . $u('(installations|commissions|museums)')
    . "# index.php with any question, and every other address that is not a file or a folder: the new site, which answers 404 with its own page\n"
    . "# (the old site is shown only by the switch of the CMS; its administration ndxzstudio/ and its files are real folders and stay as they are)\n"
    . "RewriteRule ^index\\.php$ s/index.php [L]\nRewriteCond %{REQUEST_URI} !^/(s|ndxzstudio|ndxzsite|files)(/|$)\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^ s/index.php [L]\n</IfModule>\n" . RT_END . "\n";
}
/* one look at an address of this site, by the server itself: [status, body] ([0, ''] when it cannot reach itself) */
function rt_get($path) {
  $h = (string)($_SERVER['HTTP_HOST'] ?? 'jjpo.us'); if (!preg_match('/^[a-z0-9.\-:]+$/i', $h)) $h = 'jjpo.us';
  $b = @file_get_contents((empty($_SERVER['HTTPS']) && $h !== 'jjpo.us' ? 'http://' : 'https://') . $h . $path, false, stream_context_create(['http' => ['timeout' => 12, 'ignore_errors' => true, 'follow_location' => 0, 'header' => "User-Agent: jjpo.us self-check\r\nCache-Control: no-cache\r\n"], 'ssl' => ['verify_peer' => $h === 'jjpo.us']]));
  $st = 0; foreach ($http_response_header ?? [] as $l) if (preg_match('#^HTTP/\S+\s+(\d+)#', $l, $m)) $st = (int)$m[1];
  return [$st, (string)$b];
}
function rt_log($s) { @file_put_contents(__DIR__ . '/cache/racine.log', date('c') . " $s\n", FILE_APPEND | LOCK_EX); }
/* shows the new site ('new') or the old one ('old'): '' when done, else why nothing changed (and the file is as it was) */
function rt_set($want) {
  $f = rt_file(); @mkdir(__DIR__ . '/cache/racine', 0755, true);
  $lk = @fopen(__DIR__ . '/cache/racine/lock', 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return 'busy';
  $was = is_file($f) ? (string)file_get_contents($f) : null;
  $rest = preg_replace('/^' . preg_quote(RT_BEGIN, '/') . '.*?' . preg_quote(RT_END, '/') . "\\R?\\R?/s", '', (string)$was);
  $new = $want === 'new' ? rt_block() . ($rest !== '' ? "\n" . $rest : '') : $rest;
  if ($new === (string)$was) return '';
  $stamp = date('Ymd-His');
  if ($was !== null) { if (!glob(dirname($f) . '/.htaccess-avant-nouveau-site-*')) @copy($f, dirname($f) . "/.htaccess-avant-nouveau-site-$stamp");   /* the file of Indexhibit, once, as it was */
    @file_put_contents(__DIR__ . "/cache/racine/htaccess-$stamp", $was); }
  [$ps] = rt_get('/s/index.php?ping=1');   /* can the server look at itself? then every change is checked, and undone if something breaks */
  $tmp = "$f.tmp-$stamp"; if (@file_put_contents($tmp, $new) !== strlen($new) || !@rename($tmp, $f)) { @unlink($tmp); return 'the file .htaccess of the root could not be written'; }
  if ($ps !== 200) { rt_log("$want unchecked"); return ''; }
  $bad = ''; [$a] = rt_get('/s/index.php?ping=1'); if ($a !== 200) $bad = "s/ answers $a";
  if (!$bad) { [$b, $body] = rt_get('/?selfcheck=' . time()); $isnew = strpos($body, 'CONTENT_DATA') !== false;
    if ($b !== 200 || $isnew !== ($want === 'new')) $bad = "the home page answers $b" . ($b === 200 ? ' with the ' . ($isnew ? 'new' : 'old') . ' site' : ''); }
  if (!$bad) { [$c] = rt_get('/ndxzstudio/'); if ($c >= 500 || $c === 404) $bad = "the administration of Indexhibit answers $c"; }
  if ($bad) { if ($was === null) @unlink($f); else @file_put_contents($f, $was); rt_log("$want cancelled: $bad"); return $bad; }
  rt_log("$want ok"); return '';
}
/* what is asked: the CMS switch (settings site, site_at) or racine.txt on GitHub ("nouveau" or "ancien", then a date): the latest of the two.
   It is applied once, when it changes, so that a change made by hand over FTP is never undone */
function rt_want() {
  $c = __DIR__ . '/cache/racine/github.txt'; @mkdir(dirname($c), 0755, true);
  if (!is_file($c) || time() - filemtime($c) > 3600) { @touch($c); $t = @file_get_contents('https://raw.githubusercontent.com/jayjayjayp/s/main/racine.txt?t=' . time(), false, stream_context_create(['http' => ['timeout' => 5, 'header' => "User-Agent: jjpo.us\r\n"]]));
    if ($t !== false) @file_put_contents($c, $t); }
  $g = preg_split('/\s+/', trim((string)@file_get_contents($c))); $gw = ['nouveau' => 'new', 'ancien' => 'old'][$g[0] ?? ''] ?? ''; $gt = strtotime($g[1] ?? '') ?: 0;
  $s = st_settings(); $sw = in_array($s['site'] ?? '', ['new', 'old'], true) ? $s['site'] : ''; $st = (int)($s['site_at'] ?? 0);
  return $sw !== '' && $st >= $gt ? [$sw, $st] : ($gw !== '' ? [$gw, $gt] : ['', 0]);
}
function rt_auto($json = '') {
  $D = json_decode((string)$json, true);
  if (!empty($D['works'])) { $old = []; foreach ($D['works'] as $w_) foreach ((array)($w_['old'] ?? []) as $o) { $o = trim((string)$o, '/'); if ($o !== '') $old[] = $o; }
    $pg = json_encode(['slugs' => array_values(array_filter(array_keys($D['works']), fn($x) => preg_match('/^[a-z0-9-]{1,80}$/', $x))), 'old' => array_values(array_unique($old))]);
    $pf = __DIR__ . '/cache/racine/pages.json'; @mkdir(dirname($pf), 0755, true);
    if (@file_get_contents($pf) !== $pg) @file_put_contents($pf, $pg, LOCK_EX); }
  if (rt_now() === 'new' && strpos((string)@file_get_contents(rt_file()), rt_block()) === false) rt_set('new');   /* a work added or renamed, or a new version of these lines: the new site answers its addresses */
  [$w, $t] = rt_want(); if ($w === '' || !$t) return; $s = st_settings(); if ((int)($s['site_done'] ?? 0) >= $t) return;
  $r = rt_set($w); if ($r === 'busy') return;
  $s = st_settings(); $s['site_done'] = $t; $s['site_error'] = $r; @file_put_contents(__DIR__ . '/cache/settings.json', json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}
function ndx_db() {
  $root = dirname(__DIR__); $c = '';
  foreach (['/ndxzsite/config/config.php', '/ndxz-studio/config.php', '/ndxzstudio/config.php', '/ndxzsite/config.php'] as $f) if (is_file($root . $f)) { $c = (string)file_get_contents($root . $f); break; }
  if ($c === '') return [null, ''];
  $v = []; if (preg_match_all('/\$indx\[\s*[\'"](\w+)[\'"]\s*\]\s*=\s*[\'"]([^\'"]*)[\'"]/', $c, $m, PREG_SET_ORDER)) foreach ($m as $x) $v[$x[1]] = $x[2];
  if (empty($v['db'])) return [null, ''];
  mysqli_report(MYSQLI_REPORT_OFF); $db = @new mysqli($v['host'] ?? 'localhost', $v['user'] ?? '', $v['pass'] ?? '', $v['db']);
  if (!$db || $db->connect_errno) return [null, ''];
  $db->set_charset('utf8mb4'); $pre = preg_replace('/[^a-z0-9_]/i', '', (string)($v['pre'] ?? 'ndxz_'));
  /* the prefix as the tables really have it (the config may not say it): the one in front of stats_storage */
  if ($r = $db->query("SHOW TABLES LIKE '%stats_storage'")) while ($t = $r->fetch_row()) if (preg_match('/^(ndxz\w*_)stats_storage$/', $t[0], $m)) { $pre = $m[1]; break; }
  return [$db, $pre];
}
/* the old site's figures (Indexhibit), read only, kept as totals in cache/ndx-stats.json: by month since 2018 (its own summary),
   by day, page, country and origin for the detailed visits it still holds. No address, no visitor: only counts. Robots apart, both figures kept */
function ndx_import() { try { return ndx_import_(); } catch (\Throwable $e) { @file_put_contents(__DIR__ . '/cache/ndx-error.txt', date('c') . ' ' . get_class($e) . ' line ' . $e->getLine() . ': ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300)); return null; } }   /* a failure never stops the page */
function ndx_import_() {
  @set_time_limit(120); register_shutdown_function(function () { $e = error_get_last(); if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) @file_put_contents(__DIR__ . '/cache/ndx-error.txt', date('c') . ' fatal line ' . $e['line'] . ': ' . substr($e['message'], 0, 300)); });
  [$db, $pre] = ndx_db(); if (!$db) return null;
  $T = fn($n) => '`' . $db->real_escape_string($pre . $n) . '`'; $q = fn($sql) => $db->query($sql);
  $BOT = "(hit_agent = '' OR hit_agent REGEXP 'bot|crawl|spider|slurp|yeti|daumoa|facebookexternalhit|meta-externalagent|bingpreview|headless|python|curl|wget|java/|go-http|scrapy|ahrefs|semrush|mj12|dotbot|petal|bytespider|gptbot|claude|perplexity|amazonbot|applebot')";
  $o = ['at' => date('c'), 'months' => [], 'days' => [], 'pages' => [], 'countries' => [], 'refs' => [], 'exhibits' => [], 'check' => []];
  /* this Indexhibit keeps no browser, system or country for its visits: robots cannot be told from people, so none is set apart */
  if (($r = $q("SELECT SUM(hit_agent <> '') FROM " . $T('stats'))) && (int)($r->fetch_row()[0] ?? 0) === 0) { $BOT = '(0)'; $o['noagent'] = 1; }
  if ($r = $q("SELECT stor_date, stor_hits, stor_unique FROM " . $T('stats_storage') . " ORDER BY stor_date")) while ($x = $r->fetch_row()) if (preg_match('/^\d{4}-\d{2}$/', (string)$x[0])) $o['months'][$x[0]] = [(int)$x[1], (int)$x[2]];
  if ($r = $q("SELECT DATE(hit_time) d, COUNT(*), COUNT(DISTINCT hit_addr), SUM($BOT) FROM " . $T('stats') . " GROUP BY d ORDER BY d")) while ($x = $r->fetch_row()) $o['days'][$x[0]] = [(int)$x[1], (int)$x[2], (int)$x[3]];   /* hits, distinct visitors that day, robots */
  if ($r = $q("SELECT hit_page, COUNT(*) n FROM " . $T('stats') . " WHERE NOT $BOT GROUP BY hit_page ORDER BY n DESC LIMIT 60")) while ($x = $r->fetch_row()) $o['pages'][(string)parse_url((string)$x[0], PHP_URL_PATH) ?: '/'] = ($o['pages'][(string)parse_url((string)$x[0], PHP_URL_PATH) ?: '/'] ?? 0) + (int)$x[1];
  if ($r = $q("SELECT hit_country, COUNT(*) n FROM " . $T('stats') . " WHERE NOT $BOT GROUP BY hit_country ORDER BY n DESC")) while ($x = $r->fetch_row()) $o['countries'][strtoupper(trim((string)$x[0])) ?: '?'] = (int)$x[1];
  if ($r = $q("SELECT hit_referrer, COUNT(*) n FROM " . $T('stats') . " WHERE NOT $BOT AND hit_referrer <> '' GROUP BY hit_referrer")) while ($x = $r->fetch_row()) { $f = st_ref((string)$x[0]); if ($f) { $k = $f[0] . '|' . $f[1]; $o['refs'][$k] = ($o['refs'][$k] ?? 0) + (int)$x[1]; } }   /* only the kind and the site: never the address it came from */
  arsort($o['refs']); $o['refs'] = array_slice($o['refs'], 0, 40, true);
  /* the same by day, for the statistics page: search engine, network or site; for a site, the page that sends the most people (without what follows the ?). The guesses of robots under jjpous.com (/wp/, /blog2/…) are left out, only its front page counts */
  $o['refd'] = []; $o['refu'] = []; $ru = [];
  if ($r = $q("SELECT DATE(hit_time) d, hit_referrer, COUNT(*) n FROM " . $T('stats') . " WHERE NOT $BOT AND hit_referrer <> '' GROUP BY d, hit_referrer")) while ($x = $r->fetch_row()) { $f = st_ref((string)$x[1]); if (!$f || !preg_match('#^https?://#i', (string)$x[1])) continue;
    $pa = (string)parse_url((string)$x[1], PHP_URL_PATH); if ($f[1] === 'jjpous.com' && trim($pa, '/') !== '') continue;
    $k = $f[0] . '|' . $f[1]; $o['refd'][$x[0]][$k] = ($o['refd'][$x[0]][$k] ?? 0) + (int)$x[2];
    if ($f[0] === 'l') { $u = preg_replace('/[?#].*$/', '', (string)$x[1]); $ru[$f[1]][$u] = ($ru[$f[1]][$u] ?? 0) + (int)$x[2]; } }
  foreach ($ru as $h => $us) { arsort($us); $o['refu'][$h] = substr((string)array_key_first($us), 0, 300); }
  if ($r = $q("SELECT stor_url, stor_count FROM " . $T('stats_exhibits') . " ORDER BY stor_count DESC LIMIT 80")) while ($x = $r->fetch_row()) { $u = (string)parse_url((string)$x[0], PHP_URL_PATH) ?: '/'; $o['exhibits'][$u] = ($o['exhibits'][$u] ?? 0) + (int)$x[1]; }
  $one = function ($sql) use ($q) { $r = $q($sql); return $r ? (int)($r->fetch_row()[0] ?? 0) : -1; }; $rows = $one("SELECT COUNT(*) FROM " . $T('stats')); $bots = $one("SELECT SUM($BOT) FROM " . $T('stats'));
  $o['check'] = ['rows' => $rows, 'rows_summed' => array_sum(array_column($o['days'], 0)), 'robots' => $bots, 'months' => count($o['months']), 'months_hits' => array_sum(array_column($o['months'], 0))];
  @file_put_contents(__DIR__ . '/cache/ndx-stats.json', json_encode($o, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
  return $o;
}
if (defined('STATS_LIB')) return;          /* cms.php takes the functions above, and nothing else of this page */
$REPO = 'jayjayjayp/s'; $TTL = 3600;
$HERE = __DIR__; $CACHE = $HERE . '/cache'; @mkdir($CACHE, 0755, true);
/* index.php?ping: the server's look at itself (see rt_set), and which site the root shows */
if (isset($_GET['ping'])) { header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); $s_ = st_settings(); echo 'ok ' . rt_now() . ' ' . substr(md5(rt_block()), 0, 6) . (!empty($s_['site_error']) ? ' / ' . $s_['site_error'] : ''); exit; }
$HB = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';   /* the folder of this file (/s/): the pictures, the counts, the CMS stay there, whatever the address of the page */
$RTNEW = rt_now() === 'new';
/* the folder of the site (/s/ now, / once the site is at the root), and the page an address asks for: a work's own address
   (/s/breath/, /s/fr/breath/, /s/kr/about/...) is a folder holding one line of PHP that names the page and the language, then asks this page */
$BASE = $PAGE_BASE ?? rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
$PAGE = preg_match('/^[a-z0-9-]{1,80}$/', (string)($PAGE ?? '')) ? $PAGE : ''; $PLANG = in_array($PAGE_LANG ?? '', ['en', 'fr', 'kr'], true) ? $PAGE_LANG : '';
/* the site at the root (once the root .htaccess sends jjpo.us/<anything> here, see docs/passage-a-la-racine.md): the address itself names the page,
   /breath/, /fr/breath/, /kr/; an old address of Indexhibit (/installations/breath/) moves for good to the new one */
$ATROOT = !isset($PAGE_BASE) && strpos((string)($_SERVER['REQUEST_URI'] ?? ''), $BASE) !== 0;
$ASKED = '';
if (!isset($PAGE_BASE) && !$ATROOT && $BASE !== '/' && $PAGE === '') { $r_ = trim(substr(rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)), strlen($BASE)), '/');   /* s/breath/, s/fr/breath/: the page is in the address (the rule of s/.htaccess, seo_clean) */
  if (preg_match('#^(fr|kr|en)(/|$)#', $r_, $m_)) { $PLANG = $m_[1]; $r_ = substr($r_, strlen($m_[0])); } if (preg_match('/^[a-z0-9-]{1,80}$/', $r_) && $r_ !== 'index') $PAGE = $r_; }
if (isset($_GET['imgls']) && cms_signed() && preg_match('/^[a-z0-9-]{1,80}$/', (string)$_GET['imgls'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');   /* the names of the pictures of one work, in s/img/<work>/ and in the img/<work>/ of the root (names only, to find a picture put in the wrong place) */
  $o_ = []; foreach (['s/img' => "$HERE/img/" . $_GET['imgls'], 'img' => dirname($HERE) . '/img/' . $_GET['imgls']] as $k_ => $d_) $o_[$k_] = is_dir($d_) ? array_values(array_filter((array)@scandir($d_), fn($n) => $n[0] !== '.' && is_file("$d_/$n"))) : null;
  echo json_encode($o_, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT); exit; }
/* the statistics of the old site (Indexhibit), read only: where they are kept, how many rows, from when to when.
   The database access is read by the server from Indexhibit's own configuration and never shown; no address, no single visit, only counts */
if (isset($_GET['ndximport']) && cms_signed()) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
  if (isset($_GET['why'])) { echo json_encode(['error' => (string)@file_get_contents(__DIR__ . '/cache/ndx-error.txt')]); exit; }
  $f = __DIR__ . '/cache/ndx-stats.json'; $o = (is_file($f) && time() - filemtime($f) < 600) ? json_decode((string)file_get_contents($f), true) : ndx_import();   /* at most once in ten minutes */
  if (!$o) { $er = (string)@file_get_contents(__DIR__ . '/cache/ndx-error.txt'); echo json_encode(['found' => false, 'error' => preg_replace('/\b\w+@[\w.]+|\bpass\w*\b.*$/i', '…', $er)]); exit; }
  echo json_encode($o ? ['check' => $o['check'], 'first_month' => array_key_first($o['months']), 'last_month' => array_key_last($o['months']), 'days' => count($o['days'])] : ['found' => false]); exit; }
/* ?vinfo=<film id>: the sizes of a film on Bunny, read only: the qualities offered (the playlist) and the original file's own size (only its header is read) */
if (isset($_GET['vinfo']) && cms_signed() && preg_match('/^[0-9a-f-]{36}$/', (string)$_GET['vinfo'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  $base = 'https://vz-50877253-d2a.b-cdn.net/' . $_GET['vinfo'] . '/'; $o = ['qualities' => [], 'original' => null];
  $pl = (string)@file_get_contents($base . 'playlist.m3u8', false, stream_context_create(['http' => ['timeout' => 8, 'header' => "Referer: https://jjpo.us/\r\n"]]));
  if (preg_match_all('/RESOLUTION=(\d+x\d+)/', $pl, $m)) $o['qualities'] = array_values(array_unique($m[1]));
  if (preg_match('/^(?!#)(\S+\.m3u8)\s*$/m', $pl, $m)) { $v = (string)@file_get_contents($base . $m[1], false, stream_context_create(['http' => ['timeout' => 8, 'header' => "Referer: https://jjpo.us/\r\n"]]));
    if (preg_match_all('/#EXTINF:([\d.]+)/', $v, $mm)) $o['duration'] = round(array_sum($mm[1]), 2); }   /* the length, from the pieces of one quality */
  foreach (['bytes=0-2097151', 'bytes=-4194304'] as $rg) { $b = (string)@file_get_contents($base . 'original', false, stream_context_create(['http' => ['timeout' => 15, 'header' => "Range: $rg\r\nReferer: https://jjpo.us/\r\n"]]));
    $off = 0; while (($i = strpos($b, 'tkhd', $off)) !== false) { $sz = unpack('N', substr($b, $i - 4, 4))[1] ?? 0; $off = $i + 4;
      if ($sz >= 84 && $i - 4 + $sz <= strlen($b)) { $wh = unpack('Nw/Nh', substr($b, $i - 4 + $sz - 8, 8)); $w = $wh['w'] >> 16; $h = $wh['h'] >> 16; if ($w && $h) { $o['original'] = $w . 'x' . $h; break 2; } } } }
  echo json_encode($o); exit; }
if (isset($_GET['seoclean']) && cms_signed()) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo (string)@file_get_contents("$HERE/cache/seo-clean.log") ?: '{}'; exit; }
/* once the root shows the new site, the test addresses lead there (for a while, 302): /s/breath/ to /breath/, /s/fr/ to /fr/, /s/index.php to / */
if ($RTNEW && !$ATROOT && $BASE !== '/' && !array_intersect(array_keys($_GET), ['hit', 'pdf', 'sitemap', 'b', 'json', 'pfinfo', 'maj', 'refresh'])) {
  header('Location: ' . seo_url('/', $PLANG, $PAGE), true, 302); exit; }
if (!$ATROOT && $BASE !== '/') header('X-Robots-Tag: noindex, nofollow');   /* the test site stays out of the search engines, in the header too (whatever the server's .htaccess says) */
if ($ATROOT) { $BASE = '/'; $ASKED = trim(rawurldecode((string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
  if ($ASKED === 'index.php') { $q_ = (string)($_SERVER['QUERY_STRING'] ?? ''); $ASKED = strncmp($q_, '/', 1) === 0 ? trim(rawurldecode((string)strtok($q_, '&')), '/') : ''; }   /* index.php?fbclid=...: the home page */   /* an old address of Indexhibit: index.php?/installations/breath/ */
  elseif ($ASKED === '' && strncmp((string)($_SERVER['QUERY_STRING'] ?? ''), '/', 1) === 0) $ASKED = trim(rawurldecode((string)strtok((string)$_SERVER['QUERY_STRING'], '&')), '/');
  if (preg_match('#^(fr|kr|en)(/|$)#', $ASKED, $m)) { $PLANG = $m[1]; $ASKED = substr($ASKED, strlen($m[0])); }
  if (preg_match('#^about/(portfolio|cv)(/(fr|en|kr))?$#', $ASKED, $m)) { header('Location: /' . $m[1] . (isset($m[3]) ? '/' . $m[3] : ''), true, 302); exit; }   /* the links the page about gave until 29/12 */
  if ($ASKED === 'robots.txt') { header('Content-Type: text/plain; charset=utf-8');   /* the robots.txt of the root as it is (no training of AI on the site), and the list of the pages */
    $r_ = (string)@file_get_contents(dirname($HERE) . '/robots.txt'); if (trim($r_) === '') $r_ = "User-agent: *\nAllow: /\n";
    echo rtrim(preg_replace('/^Sitemap:.*$/mi', '', $r_)) . "\n\nSitemap: https://jjpo.us/sitemap.xml\n"; exit; }
  if ($ASKED === 'sitemap.xml') $_GET['sitemap'] = 1;
  elseif (preg_match('/^[a-z0-9-]{1,80}$/', $ASKED)) $PAGE = $ASKED; }
/* the portfolio and the CV in PDF, at short addresses: /s/portfolio/ and /s/cv/ in English, /s/portfolio/fr/, /s/cv/kr/... in the other languages.
   Each is a folder holding one line of PHP that asks this page; this page makes them when they are missing (no .htaccess needed) */
foreach (['portfolio', 'cv'] as $k) foreach (['', 'fr', 'en', 'kr'] as $l) {
  $d = "$HERE/$k" . ($l ? "/$l" : '');
  if (!is_file("$d/index.php") && (is_dir($d) || @mkdir($d, 0755, true)))
    @file_put_contents("$d/index.php", "<?php \$_GET['pdf'] = '$k-" . ($l ?: 'en') . "'; require dirname(__DIR__" . ($l ? ', 2' : '') . ") . '/index.php';\n");
}
/* index.php?pdf=portfolio-fr (portfolio or cv, fr, en or kr): the PDF GitHub makes after each change (branch pdf), looked for every ten minutes */
/* index.php?hit: one event of the visit counts, sent by the page (see st_hit) */
if (isset($_GET['hit'])) { if ($_SERVER['REQUEST_METHOD'] === 'POST') st_hit(json_decode((string)file_get_contents('php://input', false, null, 0, 4000), true)); http_response_code(204); exit; }
if (isset($_GET['pdf'])) {
  if (!preg_match('/^(portfolio|cv)-(fr|en|kr)$/', (string)$_GET['pdf'], $m)) { http_response_code(404); exit; }
  $name = 'Jean-Julien-Pous-' . ($m[1] === 'cv' ? 'CV' : 'Portfolio') . '-' . strtoupper($m[2]) . '.pdf';
  $f = "$CACHE/pdf-{$m[1]}-{$m[2]}.pdf";
  if (!is_file($f) || time() - filemtime($f) > 600) {
    $had = is_file($f); @touch($f);
    foreach (['pdf', 'main/pdf'] as $at) {   /* main/pdf: the last ones made by hand, until GitHub has made its own */
      $b = @file_get_contents("https://raw.githubusercontent.com/$REPO/$at/$name", false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 20]]));
      if ($b !== false && strncmp($b, '%PDF-', 5) === 0) { file_put_contents($f, $b); break; }
      if ($had) break;
    }
  }
  if (is_file($f) && filesize($f) < 5) $f = '';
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
/* the page from GitHub: a visit gets the copy here at once; when it is older than a minute, the new one is fetched
   after the page has left (only the very first visit, with no copy yet, waits for it) */
function html_fetch($file, $branch) { global $REPO;
  @touch($file);                                    /* one visitor at a time asks GitHub; the others get the copy */
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 6]]);
  $h = @file_get_contents("https://raw.githubusercontent.com/$REPO/$branch/index.html?t=" . time(), false, $ctx);
  if ($h !== false && stripos($h, '<html') !== false) file_put_contents($file, $h);
}
if (!is_file($file)) html_fetch($file, $branch);
$HTML_DUE = time() - (int)@filemtime($file) > $TTL;
/* index.php?refresh: the work a visit must never wait for (the new page and texts from GitHub, some picture sizes, the site's own update).
   The page asks for it by itself a moment after it has shown, only when something is due, and does not wait for the answer.
   This server cannot always go on working after it has answered (no fastcgi_finish_request), hence this second, silent request */
if (isset($_GET['refresh'])) { @ignore_user_abort(true); @set_time_limit(60); header('Cache-Control: no-store');
  if (time() - (int)@filemtime($file) > $TTL) html_fetch($file, $branch);
  /* a visit never makes a calculation (JJ, 28/12): the texts and pictures are built by the CMS (prepare.php) and at each version from GitHub (maj.php) */
  $mp_ = __DIR__ . '/cache/maj-ping';
  if (time() - (int)@filemtime($mp_) > 3600 && @touch($mp_)) @file_get_contents('https://jjpo.us/s/maj.php?auto=1', false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us auto\r\n", 'timeout' => 3]]));   /* a fixed address */
  http_response_code(204); exit; }
$html = @file_get_contents($file);
if (!$html) { header('Location: index.html'); exit; }   /* GitHub never answered: the old way */

/* the texts and pictures, as content.php gives them. A visit never waits for pictures being prepared (their sizes, where their subject is):
   it gets at once what is ready, and what is left is made after the page is sent (see the end) */
$BUDGET = 0; $INCLUDED = true; $DEFER_NET = true;   /* nothing heavy during a visit: no sizes made, no call to GitHub or Bunny */
$SERVE_T0 = microtime(true); ob_start(); include $HERE . '/content.php'; $json = ob_get_clean();
unset($SYNC_DUE, $PENDING);   /* nothing a visit sees missing is made because of it */
header('Server-Timing: content;dur=' . round((microtime(true) - $SERVE_T0) * 1000) . ';desc="' . (!empty($kept) ? 'kept' : 'built') . '"');
if (isset($_GET['sitemap'])) { header('Content-Type: application/xml; charset=utf-8'); echo seo_sitemap($json, $BASE); exit; }
if ($ATROOT && $ASKED !== '' && $ASKED !== 'sitemap.xml' && ($PAGE === '' || ($PAGE !== 'about' && $PAGE !== 'index' && !isset(json_decode($json, true)['works'][$PAGE])))) {
  $D_ = json_decode($json, true); $to = null;   /* an old address: the work whose OLD URL it is, for good (301); else this page answers 404 and shows the site */
  foreach ($D_['works'] ?? [] as $sl => $w_) foreach ((array)($w_['old'] ?? []) as $o) if (trim($o, '/') === $ASKED) $to = $sl;
  if ($to === null && preg_match('#^(installations|commissions|museums)/([a-z0-9-]+)$#', $ASKED, $m) && isset($D_['works'][$m[2]])) $to = $m[2];
  if ($to === null && preg_match('#^(installations|commissions|museums)$#', $ASKED)) $to = 'index';
  if ($to === null) { $lc_ = strtolower(preg_replace('/\.(html?|php|aspx?)$/i', '', $ASKED)); $lc_ = preg_replace('#^(installations|commissions|museums)/#', '', $lc_);   /* /Breath/, /breath.html: the page meant */
    if ($lc_ !== $ASKED && preg_match('/^[a-z0-9-]{1,80}$/', $lc_) && ($lc_ === 'about' || $lc_ === 'index' || isset($D_['works'][$lc_]))) $to = $lc_; }   /* the old lists of works: the selected works */
  if ($to !== null) { header('Location: https://jjpo.us/' . ($PLANG && $PLANG !== 'en' ? "$PLANG/" : '') . $to . '/', true, empty(st_settings()['site_301']) ? 302 : 301); exit; }   /* for a while 302, so that a return to the old site is not kept by the browsers */
  http_response_code(404); $PAGE = ''; }
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$json_raw = $json;
$json = str_replace(['</', '<!--'], ['<\/', '<\!--'], $json);   /* nothing in the texts can close the script */
$ROOT = $BASE === '/';   /* the test site (/s/) keeps its #/ addresses and stays out of the search engines; at the root, real addresses and indexing */
[$seo, $ssr, $start] = seo($json_raw, $PAGE, $PLANG, $BASE);
$head = '<script>' . ($ROOT ? '' : 'window.HASHROUTE=1;') . ($start ? 'window.START=' . $start . ';' : '') . '</script>' . $seo;
/* the texts go just before the page's own script, after the name, the menus and the loading line: the browser can show these while the texts still arrive */
$dataTag = '<script>window.CONTENT_DATA=' . ($json ?: 'null') . '</script>';
/* the head of index.html says what the home page is; for a work, its own title, description, address and picture take their place */
$html = preg_replace(['#<title>.*?</title>\s*#s', '#<meta name="description"[^>]*>\s*#', '#<link rel="canonical"[^>]*>\s*#', '#<meta property="og:(title|description|url|image)"[^>]*>\s*#', '#<script type="application/ld\+json">.*?</script>\s*#s', '#<html lang="[^"]*">#', '#<meta name="robots" content="([^"]*)">#'], ['', '', '', '', '', '<html lang="' . (['fr' => 'fr', 'kr' => 'ko'][$PLANG] ?? 'en') . '">', '<meta name="robots" content="' . ($ROOT ? '' : 'noindex, nofollow, ') . '$1">'], $html);   /* one robots line: noindex joined to noai off the root, so that no reader keeps only one of two lines */
if ($ssr !== '') $html = preg_replace_callback('/<body[^>]*>/i', fn($m) => $m[0] . $ssr, $html, 1);
/* where the page sends its visit counts, and the codes that prove to Google and Naver that the site is JJ's (set in the CMS settings) */
$head .= '<meta name="hit" content="' . $HB . 'index.php?hit=1">';
/* the home page opens on the first passage of the reel: its first picture, its film's list at 720 lines and the piece of film it starts in are announced
   at once, so that the browser fetches them while the page and the film player (hls.js) come. The lists of a film are kept here a month */
if ($PAGE === '' && isset($_GET['films'])) {   /* for now only with ?films in the address, until the opening on a film is checked */ $D0 = json_decode($json_raw, true); $r0 = $D0['reelp'][0] ?? null; $p0 = $r0 && isset($r0['p']) ? ($D0['site']['passages'][$r0['s']][$r0['p']] ?? null) : null;
  if ($p0) { $ST = 'https://vz-50877253-d2a.b-cdn.net/'; $g = $p0[2]; $t = (float)$p0[0];
    $enc = fn($u) => preg_replace_callback('/[^\x21-\x7E]/', fn($m) => rawurlencode($m[0]), $u);
    $still = $p0[4] !== '' ? $HB . 'img/_t/passages/' . $p0[4] : '';
    $f = $CACHE . '/hls-' . preg_replace('/[^0-9a-f-]/', '', $g) . '.json'; $L = @json_decode(@file_get_contents($f), true);
    if (!$L || time() - ($L['t'] ?? 0) > 30 * 86400) { $L = ['t' => time(), 'r' => '', 'seg' => []];
      $cx = stream_context_create(['http' => ['timeout' => 2, 'header' => "User-Agent: jjpo.us\r\n"]]);
      $m = @file_get_contents($ST . $g . '/playlist.m3u8', false, $cx); $best = null; $all = [];
      $ml = $m ? preg_split('/\R/', $m) : []; foreach ($ml as $i => $ln) if (preg_match('/RESOLUTION=\d+x(\d+)/', $ln, $q) && trim($ml[$i + 1] ?? '') !== '') $all[] = [(int)$q[1], trim($ml[$i + 1])];
      $low = array_filter($all, fn($x) => $x[0] <= 720); usort($all, fn($a, $b) => $a[0] <=> $b[0]);
      if ($low) { usort($low, fn($a, $b) => $b[0] <=> $a[0]); $best = array_values($low)[0]; } elseif ($all) $best = $all[0];   /* 720 lines, or the closest under; else the lightest */
      if ($best && preg_match('#^[\w./-]+$#', $best[1])) { $L['r'] = $best[1]; $v = @file_get_contents($ST . $g . '/' . $best[1], false, $cx); $at = 0.0;
        if ($v) foreach (preg_split('/\R/', $v) as $ln) { if (preg_match('/^#EXTINF:([\d.]+)/', $ln, $q)) $d = (float)$q[1]; elseif ($ln !== '' && $ln[0] !== '#' && isset($d)) { $L['seg'][] = [round($at, 3), $ln]; $at += $d; unset($d); } } }
      if ($L['r'] !== '') @file_put_contents($f, json_encode($L)); }
    $pre = '<link rel="preconnect" href="https://vz-50877253-d2a.b-cdn.net" crossorigin>';
    if ($still !== '') $pre .= '<link rel="preload" as="image" fetchpriority="high" href="' . htmlspecialchars($still) . '">';
    if ($L && $L['r'] !== '') { $ru = $ST . $g . '/' . $L['r']; $seg = ''; foreach ($L['seg'] as $sg) if ($sg[0] <= $t + .01) $seg = $sg[1];
      $pre .= '<link rel="preload" as="fetch" crossorigin="anonymous" href="' . htmlspecialchars($ru) . '">';
      if ($seg !== '' && preg_match('#^[\w./-]+$#', $seg)) $pre .= '<link rel="preload" as="fetch" crossorigin="anonymous" href="' . htmlspecialchars(dirname($ru) . '/' . $seg) . '">';
      $pre .= '<script>window.REEL0=' . json_encode(['g' => $g, 'hu' => $ru]) . '</script>'; }
    $pre .= '<link rel="preload" as="script" href="https://cdn.jsdelivr.net/npm/hls.js@1/dist/hls.min.js">';
    $head = $pre . $head; } }
foreach (['google' => 'google-site-verification', 'naver' => 'naver-site-verification'] as $k => $nm) { $c = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)(st_settings()["verify_$k"] ?? '')); if ($c !== '') $head .= '<meta name="' . $nm . '" content="' . $c . '">'; }
if ($HTML_DUE || !empty($SYNC_DUE) || !empty($PENDING) || !empty($MAJ_DUE)) {   /* something is due: the page asks index.php?refresh once it has shown (see above) */
  $self = '/' . trim(substr(__DIR__, strlen(rtrim((string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''), '/'))), '/') . '/'; if (!preg_match('#^/[\w/.-]*$#', $self) || $self === '//') $self = '/s/';
  $head .= '<script>addEventListener("load",function(){setTimeout(function(){try{fetch(' . json_encode($self . 'index.php?refresh=1' . ($branch !== 'main' ? '&b=' . rawurlencode($branch) : '')) . ',{cache:"no-store",keepalive:true}).catch(function(){})}catch(e){}},2500)})</script>'; }
$html = preg_replace_callback('#<script>\s*/\* =+ data =+ \*/#', fn($m) => $dataTag . $m[0], $html, 1, $dn); if (!$dn) $head .= $dataTag;   /* an index.html without that mark: in the head, as before */
echo preg_replace_callback('/<head>/i', fn($m) => $m[0] . $head, $html, 1);   /* a callback: nothing in the texts ($1, \\1) can be read as part of the replacement */

/* after the page has left: the new page and texts from GitHub, when the copies here are older than a minute */
if (function_exists('fastcgi_finish_request') && ($HTML_DUE || !empty($SYNC_DUE))) { fastcgi_finish_request(); @ignore_user_abort(true);
  if ($HTML_DUE && time() - (int)@filemtime($file) > $TTL) html_fetch($file, $branch);
  if (!empty($SYNC_DUE)) content_sync(); }
/* after the page has left: the report by mail, when it is due, and the addresses of the pages */
if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); @ignore_user_abort(true); st_report_due(); if (!isset($PAGE_BASE)) seo_clean($HERE); rt_auto($json_raw); }
/* after the page has left: the site's own update (maj.php?auto), at most every ten minutes, as content.php asked */
if (!empty($MAJ_DUE) && @touch($CACHE . '/maj-ping') && function_exists('fastcgi_finish_request')) {
  @file_get_contents('https://jjpo.us' . $HB . 'maj.php?auto=1', false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us auto\r\n", 'timeout' => 3]]));   /* a fixed host: never one that a visitor's request names */
}
/* after the page has left: if pictures are still to prepare, prepare.php works on them for a while (at most once a minute), and no visitor waits */
if (!empty($PENDING) && function_exists('fastcgi_finish_request')) {
  $stamp = $CACHE . '/prepare-stamp';
  if (!is_file($stamp) || time() - filemtime($stamp) > 60) {
    @touch($stamp); fastcgi_finish_request(); @ignore_user_abort(true); @set_time_limit(60);
    $url = 'https://jjpo.us' . $HB . 'prepare.php?json=1';   /* a fixed host: never one that a visitor's request names */
    @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 40, 'header' => "User-Agent: jjpo.us\r\n"]]));
  }
}
