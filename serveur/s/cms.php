<?php
if (!headers_sent()) { header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: DENY'); if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000'); }
ini_set('display_errors', '0');   /* a notice of the server's PHP must never get into the page or the data */
/* jjpo.us/s/cms.php : the site's CMS, on a phone as on a computer.
   The texts are the work.txt files of the GitHub repository: this page opens them as they are, saves them on GitHub,
   and the site shows them at once. The pictures go into img/<work>/ on this server, named and numbered by themselves.
   The password and the GitHub token are chosen on the page cms.php?setup (it opens by itself the first time).
   Nothing to edit in this file. */
const REPO = 'jayjayjayp/s', BRANCH = 'main';
/* each answer says how long the server worked on it (and how much of that was waiting for GitHub), so that the CMS can tell a slow server from a slow wait */
if (function_exists('header_register_callback')) header_register_callback(function () { header('X-Cms-Time: ' . round(microtime(true) - (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)), 1) . ' ' . round((float)($GLOBALS['GH_T'] ?? 0), 1)); });
$HERE = __DIR__; $CACHE = $HERE . '/cache'; $IMG = $HERE . '/img'; @mkdir($CACHE, 0755, true);
/* the moment of a picture taken from a film is written in the JPEG itself (a comment: "jjpo t=<seconds> film=<film on Bunny>"), so it follows the file when it is
   renamed or sent again by FTP. The picture is not compressed again. */
if (!function_exists('tm_find')) {
  function tm_find($b) {   /* [where the comment starts, its length, seconds, film] or null */
    if (substr($b, 0, 2) !== "\xFF\xD8") return null;
    for ($i = 2, $n = strlen($b); $i + 4 <= $n && $b[$i] === "\xFF" && $b[$i + 1] !== "\xDA"; $i += 2 + $l) {
      $l = (ord($b[$i + 2]) << 8) | ord($b[$i + 3]); if ($l < 2) break;
      if ($b[$i + 1] === "\xFE" && preg_match('/^jjpo t=([\d.]+) film=([0-9a-f-]{36})$/', (string)substr($b, $i + 4, $l - 2), $m)) return [$i, $l + 2, (float)$m[1], $m[2]]; }
    return null; }
  function tm_read($f) { return tm_find((string)@file_get_contents($f, false, null, 0, 131072)); }
  function tm_strip($b) { $x = tm_find($b); return $x ? substr($b, 0, $x[0]) . substr($b, $x[0] + $x[1]) : $b; }
}
$CONF = is_file($HERE . '/config.php') ? (include $HERE . '/config.php') : [];
define('STATS_LIB', 1); include $HERE . '/index.php';   /* the visit counts (st_ functions), shared with the site's page */
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');

/* ---------- the CMS speaks English, French or Korean: EN / FR / 한 at the top, the choice kept in a cookie for a year;
   English when nothing was chosen (never the browser's language). The texts of the works are not touched. ---------- */
const LANGS = ['en', 'fr', 'kr'];
if (isset($_GET['lang']) && in_array($_GET['lang'], LANGS, true)) {
  setcookie('cmslang', $_GET['lang'], ['expires' => time() + 365 * 86400, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
  $q = $_GET; unset($q['lang']); header('Location: cms.php' . ($q ? '?' . http_build_query($q) : '')); exit;
}
$LANG = in_array($_COOKIE['cmslang'] ?? '', LANGS, true) ? $_COOKIE['cmslang'] : 'en';
function tr($en, $fr, $kr) { global $LANG; return $LANG === 'fr' ? $fr : $en; }   /* in Korean only the fields change language: the menus and the names of the fields stay in English (JJ, 27/12) */
function langbar() { global $LANG; $q = $_GET; $o = []; $star = $GLOBALS['LSTAR'] ?? [];   /* one choice for the whole CMS, as on the site: the two other languages only, an asterisk on those waiting for a translation */
  foreach (['fr' => 'FR', 'en' => 'EN', 'kr' => '한'] as $l => $t) { if ($l === $LANG) continue; $q['lang'] = $l; unset($q['y']); $o[] = '<a class="lsw" href="cms.php?' . htmlspecialchars(http_build_query($q), ENT_QUOTES) . '">' . $t . (!empty($star[strtoupper($l)]) ? '*' : '') . '</a>'; }
  return '<span class="lang">' . implode(' ', $o) . '</span>'; }

/* ---------- the password and the GitHub token ----------
   Chosen once on cms.php?setup and kept in secrets.php, next to this file (a .php file: the web gets nothing from it; it never goes to GitHub).
   The password is kept only as a hash (password_hash), so it can be checked but not read back. The token is encrypted with a key
   that comes from the password: secrets.php alone gives neither. A session's cookie carries that key, itself encrypted with
   the random key of secrets.php, which also signs the cookie. Choosing a new password signs everyone out.
   The first time, the page asks for a code written in code-installation.php on the server (readable only by FTP), so that nobody
   else can choose the password first; that file goes away once the password is chosen.
   An older config.php with 'cms_password' and 'github_token' keeps working as long as there is no secrets.php. */
$SECF = "$HERE/secrets.php"; if (function_exists('opcache_invalidate') && is_file($SECF)) @opcache_invalidate($SECF, true);   /* rewritten by the settings: never an old copy kept by the server */
$SEC = is_file($SECF) ? (include $SECF) : null; if (!is_array($SEC)) $SEC = null;
$OLDPASS = $SEC ? '' : (string)($CONF['cms_password'] ?? '');
$READY = $SEC !== null || $OLDPASS !== '';
$KEY = $SEC ? hex2bin($SEC['key']) : hash('sha256', $OLDPASS . '|jjpo.us cms');
$TOKEN = $SEC ? '' : (string)($CONF['github_token'] ?? '');   /* with secrets.php, signed_in() opens it */
$DEEPL = (string)($CONF['deepl_key'] ?? '');                    /* the DeepL key: in secrets.php too, opened like the token */
$FIRE = null;                                                     /* the translation routine (Fire address + token), opened at sign-in from secrets.php */
function b64e($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d($s) { return (string)base64_decode(strtr((string)$s, '-_', '+/')); }
function seal($plain, $key) { $iv = random_bytes(12); $c = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag); return b64e($iv . $tag . $c); }
function unseal($box, $key) { $r = b64d($box); if (strlen($r) < 28) return null;
  $p = openssl_decrypt(substr($r, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16)); return $p === false ? null : $p; }
function token_key($pw, $salt) { return hash_pbkdf2('sha256', $pw, hex2bin($salt), 200000, 32, true); }
function sign($s) { global $KEY; return hash_hmac('sha256', $s, $KEY); }
function signed_in() {
  global $READY, $SEC, $KEY, $TOKEN, $DEEPL; static $in = null; if ($in !== null) return $in; $in = false; if (!$READY) return false;
  $c = explode('.', $_COOKIE['cms'] ?? '');
  if (!$SEC) return $in = count($c) === 2 && (int)$c[0] > time() && hash_equals(sign($c[0]), $c[1]);
  if (count($c) !== 3 || (int)$c[0] <= time() || !hash_equals(sign($c[0] . '.' . $c[1]), $c[2])) return false;
  $tk = unseal($c[1], $KEY); if ($tk === null) return false;
  $TOKEN = (string)(unseal($SEC['token'] ?? '', $tk) ?? ''); if (!empty($SEC['deepl'])) $DEEPL = (string)(unseal($SEC['deepl'], $tk) ?? ''); if (!empty($SEC['fire'])) $GLOBALS['FIRE'] = json_decode((string)(unseal($SEC['fire'], $tk) ?? ''), true) ?: null; if (!empty($SEC['bunny'])) $GLOBALS['BUNNYKEY'] = (string)(unseal($SEC['bunny'], $tk) ?? ''); return $in = true;
}
function session_key() { global $KEY; $c = explode('.', $_COOKIE['cms'] ?? ''); return count($c) === 3 ? unseal($c[1], $KEY) : null; }
function csrf() { return sign('form|' . explode('.', $_COOKIE['cms'] ?? '')[0]); }
function check_form() { if (!hash_equals(csrf(), (string)($_POST['k'] ?? ''))) { http_response_code(403); exit(tr('This form has expired: reload the page.', 'Formulaire expiré : recharge la page.', '양식이 만료되었습니다. 페이지를 새로고침해 주세요.')); } }
function cookie($v, $t) { setcookie('cms', $v, ['expires' => $t, 'path' => dirname($_SERVER['SCRIPT_NAME']) . '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']); }
function open_session($tk) { global $KEY; $t = time() + 60 * 86400;   /* 60 days */
  if ($tk === null) { cookie($t . '.' . sign((string)$t), $t); return; }
  $mid = seal($tk, $KEY); cookie($t . '.' . $mid . '.' . sign($t . '.' . $mid), $t); }
/* at most 5 wrong tries in a quarter of an hour, for the password and for the code, from one address */
function who() { return substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|jjpo.us'), 0, 16); }
function tries() { global $CACHE; $j = json_decode((string)@file_get_contents("$CACHE/tries.json"), true); return is_array($j) ? array_values(array_filter($j, function ($x) { return is_array($x) && ($x[2] ?? 0) > time() - 900; })) : []; }
function too_many($what) { $n = 0; foreach (tries() as $x) if ($x[0] === $what && $x[1] === who()) $n++; return $n >= 5; }
function failed($what) { global $CACHE; $j = tries(); $j[] = [$what, who(), time()]; file_put_contents("$CACHE/tries.json", json_encode($j), LOCK_EX); sleep(2); }
$SLOW = tr('Too many tries: try again in a quarter of an hour.', "Trop d'essais : réessaie dans un quart d'heure.", '시도 횟수가 너무 많습니다. 15분 뒤에 다시 시도해 주세요.');

/* ---------- passkeys (WebAuthn): to enter with a fingerprint, a face or Windows Hello. Everything checked here: a challenge used once, the origin,
   the site's name, the signature with the key given when the passkey was added, its counter. The keys of the CMS (GitHub token…) stay sealed with
   the key of a session; a passkey opens it with a secret only the device can give back: the PRF of the passkey when the device has it,
   otherwise a secret kept in that browser under a key it cannot export. The server alone can never open them. ---------- */
function b64u($b) { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function b64ud($s) { return (string)base64_decode(strtr((string)$s, '-_', '+/') . str_repeat('=', (4 - strlen((string)$s) % 4) % 4)); }
function cbor($b, &$i = 0) { $h = ord($b[$i++]); $t = $h >> 5; $a = $h & 31;
  if ($a < 24) $n = $a; elseif ($a === 24) $n = ord($b[$i++]); elseif ($a === 25) { $n = unpack('n', substr($b, $i, 2))[1]; $i += 2; } elseif ($a === 26) { $n = unpack('N', substr($b, $i, 4))[1]; $i += 4; } elseif ($a === 27) { $n = unpack('J', substr($b, $i, 8))[1]; $i += 8; } else throw new Exception('cbor');
  switch ($t) { case 0: return $n; case 1: return -1 - $n; case 2: case 3: $v = substr($b, $i, $n); $i += $n; return $v;
    case 4: $o = []; for ($k = 0; $k < $n; $k++) $o[] = cbor($b, $i); return $o;
    case 5: $o = []; for ($k = 0; $k < $n; $k++) { $key = cbor($b, $i); $o[$key] = cbor($b, $i); } return $o;
    case 7: return $a === 20 ? false : ($a === 21 ? true : null); default: throw new Exception('cbor'); } }
function der_len($n) { return $n < 128 ? chr($n) : ($n < 256 ? "\x81" . chr($n) : "\x82" . pack('n', $n)); }
function der($tag, $v) { return chr($tag) . der_len(strlen($v)) . $v; }
function cose_pem($c) { if (($c[1] ?? 0) === 2 && ($c[-1] ?? 0) === 1 && strlen($c[-2] ?? '') === 32 && strlen($c[-3] ?? '') === 32)
    $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $c[-2] . $c[-3];
  elseif (($c[1] ?? 0) === 3 && !empty($c[-1]) && !empty($c[-2])) { $int = fn($x) => der(2, (ord($x[0]) & 0x80 ? "\x00" : '') . $x);
    $spki = der(0x30, der(0x30, hex2bin('06092a864886f70d0101010500')) . der(3, "\x00" . der(0x30, $int($c[-1]) . $int($c[-2])))); }
  else return null;
  return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n"; }
function pk_rp() { $h = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))); return preg_match('/(^|\.)jjpo\.us$/', $h) ? 'jjpo.us' : $h; }
function pk_origin() { $rp = pk_rp(); return $rp === 'jjpo.us' ? ['https://jjpo.us', 'https://www.jjpo.us'] : [(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '')]; }
function pk_challenge() { global $CACHE; $f = "$CACHE/pk-ch.json"; $j = json_decode((string)@file_get_contents($f), true) ?: []; $j = array_filter($j, fn($t) => $t > time());
  $c = random_bytes(32); $j[b64u($c)] = time() + 300; file_put_contents($f, json_encode($j), LOCK_EX); return b64u($c); }
function pk_use($c) { global $CACHE; $f = "$CACHE/pk-ch.json"; $fh = fopen($f, 'c+'); if (!$fh) return false; flock($fh, LOCK_EX); $j = json_decode((string)stream_get_contents($fh), true) ?: [];
  $ok = isset($j[$c]) && $j[$c] > time(); unset($j[$c]); ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($j)); fclose($fh); return $ok; }
function pk_client($cd, $type) { $c = json_decode($cd, true); if (!is_array($c) || ($c['type'] ?? '') !== $type) return null; if (!in_array($c['origin'] ?? '', pk_origin(), true)) return null; if (!pk_use((string)($c['challenge'] ?? ''))) return null; return $c; }
function pk_auth($ad) { if (strlen($ad) < 37 || !hash_equals(hash('sha256', pk_rp(), true), substr($ad, 0, 32))) return null; $fl = ord($ad[32]); if (!($fl & 1) || !($fl & 4)) return null;   /* user present and verified */
  return ['flags' => $fl, 'count' => unpack('N', substr($ad, 33, 4))[1]]; }
function pk_wrapkey($s, $id) { return hash_hmac('sha256', 'jjpo.us passkey|' . $id, $s, true); }
function pk_save($new) { global $SECF, $SEC; $tmp = "$SECF." . bin2hex(random_bytes(4));
  $ok = file_put_contents($tmp, "<?php /* Written by cms.php: the CMS password (hash only) and its keys (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n", LOCK_EX); @chmod($tmp, 0600);
  if ($ok && rename($tmp, $SECF)) { $SEC = $new; if (function_exists('opcache_invalidate')) @opcache_invalidate($SECF, true); return true; } @unlink($tmp); return false; }
if (isset($_GET['pk']) && $READY && $_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $in_ = json_decode((string)file_get_contents('php://input'), true) ?: []; $do = (string)$_GET['pk'];
  $out = function ($a) { echo json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; };
  $prfsalt = b64u(hash('sha256', 'jjpo.us cms prf', true));
  if ($do === 'login-options') { if (too_many('pk')) $out(['ok' => false, 'msg' => $SLOW]);
    $out(['ok' => true, 'publicKey' => ['challenge' => pk_challenge(), 'rpId' => pk_rp(), 'timeout' => 120000, 'userVerification' => 'required', 'extensions' => ['prf' => ['eval' => ['first' => $prfsalt]]]]]); }
  if ($do === 'login') { if (too_many('pk')) $out(['ok' => false, 'msg' => $SLOW]);
    $fail = function ($why) use ($out) { failed('pk'); $out(['ok' => false, 'msg' => $why]); };
    $id = (string)($in_['id'] ?? ''); $pk = null; foreach ((array)($SEC['pk'] ?? []) as $i => $x) if (hash_equals($x['id'], $id)) { $pk = $x; $pi = $i; }
    if (!$pk) $fail(tr('This passkey is not one of this CMS.', 'Cette passkey n’est pas une de ce CMS.', '이 CMS의 패스키가 아닙니다.'));
    $cd = b64ud($in_['clientDataJSON'] ?? ''); $ad = b64ud($in_['authenticatorData'] ?? ''); $sig = b64ud($in_['signature'] ?? '');
    if (!pk_client($cd, 'webauthn.get')) $fail(tr('The answer of the passkey is not for this page.', 'La réponse de la passkey ne vaut pas pour cette page.', '패스키 응답이 이 페이지용이 아닙니다.'));
    $au = pk_auth($ad); if (!$au) $fail(tr('The passkey did not check who you are.', 'La passkey n’a pas vérifié que c’est toi.', '패스키가 본인 확인을 하지 않았습니다.'));
    if (openssl_verify($ad . hash('sha256', $cd, true), $sig, $pk['pub'], OPENSSL_ALGO_SHA256) !== 1) $fail(tr('Wrong signature.', 'Signature fausse.', '서명이 맞지 않습니다.'));
    if (($au['count'] || $pk['cnt']) && $au['count'] <= $pk['cnt']) $fail(tr('This passkey seems copied: refused.', 'Cette passkey semble copiée : refusée.', '복제된 패스키로 보여 거부합니다.'));
    $sec_ = b64ud($in_['secret'] ?? ''); $tk = strlen($sec_) >= 32 && !empty($pk['wrap']) ? unseal($pk['wrap'], pk_wrapkey($sec_, $id)) : null;
    if ($tk === null) $out(['ok' => false, 'again' => true, 'msg' => !empty($pk['stale']) ? tr('The password was changed since this passkey was added: enter with the password, then add this device again.', 'Le mot de passe a changé depuis l’ajout de cette passkey : entre avec le mot de passe, puis ajoute à nouveau cet appareil.', '패스키를 추가한 뒤 비밀번호가 바뀌었습니다. 비밀번호로 들어간 뒤 이 기기를 다시 추가해 주세요.') : tr('This browser no longer has the secret of this passkey: enter with the password once, then add this device again.', 'Ce navigateur n’a plus le secret de cette passkey : entre une fois avec le mot de passe, puis ajoute à nouveau cet appareil.', '이 브라우저에 패스키 비밀이 없습니다. 비밀번호로 한 번 들어간 뒤 이 기기를 다시 추가해 주세요.')]);
    $new = $SEC; $new['pk'][$pi]['cnt'] = $au['count']; $new['pk'][$pi]['last'] = time(); pk_save($new); open_session($tk); $out(['ok' => true]); }
  /* adding and removing: signed in only */
  if (!signed_in() || !hash_equals(csrf(), (string)($in_['k'] ?? ''))) $out(['ok' => false, 'msg' => tr('Sign in again first.', 'Entre à nouveau d’abord.', '먼저 다시 로그인해 주세요.')]);
  if ($do === 'add-options') { if (too_many('pkadd')) $out(['ok' => false, 'msg' => $SLOW]);
    if (!password_verify((string)($in_['password'] ?? ''), $SEC['hash'])) { failed('pkadd'); $out(['ok' => false, 'msg' => tr('Wrong password.', 'Mauvais mot de passe.', '비밀번호가 틀렸습니다.')]); }
    if (empty($SEC['pkuid'])) { $new = $SEC; $new['pkuid'] = b64u(random_bytes(16)); pk_save($new); }
    $out(['ok' => true, 'publicKey' => ['challenge' => pk_challenge(), 'rp' => ['id' => pk_rp(), 'name' => 'jjpo.us CMS'], 'user' => ['id' => $SEC['pkuid'], 'name' => 'jjpo.us', 'displayName' => 'jjpo.us CMS'],
      'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]], 'timeout' => 180000, 'attestation' => 'none',
      'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
      'excludeCredentials' => array_map(fn($x) => ['type' => 'public-key', 'id' => $x['id']], (array)($SEC['pk'] ?? [])), 'extensions' => ['prf' => ['eval' => ['first' => $prfsalt]], 'credProps' => true]], 'prfsalt' => $prfsalt]); }
  if ($do === 'add') { $tk = session_key(); if ($tk === null) $out(['ok' => false, 'msg' => tr('Sign in again first.', 'Entre à nouveau d’abord.', '먼저 다시 로그인해 주세요.')]);
    $cd = b64ud($in_['clientDataJSON'] ?? ''); if (!pk_client($cd, 'webauthn.create')) $out(['ok' => false, 'msg' => tr('The answer of the device is not for this page.', 'La réponse de l’appareil ne vaut pas pour cette page.', '기기 응답이 이 페이지용이 아닙니다.')]);
    try { $at = cbor(b64ud($in_['attestationObject'] ?? '')); } catch (\Throwable $e) { $at = null; }
    $ad = is_array($at) ? (string)($at['authData'] ?? '') : ''; $au = pk_auth($ad); if (!$au || !($au['flags'] & 64) || strlen($ad) < 55) $out(['ok' => false, 'msg' => tr('The device did not check who you are.', 'L’appareil n’a pas vérifié que c’est toi.', '기기가 본인 확인을 하지 않았습니다.')]);
    $ln = unpack('n', substr($ad, 53, 2))[1]; $cid = substr($ad, 55, $ln); $pos = 55 + $ln; try { $cose = cbor($ad, $pos); } catch (\Throwable $e) { $cose = null; }
    $pem = is_array($cose) ? cose_pem($cose) : null; if (!$pem || !openssl_pkey_get_public($pem)) $out(['ok' => false, 'msg' => tr('Unknown kind of key.', 'Sorte de clé inconnue.', '알 수 없는 키 종류입니다.')]);
    $id = b64u($cid); if ($id !== (string)($in_['id'] ?? '')) $out(['ok' => false, 'msg' => '?']);
    $sec_ = b64ud($in_['secret'] ?? ''); if (strlen($sec_) < 32) $out(['ok' => false, 'msg' => tr('No secret from the device.', 'Pas de secret de l’appareil.', '기기의 비밀이 없습니다.')]);
    $name = mb_substr(trim((string)($in_['name'] ?? '')), 0, 60) ?: tr('Device', 'Appareil', '기기');
    $new = $SEC; $new['pk'] = array_values(array_filter((array)($SEC['pk'] ?? []), fn($x) => $x['id'] !== $id));
    $new['pk'][] = ['id' => $id, 'pub' => $pem, 'cnt' => $au['count'], 'name' => $name, 'made' => time(), 'last' => 0, 'kind' => ($in_['kind'] ?? '') === 'prf' ? 'prf' : 'device', 'wrap' => seal($tk, pk_wrapkey($sec_, $id))];
    $out(pk_save($new) ? ['ok' => true] : ['ok' => false, 'msg' => tr('The server could not write secrets.php.', "Le serveur n'a pas pu écrire secrets.php.", '서버에서 secrets.php를 쓸 수 없습니다.')]); }
  if ($do === 'remove') { $id = (string)($in_['id'] ?? ''); $new = $SEC; $new['pk'] = array_values(array_filter((array)($SEC['pk'] ?? []), fn($x) => $x['id'] !== $id)); $out(['ok' => pk_save($new)]); }
  $out(['ok' => false]);
}
function pk_list_html() { global $SEC; $o = '';
  foreach ((array)($SEC['pk'] ?? []) as $x) $o .= '<div class="row"><span style="flex:1">' . e($x['name']) . ' <small>' . ($x['kind'] === 'prf' ? '' : tr('(secret kept in that browser)', '(secret gardé dans ce navigateur)', '(이 브라우저에 비밀 보관)')) . (!empty($x['stale']) ? ' · ' . tr('to add again (password changed)', 'à refaire (mot de passe changé)', '다시 추가 필요 (비밀번호 변경)') : '') . ' · ' . ($x['last'] ? tr('last used ', 'utilisée le ', '마지막 사용 ') . date('d/m/Y', $x['last']) : tr('not used yet', 'pas encore utilisée', '아직 사용 안 함')) . '</small></span><button type="button" class="lnk pkdel" data-id="' . e($x['id']) . '">' . tr('Remove', 'Retirer', '지우기') . '</button></div>';
  return $o; }

if (isset($_POST['password']) && $READY) {
  $pw = (string)$_POST['password'];
  if (too_many('password')) $err = $SLOW;
  elseif ($SEC ? password_verify($pw, $SEC['hash']) : hash_equals($OLDPASS, $pw)) { open_session($SEC ? token_key($pw, $SEC['salt']) : null); header('Location: cms.php'); exit; }
  else { failed('password'); $err = tr('Wrong password.', 'Mot de passe incorrect.', '비밀번호가 맞지 않습니다.'); }
}
if (isset($_GET['out'])) { cookie('', 1); ndx_cookie('', 1); header('Location: cms.php'); exit; }

/* ---------- cms.php?setup: the password and the token, the first time (with the code) or later (signed in) ---------- */
$SETUP = isset($_GET['setup']) || !$READY;
if ($READY && isset($_GET['setup']) && $_SERVER['REQUEST_METHOD'] !== 'POST') { $q_ = $_GET; unset($q_['setup']); header('Location: cms.php?settings' . ($q_ ? '&' . http_build_query($q_) : '')); exit; }   /* the keys are in the settings now */ $CODEF = "$HERE/code-installation.php";
function the_code() { global $CODEF; return preg_match('/:\s*([A-Z0-9-]{14})/', (string)@file_get_contents($CODEF), $m) ? $m[1] : ''; }
if (!$READY && the_code() === '') {
  $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = ''; for ($i = 0; $i < 12; $i++) $c .= $a[random_int(0, 31)];
  file_put_contents($CODEF, "<?php /* Code d'installation du CMS : " . implode('-', str_split($c, 4)) . "\n   Ce fichier s'efface tout seul une fois le mot de passe choisi. */\n"); @chmod($CODEF, 0600);
}
if (isset($_POST['pw1']) && (!$READY || signed_in())) {
  $pw = (string)$_POST['pw1']; $tok = trim((string)($_POST['token'] ?? ''));
  if ($READY) check_form();
  if (!$READY && too_many('code')) $err = $SLOW;
  elseif (!$READY && !hash_equals(str_replace('-', '', the_code()), preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($_POST['code'] ?? ''))))) { failed('code'); $err = tr('This is not the code in the file code-installation.php.', "Ce n'est pas le code du fichier code-installation.php.", 'code-installation.php 파일에 있는 코드와 다릅니다.'); }
  elseif ((function_exists('mb_strlen') ? mb_strlen($pw) : strlen($pw)) < 10) $err = tr('The password needs at least 10 characters.', 'Le mot de passe doit avoir au moins 10 caractères.', '비밀번호는 10자 이상이어야 합니다.');
  elseif ($pw !== (string)($_POST['pw2'] ?? '')) $err = tr('The two passwords are not the same.', 'Les deux mots de passe ne sont pas les mêmes.', '두 비밀번호가 서로 다릅니다.');
  else {
    if ($tok === '') $tok = $TOKEN;   /* left empty: the token stays the one already there */
    $salt = bin2hex(random_bytes(16)); $tk = token_key($pw, $salt);
    $new = ['hash' => password_hash($pw, PASSWORD_DEFAULT), 'salt' => $salt, 'key' => bin2hex(random_bytes(32)), 'token' => $tok === '' ? '' : seal($tok, $tk), 'deepl' => $DEEPL === '' ? '' : seal($DEEPL, $tk), 'fire' => empty($GLOBALS['FIRE']) ? '' : seal(json_encode($GLOBALS['FIRE']), $tk), 'bunny' => empty($GLOBALS['BUNNYKEY']) ? '' : seal($GLOBALS['BUNNYKEY'], $tk), 'bunny_at' => (int)($SEC['bunny_at'] ?? 0), 'pkuid' => $SEC['pkuid'] ?? '', 'pk' => array_map(fn($x) => $x + ['stale' => 1], (array)($SEC['pk'] ?? []))];   /* a new password: every key sealed again with it, none lost */
    $tmp = "$SECF." . bin2hex(random_bytes(4));
    $ok_ = file_put_contents($tmp, "<?php /* Written by cms.php?setup: the CMS password (hash only) and the GitHub token (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n", LOCK_EX);
    @chmod($tmp, 0600);
    if ($ok_ && rename($tmp, $SECF)) {
      @unlink($CODEF); $SEC = $new; $KEY = hex2bin($new['key']); open_session($tk); header('Location: ' . ($READY ? 'cms.php?settings&acc=pw#acces' : 'cms.php?saved=1')); exit;
    }
    @unlink($tmp); $err = tr('The server could not write secrets.php next to cms.php: check that the folder s/ can be written to.', "Le serveur n'a pas pu écrire secrets.php à côté de cms.php : vérifie que le dossier s/ accepte l'écriture.", '서버가 cms.php 옆에 secrets.php를 만들지 못했습니다. s/ 폴더에 쓰기 권한이 있는지 확인해 주세요.');
  }
}

/* the GitHub token alone, in the settings: sealed with the key of this session, the password unchanged */
if ($READY && signed_in() && ($_POST['a'] ?? '') === 'token') { check_form(); $tok = trim((string)($_POST['token'] ?? '')); $tk = session_key();
  if ($tok === '') { header('Location: cms.php?settings#acces'); exit; }
  if ($tk === null) $err = tr('Sign out and in again first.', "Sors puis entre à nouveau d'abord.", '먼저 로그아웃한 뒤 다시 로그인해 주세요.');
  else { $new = $SEC; $new['token'] = seal($tok, $tk); $tmp = "$SECF." . bin2hex(random_bytes(4));
    $okw = file_put_contents($tmp, "<?php /* Written by cms.php: the CMS password (hash only) and its keys (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n", LOCK_EX); @chmod($tmp, 0600);
    if ($okw && rename($tmp, $SECF)) { $SEC = $new; $TOKEN = $tok; header('Location: cms.php?settings&acc=token#acces'); exit; }
    @unlink($tmp); $err = tr('The server could not write secrets.php.', "Le serveur n'a pas pu écrire secrets.php.", '서버에서 secrets.php를 쓸 수 없습니다.'); } }


/* ---------- GitHub ---------- */
function gh($method, $path, $body = null, $timeout = 15) { $t0 = microtime(true); $r = gh_($method, $path, $body, $timeout); $GLOBALS['GH_T'] = ($GLOBALS['GH_T'] ?? 0) + microtime(true) - $t0; return $r; }
function gh_($method, $path, $body = null, $timeout = 15) {
  global $TOKEN; static $ch = null;
  if ($method !== 'GET') gh_tree(true);   /* something is being written: the list of the files is read again */
  $head = ['User-Agent: jjpo.us cms', 'Accept: application/vnd.github+json', "Authorization: Bearer $TOKEN", 'Content-Type: application/json'];
  $url = 'https://api.github.com/repos/' . REPO . '/' . $path;
  if (function_exists('curl_init')) {   /* the same connection for every call of a page: only the first one has to open it */
    if ($ch === null) $ch = curl_init(); else curl_reset($ch);
    curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $head, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_ENCODING => '']);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    return [$code, $r ? json_decode($r, true) : null];
  }
  $ctx = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => $timeout, 'header' => implode("\r\n", $head) . "\r\n", 'content' => $body === null ? null : json_encode($body)]]);
  $r = @file_get_contents($url, false, $ctx);
  $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);   /* the old variable is deprecated in PHP 8.5 */
  $code = isset($hd[0]) && preg_match('/\s(\d{3})\s/', $hd[0], $m) ? (int)$m[1] : 0;
  return [$code, $r ? json_decode($r, true) : null];
}
/* every file of the repository and its fingerprint, asked once per page: a file whose text is already here is not asked again.
   null when GitHub does not give the whole list (read_file then asks for the file itself) */
function gh_tree($forget = false) { static $t = false; if ($forget) { $t = false; return null; }
  if ($t === false) { [$c, $j] = gh('GET', 'git/trees/' . BRANCH . '?recursive=1'); $t = null;
    if ($c === 200 && isset($j['tree']) && empty($j['truncated'])) { $t = []; foreach ($j['tree'] as $f) if ($f['type'] === 'blob') $t[$f['path']] = $f['sha']; } }
  return $t; }
/* the translation routine (a Claude routine's Fire address and its own token, given in the settings): called once, about two minutes after the last
   save that leaves a translation waiting, never while the previous call is recent; tried again once after 15 minutes if something still waits.
   It only says that the list changed: no text is sent. cache/fire.json keeps the times */
function fire_state() { global $CACHE; return json_decode((string)@file_get_contents("$CACHE/fire.json"), true) ?: []; }
function fire_keep($f) { global $CACHE; @file_put_contents("$CACHE/fire.json", json_encode($f)); }
function fire_now($why = '') { global $FIRE; if (empty($FIRE['url']) || empty($FIRE['token'])) return 0;
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 15,
    'header' => "Authorization: Bearer {$FIRE['token']}\r\nanthropic-version: 2026-10-21\r\nanthropic-beta: experimental-cc-routine-2026-04-01\r\nContent-Type: application/json\r\nUser-Agent: jjpo.us cms\r\n",
    'content' => json_encode(['text' => 'a-traduire.json a changé' . ($why ? " ($why)" : '')])]]);
  $r = @file_get_contents($FIRE['url'], false, $ctx); $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);
  $code = isset($hd[0]) && preg_match('/\s(\d{3})\s/', $hd[0], $m) ? (int)$m[1] : 0; $j = json_decode((string)$r, true);
  $f = fire_state(); $f['last'] = time(); $f['code'] = $code; fire_keep($f); return $code === 200 && ($j['type'] ?? '') === 'routine_fire' ? 200 : ($code ?: 1); }
function fire_due() { $f = fire_state(); $q = false; foreach (tr_state() as $v) if (!empty($v['todo'])) { $q = true; break; } if (!$q) return -1;
  $ch = (int)($f['change'] ?? 0); $last = (int)($f['last'] ?? 0); $now = time();
  if ($ch > $last) return max(0, $ch + 120 - $now);                                   /* a change not yet announced: two minutes after it */
  if (empty($f['retry']) && $now - $last >= 900) return 0;                          /* still waiting a quarter of an hour later: once more */
  return -1; }
/* ---------- history: the last ten actions of JJ, each with what it changed (the texts on GitHub and the pictures on the server), for Undo and Redo ----------
   cache/history.json: done, redo. An action: t, msg, slug, open, texts: path => [before, after], pics: path under img/ => [before, after], each [sha1, sha1 without the moment, date] or null (no file).
   The pictures themselves are in cache/hist/<sha1>, erased when no action of the history needs them any more */
const HIST = 10;
function hist_load() { global $CACHE; $h = json_decode((string)@file_get_contents("$CACHE/history.json"), true); return ['done' => $h['done'] ?? [], 'redo' => $h['redo'] ?? []]; }
function hist_bare($b) { return sha1(substr($b, 0, 2) === "\xFF\xD8" && function_exists('tm_strip') ? tm_strip($b) : $b); }
function hist_state($rel) { global $CACHE, $IMG; $f = "$IMG/$rel"; clearstatcache(true, $f); if (!is_file($f)) return null; $b = (string)file_get_contents($f); $s = sha1($b); $k = "$CACHE/hist/$s";
  if (!is_file($k) && !put_whole($k, $b)) return false; return [$s, hist_bare($b), filemtime($f)]; }
/* to call BEFORE a picture or a clip is written, renamed or erased */
function hist_pic($f) { global $IMG; if (empty($GLOBALS['HIST_ON']) || strpos($f, "$IMG/") !== 0) return; $rel = substr($f, strlen($IMG) + 1);
  if (!array_key_exists($rel, $GLOBALS['HIST']['pics'])) { @ini_set('memory_limit', '1024M'); $s = hist_state($rel); if ($s !== false) $GLOBALS['HIST']['pics'][$rel] = $s; } }
function hist_text($path, $before, $after, $msg) { if (empty($GLOBALS['HIST_ON']) || $before === null) return; $x = &$GLOBALS['HIST']['texts'];
  if (!isset($x[$path])) $x[$path] = [$before, $after]; else $x[$path][1] = $after; if ($GLOBALS['HIST']['msg'] === '') $GLOBALS['HIST']['msg'] = $msg; }
/* one request is one action; the pictures taken from a film come in several requests ('still', then 'stills'), which make one action together */
function hist_begin($a, $slug) { $GLOBALS['HIST_ON'] = true; $GLOBALS['HIST'] = ['a' => $a, 'slug' => $slug, 'msg' => '', 'texts' => [], 'pics' => []]; register_shutdown_function('hist_end'); }
function hist_end() { global $CACHE; if (empty($GLOBALS['HIST_ON'])) return; $GLOBALS['HIST_ON'] = false; $n = $GLOBALS['HIST']; $pics = [];
  foreach ($n['pics'] as $rel => $was) { $now = hist_state($rel); if ($now !== false && ($was[0] ?? '') !== ($now[0] ?? '')) $pics[$rel] = [$was, $now]; }
  $texts = array_filter($n['texts'], fn($x) => $x[0] !== $x[1]); $film = in_array($n['a'], ['still', 'stills'], true);
  $lk = @fopen("$CACHE/history.lock", 'c'); if ($lk) flock($lk, LOCK_EX); $h = hist_load(); $k = count($h['done']) - 1; $last = $k >= 0 ? $h['done'][$k] : null;
  $join = $film && $last && !empty($last['open']) && $last['slug'] === $n['slug'] && time() - $last['t'] < 600;
  if (!$pics && !$texts) { if ($join && $n['a'] === 'stills') { $h['done'][$k]['open'] = false; put_whole("$CACHE/history.json", json_encode($h, JSON_UNESCAPED_UNICODE)); } return; }
  $e = $join ? $last : ['t' => time(), 'msg' => '', 'slug' => $n['slug'], 'open' => false, 'texts' => [], 'pics' => []];
  foreach ($texts as $p => $x) $e['texts'][$p] = [isset($e['texts'][$p]) ? $e['texts'][$p][0] : $x[0], $x[1]];
  foreach ($pics as $p => $x) $e['pics'][$p] = [array_key_exists($p, $e['pics']) ? $e['pics'][$p][0] : $x[0], $x[1]];
  $e['t'] = time(); $e['open'] = $n['a'] === 'still'; if ($n['msg'] !== '') $e['msg'] = $n['msg']; if ($e['msg'] === '') $e['msg'] = 'CMS: ' . $n['slug'] . ' pictures';
  if ($join) $h['done'][$k] = $e; else $h['done'][] = $e;
  $h['done'] = array_slice($h['done'], -HIST); $h['redo'] = [];   /* something new done: what was undone cannot be done again */
  hist_save($h); }
function hist_save($h) { global $CACHE; if (!put_whole("$CACHE/history.json", json_encode($h, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))) return;
  $used = []; foreach (array_merge($h['done'], $h['redo']) as $e) foreach ($e['pics'] ?? [] as $x) foreach ($x as $s) if ($s) $used[$s[0]] = 1;
  foreach (glob("$CACHE/hist/*") ?: [] as $f) if (!isset($used[basename($f)]) && time() - filemtime($f) > 900) @unlink($f); }   /* not the ones just copied by a request still running */
/* one action taken back ($back) or done again. Nothing is touched if anything was changed since by another way. Returns '' or why not */
function hist_apply($e, $back) { global $CACHE, $IMG; $from = $back ? 1 : 0; $to = 1 - $from; $files = []; $expect = [];
  $since = tr('This was changed since: it cannot be undone.', 'Ça a été modifié depuis : impossible de l’annuler.', '');
  foreach ($e['pics'] as $rel => $x) { $f = "$IMG/$rel"; clearstatcache(true, $f); $cur = is_file($f) ? hist_bare((string)file_get_contents($f)) : null;
    if ($cur !== ($x[$from][1] ?? null)) return $since . ' (' . basename($rel) . ')'; if ($x[$to] && !is_file("$CACHE/hist/" . $x[$to][0])) return tr('The old picture is no longer there.', 'L’ancienne image n’est plus là.', ''); }
  foreach ($e['texts'] as $p => $x) { [$t, $sha] = read_file($p); if ($t !== $x[$from]) { usleep(1200000); [$t, $sha] = read_file($p); } if ($t !== $x[$from]) return $since . ' (' . $p . ')'; $files[$p] = $x[$to]; $expect[$p] = $sha; }
  if ($files) { $er = write_files($files, 'CMS: ' . ($back ? 'undo' : 'redo') . ' ' . preg_replace('/^CMS: /', '', $e['msg']), $expect); if ($er) return $er; }
  foreach ($e['pics'] as $rel => $x) { $f = "$IMG/$rel"; $s = $x[$to];
    if (!$s) @unlink($f); else { @mkdir(dirname($f), 0755, true); if (!put_whole($f, (string)file_get_contents("$CACHE/hist/" . $s[0]))) return tr('The server could not write the picture back.', 'Le serveur n’a pas pu réécrire l’image.', ''); @chmod($f, 0644); @touch($f, $s[2]); }
    if (preg_match('#^([^/]+)/(.+)\.\w+$#', $rel, $m)) foreach (glob("$IMG/_t/*/$m[1]/$m[2].*") ?: [] as $th) @unlink($th); }   /* the lighter copies are made again */
  return ''; }
/* the text of a file as it was before being written over, for the history */
function undo_was($path, $sha) { global $CACHE; if (!$sha) return null; $c = (string)@file_get_contents("$CACHE/$path"); return $c !== '' && sha1('blob ' . strlen($c) . "\0" . $c) === $sha ? $c : (function () use ($path, $sha) { [$t, $x] = read_file($path); return $x === $sha ? $t : null; })(); }
/* several files in one commit (git data API), each checked against the version read before ($expect: path => sha) */
function write_files($files, $msg, $expect = []) {
  global $CACHE;
  [$c, $ref] = gh('GET', 'git/ref/heads/' . BRANCH); $head = $ref['object']['sha'] ?? ''; if (!$head) return tr('GitHub did not answer: try again.', 'GitHub n’a pas répondu : réessaie.', 'GitHub 응답 없음: 다시 시도해 주세요.');
  foreach ($expect as $path => $sha) { [$c, $j] = gh('GET', 'contents/' . $path . '?ref=' . $head); if (($j['sha'] ?? '') !== $sha) return tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.'); }
  $un_ = []; if (!empty($GLOBALS['HIST_ON'])) foreach ($files as $path => $text) $un_[$path] = undo_was($path, $expect[$path] ?? (gh('GET', 'contents/' . $path . '?ref=' . $head)[1]['sha'] ?? ''));
  [$c, $cm] = gh('GET', 'git/commits/' . $head); $base = $cm['tree']['sha'] ?? ''; $tree = [];
  foreach ($files as $path => $text) $tree[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'content' => str_replace(["\r\n", "\r"], "\n", $text)];
  [$c, $t] = gh('POST', 'git/trees', ['base_tree' => $base, 'tree' => $tree]); if (empty($t['sha'])) return tr('GitHub did not take the change.', 'GitHub n’a pas pris la modification.', 'GitHub에 저장되지 않았습니다.');
  [$c, $nc] = gh('POST', 'git/commits', ['message' => $msg, 'tree' => $t['sha'], 'parents' => [$head]]); if (empty($nc['sha'])) return tr('GitHub did not take the change.', 'GitHub n’a pas pris la modification.', 'GitHub에 저장되지 않았습니다.');
  [$c, $u] = gh('PATCH', 'git/refs/heads/' . BRANCH, ['sha' => $nc['sha']]); if ($c !== 200) return tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.');
  $shas = @json_decode(@file_get_contents($CACHE . '/shas.json'), true) ?: [];
  foreach ($files as $path => $text) { $text = str_replace(["\r\n", "\r"], "\n", $text); $dest = $CACHE . '/' . $path; put_whole($dest, $text); $shas[$path] = sha1('blob ' . strlen($text) . "\0" . $text); }
  put_whole($CACHE . '/shas.json', json_encode($shas)); foreach ($un_ as $path => $w_) hist_text($path, $w_, str_replace(["\r\n", "\r"], "\n", $files[$path]), $msg); return '';
}
/* the translations waiting, as a short list in the repository (content/_site/a-traduire.json): work, field, language written, languages to do, fingerprint of the text written; no text */
function tr_queue($s) { global $CACHE; $q = [];
  foreach ($s as $k => $v) { if (empty($v['todo'])) continue; [$w, $h, $o] = explode('|', $k); $id = "$w|$h|{$v['todo']}";
    $file = in_array($w, ['about', '_site', 'site'], true) ? 'content/_site/site.txt' : "content/$w/work.txt";
    if (!isset($q[$id])) { $src = (string)part_of((string)@file_get_contents("$CACHE/$file"), $h, $v['todo']); $q[$id] = ['work' => $w, 'file' => $file, 'field' => $h, 'from' => $v['todo'], 'to' => [], 'hand' => [], 'source' => $v['sh'] ?? md5($src)]; }
    $q[$id]['to'][] = $o; }
  foreach ($q as $id => $e) foreach (['FR', 'EN', 'KR'] as $L) if (!empty($s["{$e['work']}|{$e['field']}|$L"]['hand'])) $q[$id]['hand'][] = $L;   /* corrected by hand: never touched */
  return json_encode(array_values($q), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"; }
/* a file written whole or not at all (as in content.php) */
if (!function_exists('put_whole')) { function put_whole($dest, $txt) { @mkdir(dirname($dest), 0755, true); $tmp = $dest . '.tmp-' . bin2hex(random_bytes(4));
  if (@file_put_contents($tmp, $txt) !== strlen($txt) || !@rename($tmp, $dest)) { @unlink($tmp); return false; } return true; } }
function read_file($path) {                       /* [text, sha], or [null, null] when the file is not there */
  global $CACHE; $tree = gh_tree();
  if ($tree !== null) { if (!isset($tree[$path])) return [null, null]; $sha = $tree[$path];
    foreach (["$CACHE/blobs/$sha", "$CACHE/$path"] as $f) if (is_file($f)) { $c = (string)file_get_contents($f); if (sha1('blob ' . strlen($c) . "\0" . $c) === $sha) return [$c, $sha]; } }
  [$code, $j] = gh('GET', 'contents/' . $path . '?ref=' . BRANCH);
  if ($code !== 200 || !isset($j['content'])) return [null, null];
  $c = base64_decode($j['content']); put_whole("$CACHE/blobs/{$j['sha']}", $c);
  return [$c, $j['sha']];
}
function write_file($path, $text, $sha, $msg) {
  global $CACHE;
  $text = str_replace(["\r\n", "\r"], "\n", $text);
  $was_ = !empty($GLOBALS['HIST_ON']) ? undo_was($path, $sha) : null;
  $body = ['message' => $msg, 'content' => base64_encode($text), 'branch' => BRANCH]; if ($sha) $body['sha'] = $sha;
  [$code, $j] = gh('PUT', 'contents/' . $path, $body);
  if (!in_array($code, [200, 201]) || empty($j['content']['sha'])) return $code === 409 ? tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.') : ($code === 403 ? tr('The GitHub token may read but not write. On GitHub: Permissions, Contents, Read and write (then Settings here if the token is new).', 'Le jeton GitHub peut lire mais pas écrire. Sur GitHub : Permissions, Contents, Read and write (puis Réglages ici si le jeton est nouveau).', 'GitHub 토큰에 쓰기 권한이 없습니다. GitHub에서 Contents 권한을 Read and write로 바꿔 주세요.') : tr("GitHub refused to save it (code $code).", "GitHub a refusé l'enregistrement (code $code).", "GitHub에서 저장을 거부했습니다 (코드 $code)."));
  /* the site's copy is updated at once, so that it does not wait for GitHub's cache */
  $dest = $CACHE . '/' . $path; put_whole($dest, $text);
  $shas = @json_decode(@file_get_contents($CACHE . '/shas.json'), true) ?: []; $shas[$path] = $j['content']['sha'];
  put_whole($CACHE . '/shas.json', json_encode($shas)); hist_text($path, $was_, $text, $msg);
  return '';
}

/* the portfolio: what the CMS changed (content/_site/folio.txt), and which works have a page: [work => its page], [works written in portfolio.txt or in the index] */
function folio_get() { [$t, $sha] = read_file('content/_site/folio.txt'); $j = json_decode((string)$t, true); return [is_array($j) ? $j : [], $sha]; }
function folio_put($F, $sha, $msg) { $F = array_filter($F); return write_file('content/_site/folio.txt', json_encode($F ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n", $sha, $msg); }
function folio_keys($F) { global $CACHE; $keys = []; $listed = [];
  preg_match_all('/^(?:WORK|RESEARCH)[ \t]+(.+?)\s*$/m', (string)@file_get_contents("$CACHE/content/_site/portfolio.txt"), $m);
  foreach ($m[1] as $line) { $p = array_map('trim', explode('+', $line)); foreach ($p as $s) { $keys[$s] = $p[0]; $listed[$s] = 1; } }
  foreach (array_merge(field((string)@file_get_contents("$CACHE/content/_site/site.txt"), 'INDEX'), $F['add'] ?? []) as $s) if (!isset($keys[$s])) { $keys[$s] = $s; if (!in_array($s, $F['add'] ?? [], true)) $listed[$s] = 1; }
  return [$keys, $listed];
}

/* ---------- reading a work.txt: one heading (TITLE, HIDE…), its lines until the next heading ---------- */
/* the room a picture will take in the list, known before it comes */
function pic_room($f) { $s = @getimagesize($f); return $s ? ' style="width:min(100%,' . $s[0] . 'px,calc(85vh*' . round($s[0] / $s[1], 4) . '));aspect-ratio:' . $s[0] . '/' . $s[1] . '"' : ''; }
const ED_WAIT = '<div class="edsk"><i></i><i></i><i></i></div>';
const HEADS = ['TITLE','CATEGORY','PLACE','TYPE','DURATION','FORMAT','YEAR','SETUP','TEXT','QUOTE','BUNNY ID','CREDITS','AWARDS','SCREENINGS',
               'BROADCASTING','LINKS','INSTALLATION VIEWS','VIEWS PHOTO','IMAGES','HIDE','STAR','OLD URL','PLAYER',
               'INDEX','COMMISSIONS','IMPORTANCE','ABOUT','CONTACT','COLLABORATORS','REEL SECONDS','REEL PASSAGES','REEL ONLY','REEL OFF','OFFLINE'];   /* the last ones: in site.txt */
function field($text, $head) {
  $out = []; $in = false;
  foreach (preg_split('/\r\n|\n|\r/', $text) as $l) { $t = trim($l);
    if (in_array($t, HEADS, true)) { if ($in) break; $in = $t === $head; continue; }
    if ($in && $t !== '') $out[] = $t; }
  return $out;
}
function set_field($text, $head, $value) {        /* replaces the lines of a heading; adds the heading at the end if missing */
  $lines = preg_split('/\r\n|\n|\r/', $text); $out = []; $skip = false; $found = false;
  foreach ($lines as $l) { $t = trim($l);
    if (in_array($t, HEADS, true)) { $skip = false;
      if ($t === $head) { $found = true; $skip = true; if ($value !== '') { $out[] = $head; $out[] = $value; $out[] = ''; } continue; } }
    if (!$skip) $out[] = $l; }
  $s = rtrim(implode("\n", $out)) . "\n";
  if (!$found && $value !== '') $s .= "\n$head\n$value\n";
  return $s;
}
function title_of($text) { foreach (field($text, 'TITLE') as $l) if (preg_match('/(?:^|\s)EN\s+(.+?)(?:\s+(?:FR|KR)\s|$)/u', $l, $m)) return $m[1]; return ''; }
/* ---------- the fields of a work: each heading apart, in the language of the CMS ----------
   work.txt stays the place where everything is kept: a field changed here replaces only its own lines, the rest of the file is left as it was.
   A field changed in one language is translated into the other languages of that heading (DeepL, with the key given in the settings).
   A translation the CMS made and that was then corrected by hand is never written over: cache/translations.json keeps, for each field
   and language, the text as it was at the last translation, and whether the CMS wrote it. */
const LANGF = ['TITLE', 'CATEGORY', 'PLACE', 'TYPE', 'SETUP', 'TEXT', 'QUOTE', 'CREDITS'];        /* headings written in each language */
const ONELINE = ['TITLE', 'CATEGORY', 'PLACE', 'TYPE', 'DURATION', 'FORMAT', 'YEAR', 'BUNNY ID', 'PLAYER', 'OLD URL'];
const SHOWN = ['TITLE', 'CATEGORY', 'PLACE', 'TYPE', 'DURATION', 'FORMAT', 'YEAR', 'SETUP', 'TEXT', 'QUOTE', 'CREDITS', 'AWARDS', 'SCREENINGS', 'BROADCASTING', 'LINKS', 'BUNNY ID', 'PLAYER', 'OLD URL'];
/* the blocks of a file: for each heading, the lines of each language ('' for the lines in no language), by their number in the file */
function blocks($text) {
  $L = preg_split('/\r\n|\n|\r/', $text); $b = []; $key = null; $lang = '';
  foreach ($L as $i => $l) { $t = trim($l);
    if (in_array($t, HEADS, true)) { $key = $t; $lang = ''; $b[$key] = $b[$key] ?? ['at' => $i, 'end' => $i, 'parts' => []]; continue; }
    if ($key === null || $t === '') continue;
    $b[$key]['end'] = $i;
    if (preg_match('/^(FR|EN|KR)$/', $t, $m)) { $lang = $m[1]; $b[$key]['parts'][$lang]['lines'][] = $i; $b[$key]['parts'][$lang]['text'] = $b[$key]['parts'][$lang]['text'] ?? []; continue; }
    if (preg_match('/^(FR|EN|KR)\s+(.*)$/u', $t, $m)) {
      if ($key === 'TITLE' && preg_match_all('/(?:^|\s+)(FR|EN|KR)\s+(.+?)(?=\s+(?:FR|EN|KR)\s|$)/u', $t, $mm, PREG_SET_ORDER) && count($mm) > 1) {
        foreach ($mm as $x) { $b[$key]['parts'][$x[1]]['lines'][] = $i; $b[$key]['parts'][$x[1]]['text'][] = trim($x[2]); $b[$key]['parts'][$x[1]]['shared'] = 1; }
        $lang = end($mm)[1]; continue; }
      $lang = $m[1]; $b[$key]['parts'][$lang]['lines'][] = $i; $b[$key]['parts'][$lang]['text'][] = trim($m[2]); continue; }
    $b[$key]['parts'][$lang]['lines'][] = $i; $b[$key]['parts'][$lang]['text'][] = $t;
  }
  foreach ($b as &$x) foreach ($x['parts'] as &$p) $p['text'] = implode("\n", $p['text'] ?? []);
  return $b;
}
function part_of($text, $head, $lang) { $b = blocks($text); return isset($b[$head]['parts'][$lang]) ? $b[$head]['parts'][$lang]['text'] : null; }
/* passages.txt once the films of a work have moved: $map, old number => new number (a number of the $n old films that is not there: taken away, its passages too) */
function films_moved($text, $slug, $map, $n) {
  $out = [];
  foreach (explode("\n", $text) as $l) { $p = explode('|', $l); $f = trim($p[3] ?? '');
    if (count($p) < 2 || trim($p[0]) !== $slug || ($f !== '' && !ctype_digit($f))) { $out[] = $l; continue; }   /* another work, a note, or a film named by its id */
    $o = $f === '' ? 1 : (int)$f; if ($o > $n || ($map[$o] ?? 0) === $o) { $out[] = $l; continue; }
    if (empty($map[$o])) continue;
    while (count($p) < 4) $p[] = ' '; $p[3] = $map[$o] > 1 ? ' ' . $map[$o] . ' ' : ' '; $out[] = rtrim(implode('|', $p), ' |'); }
  return implode("\n", $out);
}
/* writes one language of one heading (or the lines in no language, $lang ''), and nothing else */
function set_part($text, $head, $lang, $value) {
  $value = trim(preg_replace('/\n{2,}/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$value)));
  $new = []; foreach ($value === '' ? [] : explode("\n", $value) as $k => $v) { $v = trim($v);
    if (in_array($v, HEADS, true) || preg_match('/^(FR|EN|KR)(\s|$)/', $v)) $v = '· ' . $v;   /* a line that would read as a heading or a language keeps its place */
    $new[] = ($k === 0 && $lang !== '') ? "$lang $v" : $v; }
  if (!$new && $lang !== '') $new = [$lang];                       /* an empty language stays, empty, so that it is translated later */
  $L = preg_split('/\r\n|\n|\r/', $text); $b = blocks($text);
  if (!isset($b[$head])) { if (!array_filter($new, fn($x) => $x !== $lang)) return $text; return rtrim($text) . "\n\n$head\n" . implode("\n", $new) . "\n"; }
  $p = $b[$head]['parts'][$lang] ?? null;
  if ($p && !empty($p['shared'])) {                                /* a title in several languages on one line: one line for each */
    $all = []; foreach ($b[$head]['parts'] as $lg => $q) if ($lg !== '') $all[$lg] = $lg === $lang ? implode(' ', array_slice($new, 0, 1)) : "$lg " . $q['text'];
    if (!isset($all[$lang])) $all[$lang] = $new[0];
    $lines = []; foreach ($b[$head]['parts'] as $q) $lines = array_merge($lines, $q['lines']); $lines = array_values(array_unique($lines)); sort($lines);
    $first = $lines[0]; foreach (array_reverse($lines) as $i) array_splice($L, $i, 1);
    array_splice($L, $first, 0, array_values($all)); return implode("\n", $L);
  }
  if ($p) { $first = $p['lines'][0]; foreach (array_reverse($p['lines']) as $i) array_splice($L, $i, 1); array_splice($L, $first, 0, $new); }
  else array_splice($L, $b[$head]['end'] + 1, 0, $lang === '' ? $new : array_merge($b[$head]['parts'] && !in_array($head, ONELINE, true) ? [''] : [], $new));
  return implode("\n", $L);
}
/* DeepL: the key is kept in secrets.php, encrypted like the GitHub token */
function deepl($texts, $from, $to) {
  global $DEEPL; if ($DEEPL === '' || !$texts) return null;
  $code = fn($l, $target) => $l === 'KR' ? 'KO' : ($l === 'EN' && $target ? 'EN-GB' : $l);
  $body = json_encode(['text' => array_values($texts), 'source_lang' => $code($from, false), 'target_lang' => $code($to, true), 'preserve_formatting' => true], JSON_UNESCAPED_UNICODE);
  $host = substr($DEEPL, -3) === ':fx' ? 'api-free.deepl.com' : 'api.deepl.com';
  $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 20,
    'header' => "Authorization: DeepL-Auth-Key $DEEPL\r\nContent-Type: application/json\r\nUser-Agent: jjpo.us cms\r\n", 'content' => $body]]);
  $r = json_decode((string)@file_get_contents("https://$host/v2/translate", false, $ctx), true);
  if (!isset($r['translations']) || count($r['translations']) !== count($texts)) return null;
  return array_map(fn($x) => (string)$x['text'], $r['translations']);
}
function tr_state() { global $CACHE; return json_decode((string)@file_get_contents("$CACHE/translations.json"), true) ?: []; }
function tr_keep($s) { global $CACHE; file_put_contents("$CACHE/translations.json", json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX); }
/* the first time a work is opened here, what each language says now is taken as agreed */
function tr_seen(&$s, $slug, $text) { $ch = false;
  foreach (blocks($text) as $h => $b) foreach ($b['parts'] as $lg => $p) if ($lg !== '' && !isset($s["$slug|$h|$lg"])) { $s["$slug|$h|$lg"] = ['h' => md5($p['text'])]; $ch = true; }
  return $ch; }

/* ---------- the pictures of a work, in img/<name>/ ---------- */
/* a file sent by FTP without the right to be read is refused to everyone (403): put right here */
if (!function_exists('pic_tag')) { function pic_tag($b) {   /* [name without the tag, tag, kind]: a word typed by JJ at the end, …--13--poster.jpg (letters and dashes only) */
  if (!preg_match('/^(.*\d[abcABC]?)--([a-z]+(?:-[a-z]+)*)(\.\w+)$/i', $b, $m)) return [$b, '', ''];
  $t = strtolower($m[2]); $k = $t === 'making' || $t === 'making-of' ? 'making' : (in_array($t, ['space', 'view', 'in-space'], true) ? 'space' : ($t === 'poster' || $t === 'affiche' ? 'poster' : ''));
  return [$m[1] . $m[3], $t, $k]; } }
/* a picture of a photo series (tag "photo", or an older …--photo-1.jpg): not from the film, so it has no moment and comes before the film's pictures (JJ, 28/12) */
if (!function_exists('is_photo')) { function is_photo($f) { return (bool)preg_match('/--photos?(?:-?\d+[abc]?(?:--[a-z-]+)?)?\.\w+$/i', $f); } }
/* the tag shown in the CMS: the one at the end of the name, else what an older name says (--making-1, --poster-1) */
function tag_of($f) { [, $t] = pic_tag($f); if ($t !== '') return $t; if (preg_match('/(?:--|-|_)(space|view|making|poster|affiche)(?:--|-|_)?[abc]?\d+[abc]?\.\w+$/i', $f, $m)) return strtolower($m[1]); return ''; }
/* the highest number held by a tagged picture: a new picture never takes it */
function tagged_max($name) { global $IMG; $n = 0; foreach (scandir("$IMG/$name") ?: [] as $b) { [$p, $t] = pic_tag($b); if ($t !== '' && preg_match('/(\d+)[abcABC]?\.\w+$/', $p, $m)) $n = max($n, (int)$m[1]); } return $n; }
/* the word JJ typed becomes the end of the name (the picture's number stays when it is free), and its star, eye and square follow it. [new file, message] */
function retag($slug, $name, $p, $word, $txt, $sha) { global $IMG;
  $f = $p['file']; $t = trim((string)@iconv('UTF-8', 'ASCII//TRANSLIT', $word)); $t = trim(preg_replace('/[^a-z]+/', '-', strtolower($t)), '-'); $t = substr($t, 0, 30);
  if ($t === 'in-the-space') $t = 'in-space';
  if ($t === tag_of($f)) return [$f, ''];
  [$plain] = pic_tag($f); $n = $p['kind'] === 'grid' ? (int)$p['n'] : 0; $l = $p['kind'] === 'grid' ? $p['p'] : '';
  if (!$n && preg_match('/(\d+)([abc]?)\.\w+$/i', $plain, $m)) { $n = (int)$m[1]; $l = strtolower($m[2]); }
  $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
  $taken = function ($n) use ($name, $f, $IMG) { foreach (scandir("$IMG/$name") ?: [] as $b) if ($b !== $f && preg_match('/(?:--|-)(?:(?:space|view|making|photo|poster|affiche)-?)?[abc]?0*' . $n . '[abc]?(?:--[a-z-]+)?\.(?:jpe?g|png|webp)$/i', $b)) return true; return false; };
  $k_ = pic_tag("x1--$t.jpg")[2]; if ($k_ === 'making' || $k_ === 'space') $taken = fn($n) => file_exists("$IMG/$name/jean-julien-pous--$name--$n$l--$t.$ext");   /* making-of and views: their number may be one of the grid's */
  if ($n < 1 || $taken($n)) { $max = tagged_max($name); foreach (scandir("$IMG/$name") ?: [] as $b) if (preg_match('/(\d+)[abc]?\.(?:jpe?g|png|webp|mp4)$/i', $b, $m) && (int)$m[1] < 1000) $max = max($max, (int)$m[1]); $n = $max + 1; }
  $to = "jean-julien-pous--$name--$n$l" . ($t !== '' ? "--$t" : '') . ".$ext";
  hist_pic("$IMG/$name/$f"); hist_pic("$IMG/$name/$to");
  if (file_exists("$IMG/$name/$to") || !@rename("$IMG/$name/$f", "$IMG/$name/$to")) return [$f, tr('The picture could not be renamed.', 'L’image n’a pas pu être renommée.', '')];
  $a0 = preg_replace('/\.\w+$/', '', $f); $b0 = preg_replace('/\.\w+$/', '', $to);
  foreach (glob("$IMG/_t/*/$name/" . $a0 . '.*') ?: [] as $th) @rename($th, dirname($th) . '/' . $b0 . substr($th, strrpos($th, '.')));
  $now = array_values(array_filter(all_pics($name), fn($x) => $x['file'] === $to))[0] ?? null; if (!$now) return [$to, ''];
  if ((string)$now['key'] !== (string)$p['key']) {
    $t2 = $txt; foreach (['HIDE', 'STAR'] as $H) { $ls = marks($t2, $H); if (in_array($p['key'], $ls, true)) $t2 = set_field($t2, $H, implode(', ', array_merge(array_diff($ls, [$p['key']]), [$now['key']]))); }
    if ($t2 !== $txt) { if ($e = write_file("content/$slug/work.txt", $t2, $sha, "CMS: $slug picture renamed")) return [$to, $e]; } }
  $key = fn($x) => $x['kind'] === 'making' ? $x['file'] : ($x['kind'] === 'grid' && $x['n'] > 0 ? $x['n'] : '');
  $old = $key($p); $new = $key($now); $sq = sq_all($slug);
  if ($old !== '' && $old !== $new && isset($sq[$old])) { $v = $sq[$old]; sq_put($slug, $old, null); if ($new !== '') sq_put($slug, $new, $v); }
  return [$to, ''];
}
function openfile($f) { $p = @fileperms($f); if ($p !== false && !($p & 0004)) @chmod($f, 0644); }
/* what a clip holds, said under its name: its size and the codec of its pictures (a browser plays H.264 everywhere, not ProRes, and H.265 only on some machines) */
function clip_info($f) { $n = (int)@filesize($f); if (!$n) return ' · 0 Mo'; $b = (string)@file_get_contents($f, false, null, 0, 4000000); if ($n > 4000000) $b .= (string)@file_get_contents($f, false, null, max(4000000, $n - 4000000));
  $c = ''; foreach (['avc1' => 'H.264', 'avc3' => 'H.264', 'hvc1' => 'H.265', 'hev1' => 'H.265', 'av01' => 'AV1', 'vp09' => 'VP9', 'mp4v' => 'MPEG-4', 'apch' => 'ProRes', 'apcn' => 'ProRes', 'ap4h' => 'ProRes'] as $k => $v) if (strpos($b, $k) !== false) { $c = $v; break; }
  if ($c === 'H.264' && ($i = strpos($b, 'avcC')) !== false && isset($b[$i + 5])) { $pr = ord($b[$i + 5]); $c .= ' ' . ([66 => 'Baseline', 77 => 'Main', 100 => 'High', 110 => 'High 10 bits', 122 => 'High 4:2:2', 244 => 'High 4:4:4'][$pr] ?? "profil $pr"); }   /* browsers count on 8 bits 4:2:0 (Baseline, Main, High) */
  return ' · ' . max(0.1, round($n / 1e6, 1)) . ' Mo' . ($c !== '' ? ' · ' . $c : ''); }
/* the frame kept for a clip before it comes, at its own size (read in the file), over its still or, without one, the picture of the same number */
function clip_size($f) { $n = (int)@filesize($f); if (!$n) return null; $b = (string)@file_get_contents($f, false, null, 0, 4000000); if ($n > 4000000) $b .= (string)@file_get_contents($f, false, null, max(4000000, $n - 4000000));
  for ($i = 0; ($i = strpos($b, 'tkhd', $i)) !== false; $i += 4) { if ($i < 4) continue; $len = unpack('N', substr($b, $i - 4, 4))[1]; $d = substr($b, $i - 4 + $len - 8, 8); if ($len < 92 || strlen($d) < 8) continue; $x = unpack('nw/x2/nh', $d); if ($x['w'] && $x['h']) return [$x['w'], $x['h']]; }
  return null; }
function clip_room($name, $x) { global $IMG; $f = "$IMG/$name/" . $x['file']; $still = clip_still($name, $x['file']); $u = '';
  if (@filemtime($still) >= (int)@filemtime($f)) $u = "img/_t/clips/$name/" . preg_replace('/\.mp4$/i', '.jpg', $x['file']) . '?v=' . (int)@filemtime($still);
  elseif ($x['n']) foreach (pics($name) as $y) if ($y['n'] === $x['n'] && $y['ext'] !== 'mp4') $u = thumb($name, $y['file']) . '?v=' . (int)@filemtime("$IMG/$name/" . $y['file']);
  $s = clip_size($f) ?: [16, 9];
  return ' class="cl" style="width:min(100%,' . $s[0] . 'px,calc(85vh*' . round($s[0] / $s[1], 4) . '));aspect-ratio:' . $s[0] . '/' . $s[1] . ($u !== '' ? ';background-image:url(\'' . e($u) . '\')' : '') . '"'; }
/* the making-of and the installation views (-making-1.jpg, -space-1.jpg…): [file, what], in number order, as on the site */
function extras($name) { global $IMG; $out = ['making' => [], 'space' => []]; if (!$name || !is_dir("$IMG/$name")) return $out;
  foreach (scandir("$IMG/$name") as $b) { if (!is_file("$IMG/$name/$b")) continue; [$pl, $tg, $kd] = pic_tag($b); $k = ''; $n = 0;
    if ($tg !== '') { if (($kd === 'making' || $kd === 'space') && preg_match('/(\d+)[abcABC]?\.(?:jpe?g|png|webp|mp4)$/i', $pl, $m)) { $k = $kd; $n = (int)$m[1]; } }
    elseif (preg_match('/(?:--|-|_)(space|view|making)(?:--|-|_)?[ABCabc]?(\d+)[abcABC]?\.(jpe?g|png|webp|mp4)$/i', $b, $m)) { $k = strtolower($m[1]) === 'making' ? 'making' : 'space'; $n = (int)$m[2]; }
    if ($k !== '') { openfile("$IMG/$name/$b"); $out[$k][] = [$b, $n]; } }
  foreach ($out as &$l) { usort($l, fn($a, $b) => $a[1] <=> $b[1]); $l = array_column($l, 0); } return $out; }
function pics($name) {
  global $IMG; $out = [];
  if (!$name || !is_dir("$IMG/$name")) return $out;
  foreach (scandir("$IMG/$name") as $b)   /* only the files of the work's folder itself: a folder put inside it is never read */
    if (is_file("$IMG/$name/$b") && !in_array(pic_tag($b)[2], ['making', 'space'], true) && preg_match('/^(?:jean-julien-pous--?)?' . preg_quote($name, '/') . '(?:--|-)(\d+)([abc]?)\.(jpe?g|png|webp|mp4)$/i', pic_tag($b)[0], $m)) {
      openfile("$IMG/$name/$b"); $x = ['file' => $b, 'n' => (int)$m[1], 'p' => strtolower($m[2]), 'ext' => strtolower($m[3])];
      $k = ($x['ext'] === 'mp4' ? 'v' : 'i') . $x['n'];   /* the same number twice (a JPG and a PNG): the newer one, as on the site */
      if (!isset($out[$k]) || filemtime("$IMG/$name/$b") > filemtime("$IMG/$name/" . $out[$k]['file'])) $out[$k] = $x;
    }
  $out = array_values($out); usort($out, fn($a, $b) => $a['n'] <=> $b['n']);
  return $out;
}
/* the former Large, a letter a or b after the number in the file name (--3b.jpg), counts as a star */
const LETTER = '/((?:--|-)(?:photo-?)?)(?:[ab](\d+)|(\d+)[ab])(?=(?:--[^.]*)?\.\w+$)/i';
function stars($txt, $name) { $o = marks($txt, 'STAR'); foreach (all_pics($name) as $x) if ($x['kind'] === 'grid' && !$x['clip'] && preg_match(LETTER, $x['file'])) $o[] = $x['key']; return array_values(array_unique($o)); }
function thumb($name, $f, $w = 480) {             /* the CMS never loads an original to show it: the size made for the site, else a copy made here (cms.php?pv=) */
  global $IMG; $o = "$IMG/$name/$f"; $t = "_t/$w/$name/" . preg_replace('/\.\w+$/', '', $f);
  foreach (['.jpg', '.png', '.webp'] as $x) if (is_file("$IMG/$t$x") && filemtime("$IMG/$t$x") >= (int)@filemtime($o)) return "img/$t$x";
  $z = @getimagesize($o); if ($z && $z[0] <= $w && (int)@filesize($o) < 600000) return "img/$name/$f";   /* already small */
  return 'cms.php?pv=' . rawurlencode("$name/$f") . "&w=$w&v=" . (int)@filemtime($o);
}
/* that copy: at most $w wide, made once into img/_t/cms/ */
function preview($rel, $w) {
  global $IMG; if (!preg_match('#^([a-z0-9\-]+)/([^/\\\\]+\.(jpe?g|png|webp))$#i', $rel, $m) || !in_array($w, [480, 960, 1600], true) || !is_file($o = "$IMG/$rel")) return '';
  $png = strtolower($m[3]) !== 'jpg' && strtolower($m[3]) !== 'jpeg'; $out = "$IMG/_t/cms/$w/$m[1]/" . $m[2] . ($png ? '.png' : '.jpg');
  if (is_file($out) && filemtime($out) === filemtime($o)) return $out;   /* the same date: a picture given back by Undo has an older one */
  $z = @getimagesize($o); if (!$z) return ''; @ini_set('memory_limit', '1024M'); @set_time_limit(60);
  $l = (string)ini_get('memory_limit'); $left = $l === '-1' ? 4 << 30 : (int)$l * (stripos($l, 'g') ? 1 << 30 : (stripos($l, 'm') ? 1 << 20 : 1)) - memory_get_usage(true);
  $im = false;
  if ($z[0] * $z[1] * 5.2 + filesize($o) * 2 + (24 << 20) < $left) $im = @imagecreatefromstring((string)file_get_contents($o));
  elseif (class_exists('Imagick')) { try { $k = new Imagick(); $k->setOption('jpeg:size', (2 * $w) . 'x' . (2 * $w)); $k->readImage($o); $k->thumbnailImage(min($w, $z[0]), 0); $k->setImageFormat('png'); $im = @imagecreatefromstring($k->getImageBlob()); $k->clear(); } catch (\Throwable $e) {} }
  if (!$im) { $GLOBALS['pv_why'] = $z[0] . '×' . $z[1] . ' px : ' . (error_get_last()['message'] ?? 'too large or unreadable'); return ''; }
  if (!imageistruecolor($im)) imagepalettetotruecolor($im);
  $W = min($w, imagesx($im)); $H = max(1, (int)round(imagesy($im) * $W / imagesx($im))); $s = imagecreatetruecolor($W, $H);
  if ($png) { imagealphablending($s, false); imagesavealpha($s, true); }
  imagecopyresampled($s, $im, 0, 0, 0, 0, $W, $H, imagesx($im), imagesy($im)); @mkdir(dirname($out), 0755, true);
  $tmp = $out . '.' . getmypid(); $ok = $png ? imagepng($s, $tmp, 6) : imagejpeg($s, $tmp, 82); return $ok && touch($tmp, filemtime($o)) && rename($tmp, $out) ? $out : '';
}
/* every picture of a work, whatever its kind: those of the grid (posters and photographs too), the installation views, the making of. 'key' is what HIDE and STAR hold: its number, or its file name when it is not one of the numbered pictures */
function all_pics($name) { global $IMG; $o = []; $in = []; if (!$name || !is_dir("$IMG/$name")) return $o;
  foreach (pics($name) as $x) { $o[] = ['key' => (string)$x['n'], 'file' => $x['file'], 'n' => $x['n'], 'p' => $x['p'], 'kind' => 'grid', 'clip' => $x['ext'] === 'mp4' ? 1 : 0]; $in[$x['file']] = 1; }
  $ex = extras($name); foreach (array_merge($ex['space'], $ex['making']) as $f) $in[$f] = 1;
  $re = '/^(?:[1-3]-)?(?:jean-julien-pous--?)?' . preg_quote($name, '/') . '(?:--|-)[abc]?\d+[abc]?\.\w+$/i';   /* an older file with the number of a newer one is not on the site: left out */
  foreach (scandir("$IMG/$name") as $b) if (!isset($in[$b]) && $b[0] !== '.' && is_file("$IMG/$name/$b") && preg_match('/\.(jpe?g|png|webp|mp4)$/i', $b) && !preg_match($re, pic_tag($b)[0])) $o[] = ['key' => $b, 'file' => $b, 'n' => 0, 'p' => '', 'kind' => 'grid', 'clip' => preg_match('/\.mp4$/i', $b) ? 1 : 0];
  foreach (['space', 'making'] as $k) foreach ($ex[$k] as $f) $o[] = ['key' => $f, 'file' => $f, 'n' => 0, 'p' => '', 'kind' => $k, 'clip' => preg_match('/\.mp4$/i', $f) ? 1 : 0];
  return $o; }
/* where the square crop of a picture was put (content/_site/squares.txt: work | number of the picture | x | y, the middle of the square as shares of the picture) */
function sq_all($slug) { [$t] = read_file('content/_site/squares.txt'); $o = []; foreach (preg_split('/\r\n|\n|\r/', (string)$t) as $l) { $c = array_map('trim', explode('|', $l)); if (count($c) === 4 && $c[0] === $slug) $o[is_numeric($c[1]) ? (int)$c[1] : $c[1]] = [(float)$c[2], (float)$c[3]]; } return $o; }
function sq_put($slug, $n, $v) { $msg = '';   /* $v null: forgotten */
  for ($i = 0; $i < 3; $i++) { if ($i) sleep(1);   /* just after a save, GitHub can still answer with the old file for a moment */
    [$t, $sha] = read_file('content/_site/squares.txt'); $lines = $t === null ? ['# The square crop chosen for a picture: work | number of the picture (file name for the making of) | x | y'] : preg_split('/\r\n|\n|\r/', rtrim($t));
    $keep = array_values(array_filter($lines, function ($l) use ($slug, $n) { $c = array_map('trim', explode('|', $l)); return !(count($c) === 4 && $c[0] === $slug && (is_numeric($c[1]) ? (int)$c[1] : $c[1]) === $n); }));
    if ($v === null && count($keep) === count($lines)) return '';
    if ($v !== null) $keep[] = $slug . ' | ' . $n . ' | ' . $v[0] . ' | ' . $v[1];
    if (!($msg = write_file('content/_site/squares.txt', implode("\n", $keep) . "\n", $sha, "CMS: $slug square"))) return ''; }
  return $msg; }
function marks($txt, $H) { return array_values(array_unique(array_filter(array_map('trim', explode(',', implode(',', field($txt, $H)))), 'strlen'))); }
/* what the film editor needs of a work: its films, the passages of the reel, the pictures taken from the films (content/_site/stills.txt: work | number of the picture | film on Bunny | seconds) */
if (!function_exists('tm_write')) {
function tm_write($f, $t, $g) { if (!preg_match('/\.jpe?g$/i', $f) || !preg_match('/^[0-9a-f-]{36}$/', $g)) return;
  $old = tm_read($f); if ($old && abs($old[2] - $t) < 0.001 && $old[3] === $g) return;
  $b = @file_get_contents($f); if ($b === false || substr($b, 0, 2) !== "\xFF\xD8") return; $b = tm_strip($b);
  $at = substr($b, 2, 2) === "\xFF\xE0" ? 4 + ((ord($b[4]) << 8) | ord($b[5])) : 2;   /* after the JFIF header, which must stay first */
  $c = 'jjpo t=' . round((float)$t, 3) . ' film=' . $g; $when = filemtime($f);
  if (put_whole($f, substr($b, 0, $at) . "\xFF\xFE" . pack('n', strlen($c) + 2) . $c . substr($b, $at))) @touch($f, $when);   /* same date: the newest of two files stays the newest */
}
}
function stills_of($slug) { [$t] = read_file('content/_site/stills.txt'); $o = []; foreach (preg_split('/\r\n|\n|\r/', (string)$t) as $l) { $p = array_map('trim', explode('|', $l)); if (count($p) >= 4 && $p[0] === $slug && is_numeric($p[3])) $o[(int)$p[1]] = [$p[2], (float)$p[3], ($p[4] ?? '') === 'keep']; } return $o; }
/* the lines JJ chose to hide on a film: content/_site/trim.txt, "film | top | right | bottom | left | width | height" (pixels of a frame of that size) */
function trim_all() { [$t] = read_file('content/_site/trim.txt'); $o = []; foreach (preg_split('/\r\n|\n|\r/', (string)$t) as $l) { $c = array_map('trim', explode('|', $l)); if (count($c) === 7 && preg_match('/^[0-9a-f-]{36}$/', $c[0])) $o[$c[0]] = array_map('intval', array_slice($c, 1)); } return $o; }
function trim_put($g, $v) { $msg = '';   /* $v null: shown again */
  for ($i = 0; $i < 3; $i++) { if ($i) sleep(1); [$t, $sha] = read_file('content/_site/trim.txt'); $lines = $t === null ? ['# The lines hidden on the edges of a film: film | top | right | bottom | left | width | height'] : preg_split('/\r\n|\n|\r/', rtrim($t));
    $keep = array_values(array_filter($lines, fn($l) => trim(explode('|', $l)[0]) !== $g)); if ($v !== null) $keep[] = $g . ' | ' . implode(' | ', $v); elseif (count($keep) === count($lines)) return '';
    if (!($msg = write_file('content/_site/trim.txt', implode("\n", $keep) . "\n", $sha, 'CMS: film edge'))) return ''; }
  return $msg; }
function ed_config($slug, $txt) { $EF = [];
  foreach (field($txt, 'BUNNY ID') as $fl) { $hdn = (bool)preg_match('/^\(hidden\)\s*/i', $fl); $fl = preg_replace('/^\(hidden\)\s*/i', '', trim($fl)); [$fg, $fn] = array_pad(array_map('trim', explode('|', $fl, 2)), 2, '');
    $EF[] = ['g' => preg_match('/^[0-9a-f-]{36}$/', $fg) ? $fg : '', 'l' => ($fn !== '' ? $fn : 'Film ' . (count($EF) + 1))]; }
  if (!array_filter($EF, fn($f) => $f['g'] !== '')) return null;
  [$ptxt] = read_file('content/_site/passages.txt'); $ER = [];
  foreach (preg_split('/\r\n|\n|\r/', (string)$ptxt) as $pl) { $pp = array_map('trim', explode('|', $pl)); if (count($pp) < 2 || $pp[0] !== $slug || !is_numeric($pp[1])) continue;
    $f = 1; if (preg_match('/^\d{1,2}$/', $pp[3] ?? '')) $f = (int)$pp[3]; elseif (($pp[3] ?? '') !== '') foreach ($EF as $i => $x) if ($x['g'] === $pp[3]) $f = $i + 1;
    $ER[] = ['t' => (float)$pp[1], 'f' => $f, 'noir' => preg_match('/^(noir|black)$/i', $pp[4] ?? '') ? true : false, 'clip' => $pp[5] ?? '', 'pos' => $pp[6] ?? '']; }
  $name = preg_replace('/[^a-z0-9\-]/', '', field($txt, 'IMAGES')[0] ?? $slug); $have = array_column(pics($name), 'n'); $SI = []; $LO = [];
  /* where each picture was taken: what stills.txt says, else what the picture itself holds, else the capture of grille/<name>/<second>.jpg that is that very
     file (those come from the first film; those of Vessels of Light come from screen versions that are not the film shown). What is found is written in the picture. */
  global $IMG; $st_ = stills_of($slug); $at_ = [];
  if ($name !== 'vessels-of-light' && $EF[0]['g'] !== '') foreach ((array)gh_tree() as $src => $sha) if (preg_match('#^grille/' . preg_quote($name, '#') . '/(\d+)\.jpg$#', $src, $m)) $at_[$sha] = (float)$m[1];
  foreach (pics($name) as $x) { if ($x['ext'] === 'mp4' || is_photo($x['file'])) continue; $f = "$IMG/$name/" . $x['file']; $w = $st_[$x['n']] ?? null;
    if (!$w && ($tm = tm_read($f))) $w = [$tm[3], $tm[2]];
    if (!$w && $at_ && $x['n'] > 0) { $c = (string)@file_get_contents($f); $h = sha1('blob ' . strlen($c) . "\0" . $c); if (isset($at_[$h])) $w = [$EF[0]['g'], $at_[$h]]; }
    $in = false; if ($w) foreach ($EF as $i => $e_) if ($e_['g'] === $w[0]) { $SI[] = ['n' => $x['n'], 'f' => $i + 1, 't' => (float)$w[1], 'keep' => !empty($w[2])]; tm_write($f, $w[1], $w[0]); $in = true; break; }
    if (!$in && $x['n'] > 0 && !in_array(tag_of($x['file']), ['poster', 'affiche'], true)) $LO[] = ['n' => $x['n'], 'f' => $x['file'], 't' => pic_tag($x['file'])[1], 'src' => thumb($name, $x['file'])]; }
  [$sx] = read_file('content/_site/site.txt');
  return ['slug' => $slug, 'trim' => (object)trim_all(), 'films' => $EF, 'rows' => $ER, 'stills' => $SI, 'loose' => $LO, 'len' => max(3, min(30, (int)(field((string)$sx, 'REEL SECONDS')[0] ?? 10) ?: 10)), 'k' => csrf(), 'stream' => 'https://vz-50877253-d2a.b-cdn.net/', 'orig' => 'original', 'T' => [
    'hid' => tr('hidden', 'caché', '숨김'), 'shown' => tr('shown', 'visible', '보임'), 'play' => tr('Play', 'Lire', ''), 'pause' => 'Pause', 'len' => tr('Reel clip: ', 'Extrait de la reel : ', ''), 'save' => tr('Save', 'Enregistrer', ''), 'add' => tr('reel clip', 'extrait', ''), 'img' => 'image', 'loose' => tr('Without a moment', 'Sans moment', '시점 없음'), 'tag' => tr('tag: making, poster…', 'tag : making, poster…', ''), 'del' => tr('Remove', 'Retirer', ''), 'close' => tr('Close', 'Fermer', ''),
    'saving' => tr('Saving…', 'Enregistrement…', ''), 'saved' => tr('Saved.', 'Enregistré.', ''), 'err' => tr('It did not go through: try again.', 'Ça n’est pas passé : réessaie.', ''), 'leave' => tr('Not saved. Close anyway?', 'Pas enregistré. Fermer quand même ?', ''),
    'noFilm' => tr('Bunny does not give this film.', 'Bunny ne donne pas ce film.', ''), 'taking' => tr('Picture', 'Image', ''), 'jOpen' => tr('opening the original film', 'ouverture du film original', '원본 영상을 여는 중'), 'jStream' => tr('loading the HD film from Bunny', 'chargement du film HD depuis Bunny', 'Bunny에서 HD 영상을 불러오는 중'), 'jSeek' => tr('going to the exact frame', 'recherche de l’image exacte', '정확한 프레임을 찾는 중'), 'jSend' => tr('sending to the server', 'envoi au serveur', '서버로 보내는 중'), 'jTimes' => tr('saving the moments', 'enregistrement des instants', '시점을 저장하는 중'), 'jLeft' => tr('left', 'restantes', '남음'), 'jAgain' => tr('it did not go through, trying again', 'ça n’est pas passé, nouvel essai', '실패하여 다시 시도하는 중'), 'jLogin' => tr('Session closed: sign in again in another tab, then click Save.', 'Session fermée : reconnecte-toi dans un autre onglet, puis clique sur Enregistrer.', '세션이 만료되었습니다. 다른 탭에서 다시 로그인한 뒤 저장을 누르세요.'), 'noRead' => tr('A picture cannot be read in this browser.', 'Une image ne peut pas être lue dans ce navigateur.', ''), 'prep' => tr('Preparing the sizes…', 'Préparation des tailles…', '')]]; }
/* a picture replaced or taken away is erased for good (JJ, 28/12), with its sizes; a clip is still kept aside in img/_trash/<work>/ */
function clip_still($name, $file) { global $IMG; return "$IMG/_t/clips/$name/" . preg_replace('/\.mp4$/i', '.jpg', $file); }
function still_away($name, $file) { global $IMG; hist_pic("$IMG/$name/$file"); if (preg_match('/\.mp4$/i', $file)) { $b = "$IMG/_trash/$name"; if (!is_dir($b)) @mkdir($b, 0755, true); $ok = @rename("$IMG/$name/$file", "$b/" . date('Ymd-His') . "-$file"); } else $ok = @unlink("$IMG/$name/$file"); if ($ok && preg_match('/\.mp4$/i', $file)) @unlink(clip_still($name, $file));
  if ($ok) foreach (glob("$IMG/_t/*/$name/" . preg_replace('/\.\w+$/', '', $file) . '.*') ?: [] as $t) @unlink($t); return $ok; }
/* a thin light or coloured line left along an edge of a picture by its export: the sides that have one, with its width ['b' => 1]. Only proposed to JJ, never cut alone.
   A line is 1 to 4 rows from the edge, bright, even from one end to the other, and clearly unlike what lies just inside */
function band_find($im) {
  $W = imagesx($im); $H = imagesy($im); $out = []; if ($W < 40 || $H < 40) return $out;
  foreach (['t', 'b', 'l', 'r'] as $s) {
    $len = ($s === 't' || $s === 'b') ? $W : $H; $m = min(400, $len);
    $at = function ($d, $i) use ($im, $s, $W, $H) { $c = imagecolorat($im, $s === 'l' ? $d : ($s === 'r' ? $W - 1 - $d : $i), $s === 't' ? $d : ($s === 'b' ? $H - 1 - $d : $i)); return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255]; };
    $in = []; for ($k = 0; $k < $m; $k++) $in[$k] = $at(7, (int)(($k + .5) * $len / $m));
    $row = function ($d) use ($at, $in, $m, $len) { $hit = 0; $sum = 0; $sq = 0; $far = 0;
      for ($k = 0; $k < $m; $k++) { $p = $at($d, (int)(($k + .5) * $len / $m)); $x = abs($p[0] - $in[$k][0]) + abs($p[1] - $in[$k][1]) + abs($p[2] - $in[$k][2]); $l = ($p[0] + $p[1] + $p[2]) / 3; $far += $x; $sum += $l; $sq += $l * $l; if ($x > 70 && max($p) > 70) $hit++; }
      return [$hit / $m, sqrt(max(0, $sq / $m - ($sum / $m) ** 2)), $far / $m]; };
    $n = 0; while ($n < 5) { [$f, $sd] = $row($n); if ($f < 0.9 || $sd > 40) break; $n++; }
    if ($n < 1 || $n > 4) continue;
    if ($row($n)[2] > 45) $n++;   /* its soft edge, left by the compression */
    $out[$s] = $n;
  }
  return $out;
}
/* a picture as it is seen: opened, and turned as its camera says */
function band_open($f) { @ini_set('memory_limit', '1024M'); $z = @getimagesize($f); if (!$z || $z[0] * $z[1] > 40000000) return null; $im = @imagecreatefromstring((string)file_get_contents($f)); if (!$im) return null;
  if (!imageistruecolor($im)) imagepalettetotruecolor($im);
  if ($z[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) { $o = (int)(@exif_read_data($f)['Orientation'] ?? 1); $a = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0; if ($a) $im = imagerotate($im, $a, 0); }
  return $im; }
/* cuts a picture for good (no copy is kept): $r is x, y, width, height in pixels; the moment of the picture in the film stays written in it */
function cut_save($name, $file, $im, $r) { global $IMG; $f = "$IMG/$name/$file"; $cut = imagecrop($im, ['x' => $r[0], 'y' => $r[1], 'width' => $r[2], 'height' => $r[3]]); if (!$cut) return false;
  hist_pic($f); $tm = tm_read($f); $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION)); $tmp = "$f.tmp";
  if ($ext === 'png') { imagealphablending($cut, false); imagesavealpha($cut, true); $ok = imagepng($cut, $tmp, 6); } elseif ($ext === 'webp') { imagesavealpha($cut, true); $ok = imagewebp($cut, $tmp, 95); } else $ok = imagejpeg($cut, $tmp, 95);
  if (!$ok || !rename($tmp, $f)) { @unlink($tmp); return false; }
  if ($tm) tm_write($f, $tm[2], $tm[3]);
  foreach (glob("$IMG/_t/*/$name/" . preg_replace('/\.\w+$/', '', $file) . '.*') ?: [] as $t) @unlink($t);
  return true; }
/* the thin lines along the edges */
function band_cut($name, $file) { global $IMG; $im = band_open("$IMG/$name/$file"); if (!$im) return false; $b = band_find($im); if (!$b) return false;
  $x = $b['l'] ?? 0; $y = $b['t'] ?? 0; return cut_save($name, $file, $im, [$x, $y, imagesx($im) - $x - ($b['r'] ?? 0), imagesy($im) - $y - ($b['b'] ?? 0)]); }
/* the frame drawn by JJ: "left,top,right,bottom", as shares of the picture */
function frame_cut($name, $file, $s) { global $IMG; $v = array_map('floatval', explode(',', $s)); if (count($v) !== 4 || min($v) < 0 || max($v) > 1) return false;
  $im = band_open("$IMG/$name/$file"); if (!$im) return false; $W = imagesx($im); $H = imagesy($im);
  $x = (int)round($v[0] * $W); $y = (int)round($v[1] * $H); $w = (int)round($v[2] * $W) - $x; $h = (int)round($v[3] * $H) - $y;
  return $w >= 40 && $h >= 40 && ($w < $W || $h < $H) && cut_save($name, $file, $im, [$x, $y, $w, $h]); }
/* a picture with transparency: some pixel not fully opaque, looked for on a small copy */
function has_alpha($im) {
  $w = imagesx($im); $h = imagesy($im); $k = min(1, 96 / max($w, $h)); $W = max(1, (int)round($w * $k)); $H = max(1, (int)round($h * $k));
  $s = imagecreatetruecolor($W, $H); imagealphablending($s, false); imagesavealpha($s, true);
  imagefill($s, 0, 0, imagecolorallocatealpha($s, 0, 0, 0, 127)); imagecopyresampled($s, $im, 0, 0, 0, 0, $W, $H, $w, $h);
  for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) if ((imagecolorat($s, $x, $y) >> 24) & 127) return true;
  return false;
}
function slugify($s) {
  $s = strtolower(trim(@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
  return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
/* the settings kept on the server only (report by mail, verification codes), in cache/settings.json, read by index.php too */
function sets_put($a) { global $CACHE; $c = st_settings(); foreach ($a as $k => $v) $c[$k] = $v; file_put_contents("$CACHE/settings.json", json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
/* the PDFs of the portfolio and the CV, made by GitHub (branch pdf) after each change: the day they were last made */
const PDFN = ['portfolio' => 'Portfolio', 'cv' => 'CV'];
function pdf_day() { global $CACHE; $f = "$CACHE/pdfday.json"; $j = json_decode((string)@file_get_contents($f), true) ?: [];
  if (time() - (int)($j['t'] ?? 0) > 120) { [$c, $r] = gh('GET', 'commits?sha=pdf&per_page=1'); $d = $c === 200 && isset($r[0]['commit']['committer']['date']) ? strtotime($r[0]['commit']['committer']['date']) : (int)($j['d'] ?? 0); $j = ['t' => time(), 'd' => $d]; @file_put_contents($f, json_encode($j)); }
  return (int)$j['d']; }
/* one language at a time: FR EN 한 above the fields, the other languages kept in the form (hidden), so nothing is lost when saving.
   $empty: the languages with nothing written, marked on their tab */
function ltabs($empty = []) { global $LANG; return in_array(strtoupper($LANG), $empty, true) ? '<small class="miss">' . tr('missing', 'manque', '없음') . '</small>' : ''; }   /* the language is chosen once, at the top */
function lp($L) { global $LANG; return ' data-lp="' . $L . '"' . (strtoupper($LANG) === $L ? '' : ' hidden'); }
function pdf_rows() { global $LANG;   /* the PDF of what is shown, in the language chosen at the top: one link, no second set of language buttons */
  $d = pdf_day(); return '<a id="fo-pdf" href="index.php?pdf=portfolio-' . $LANG . '" target="_blank" rel="noopener">PDF ↗' . ($d ? '<small>' . date('j/m H:i', $d) . '</small>' : '') . '</a>';
}
function raw_get($url) {
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us cms\r\nAccept: application/vnd.github+json\r\n", 'timeout' => 20, 'ignore_errors' => true], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
  $body = @file_get_contents($url, false, $ctx); $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);
  $code = 0; $len = null; foreach ($hd as $h) { if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1]; if (preg_match('/^Content-Length:\s*(\d+)/i', $h, $m)) $len = (int)$m[1]; }
  return $code === 200 && $body !== false && ($len === null || strlen($body) === $len) ? $body : null;
}
/* the last version, as git itself reads it: the API of GitHub keeps its answers for a minute */
function git_head() { return preg_match('#([0-9a-f]{40}) refs/heads/' . preg_quote(BRANCH, '#') . '\n#', (string)raw_get('https://github.com/' . REPO . '/info/refs?service=git-upload-pack'), $m) ? $m[1] : ''; }
function new_maj() {
  global $HERE; $f = "$HERE/maj.php"; $bak = "$HERE/maj-sauvegarde";
  $j = ['sha' => git_head()]; if (!$j['sha']) return;
  $code = raw_get('https://raw.githubusercontent.com/' . REPO . '/' . $j['sha'] . '/serveur/s/maj.php');
  if ($code === null || strlen($code) < 200 || strlen($code) > 2000000 || strncmp($code, '<?php', 5) !== 0 || strpos($code, 'MAJ-PAGE-OK') === false) return;
  if (is_file($f) && hash_file('sha256', $f) === hash('sha256', $code)) return;
  try { token_get_all($code, TOKEN_PARSE); } catch (\Throwable $x) { return; }
  if (!is_dir($bak)) @mkdir($bak, 0700, true); @file_put_contents("$bak/.htaccess", "Require all denied\nDeny from all\n");
  if (is_file($f) && !copy($f, "$bak/maj.php.bak")) return;
  $put = function ($c) use ($f) { $tmp = $f . '.maj-' . bin2hex(random_bytes(4)); if (file_put_contents($tmp, $c, LOCK_EX) !== strlen($c)) { @unlink($tmp); return false; }
    @chmod($tmp, 0644); if (!rename($tmp, $f)) { @unlink($tmp); return false; } if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true); return true; };
  if (!$put($code)) return;
  $ctx = stream_context_create(['http' => ['header' => "User-Agent: jjpo.us cms\r\n", 'timeout' => 30]]);
  $h = (string)@file_get_contents('https://jjpo.us' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/maj.php?check=' . time(), false, $ctx);   /* a fixed host: never one that a visitor's request names */
  if (strpos($h, 'MAJ-PAGE-OK') === false && is_file("$bak/maj.php.bak")) $put(file_get_contents("$bak/maj.php.bak"));
}
/* the last version on GitHub and the one installed: a dot on the update sign when they differ (GitHub read at most every ten minutes) */
function installed_label() { global $HERE; $v = json_decode((string)@file_get_contents("$HERE/maj-sauvegarde/version.json"), true); if (!is_array($v)) return '';
  $w = strtotime((string)($v['at'] ?? '')); return substr((string)($v['sha'] ?? ''), 0, 7) . ($w ? ' · ' . gmdate('d/m H:i', $w + 9 * 3600) . ' KST' : '') . (!empty($v['msg']) ? ' · ' . mb_strimwidth((string)$v['msg'], 0, 60, '…') : ''); }
function maj_state($ask = false) { global $HERE, $CACHE; $f = "$CACHE/latest.json"; $j = json_decode((string)@file_get_contents($f), true); if (!is_array($j)) $j = ['t' => 0, 'sha' => ''];
  $old = time() - (int)($j['t'] ?? 0) > 600;
  if ($ask && $old) { $j = ['t' => time(), 'sha' => git_head() ?: ($j['sha'] ?? '')]; @file_put_contents($f, json_encode($j)); }
  $v = json_decode((string)@file_get_contents("$HERE/maj-sauvegarde/version.json"), true); $have = is_array($v) ? (string)($v['sha'] ?? '') : '';
  return ['latest' => $j['sha'], 'have' => $have, 'old' => $old && !$ask]; }
/* cms.php?latest: asked by the page once it is shown, when what is kept is more than ten minutes old */
if (isset($_GET['latest']) && signed_in()) { $m_ = maj_state(true); header('Content-Type: application/json'); echo json_encode(['new' => (bool)($m_['latest'] && $m_['latest'] !== $m_['have'])]); exit; }
/* cms.php?state: what the server still has to do, read only: a preparation running, calculations left, the copy the visitors get up to date
   (the same fingerprint as works_sig() in content.php), translations waiting */
if (isset($_GET['state']) && signed_in()) { header('Content-Type: application/json'); header('Cache-Control: no-store'); clearstatcache();
  $l_ = @fopen("$CACHE/prepare.lock", 'c'); $busy_ = $l_ && !flock($l_, LOCK_EX | LOCK_NB); if ($l_) fclose($l_);
  $k_ = @unserialize((string)@file_get_contents("$CACHE/works.ser"), ['allowed_classes' => false]); $o_ = [];
  foreach (array_merge(glob("$CACHE/content/*/*.txt") ?: [], [$IMG], glob("$IMG/*", GLOB_ONLYDIR) ?: [], glob("$IMG/_t/clips/*", GLOB_ONLYDIR) ?: []) as $f_) $o_[] = $f_ . ':' . (int)@filemtime($f_);
  $fresh_ = is_array($k_) && ($k_['code'] ?? '') === md5_file("$HERE/content.php") && ($k_['sig'] ?? '') === md5(implode('|', $o_)) && time() - (int)($k_['t'] ?? 0) < 3600;
  echo json_encode(['busy' => $busy_, 'pending' => (int)($k_['pending'] ?? 0), 'fresh' => $fresh_, 'tr' => count((array)json_decode(tr_queue(tr_state()), true))]); exit; }
/* cms.php?maj=json: maj.php brought up to date first, then the page calls maj.php to install (JSON); the version of before comes back if anything fails */
if (($_GET['maj'] ?? '') === 'json' && signed_in() && hash_equals(csrf(), (string)($_GET['k'] ?? ''))) { @set_time_limit(90); new_maj(); @unlink("$CACHE/latest.json");   /* the dot of the update sign looks again */ header('Content-Type: application/json'); echo json_encode(['ok' => true]); exit; }
if (isset($_GET['maj']) && signed_in() && hash_equals(csrf(), (string)($_GET['k'] ?? ''))) { @set_time_limit(90); new_maj(); header('Location: maj.php'); exit; }

/* ---------- the administration of Indexhibit (/ndxzstudio/) opens only to someone signed in to the CMS ----------
   The CMS gives the browser a second cookie, ndx, sent to /ndxzstudio/ only, whose value comes from the key of secrets.php; a few lines at the
   top of ndxzstudio/.htaccess refuse (403) every page asked without it. A new password changes it. Written once, checked by the server, and put back
   as it was if the check fails (tried again a day later). No other file of Indexhibit is touched; its pictures, styles and scripts for the browser stay
   readable. Taken away by hand over FTP (the lines from BEGIN to END), it is not written again. */
const NDX_BEGIN = '# BEGIN Indexhibit : seulement pour qui est connecte au CMS. Pour rouvrir : enlever ces lignes jusqu\'a END.';
const NDX_END = '# END Indexhibit';
function ndx_key() { return sign('indexhibit'); }
function ndx_block() { return NDX_BEGIN . "\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteCond %{HTTP_COOKIE} !(^|;\\s*)ndx=" . ndx_key() . "(;|$)\nRewriteRule \\.(php\\d?|phtml|phar) - [NC,F,L]\n"
  . "RewriteCond %{HTTP_COOKIE} !(^|;\\s*)ndx=" . ndx_key() . "(;|$)\nRewriteRule !\\.(css|js|gif|png|jpe?g|webp|svg|ico|woff2?|ttf|eot)$ - [NC,F,L]\n</IfModule>\n" . NDX_END . "\n"; }
function ndx_cookie($v, $t) { setcookie('ndx', $v, ['expires' => $t, 'path' => '/ndxzstudio/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']); }
function ndx_look($path, $cookie = '') {
  $ctx = stream_context_create(['http' => ['timeout' => 12, 'ignore_errors' => true, 'follow_location' => 0, 'header' => "User-Agent: jjpo.us self-check\r\nCache-Control: no-cache\r\n" . ($cookie !== '' ? "Cookie: ndx=$cookie\r\n" : '')]]);
  $b = @file_get_contents('https://jjpo.us' . $path, false, $ctx); $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);
  $c = 0; foreach ($hd as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $c = (int)$m[1]; return $c; }
function ndx_state() { global $CACHE; $j = json_decode((string)@file_get_contents("$CACHE/indexhibit.json"), true); return is_array($j) ? $j : []; }
function ndx_close() {
  global $HERE, $CACHE; $dir = dirname($HERE) . '/ndxzstudio'; if (!is_dir($dir)) return;
  $id = md5(ndx_block()); $st = ndx_state(); if (($st['id'] ?? '') === $id && (!empty($st['ok']) || time() - (int)($st['t'] ?? 0) < 86400)) return;
  $lk = @fopen("$CACHE/indexhibit.lock", 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return;
  $f = "$dir/.htaccess"; $was = is_file($f) ? @file_get_contents($f) : ''; $bad = '';
  if ($was === false) $bad = 'cannot read ndxzstudio/.htaccess';
  else { $rest = preg_replace('/^' . preg_quote(NDX_BEGIN, '/') . '.*?' . preg_quote(NDX_END, '/') . '\R*/s', '', $was);
    if ($was !== '' && $rest === $was) @file_put_contents("$CACHE/indexhibit-htaccess-avant-" . date('Ymd-His') . '.txt', $was);
    $put = function ($c) use ($f) { $tmp = "$f.tmp-" . bin2hex(random_bytes(4)); if (@file_put_contents($tmp, $c) !== strlen($c) || !@chmod($tmp, 0644) || !@rename($tmp, $f)) { @unlink($tmp); return false; } return true; };
    if (!$put(ndx_block() . ($rest !== '' ? "\n" . $rest : ''))) $bad = 'cannot write ndxzstudio/.htaccess';
    else { $a = ndx_look('/ndxzstudio/'); $b = ndx_look('/ndxzstudio/', ndx_key()); $h = ndx_look('/');
      if ($a !== 403 || $b < 200 || $b >= 400 || $h !== 200) { $bad = "check: without the key $a, with it $b, home $h"; if ($was === '') @unlink($f); else $put($was); } } }
  @file_put_contents("$CACHE/indexhibit.json", json_encode(['id' => $id, 'ok' => $bad === '', 't' => time(), 'why' => $bad]), LOCK_EX); }
if ($SEC && $_SERVER['REQUEST_METHOD'] === 'GET' && signed_in()) { ndx_cookie(ndx_key(), (int)explode('.', $_COOKIE['cms'])[0]); ndx_close(); }

/* ---------- the reel's clips on Bunny: is the storage key in config.php, and did Bunny answer? (the key itself is never shown) ---------- */
function bunny_state() {
  global $CONF, $CACHE; $link = ' <a href="https://dash.bunny.net/storage" target="_blank" rel="noopener" style="text-decoration:underline">' . tr('Open Bunny storage', 'Ouvrir le stockage Bunny', 'Bunny 스토리지 열기') . ' ↗</a>';
  if (empty($CONF['bunny_storage_key'])) return tr("The reel cannot read its clips: the Bunny storage key is missing from config.php ('bunny_storage_key', the read-only password of FTP & API Access).", "La reel ne peut pas lire ses clips : la clé du stockage Bunny manque dans config.php ('bunny_storage_key', le mot de passe en lecture seule de FTP & API Access).", "릴이 클립을 읽을 수 없습니다. config.php에 Bunny 스토리지 키('bunny_storage_key', FTP & API Access의 읽기 전용 비밀번호)가 없습니다.") . $link;
  $j = json_decode((string)@file_get_contents("$CACHE/clips.json"), true); $n = is_array($j) ? count($j['files'] ?? []) : 0;
  if (!$n) return tr('Bunny has not answered with the storage key of config.php yet: check it.', "Bunny n'a pas encore répondu avec la clé de config.php : vérifie-la.", 'config.php의 키로 Bunny가 아직 응답하지 않았습니다. 키를 확인해 주세요.') . $link;
  if (is_file("$CACHE/clips.fail") && time() - (int)($j['t'] ?? 0) > 3 * 86400) return tr('Bunny has not been read for ', "Bunny n'a pas été lu depuis ", 'Bunny를 읽지 못한 지 ') . (int)((time() - (int)$j['t']) / 86400) . tr(' days: check the storage key.', ' jours : vérifie la clé du stockage.', '일이 지났습니다. 스토리지 키를 확인해 주세요.') . $link;
  return '';   /* all is well: nothing to say */
}

/* ---------- the passage and picture editor of a work page: its script (cms.php?js=editor), the same for all ---------- */
if (isset($_GET['js'])) { header('Content-Type: text/javascript; charset=utf-8'); header('Cache-Control: public, max-age=' . (isset($_GET['v']) ? '31536000, immutable' : '300')); header('X-Content-Type-Options: nosniff');
  echo <<<'JS'
/* The film of a work, corrected where it plays: on its page of the site (the pencil over the player) and in the CMS. JJED(box, config) puts there the film,
   its names, and one timeline: in yellow the passages of the reel (a cue and the seconds kept, the same length for all, Settings), in red the pictures of the grid
   taken from the film. A touch or a slide looks through the film; the + under it add a passage or a picture at the moment shown; a band or a red line is dragged
   to move it, × takes it away. Nothing is written before Save: the pictures are then taken, one by one, from the film's original file when this browser reads it,
   else from the best level of the stream; a picture moved keeps its number and its place in the grid, the one before is kept aside on the server (img/_trash/).
   Keys: Space plays and pauses, the arrows step one frame (a red line chosen follows), with Shift one second; Delete takes the chosen one away. */
const KEEP=new Set();   /* the pictures JJ ticked « garder l'image » */
const GONE=window.JJGONE=window.JJGONE||new Set();   /* the pictures removed during this visit */
window.JJED=function(box,C){
  const T=C.T, L=+C.len||10, U=C.base||'cms.php', $=s=>box.querySelector(s), esc=s=>String(s).replace(/[&<>"]/g,c=>'&#'+c.charCodeAt(0)+';');
  if(!document.getElementById('jjedcss')){ const st=document.createElement('style'); st.id='jjedcss'; st.textContent=JJEDCSS; document.head.appendChild(st); } box.classList.add('jjed');
  const g0=C.film? C.films.findIndex(f=>f.g===C.film) : -1;
  let fi=g0>=0? g0 : Math.max(0,C.films.findIndex(f=>f.g)), h=null, fps=25, loopS=null, sel=null, rows=(C.rows||[]).map(r=>({...r})), pics=(C.stills||[]).map(p=>({...p,img:1,st:{f:p.f,t:p.t}})), del=[], pd=false, id=false, run=null, again=false;
  const pad=n=>String(n).padStart(2,'0'), fmt=t=>{ t=Math.max(0,t||0); return Math.floor(t/60)+':'+pad(Math.floor(t%60)); };
  box.innerHTML=(C.films.filter(f=>f.g).length>1? '<div class="ed-fs">'+C.films.map((f,i)=>f.g? '<button type="button" data-f="'+i+'">'+esc(f.l)+'<sup></sup><sup class="r"></sup></button><button type="button" class="ed-eye" data-eye="'+i+'" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><line class="x" x1="4" y1="20" x2="20" y2="4"/></svg></button>' : '').join('')+'</div>' : '')
    +'<div class="ed-v"><video playsinline muted preload="auto"></video><svg class="ed-pp" viewBox="0 0 84 84" aria-hidden="true"><polygon class="pl" points="34,29 55,42 34,55"/><g class="ps"><line x1="37" y1="30" x2="37" y2="54"/><line x1="47" y1="30" x2="47" y2="54"/></g></svg></div>'
    +'<div class="ed-tl"><i class="ed-ly"></i><i class="ed-li"></i><div class="ed-bs"></div><b class="ed-ph"></b><span class="ed-tip"></span><div class="ed-add" hidden><button type="button" data-a="add">+ '+T.add+'</button><button type="button" data-a="img" class="r">+ '+T.img+'</button></div></div>'
    +'<div class="ed-bar"><button type="button" data-a="play" class="ed-pl" aria-label="'+T.play+'"><svg viewBox="0 0 16 16"><polygon class="pl" points="4,2.5 13.5,8 4,13.5"/><g class="ps"><line x1="5.5" y1="2.5" x2="5.5" y2="13.5"/><line x1="10.5" y1="2.5" x2="10.5" y2="13.5"/></g></svg></button><span class="ed-t"></span><small>'+T.len+L+' s</small><button type="button" data-a="save" class="ed-save" hidden>'+T.save+'</button><small class="ed-msg"></small>'
    +(C.onclose? '<button type="button" data-a="close" class="ed-x">'+T.close+'</button>' : '')+'</div><div class="ed-lo" hidden><small>'+esc(T.loose||'')+'</small><div></div></div>';
  const v=$('video'), tl=$('.ed-tl'), bs=$('.ed-bs'), ph=$('.ed-ph'), plus=$('.ed-add'), tip=$('.ed-tip'), tm=$('.ed-t'), msg=$('.ed-msg');
  /* several timelines on one page (inside the CMS): what one changes, the others take, so that a Save never writes over it */
  const S=C.share, take=s=>{ if(!box.isConnected){ S.all.delete(take); return; } rows=s.rows; pics=s.pics; del=s.del; pd=s.pd; id=s.id; if(!rows.includes(sel)&&!pics.includes(sel)) sel=null; draw(); };
  const tell=()=>{ if(!S) return; S.last={rows,pics,del,pd,id}; S.all.forEach(f=>{ if(f!==take) f(S.last); }); };
  let armed=!C.quiet; const arm=e=>{ if(C.quiet) armed=box.contains(e.target); }; document.addEventListener('pointerdown',arm,true);   /* several on a page: the keys are for the last one touched */
  const say=t=>{ msg.textContent=t||''; msg.style.color=t&&t!==T.saved? '#ff3b30' : ''; }, D=()=>v.duration>0&&isFinite(v.duration)? v.duration : 0, last=()=>Math.max(0,D()-L-.1), dirty=()=>pd||id;
  const needHls=()=>window.Hls? Promise.resolve() : new Promise(ok=>{ const s=document.createElement('script'); s.src='https://cdn.jsdelivr.net/npm/hls.js@1/dist/hls.min.js'; s.onload=s.onerror=()=>ok(); document.head.appendChild(s); });
  function load(i,t){ unpeek(); box.classList.remove('started','playing'); box.classList.add('wait'); if(C.poster&&C.films[i].g===C.film) v.poster=C.poster; else v.poster=C.stream+C.films[i].g+'/thumbnail.jpg'; fi=i; loopS=null; want=null; if(h){ h.destroy(); h=null; } const b=C.stream+C.films[i].g, u=b+'/playlist.m3u8';
    const plain=()=>{ if(h){ h.destroy(); h=null; } v.src=v.canPlayType('application/vnd.apple.mpegurl')&&!(window.Hls&&Hls.isSupported())? u : b+'/play_720p.mp4'; if(t) v.addEventListener('loadedmetadata',()=>{ v.currentTime=t; },{once:true}); };
    needHls().then(()=>{ if(fi!==i||!box.isConnected) return;
      if(window.Hls&&Hls.isSupported()){ h=new Hls({maxBufferLength:20,startPosition:t||0}); h.on(Hls.Events.MANIFEST_PARSED,(e,x)=>{ const fr=(x.levels||[]).map(l=>l.frameRate||parseFloat((l.attrs||{})['FRAME-RATE'])).find(n=>n>0); if(fr) fps=fr; });
        h.on(Hls.Events.ERROR,(e,d)=>{ if(d.fatal) plain(); }); h.loadSource(u); h.attachMedia(v); }
      else plain(); });
    draw(); }
  v.addEventListener('error',()=>{ if(h||!v.src) return; if(/m3u8$/.test(v.src)) v.src=C.stream+C.films[fi].g+'/play_720p.mp4'; else say(T.noFilm); });
  /* a thin light line along an edge of the film, looked for on the frame shown (same rule as for the pictures): proposed, never hidden alone */
  const trims=C.trim||(C.trim={}), band=document.createElement('button'), seen={}; band.type='button'; band.hidden=true; band.style.cssText='display:block;margin:6px 0;color:#f66';
  const SIDE={t:'en haut',b:'en bas',l:'à gauche',r:'à droite'};
  const find=()=>{ const W=v.videoWidth, H=v.videoHeight, out={}; if(W<40||H<40) return out; const cv=document.createElement('canvas'); cv.width=W; cv.height=H; const x=cv.getContext('2d',{willReadFrequently:true}); x.drawImage(v,0,0);
    ['t','b','l','r'].forEach(s=>{ const flat=s==='t'||s==='b', len=flat?W:H, m=Math.min(400,len), D_=8;
      const d=flat? x.getImageData(0,s==='t'?0:H-D_,W,D_).data : x.getImageData(s==='l'?0:W-D_,0,D_,H).data;
      const at=(k,i)=>{ const dp=(s==='t'||s==='l')? k : D_-1-k, o=flat? (dp*W+i)*4 : (i*D_+dp)*4; return [d[o],d[o+1],d[o+2]]; };
      const row=k=>{ let hit=0,sum=0,sq=0,far=0; for(let j=0;j<m;j++){ const i=Math.floor((j+.5)*len/m), p=at(k,i), q=at(7,i), df=Math.abs(p[0]-q[0])+Math.abs(p[1]-q[1])+Math.abs(p[2]-q[2]), l=(p[0]+p[1]+p[2])/3; far+=df; sum+=l; sq+=l*l; if(df>70&&Math.max(...p)>70) hit++; }
        return [hit/m, Math.sqrt(Math.max(0,sq/m-(sum/m)**2)), far/m]; };
      let n=0; while(n<5){ const [f,sd]=row(n); if(f<.9||sd>40) break; n++; } if(n<1||n>4) return; if(row(n)[2]>45) n++; out[s]=n; });
    return out; };
  let found=null, at_=0;
  const cut=()=>{ const z=trims[C.films[fi].g]; if(!z){ v.style.clipPath=''; return; } const [t,r,b,l,W,H]=z, ew=v.clientWidth, eh=v.clientHeight; if(!ew||!eh) return;
    const c=getComputedStyle(v).objectFit!=='cover', q=c? Math.min(ew/W,eh/H) : Math.max(ew/W,eh/H), ox=(ew-W*q)/2, oy=(eh-H*q)/2, px=(n,o)=>n? Math.max(0,o+n*q+.5)+'px' : '0';
    v.style.clipPath='inset('+px(t,oy)+' '+px(r,ox)+' '+px(b,oy)+' '+px(l,ox)+')'; };
  if(window.ResizeObserver) new ResizeObserver(cut).observe(v);
  const show=()=>{ cut(); const g=C.films[fi].g, on=trims[g]; found=seen[g]||null; band.hidden=!on&&!found; if(on) band.textContent='Bande masquée : la montrer de nouveau'; else if(found) band.textContent='Bande '+Object.keys(found.s).map(k=>SIDE[k]+' ('+found.s[k]+' px)').join(', ')+' : la masquer sur le site'; };
  const look=()=>{ const g=C.films[fi].g; if(!band.isConnected) box.querySelector('.ed-bar').after(band); if(!seen[g]&&!trims[g]&&Date.now()-at_>700&&v.readyState>1){ at_=Date.now(); try{ const s=find(); if(Object.keys(s).length) seen[g]={s,w:v.videoWidth,h:v.videoHeight}; }catch(e){} } show(); };
  ['loadedmetadata','loadeddata','seeked','timeupdate'].forEach(n=>v.addEventListener(n,look));
  band.onclick=async()=>{ const g=C.films[fi].g, off=!!trims[g], q=seen[g]; if(!off&&!q) return; const z=off? [0,0,0,0,0,0] : [q.s.t||0,q.s.r||0,q.s.b||0,q.s.l||0,q.w,q.h];
    band.disabled=true; try{ await post('trim',{g,t:z[0],r:z[1],b:z[2],l:z[3],w:z[4],h:z[5]}); if(off){ delete trims[g]; delete seen[g]; } else trims[g]=z; say('✓'); }catch(e){ say(e.message); } band.disabled=false; show(); };
  const come=()=>box.classList.remove('wait'); ['loadeddata','playing','error'].forEach(n=>v.addEventListener(n,come)); v.addEventListener('loadedmetadata',()=>setTimeout(come,4000));   /* some phones give no frame before the first play */
  let want=null;   /* the moment asked for while sliding: the next one is asked only when the last has come */
  const now=()=>want!=null? want : v.currentTime, scrub=t=>{ want=Math.max(0,Math.min(t,D()-.05)); if(!v.seeking) v.currentTime=want; place(); };
  const place=()=>{ const x=D()? now()/D()*100 : 0; ph.style.left=x+'%'; plus.style.left='clamp(105px,'+x+'%,calc(100% - 105px))'; tm.textContent=fmt(now())+' / '+fmt(D()); plus.hidden=!D()||!!(sel&&sel.img)||now()<=0; };
  v.addEventListener('loadedmetadata',()=>{ draw(); }); v.addEventListener('durationchange',()=>draw());
  v.addEventListener('timeupdate',()=>{ if(loopS!=null&&!v.paused&&(v.currentTime>=loopS+L||v.currentTime<loopS-1)) v.currentTime=loopS; place(); });
  v.addEventListener('seeked',()=>{ if(want!=null){ if(Math.abs(v.currentTime-want)>.02){ v.currentTime=want; return; } want=null; } place(); });
  const state=()=>{ $('[data-a=play]').setAttribute('aria-label',v.paused? T.play : T.pause); box.classList.toggle('playing',!v.paused); if(!v.paused) box.classList.add('started'); }; v.addEventListener('play',state); v.addEventListener('pause',state);
  const r2=t=>Math.round(t*100)/100, play=()=>v.play().catch(()=>{}), toggle=()=>{ if(v.paused){ if(sel&&sel.img){ sel=null; draw(); } play(); } else v.pause(); };
  const step=d=>{ loopS=null; hov=false; unpeek(); v.pause(); const t=Math.max(0,Math.min(D()-.05,now()+d)); if(sel&&sel.img){ sel.t=Math.round(t*1000)/1000; sel.mv=!sel.keep; id=true; changed(); } else if(sel) sel=null; draw(); scrub(t); };
  function draw(){ const d=D(); bs.innerHTML=''; const x='<button type="button" aria-label="'+T.del+'" title="'+T.del+'">×</button>';
    if(d) rows.concat(pics).forEach(r=>{ if(r.f-1!==fi) return; const e=document.createElement('div'); e.className=(r.img? 'ed-i' : 'ed-b')+(r===sel?' on':''); e._r=r; e.title=fmt(r.t)+(r.img&&r.n? ' · '+r.n : ''); e.style.left=r.t/d*100+'%'; if(!r.img) e.style.width=Math.min(L,d-r.t)/d*100+'%'; e.innerHTML=x; bs.appendChild(e); });
    eyes(); box.querySelectorAll('.ed-fs button[data-f]').forEach(b=>{ const i=+b.dataset.f, n=l=>l.filter(r=>r.f-1===i).length||'', s=b.querySelectorAll('sup'); b.classList.toggle('on',i===fi); s[0].textContent=n(rows); s[1].textContent=n(pics); });
    const lo=(C.loose||[]).filter(l=>!pics.some(p=>p.n===l.n)&&!del.includes(l.n)&&!GONE.has(C.slug+':'+l.n)); $('.ed-lo').hidden=!lo.length; const nt=document.querySelector('#s-'+C.slug+' .nt'); if(nt) nt.hidden=!lo.length; keyed($('.ed-lo div'),lo,l=>'<span><button type="button" data-lo="'+l.n+'"><img alt="'+l.n+'" loading="lazy" src="'+esc(U.replace(/cms\.php$/,'')+l.src)+'"></button><label class="ed-lk"><input type="checkbox" data-lk="'+l.n+'"'+(KEEP.has(l.n)? ' checked' : '')+'> garder l’image</label><input type="text" class="ed-tg" data-tg="'+l.n+'" value="'+esc(l.t||'')+'" placeholder="'+esc(T.tag||'')+'" maxlength="30" spellcheck="false" autocapitalize="off" enterkeyhint="done" style="width:170px;max-width:100%;font-size:13px;color:#999;margin:4px 0"><button type="button" class="ed-lx" data-lx="'+l.n+'" aria-label="'+esc(T.del||'')+'" title="'+esc(T.del||'')+'">×</button></span>'); place(); }
  /* every change saves by itself: the passages almost at once, the pictures of the film after a pause (each one is taken again from the film) */
  let tmr=0, chain=Promise.resolve();
  const later_=()=>{ clearTimeout(tmr); if(dirty()) tmr=setTimeout(()=>{ if(G||run){ later_(); return; } save(); },id? 3500 : 900); };
  const changed=()=>{ $('.ed-save').hidden=true; if(dirty()&&!run) say(''); tell(); later_(); };
  const pick=r=>{ sel=r; loopS=r.img? null : r.t; draw(); if(r.img){ v.pause(); scrub(r.t); } else { want=null; v.currentTime=r.t; play(); } };
  const drop=r=>{ if(r.img){ pics=pics.filter(x=>x!==r); if(r.n) del.push(r.n); id=true; } else { rows=rows.filter(x=>x!==r); pd=true; } if(sel===r){ sel=null; loopS=null; } changed(); draw(); };
  const add=t=>{ const r={t:r2(Math.max(0,Math.min(last(),t))),f:fi+1,clip:'',pos:'',noir:false}; rows.push(r); pd=true; changed(); pick(r); };
  const addPic=(t,f)=>{ const p={img:1,n:0,f:f||fi+1,t:Math.round(t*1000)/1000}; pics.push(p); id=true; changed(); return p; };
  const at=e=>{ const b=tl.getBoundingClientRect(); return Math.max(0,Math.min(1,(e.clientX-b.left)/b.width))*D(); };
  /* Bunny's small pictures of the film (sheets of 6 x 6, one every 2 s, 1 s under 10 s): shown in place of the film while the timeline is looked through, until the sharp frame is there */
  const sb=document.createElement('canvas'), sheets={}; let sbT=null, hov=false; sb.className='ed-sb'; sb.hidden=true; v.after(sb);
  const every=()=>D()<10? 1 : 2, sheet=k=>{ const u=C.stream+C.films[fi].g+'/seek/_'+k+'.jpg'; let m=sheets[u]; if(!m){ m=sheets[u]=new Image(); m.onload=()=>{ if(sbT!=null) peek(sbT); }; m.src=u; } return m; };
  /* under the timeline, a small one follows the hand; it takes the film's place only while the film itself has no picture yet: a sharp frame is never covered */
  const th=document.createElement('canvas'); th.className='ed-th'; th.hidden=true; tl.appendChild(th);
  const paint=(c,t)=>{ const i=Math.max(0,Math.floor(t/every())), m=sheet(Math.floor(i/36)); if(!m.complete||!m.naturalWidth) return false;
    const w=m.naturalWidth/6, h=v.videoWidth? w*v.videoHeight/v.videoWidth : m.naturalHeight/6; c.width=Math.round(w); c.height=Math.round(h); c.getContext('2d').drawImage(m,(i%6)*w,Math.floor(i%36/6)*h,w,h,0,0,c.width,c.height); return true; };
  const peek=t=>{ if(!D()) return; sbT=t; const x=t/D()*100; if(paint(th,t)){ th.style.left='clamp(120px,'+x+'%,calc(100% - 120px))'; th.hidden=false; } if(v.readyState<2){ if(paint(sb,t)) sb.hidden=false; } else sb.hidden=true; };
  const unpeek=()=>{ sbT=null; sb.hidden=true; th.hidden=true; }, settle=()=>{ if(v.readyState>=2) sb.hidden=true; if(!hov&&!(G&&G.mv)) { sbT=null; th.hidden=true; } };
  v.addEventListener('seeked',settle); v.addEventListener('loadeddata',settle); v.addEventListener('playing',()=>{ if(!hov) unpeek(); });
  v.addEventListener('durationchange',()=>{ for(let k=0;D()&&k<Math.ceil(D()/every()/36);k++) sheet(k); });
  tl.addEventListener('pointerleave',()=>{ hov=false; settle(); });
  let G=null;   /* the gesture in hand: a band or a red line moved, or the film looked through; a touch that did not slide on one of them chooses it */
  tl.addEventListener('pointerdown',e=>{ if(!D()||e.button||e.target.closest('button')) return; const b=e.target.closest('.ed-b,.ed-i'); G={x:e.clientX,r:b&&b._r,off:b? at(e)-b._r.t : 0,mv:false}; if(!b){ v.pause(); loopS=null; sel=null; draw(); peek(at(e)); scrub(at(e)); } try{ tl.setPointerCapture(e.pointerId); }catch(x){} e.preventDefault(); });
  tl.addEventListener('pointermove',e=>{ const t=at(e); if(D()&&e.pointerType!=='touch'){ tip.style.left=t/D()*100+'%'; tip.textContent=fmt(t); }
    if(!G){ if(e.pointerType!=='touch'){ if(e.target.closest('button,.ed-add')){ hov=false; settle(); } else { hov=true; peek(t); } } return; } if(!G.mv&&Math.abs(e.clientX-G.x)<4) return; if(!G.mv){ G.mv=true; v.pause(); loopS=null; sel=G.r||null; }
    const r=G.r; if(!r){ peek(t); scrub(t); return; } r.t=r.img? Math.max(0,Math.min(D()-.05,t-G.off)) : r2(Math.max(0,Math.min(last(),t-G.off))); draw(); peek(r.t); scrub(r.t); });
  tl.addEventListener('pointerup',()=>{ const g=G; G=null; hov=false; settle(); if(!g||!g.r) return; if(g.mv){ if(g.r.img){ g.r.t=Math.round(g.r.t*1000)/1000; g.r.mv=!g.r.keep; id=true; } else pd=true; changed(); } pick(g.r); });
  tl.addEventListener('pointercancel',()=>{ G=null; });
  function keyed(w,lo,html){ const have=new Map([...w.children].map(s=>[+s.dataset.n,s]));
    lo.forEach((l,i)=>{ let s=have.get(l.n); if(!s){ const x=document.createElement('template'); x.innerHTML=html(l); s=x.content.firstChild; s.dataset.n=l.n; }
      else { const im=s.querySelector('img'), src=U.replace(/cms\.php$/,'')+l.src; if(im.getAttribute('src')!==src) im.setAttribute('src',src); s.querySelector('[data-lk]').checked=KEEP.has(l.n); const i=s.querySelector('.ed-tg'); if(i!==document.activeElement&&i.value===i.defaultValue) i.value=i.defaultValue=l.t||''; }
      have.delete(l.n); if(w.children[i]!==s) w.insertBefore(s,w.children[i]||null); });
    have.forEach(s=>s.remove()); }
  const row=i=>[...document.querySelectorAll('#films .film')].find(r=>(r.querySelector('[name="fb[]"]')?.value||'').includes(C.films[i].g));
  function eyes(){ box.querySelectorAll('.ed-eye').forEach(b=>{ const r=row(+b.dataset.eye); b.hidden=!r; if(!r) return; const off=/^\(hidden\)/i.test(r.querySelector('[name="fb[]"]').value); b.classList.toggle('off',off); b.setAttribute('aria-pressed',off); b.title=off? T.hid : T.shown; b.setAttribute('aria-label',b.title); }); }
  const filmed=e=>{ if(!box.isConnected) return void document.removeEventListener('input',filmed); if(e.target.id==='films') eyes(); };
  document.addEventListener('input',filmed);
  const key=e=>{ const t=e.target; if(e.metaKey||e.ctrlKey||e.altKey||t&&(/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)||t.isContentEditable)||!box.isConnected||!box.offsetParent||!armed) return;   /* another part of the page is shown */
    if(e.key==='ArrowLeft'||e.key==='ArrowRight') step((e.key==='ArrowLeft'?-1:1)*(e.shiftKey?1:1/fps)); else if(e.key===' ') toggle(); else if((e.key==='Delete'||e.key==='Backspace')&&sel) drop(sel); else if(e.key==='Escape'&&sel){ sel=null; loopS=null; draw(); } else return;
    e.preventDefault(); e.stopImmediatePropagation(); };
  const leave=e=>{ if((dirty()||run)&&box.isConnected){ e.preventDefault(); e.returnValue=''; } }, part=()=>{ if(!box.offsetParent) v.pause(); };
  /* a picture without a moment can be a poster or a making of: the word typed under it goes to the end of its name, as in the grid below */
  $('.ed-lo').addEventListener('keydown',e=>{ if(e.key==='Enter'&&e.target.classList.contains('ed-tg')){ e.preventDefault(); const all=[...$('.ed-lo').querySelectorAll('.ed-tg')], nx=all[all.indexOf(e.target)+1]; e.target.blur(); if(nx) nx.focus(); } });
  $('.ed-lo').addEventListener('change',async e=>{ const i=e.target; if(!i.classList.contains('ed-tg')) return; i.value=i.value.replace(/\d+/g,'').replace(/[\s_-]+$/,'').trim(); if(!i.value) return; const l=(C.loose||[]).find(x=>x.n===+i.dataset.tg); if(!l) return; i.disabled=true; say(T.saving);
    tags=tags.then(async()=>{ try{ if(run) await run; if(dirty()) await save(); await once('pic',{ajax:'1',file:l.f,tag:i.value}); say(T.saved); i.disabled=false; document.dispatchEvent(new Event('cms:pics')); }catch(x){ i.disabled=false; say(x.message); } }); });
  /* something was renamed: the list is asked again, and only what changed is redrawn */
  let tags=Promise.resolve(), ask_=0;
  document.addEventListener('cms:pics',()=>{ clearTimeout(ask_); ask_=setTimeout(async()=>{ if(!box.isConnected) return; try{ const j=await (await fetch(U+'?ed='+encodeURIComponent(C.slug),{cache:'no-store',credentials:'same-origin'})).json(); if(j.ok){ C.loose=j.loose; if(window.ED&&window.ED.slug===C.slug) window.ED.loose=j.loose; draw(); } }catch(x){} },300); });
  document.addEventListener('keydown',key,true); addEventListener('beforeunload',leave); document.addEventListener('cmspart',part);
  async function close(){ if(run) await run; if(dirty()) await save(); if(dirty()&&!confirm(T.leave)) return; clearTimeout(tmr); document.removeEventListener('keydown',key,true); removeEventListener('beforeunload',leave); document.removeEventListener('cmspart',part); shut(); v.pause(); if(h) h.destroy(); h=null; v.removeAttribute('src'); O=null; C.onclose&&C.onclose(again); }
  ['touchstart','touchend','click'].forEach(n=>box.addEventListener(n,e=>e.stopPropagation(),{passive:true}));   /* the gestures of the page (next work, close) are not for here */
  box.addEventListener('change',e=>{ const n=+(e.target.dataset||{}).lk; if(n) KEEP[e.target.checked?'add':'delete'](n); });
  box.addEventListener('click',e=>{ if(e.target.closest('.ed-v')){ toggle(); return; } const ey=e.target.closest('.ed-eye'); if(ey){ row(+ey.dataset.eye)?.querySelector('.hv')?.click(); eyes(); return; } const b=e.target.closest('button'); if(!b) return; const d=b.dataset, band=b.closest('.ed-b,.ed-i');
    if(band) drop(band._r); else if(d.a==='add') add(now()); else if(d.a==='img') pick(addPic(now())); else if(d.lo!=null){ if(!D()) return; v.pause(); const t_=Math.round(now()*1000)/1000, k_=KEEP.has(+d.lo), p={img:1,n:+d.lo,f:fi+1,t:t_,st:{f:fi+1,t:t_},mv:!k_,keep:k_}; pics.push(p); id=true; changed(); if(k_){ sel=p; draw(); } else pick(p); } else if(d.lx!=null){ if(!confirm('Supprimer définitivement cette image ?')) return; const n_=+d.lx; GONE.add(C.slug+':'+n_); del.push(n_); id=true; changed(); draw(); } else if(d.f!=null){ sel=null; load(+d.f,0); } else if(d.a==='play') toggle(); else if(d.a==='save') save(); else if(d.a==='close') close(); });
  /* a picture: the original file when this browser reads it (H.265 is not read everywhere), else the stream's best level, at the same time */
  const seek=(m,t)=>new Promise(ok=>{ const end=r=>{ clearTimeout(w); m.removeEventListener('seeked',f); ok(r); }, f=()=>end(true), w=setTimeout(()=>end(false),20000); m.addEventListener('seeked',f); m.currentTime=t; });
  const until=async(ok,ms)=>{ const e=Date.now()+ms; while(!ok()&&Date.now()<e) await new Promise(r=>setTimeout(r,150)); return ok(); };
  const grab=m=>{ const c=document.createElement('canvas'); c.width=m.videoWidth; c.height=m.videoHeight; const x=c.getContext('2d'); x.drawImage(m,0,0); x.getImageData(0,0,1,1); return c; };   /* getImageData throws if the picture may not be read */
  const light=c=>{ const k=document.createElement('canvas'); k.width=k.height=32; const x=k.getContext('2d'); x.drawImage(c,0,0,32,32); const d=x.getImageData(0,0,32,32).data; let n=0; for(let i=0;i<d.length;i+=4) n+=d[i]+d[i+1]+d[i+2]; return n/3072; };   /* how light a frame is, 0 to 255 */
  let O=null;   /* the original, opened once per film */
  async function fromOrig(g,t){ if(!C.orig) return null;
    if(!O||O.g!==g){ note('jOpen',.1); const o=document.createElement('video'); o.crossOrigin='anonymous'; o.muted=true; o.preload='auto'; o.playsInline=true; o.src=C.stream+g+'/'+C.orig;
      const ok=await new Promise(r=>{ o.onloadeddata=()=>r(true); o.onerror=()=>r(false); setTimeout(()=>r(false),15000); }); O={g,o:ok&&o.videoWidth? o : null}; if(!O.o){ o.removeAttribute('src'); o.load(); } }   /* left alone, it would go on downloading */
    if(!O.o) return null; note('jSeek',.4); if(!await seek(O.o,t)){ O.o.removeAttribute('src'); O.o.load(); O.o=null; return null; } try{ return O.o.videoWidth? grab(O.o) : null; }catch(e){ O.o=null; return null; } }
  let W=null;   /* a second player, never shown: the one on the page stays in the hands */
  const shut=()=>{ if(W&&W.h) W.h.destroy(); if(W){ W.m.removeAttribute('src'); W.m.load(); } W=null; };
  async function fromStream(g,t){
    if(!W||W.g!==g){ note('jStream',.2); shut(); await needHls(); const m=document.createElement('video'), b=C.stream+g, u=b+'/playlist.m3u8'; m.crossOrigin='anonymous'; m.muted=true; m.preload='auto'; m.playsInline=true; const w={g,m,h:null,H:0}; W=w;
      const plain=()=>{ if(w.h){ w.h.destroy(); w.h=null; } w.H=0; m.src=m.canPlayType('application/vnd.apple.mpegurl')&&!(window.Hls&&Hls.isSupported())? u : b+'/play_720p.mp4'; };
      if(window.Hls&&Hls.isSupported()){ w.h=new Hls({maxBufferLength:4,startPosition:t}); w.h.on(Hls.Events.MANIFEST_PARSED,()=>{ const l=w.h.levels, top=l.reduce((k,x,j)=>x.height>l[k].height?j:k,0); w.H=l[top].height; w.h.currentLevel=top; });
        w.h.on(Hls.Events.ERROR,(e,d)=>{ if(d.fatal) plain(); }); w.h.loadSource(u); w.h.attachMedia(m); }
      else plain(); }
    const m=W.m; if(!await until(()=>m.duration>0&&m.readyState>=1,25000)) throw 0; note('jSeek',.5); if(!await seek(m,t)) throw 0;
    if(W.H&&m.videoHeight!==W.H){ await until(()=>m.videoHeight===W.H,10000); if(!await seek(m,t)) throw 0; }
    if(!await until(()=>m.readyState>=2,10000)) throw 0; return grab(m); }
  /* a request that fails is sent again, three times, after mending what can be: the form's key is read again, words printed before the data are passed over.
     A new picture carries a mark of its own, so that sending it twice never makes two */
  const wait_=ms=>new Promise(r=>setTimeout(r,ms));
  const once=async(a,o)=>{ const f=new FormData(); f.append('k',C.k); f.append('a',a); Object.entries(o).forEach(([k,x])=>x instanceof Blob? f.append(k,x,'still.jpg') : f.append(k,x));
    const r=await fetch(U+'?w='+encodeURIComponent(C.slug),{method:'POST',body:f,credentials:'same-origin',signal:window.AbortSignal&&AbortSignal.timeout? AbortSignal.timeout(120000) : undefined}), x=await r.text();
    let j=null; try{ j=JSON.parse(x); }catch(e){ const i=x.lastIndexOf('{"ok"'); if(i>=0) try{ j=JSON.parse(x.slice(i)); }catch(e2){} }
    if(!j) throw new Error(a+' : HTTP '+r.status+' · '+(x.replace(/<(style|script)[\s\S]*?<\/\1>/gi,' ').replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,220)||'∅'));
    if(!j.ok){ const e=new Error(j.msg||T.err); e.said=true; throw e; } return j; };
  const post=async(a,o)=>{ for(let n=0;;n++){ try{ return await once(a,o); }catch(e){ if(e.said||n>=3) throw e;
        const t=T.jAgain+' ('+(n+1)+' / 3) · '+((e&&e.message)||'').slice(0,160); say(t); await wait_([2000,6000,15000][n]);
        let k=null; try{ k=await (await fetch(U+'?ed='+encodeURIComponent(C.slug),{cache:'no-store',credentials:'same-origin'})).json(); }catch(x){ if(/HTTP (401|403)/.test(e.message)) throw new Error(T.jLogin); }
        if(k&&k.k) C.k=k.k; } } };
  /* passages alone: sent without stopping the film or the hands */
  const sendRows=()=>chain=chain.then(async()=>{ if(!pd) return; pd=false; say(T.saving); try{ await post('passages',{rows:JSON.stringify(rows.slice().sort((a,b)=>a.f-b.f||a.t-b.t))}); $('.ed-save').hidden=true; say(T.saved); }catch(e){ pd=true; $('.ed-save').hidden=false; say((e&&e.message)||T.err); } tell(); });
  /* what is being done: the step, a percentage of the whole and the seconds spent on it, kept at the bottom of the screen */
  let J=null;
  const tick=()=>{ if(!J) return; const t=J.head+' · '+J.what+' · '+J.pct+' % · '+Math.round((Date.now()-J.at)/1000)+' s'; say(t); };
  const note=(key,f,extra)=>{ if(!J) return; const what=T[key]+(extra||''); if(what!==J.what){ J.what=what; J.at=Date.now(); } J.pct=Math.min(99,Math.round((J.i+f)/J.n*100)); tick(); };
  const jobOn=n=>{ J={n,i:0,head:T.saving,what:'',pct:0,at:Date.now(),iv:setInterval(tick,1000)}; };
  const jobOff=()=>{ if(!J) return; clearInterval(J.iv); J=null; };
  /* the pictures are taken one after the other while the timeline stays free: what is chosen meanwhile is taken at the next round */
  function save(){ if(run) return run; clearTimeout(tmr); if(!id) return sendRows(); run=doSave().finally(()=>{ run=null; }); return run; }
  async function doSave(){ let bad=''; $('.ed-save').hidden=true;
    try{ if(pd) sendRows(); id=false;
      const todo=pics.filter(p=>!p.n||p.mv).sort((a,b)=>a.f-b.f||a.t-b.t); let i=0;
      jobOn(todo.length+1);
      for(const p of todo){ ++i; if(!pics.includes(p)) continue; const f=p.f, t=p.t, g=C.films[f-1].g; J.i=i-1; J.head=T.taking+' '+i+' / '+todo.length+' ('+fmt(t)+')'; J.what=''; note('jSeek',0);
        let c=null; try{ c=await fromOrig(g,t); }catch(e){} if(c&&light(c)<12){ try{ const c2=await fromStream(g,t); if(light(c2)>light(c)+1.5) c=c2; }catch(e){} }   /* black from the original: the stream may see it better */
        if(!c) try{ c=await fromStream(g,t); }catch(e){ shut(); note('jStream',.2); try{ c=await fromStream(g,t); }catch(e2){ throw new Error(T.noRead); } }
        const b=await new Promise(r=>c.toBlob(r,'image/jpeg',.93)), j=(note('jSend',.75),p.u=p.u||Date.now().toString(36)+Math.random().toString(36).slice(2,8),await post('still',{f:b,n:p.n||0,u:p.u})); p.n=j.n; p.st={f,t}; p.mv=p.f!==f||p.t!==t; again=true;
        if(!pics.includes(p)){ if(!del.includes(j.n)) del.push(j.n); id=true; } }   /* taken away while it was being made */
      J.i=J.n-1; J.head=T.saving; note('jTimes',0); const gone=del.slice(), rows_=pics.filter(p=>p.n).map(p=>{ const s=p.mv&&p.st? p.st : p; return {n:p.n,g:C.films[s.f-1].g,t:s.t,k:p.keep?1:0}; });
      await (chain=chain.catch(()=>{}).then(()=>post('stills',{rows:JSON.stringify(rows_),del:JSON.stringify(gone)}))); if(gone.length) again=true; del=del.filter(n=>!gone.includes(n));
      if(again) for(let n=0,left='';n<40;n++){ note('prep',.5,left); let j=null; try{ j=await (await fetch(U.replace(/cms\.php$/,'prepare.php')+'?json=1',{cache:'no-store'})).json(); }catch(e){} if(!j||!(j.pending>0)) break; left=' ('+j.pending+' '+T.jLeft+')'; } }
    catch(e){ bad=(e&&e.message)||T.err; id=true; chain=chain.catch(()=>{}); }
    jobOff();
    if(!bad&&C.changed) C.changed(); $('.ed-save').hidden=!bad; draw(); say(bad||T.saved); tell(); if(!bad&&dirty()) later_(); }
  /* ?take=1:50,2:8.5 (film:seconds) in the address: these moments put in red by themselves, to look at before Save */
  (new URLSearchParams(location.search).get('take')||'').split(',').map(x=>x.split(':').map(Number)).forEach(([f,t])=>{ if(C.films[f-1]&&C.films[f-1].g&&t>=0) addPic(t,f); });
  clearTimeout(tmr);   /* ?take= is only for looking: nothing leaves by itself */
  if(S){ S.all.add(take); if(S.last) take(S.last); }
  load(fi,C.t||0); return {close,drop:n=>{ pics=pics.filter(p=>p.n!==n); GONE.add(C.slug+':'+n); if(sel&&sel.img&&sel.n===n) sel=null; draw(); }}; };
const JJEDCSS=`.jjed{font:14px/1.45 Inter,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#fff;overflow-x:clip;text-align:left}.jjed [hidden]{display:none!important}.jjed small{font-size:13px;color:#999}
.jjed button{font:14px/1.2 inherit;font-family:inherit;background:none;border:1px solid #555;border-radius:0;color:#fff;padding:7px 14px;margin:0;cursor:pointer}.jjed button:hover{border-color:#fff}.jjed.busy .ed-tl,.jjed.busy button{opacity:.45;pointer-events:none}
.jjed.wait video{aspect-ratio:16/9}.jjed.wait .ed-v::after{content:'';position:absolute;left:0;bottom:0;height:1px;width:0;background:#fff;animation:jjln 7s cubic-bezier(.1,.7,.2,1) forwards;pointer-events:none}@keyframes jjln{to{width:85%}}.edsk i{display:block;height:30px;margin-top:6px}.edsk i:first-child{position:relative;height:auto;aspect-ratio:16/9;max-height:44vh;width:100%}.edsk i:first-child::after{content:'';position:absolute;left:0;bottom:0;height:1px;width:0;background:#fff;animation:jjln 7s cubic-bezier(.1,.7,.2,1) forwards}@keyframes jjln{to{width:85%}}
.jjed .ed-v{position:relative;cursor:pointer;background:#000;line-height:0}.jjed .ed-sb{position:absolute;left:0;top:0;width:100%;height:100%;object-fit:contain;background:#000;pointer-events:none}.jjed .ed-sb[hidden]{display:none}.jjed .ed-th{position:absolute;top:calc(100% + 6px);width:240px;transform:translateX(-50%);z-index:6;pointer-events:none;background:#000;border:1px solid #555}.jjed .ed-th[hidden]{display:none}.jjed video{width:100%;max-height:72vh;display:block;object-fit:contain;background:#000}.jjed .ed-pp{position:absolute;left:50%;top:50%;width:84px;height:84px;margin:-42px 0 0 -42px;overflow:visible;pointer-events:none;transition:opacity .3s;filter:drop-shadow(0 0 2px rgba(0,0,0,.28))}.jjed.playing .ed-pp{opacity:0}
.jjed .ed-pp *,.jjed .ed-pl svg *{fill:none;stroke:#fff;stroke-width:1px;vector-effect:non-scaling-stroke}.jjed line{shape-rendering:crispEdges}
.jjed .ed-pp .ps,.jjed.started .ed-pp .pl,.jjed .ed-pl .ps,.jjed.playing .ed-pl .pl{display:none}.jjed.started .ed-pp .ps,.jjed.playing .ed-pl .ps{display:inline}
.jjed button.ed-pl{border:0;padding:6px 4px 6px 0;line-height:0;opacity:.8}.jjed button.ed-pl:hover{opacity:1}.jjed .ed-pl svg{width:16px;height:16px;display:block;overflow:visible}
.jjed .ed-tl{position:relative;height:66px;margin:36px 0 6px;cursor:pointer;touch-action:none;user-select:none;-webkit-user-select:none}.jjed .ed-ph{position:absolute;top:-4px;bottom:-4px;width:1px;background:#fff;pointer-events:none;z-index:3}.jjed .ed-tip{position:absolute;top:-19px;transform:translateX(-50%);font-size:12px;line-height:1;color:#999;pointer-events:none;opacity:0}.jjed .ed-tl:hover .ed-tip{opacity:1}
.jjed .ed-ly,.jjed .ed-li{position:absolute;left:0;right:0;height:30px;background:#161616}.jjed .ed-ly{top:0}.jjed .ed-li{bottom:0}.jjed .ed-b{position:absolute;top:0;height:30px;min-width:4px;background:rgba(255,196,0,.36);border-left:1px solid #ffc400;cursor:grab;box-sizing:border-box}.jjed .ed-b:hover,.jjed .ed-b.on{background:rgba(255,196,0,.6)}
.jjed .ed-i{position:absolute;bottom:0;height:30px;width:11px;margin-left:-5px;cursor:grab;z-index:2;background:linear-gradient(#ff3b30,#ff3b30) 50% 0/1px 100% no-repeat}.jjed .ed-i:hover,.jjed .ed-i.on{background-size:3px 100%}
.jjed .ed-b button,.jjed .ed-i button{all:unset;display:none;position:absolute;left:-13px;top:100%;width:26px;height:26px;line-height:26px;text-align:center;font-size:19px;color:#ffc400;cursor:pointer}.jjed .ed-b button{top:auto;bottom:100%}.jjed .ed-i button{left:-8px;color:#ff3b30}.jjed .on>button{display:block}@media(hover:hover){.jjed .ed-b:hover button,.jjed .ed-i:hover button{display:block}}
.jjed .ed-add{position:absolute;top:100%;margin-top:28px;transform:translateX(-50%);display:flex;gap:16px;white-space:nowrap}.jjed .ed-add button{all:unset;cursor:pointer;color:#ffc400;font-size:14px;line-height:26px}.jjed .ed-add .r{color:#ff5a50}.jjed .ed-add button:hover{color:#fff}
.jjed .ed-fs button.ed-eye{color:#fff;margin-left:-12px}.jjed .ed-fs button.ed-eye[hidden]{display:none}.jjed .ed-fs button.ed-eye.off{color:#666}.jjed .ed-eye svg{display:block;width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:1.2}.jjed .ed-eye line.x{display:none}.jjed .ed-eye.off line.x{display:inline}.jjed.solo .ed-fs{display:none}.jjed .ed-fs{display:flex;flex-wrap:wrap;gap:2px 18px;margin-bottom:8px}.jjed .ed-fs button{all:unset;cursor:pointer;color:#888;font-size:15px;padding:4px 0}.jjed .ed-fs button:hover{color:#fff}.jjed .ed-fs button.on{color:#fff;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:5px}.jjed .ed-fs sup{font-size:10px;color:#ffc400;margin-left:3px;display:inline-block}.jjed .ed-fs .r{color:#ff5a50}
.jjed .ed-bar{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;margin:64px 0 8px}.jjed .ed-lo small{display:block;margin:14px 0 8px}.jjed .ed-lo div{display:flex;flex-wrap:wrap;gap:8px}.jjed .ed-lo button{padding:0;border-color:transparent;line-height:0}.jjed .ed-lo label{display:flex;gap:6px;align-items:center;margin-top:6px;cursor:pointer}.jjed .ed-lo img{height:240px;width:auto;max-width:100%;object-fit:contain;display:block}.jjed .ed-lo span{max-width:100%}.jjed .ed-lo span{display:flex;flex-direction:column;align-items:center}.jjed .ed-lo button.ed-lx{border:0;color:#ff5a50;font-size:21px;line-height:28px;padding:0 14px}.jjed .ed-t{font-variant-numeric:tabular-nums}.jjed .ed-save{border-color:#fff}.jjed .ed-x{margin-left:auto}`;
/* in the CMS: the film starts when its part is shown */
if(window.ED&&document.getElementById('ed')){ const b=document.getElementById('ed'); let on=0; const go=()=>{ if(!on&&b.offsetParent&&window.ED.films.some(f=>f.g)){ on=1; JJED(b,window.ED); } }; document.addEventListener('cmspart',go); }
JS;
  exit; }

/* the drawing of the portfolio and the CV (serveur/s/folio.js, the same that GitHub uses for the PDFs), and the pictures of the decks made small */
if (isset($_GET['fjs'])) { header('Content-Type: application/javascript; charset=utf-8'); header('Cache-Control: no-store'); if (!signed_in() || $TOKEN === '') { http_response_code(403); exit; }
  [$js_] = read_file('serveur/s/folio.js'); if ($js_ === null) { http_response_code(404); exit; } echo $js_; exit; }
if (isset($_GET['cut'])) { $n_ = (string)$_GET['cut']; $w_ = (int)($_GET['w'] ?? 0); if (!signed_in() || !preg_match('/^[\w\-]+(\.[\w\-]+)*\.jpg$/', $n_) || !in_array($w_, [480, 960, 1200], true)) { http_response_code(404); exit; }
  $f_ = "$CACHE/cut/$w_/$n_";
  if (!is_file($f_) || time() - filemtime($f_) > 86400) { $b_ = raw_get('https://raw.githubusercontent.com/' . REPO . '/' . BRANCH . '/content/_site/portfolio/cut/' . $n_);
    $im_ = $b_ !== null ? @imagecreatefromstring($b_) : false;
    if ($im_) { $W_ = min($w_, imagesx($im_)); $H_ = max(1, (int)round(imagesy($im_) * $W_ / imagesx($im_))); $to_ = imagecreatetruecolor($W_, $H_); imagecopyresampled($to_, $im_, 0, 0, 0, 0, $W_, $H_, imagesx($im_), imagesy($im_)); @mkdir(dirname($f_), 0755, true); imagejpeg($to_, $f_, 82); }
    if (!is_file($f_)) { http_response_code(404); exit; } }
  header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=86400'); header_remove('Pragma'); header('Content-Length: ' . filesize($f_)); readfile($f_); exit; }
if (isset($_GET['ed'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $sl_ = preg_replace('/[^a-z0-9\-]/', '', (string)$_GET['ed']); $ec_ = null;
  if (signed_in() && $TOKEN !== '' && $sl_ !== '') { [$et_] = read_file("content/$sl_/work.txt"); if ($et_ !== null) $ec_ = ed_config($sl_, $et_); } echo json_encode($ec_ ? ['ok' => true] + $ec_ : ['ok' => false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
/* the pictures of a work that have a line along an edge: cms.php?edges=<work>, for JJ only; what was found is remembered until the file changes */
if (isset($_GET['edges'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $sl_ = preg_replace('/[^a-z0-9\-]/', '', (string)$_GET['edges']); $o_ = [];
  if (signed_in() && $TOKEN !== '' && $sl_ !== '') { [$et_] = read_file("content/$sl_/work.txt"); $n_ = preg_replace('/[^a-z0-9\-]/', '', (string)(field((string)$et_, 'IMAGES')[0] ?? ''));
    $cf_ = "$CACHE/edges.json"; $C_ = json_decode((string)@file_get_contents($cf_), true) ?: []; $t0_ = microtime(true); $new_ = 0;
    foreach (all_pics($n_) as $x_) { if ($x_['clip']) continue; $f_ = "$IMG/$n_/" . $x_['file']; $k_ = "$n_/" . $x_['file'] . '@' . filemtime($f_) . '/' . filesize($f_);
      if (!isset($C_[$k_])) { if (microtime(true) - $t0_ > 20) continue; $im_ = band_open($f_); $C_[$k_] = $im_ ? band_find($im_) : []; unset($im_); $new_++; }
      if ($C_[$k_]) $o_[$x_['file']] = $C_[$k_]; }
    if ($new_) @file_put_contents($cf_, json_encode($C_), LOCK_EX); }
  echo json_encode((object)$o_); exit; }
if (isset($_GET['pv'])) { if (!signed_in()) { http_response_code(403); exit; }
  $f_ = preview((string)$_GET['pv'], (int)($_GET['w'] ?? 0)); if ($f_ === '') { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit($GLOBALS['pv_why'] ?? 'missing'); }
  header('Content-Type: image/' . (substr($f_, -3) === 'png' ? 'png' : 'jpeg')); header('Cache-Control: private, max-age=31536000, immutable'); header_remove('Pragma'); header('Content-Length: ' . filesize($f_)); readfile($f_); exit; }
/* why the server refuses a clip: cms.php?why=img/<work>/<file>.mp4, for JJ only: the rights of the file and its folders, what the server answers to itself,
   and the lines of the .htaccess files above it that can refuse */
if (isset($_GET['why'])) { header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); if (!signed_in()) { http_response_code(403); exit; }
  if (!preg_match('#^img/([a-z0-9\-]+)/([\w\-]+\.mp4)$#i', (string)$_GET['why'], $m_)) exit('-');
  $f_ = "$IMG/$m_[1]/$m_[2]"; $o_ = [];
  foreach (['file' => $f_, 'folder' => "$IMG/$m_[1]", 'img' => $IMG] as $k_ => $p_) $o_[] = "$k_ " . (file_exists($p_) ? substr(sprintf('%o', fileperms($p_)), -3) : 'missing');
  $dir_ = rtrim(dirname((string)$_SERVER['SCRIPT_NAME']), '/');
  foreach (['mp4' => "img/$m_[1]/$m_[2]", 'jpg' => ($j_ = glob("$IMG/$m_[1]/*.jpg")) ? "img/$m_[1]/" . basename($j_[0]) : ''] as $k_ => $u_) { if ($u_ === '') continue;
    foreach (['' => '', ' with referer' => "Referer: https://jjpo.us$dir_/cms.php\r\n"] as $rk_ => $rh_) { $http_response_header = [];
      @file_get_contents("https://jjpo.us$dir_/$u_", false, stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true, 'header' => "Range: bytes=0-99\r\nUser-Agent: Mozilla/5.0\r\n" . $rh_]]), 0, 100);
      $o_[] = "$k_$rk_: " . ($http_response_header[0] ?? 'no answer'); } }
  foreach (["$IMG/$m_[1]", $IMG, __DIR__, dirname(__DIR__)] as $i_ => $d_) { $h_ = "$d_/.htaccess"; if (!is_file($h_)) continue;
    $L_ = preg_grep('/mp4|media|video|referer|deny|require|forbid|\[.*\bF\b.*\]|403|FilesMatch|<Files/i', (array)file($h_, FILE_IGNORE_NEW_LINES));
    $o_[] = '.htaccess ' . ['of the work', 'of img', 'of s', 'of the site'][$i_] . ':'; foreach (array_slice($L_, 0, 30) as $l_) $o_[] = '  ' . mb_substr(trim($l_), 0, 160); }
  echo implode("\n", $o_); exit; }
/* the old text of a work, read (never written) in Indexhibit: cms.php?oldtext=<part of its address>, for JJ only, to bring a work over to the new site */
if (isset($_GET['oldtext'])) { header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); if (!signed_in()) { http_response_code(403); exit; }
  $w_ = preg_replace('/[^a-z0-9-]/', '', strtolower((string)$_GET['oldtext'])); if (strlen($w_) < 4 || !function_exists('ndx_db')) exit('-');
  try { [$db_, $pre_] = ndx_db(); if (!$db_) exit('no database'); $r_ = $db_->query('SELECT * FROM `' . $db_->real_escape_string($pre_ . 'objects') . "` WHERE url LIKE '%" . $db_->real_escape_string($w_) . "%' LIMIT 5"); if (!$r_) exit('no table');
    while ($x_ = $r_->fetch_assoc()) foreach (['url', 'title', 'year', 'status', 'content'] as $f_) if (isset($x_[$f_])) echo strtoupper($f_) . ': ' . $x_[$f_] . "\n\n"; } catch (\Throwable $e) { echo 'error'; } exit; }
if (isset($_GET['bname'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $g_ = strtolower((string)$_GET['bname']); $ok_ = signed_in() && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/', $g_); if (!$ok_) http_response_code(403); echo json_encode(['name' => $ok_ ? bunny_name($g_) : ''], JSON_UNESCAPED_UNICODE); exit; }

/* ---------- the pencil on the site: a page of the site asks, in the same browser, whether the CMS is open, and gets the words of the work to correct ---------- */
if (isset($_GET['edit'])) {
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
  $sl = preg_replace('/[^a-z0-9\-]/', '', (string)$_GET['edit']);
  if (!signed_in() || $TOKEN === '' || $sl === '') { echo '{"ok":false}'; exit; }
  $about = $sl === 'about';   /* the Video artist page: its text and its regular collaborators, in site.txt */
  [$txt, $sha] = read_file($about ? 'content/_site/site.txt' : "content/$sl/work.txt"); if ($txt === null) { echo '{"ok":false}'; exit; }
  $f = []; foreach ($about ? ['ABOUT', 'COLLABORATORS'] : ['TITLE', 'CATEGORY', 'PLACE', 'TYPE', 'DURATION', 'FORMAT', 'YEAR', 'SETUP', 'TEXT', 'QUOTE', 'CREDITS', 'AWARDS', 'SCREENINGS', 'BROADCASTING'] as $h)
    foreach (['FR', 'EN', 'KR', ''] as $lg) { $v = part_of($txt, $h, $lg); if ($v !== null) $f[$h][$lg === '' ? '-' : $lg] = $v; }   /* '-': the lines in no language */
  $px = []; if (!$about) {   /* the work's pictures, for the star and the eye on the page, and the hidden ones at its very bottom (only for JJ) */
    $nm = preg_replace('/[^a-z0-9\-]/', '', field($txt, 'IMAGES')[0] ?? '');
    foreach (all_pics($nm) as $x) $px[] = ['key' => $x['key'], 'file' => $x['file'], 'clip' => $x['clip'], 'u' => $x['clip'] ? "img/$nm/" . $x['file'] : thumb($nm, $x['file'])];
    $px = ['list' => $px, 'hide' => marks($txt, 'HIDE'), 'star' => stars($txt, $name)]; }
  echo json_encode(['ok' => true, 'k' => csrf(), 'sha' => $sha, 'f' => $f, 'deepl' => $DEEPL !== '', 'pics' => $px], JSON_UNESCAPED_UNICODE); exit;
}

/* ---------- actions ---------- */
$msg = ''; $ok = '';
$slug = preg_replace('/[^a-z0-9\-]/', '', $_GET['w'] ?? '');
$site = preg_replace('/[^a-z]/', '', $_GET['site'] ?? '');                 /* site, names, subtitles */
if (signed_in() && $TOKEN !== '' && $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
  $msg = tr('Too heavy for the server (' . ini_get('post_max_size') . ' at most at once): send the pictures in several goes.', 'Envoi trop lourd pour le serveur (' . ini_get('post_max_size') . ' au plus en une fois) : envoie les images en plusieurs fois.', '한 번에 보내기에는 너무 큽니다 (최대 ' . ini_get('post_max_size') . '). 이미지를 여러 번에 나누어 보내 주세요.');
} elseif (signed_in() && $TOKEN !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  check_form(); $a = $_POST['a'] ?? '';
  if ($a === 'undo' || $a === 'redo') {            /* the last action taken back, or done again */
    $back = $a === 'undo'; $h_ = hist_load(); $e_ = array_pop($h_[$back ? 'done' : 'redo']);
    $er_ = $e_ ? hist_apply($e_, $back) : ($back ? tr('Nothing to undo.', 'Rien à annuler.', '') : tr('Nothing to redo.', 'Rien à rétablir.', ''));
    if ($e_ && $er_ === '') { $e_['open'] = false; $h_[$back ? 'redo' : 'done'][] = $e_; hist_save($h_); } else $h_ = hist_load();
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(['ok' => $er_ === '', 'msg' => $er_, 'left' => count($h_['done']), 'redo' => count($h_['redo'])], JSON_UNESCAPED_UNICODE); exit;
  }
  if (!preg_match('/^(clipimg|fire_go|fire_set|bunnykey|deepl|token)$/', $a)) hist_begin($a, $slug !== '' ? $slug : $site);
  if ($a === 'fire_set') {                       /* the translation routine: its Fire address and token, encrypted in secrets.php, never shown again */
    $fu = trim((string)($_POST['fire_url'] ?? '')); $ft = trim((string)($_POST['fire_token'] ?? '')); $tk = session_key(); $del = ($_POST['del'] ?? '') === '1';
    if (preg_match('#^(trig_[A-Za-z0-9_-]+)$#', $fu, $mm)) $fu = 'https://api.anthropic.com/v1/claude_code/routines/' . $mm[1] . '/fire';   /* the routine's id alone is enough */
    if (!$del && $fu === '' && $ft === '') { header('Location: cms.php?settings#fire'); exit; }   /* nothing typed: nothing changes */
    if (!$del && $fu === '' && !empty($FIRE['url'])) $fu = $FIRE['url'];   /* a new token for the routine already there */
    if (!$SEC || $tk === null) $msg = tr('Sign out and in again first.', "Sors puis entre à nouveau d'abord.", '먼저 로그아웃한 뒤 다시 로그인해 주세요.');
    elseif (!$del && $fu === '') $msg = tr('The address is missing: paste the Fire address of the routine too. Nothing was changed.', 'Il manque l’adresse : colle aussi l’adresse Fire de la routine. Rien n’a été changé.', '주소가 없습니다. 루틴의 Fire 주소도 붙여 넣어 주세요. 아무것도 바뀌지 않았습니다.');
    elseif (!$del && !preg_match('#^https://api\.anthropic\.com/v1/claude_code/routines/trig_[A-Za-z0-9_-]+/fire$#', $fu)) $msg = tr('The address must be the routine’s Fire address on api.anthropic.com.', 'L’adresse doit être l’adresse Fire de la routine, sur api.anthropic.com.', '주소는 api.anthropic.com의 루틴 Fire 주소여야 합니다.');
    elseif (!$del && $ft === '' && empty($FIRE['token'])) $msg = tr('Paste the routine’s token too.', 'Colle aussi le jeton de la routine.', '루틴 토큰도 붙여 넣어 주세요.');
    else { $v = $del ? null : ['url' => $fu, 'token' => $ft !== '' ? $ft : $FIRE['token']]; $new = $SEC; $new['fire'] = $v ? seal(json_encode($v), $tk) : ''; $tmp = "$SECF." . bin2hex(random_bytes(4));
      $okw = file_put_contents($tmp, "<?php /* Written by cms.php?setup: the CMS password (hash only), the GitHub token, the DeepL key and the translation routine (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n"); @chmod($tmp, 0600);
      if ($okw && rename($tmp, $SECF)) { $SEC = $new; $FIRE = $v; header('Location: cms.php?settings&fire=' . ($v ? 1 : 0) . '#fire'); exit; }
      @unlink($tmp); $msg = tr('The server could not write secrets.php.', "Le serveur n'a pas pu écrire secrets.php.", '서버에서 secrets.php를 쓸 수 없습니다.'); }
  }
  if ($a === 'bunnykey') {                      /* the Bunny key: encrypted in secrets.php, never shown again; empty saves nothing */
    $bk = trim((string)($_POST['bunny'] ?? '')); $tk = session_key(); $bdel = ($_POST['del'] ?? '') === '1';
    if (!empty($_POST['try'])) { [$c] = bunny_get('statistics'); header('Location: cms.php?settings&bun=' . ($c === 200 ? 'yes' : (int)$c) . '#bunny'); exit; }
    if ($bk === '' && !$bdel) { header('Location: cms.php?settings#bunny'); exit; }
    if (!$SEC || $tk === null) $msg = tr('Sign out and in again first.', "Sors puis entre à nouveau d'abord.", '먼저 로그아웃한 뒤 다시 로그인해 주세요.');
    else { $new = $SEC; $new['bunny'] = $bdel ? '' : seal($bk, $tk); $new['bunny_at'] = $bdel ? 0 : time(); $tmp = "$SECF." . bin2hex(random_bytes(4));
      $okw = file_put_contents($tmp, "<?php /* Written by cms.php: the CMS password (hash only) and its keys (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n"); @chmod($tmp, 0600);
      if ($okw && rename($tmp, $SECF)) { $SEC = $new; $GLOBALS['BUNNYKEY'] = $bdel ? '' : $bk; if (!$bdel) { [$c] = bunny_get('statistics'); if ($c === 200) bunny_stats(true); } else $c = 0; header('Location: cms.php?settings&bun=' . ($bdel ? 'del' : ($c === 200 ? 'yes' : (int)$c)) . '#bunny'); exit; }
      @unlink($tmp); $msg = tr('The server could not write secrets.php.', "Le serveur n'a pas pu écrire secrets.php.", '서버에서 secrets.php를 쓸 수 없습니다.'); }
  }
  if ($a === 'fire_test') { $c = fire_now('essai'); header('Location: cms.php?settings&fire=' . ($c === 200 ? 'yes' : 'no' . (int)$c) . '#fire'); exit; }
  if ($a === 'fire_go') { header('Content-Type: application/json'); $d = fire_due(); if ($d === 0) { $f = fire_state(); $retry = (int)($f['change'] ?? 0) <= (int)($f['last'] ?? 0); $c = fire_now(); $f = fire_state(); if ($retry) $f['retry'] = 1; fire_keep($f); echo json_encode(['fired' => $c]); } else echo json_encode(['wait' => $d]); exit; }
  if ($a === 'deepl') {                          /* the DeepL key, encrypted in secrets.php like the GitHub token */
    $dk = trim((string)($_POST['deepl'] ?? '')); $tk = session_key(); $ddel = ($_POST['del'] ?? '') === '1';
    if ($dk === '' && !$ddel) { header('Location: cms.php?settings#deepl'); exit; }   /* nothing typed: nothing changes */
    if (!$SEC || $tk === null) $msg = tr('Sign out and in again first.', "Sors puis entre à nouveau d'abord.", '먼저 로그아웃한 뒤 다시 로그인해 주세요.');
    else { $new = $SEC; $new['deepl'] = $dk === '' ? '' : seal($dk, $tk); $tmp = "$SECF." . bin2hex(random_bytes(4));
      $okw = file_put_contents($tmp, "<?php /* Written by cms.php?setup: the CMS password (hash only), the GitHub token and the DeepL key (encrypted). Nothing to edit; to start again, delete this file. */\nreturn " . var_export($new, true) . ";\n"); @chmod($tmp, 0600);
      if ($okw && rename($tmp, $SECF)) {
        $SEC = $new; $DEEPL = $dk; header('Location: cms.php?settings&deepl=' . ($dk === '' ? 0 : (deepl(['Bonjour'], 'FR', 'EN') ? 1 : 2))); exit; }
      @unlink($tmp); $msg = tr('The server could not write secrets.php.', "Le serveur n'a pas pu écrire secrets.php.", '서버에서 secrets.php를 쓸 수 없습니다.'); }
  }
  if ($a === 'fields' && !$slug && $site === 'site' && !empty($_POST['ajax'])) {   /* the pencil on the Video artist page: its text (ABOUT) and its collaborators, saved as written, nothing translated */
    $json = function ($a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null) $json(['ok' => false, 'msg' => tr('I cannot find the site settings on GitHub.', 'Je ne trouve pas les réglages du site sur GitHub.', 'GitHub에서 사이트 설정을 찾을 수 없습니다.')]);
    if ($sha !== (string)($_POST['sha'] ?? '')) $json(['ok' => false, 'msg' => tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.')]);
    $new = $txt; $norm = fn($v) => trim(preg_replace('/\n{2,}/', "\n", preg_replace('/[ \t]+\n/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$v))));
    foreach ((array)($_POST['f'] ?? []) as $h => $byl) { if (!in_array($h, ['ABOUT', 'COLLABORATORS'], true) || !is_array($byl)) continue;
      foreach ($byl as $lg => $v) { $lg = $lg === '-' ? '' : (string)$lg; if (!in_array($lg, ['', 'FR', 'EN', 'KR'], true)) continue;
        if ($norm(part_of($new, $h, $lg) ?? '') !== $norm($v)) $new = set_part($new, $h, $lg, $norm($v)); } }
    if ($new === $txt) $json(['ok' => true, 'same' => true]);
    $msg = write_file('content/_site/site.txt', $new, $sha, 'CMS: Video artist page');
    $json($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'tr' => [], 'todo' => []]);
  }
  if ($a === 'fields' && isset($_POST['f']['CREDITS']) && is_array($_POST['f']['CREDITS'])) $_POST['f']['CREDITS'] = array_map(fn($v) => str_replace(' — ', ' - ', (string)$v), $_POST['f']['CREDITS']);   /* a plain dash in the files, a long one on the site */
  if ($a === 'fields' && $slug) {               /* the fields of a work, in the language of the CMS; the other languages follow where asked */
    $path = "content/$slug/work.txt"; [$txt, $sha] = read_file($path);
    if ($txt === null) $msg = tr('I cannot find this work on GitHub.', 'Je ne trouve pas cette œuvre sur GitHub.', 'GitHub에서 이 작품을 찾을 수 없습니다.');
    elseif (!empty($_POST['auto']) && ($cf_ = (function () use ($txt) {   /* saved by itself: only the fields changed are sent, each with what it held; another field changed elsewhere is no obstacle */
        $n = fn($v) => trim(preg_replace('/\s+/u', ' ', (string)$v)); foreach ((array)($_POST['w'] ?? []) as $h => $by) foreach ((array)$by as $lg => $v) { $c = $n(part_of($txt, (string)$h, $lg === '-' ? '' : (string)$lg) ?? ''); if ($c !== $n($v) && $c !== $n($_POST['f'][$h][$lg] ?? '')) return true; }
        return isset($_POST['wb']) && $n(implode(' ', field($txt, 'BUNNY ID'))) !== $n($_POST['wb']); })())) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'again' => 1, 'msg' => tr('This field changed elsewhere: reload the page.', 'Ce champ a changé ailleurs : recharge la page.', '')], JSON_UNESCAPED_UNICODE); exit; }
    elseif (empty($_POST['auto']) && $sha !== (string)($_POST['sha'] ?? '') && !empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'msg' => tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.')], JSON_UNESCAPED_UNICODE); exit; }
    elseif (empty($_POST['auto']) && $sha !== (string)($_POST['sha'] ?? '')) $msg = tr('The file changed elsewhere in the meantime: reload the page.', 'Le fichier a changé ailleurs entre-temps : recharge la page.', '그사이 다른 곳에서 파일이 바뀌었습니다. 페이지를 새로고침해 주세요.');
    else {
      $s = tr_state(); tr_seen($s, $slug, $txt); $new = $txt; $changed = []; $done = []; $todo = [];
      $norm = fn($v) => trim(preg_replace('/\n{2,}/', "\n", preg_replace('/[ \t]+\n/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$v))));
      /* the films: one field each (fb), with the number each had in the file (fbo, empty for a new one). The passages of the reel name a film by its number, so they follow it, and go with a film taken away */
      $films = null; if (!empty($_POST['fbx'])) { $films = []; $fbl = []; $fbo = (array)($_POST['fbo'] ?? []);
        foreach ((array)($_POST['fb'] ?? []) as $i => $v) { $v = trim(preg_replace('/\s+/u', ' ', (string)$v)); if ($v === '') continue; if (preg_match('~https?://\S+~i', $v, $lu) && (preg_match('~vid(?:eo)?(?:Id)?=([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})~i', $lu[0], $lm) || preg_match('~([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})(?!.*[0-9a-f]{8}-)~i', $lu[0], $lm))) $v = str_replace($lu[0], strtolower($lm[1]), $v);   /* a whole Bunny link: its film */ $fbl[] = $v; $o = (int)($fbo[$i] ?? 0); if ($o > 0) $films[$o] = count($fbl); }
        $_POST['f']['BUNNY ID'] = ['-' => implode("\n", $fbl)]; }
      elseif (isset($_POST['f']['BUNNY ID']['-'])) $_POST['f']['BUNNY ID']['-'] = preg_replace('/([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})(?=[0-9a-f]{8}-)/i', "$1\n", (string)$_POST['f']['BUNNY ID']['-']);   /* a page opened before this version put two films on one line: apart again */
      foreach ((array)($_POST['f'] ?? []) as $h => $byl) { if (!in_array($h, HEADS, true) || !is_array($byl)) continue;
        foreach ($byl as $lg => $v) { $lg = $lg === '-' ? '' : (string)$lg;   /* '-': the lines in no language */ if (!in_array($lg, ['', 'FR', 'EN', 'KR'], true)) continue;
          $cur = part_of($new, $h, $lg); $fc_ = !empty($_POST['force'][$h][$lg]); if ($norm($cur ?? '') === $norm($v) && !$fc_) continue;
          $new = set_part($new, $h, $lg, $norm($v)); if ($lg === '') continue;
          $k = "$slug|$h|$lg"; $was = $s[$k] ?? [];
          $s[$k] = ['h' => md5((string)part_of($new, $h, $lg))] + (!empty($was['auto']) || !empty($was['hand']) ? ['hand' => 1] : []);   /* a translation corrected by hand stays as it is */
          $tt = empty($_POST['ajax']) || !empty($_POST['auto']) ? (array)($_POST['t'][$h][$lg] ?? [])
              : (!empty($was['auto']) || !empty($was['hand']) ? [] : array_values(array_filter(['FR', 'EN', 'KR'], fn($o) => empty($s["$slug|$h|$o"]['hand']))));   /* the pencil: a correction of a translation stays there; otherwise the other languages follow, except those corrected by hand */
          foreach ($tt as $o) { if (!in_array($o, ['FR', 'EN', 'KR'], true) || $o === $lg || part_of($new, $h, $o) === null) continue; $changed[] = [$h, $lg, $o]; } } }
      foreach ($changed as [$h, $lg, $o]) {
        $src = (string)part_of($new, $h, $lg); if ($src === '') continue;
        $out = deepl(explode("\n", str_replace('· ', '', $src)), $lg, $o);
        if ($out === null) { $s["$slug|$h|$o"] = ($s["$slug|$h|$o"] ?? []) + ['todo' => $lg]; $s["$slug|$h|$o"]['todo'] = $lg; $s["$slug|$h|$o"]['th'] = md5((string)part_of($new, $h, $o)); $s["$slug|$h|$o"]['sh'] = md5($src); $todo[$o] = 1; continue; }   /* th: the text there when it started waiting; it changes once the translation is installed */
        $new = set_part($new, $h, $o, implode("\n", $out)); $s["$slug|$h|$o"] = ['h' => md5((string)part_of($new, $h, $o)), 'auto' => 1]; $done[$o] = 1; }
      $ajax = !empty($_POST['ajax']); $json = function ($a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
      if ($new === $txt && !$todo) { if ($ajax) $json(['ok' => true, 'same' => true, 'fb' => implode(' ', field($new, 'BUNNY ID'))]); header("Location: cms.php?w=$slug&ok=0"); exit; }
      $files = [$path => $new, 'content/_site/a-traduire.json' => tr_queue($s)]; $fsha = [$path => $sha];
      if ($films !== null) { [$pt, $psha] = read_file('content/_site/passages.txt'); $pn = $pt === null ? null : films_moved($pt, $slug, $films, count(field($txt, 'BUNNY ID')));
        if ($pn !== null && $pn !== $pt) { $files['content/_site/passages.txt'] = $pn; $fsha['content/_site/passages.txt'] = $psha; } }
      $msg = write_files($files, "CMS: $slug", $fsha);   /* the text and the list of what waits for a translation, in one commit */
      if (!$msg && $todo) { $ff = fire_state(); $ff['change'] = time(); $ff['retry'] = 0; fire_keep($ff); }
      if ($ajax) { if (!$msg) tr_keep($s); $json($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'tr' => array_keys($done), 'todo' => array_keys($todo), 'fb' => implode(' ', field($new, 'BUNNY ID'))]); }
      if (!$msg) { tr_keep($s); header("Location: cms.php?w=$slug&ok=1" . ($done ? '&tr=' . implode(',', array_keys($done)) : '') . ($todo ? '&todo=' . implode(',', array_keys($todo)) : '')); exit; }
    }
  }
  if ($a === 'stars') {                           /* the importance of a work in the reel, 0 to 3 stars, kept in site.txt (IMPORTANCE) */
    $w = preg_replace('/[^a-z0-9\-]/', '', (string)($_POST['w'] ?? ''));
    [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null || $w === '') $msg = tr('I cannot find the site settings on GitHub.', 'Je ne trouve pas les réglages du site sur GitHub.', 'GitHub에서 사이트 설정을 찾을 수 없습니다.');
    else { $st = []; foreach (field($txt, 'IMPORTANCE') as $l) if (preg_match('/^([a-z0-9-]+)\s+([0-3])$/', $l, $m)) $st[$m[1]] = (int)$m[2];
      $st[$w] = (($st[$w] ?? 1) + 1) % 4;   /* one button: a tap adds a star, up to three, then back to none (JJ, 29/12) */
      ksort($st); $msg = write_file('content/_site/site.txt', set_field($txt, 'IMPORTANCE', implode("\n", array_map(fn($k, $v) => "$k $v", array_keys($st), $st))), $sha, "CMS: $w " . $st[$w] . ' stars');
      if (!$msg) { header('Location: cms.php#s-' . $w); exit; } }
  }
  if ($a === 'passages' && $slug) {               /* the passages of one work, from the editor: its lines of passages.txt replaced, the others kept as they are */
    $json = function ($a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $rows = json_decode((string)($_POST['rows'] ?? ''), true); if (!is_array($rows)) $json(['ok' => false, 'msg' => tr('Nothing to save.', 'Rien à enregistrer.', '저장할 것이 없습니다.')]);
    [$txt, $sha] = read_file('content/_site/passages.txt'); $lines = $txt === null ? [] : preg_split('/\r\n|\n|\r/', rtrim($txt));
    $keep = []; $at = -1;
    foreach ($lines as $l) { $p = array_map('trim', explode('|', $l)); if (count($p) >= 2 && $p[0] === $slug) { if ($at < 0) $at = count($keep); continue; } $keep[] = $l; }
    if ($at < 0) { $at = count($keep); while ($at > 0 && (trim($keep[$at - 1]) === '' || trim($keep[$at - 1])[0] === '#') && $at > 4) $at--; }   /* a new work: before the notes at the end */
    $new = [];
    foreach ($rows as $r) { if (!is_array($r) || !is_numeric($r['t'] ?? null)) continue; $t = round(max(0, (float)$r['t']), 2); $f = max(1, min(20, (int)($r['f'] ?? 1)));
      $clip = preg_replace('/[^\w,.\-À-ÿ\']/u', '', (string)($r['clip'] ?? '')); $pos = preg_match('/^[xy]\d{1,3}$/', (string)($r['pos'] ?? '')) ? (string)$r['pos'] : '';
      $new[] = rtrim("$slug | $t |  | " . ($f > 1 ? $f : '') . ' | ' . (!empty($r['noir']) ? 'noir' : '') . " | $clip" . ($pos !== '' ? " | $pos" : ''), ' |'); }
    array_splice($keep, $at, 0, $new);
    $out = implode("\n", $keep) . "\n"; if ($txt !== null && $out === rtrim($txt) . "\n") $json(['ok' => true, 'same' => true]);
    $e = write_file('content/_site/passages.txt', $out, $sha, "CMS: $slug passages");
    $json($e ? ['ok' => false, 'msg' => $e] : ['ok' => true, 'n' => count($new)]);
  }
  if ($a === 'passlen') {                         /* how long each passage of the reel plays, the same for all (REEL SECONDS in site.txt) */
    $n = max(3, min(30, (int)($_POST['n'] ?? 10))); [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null) $msg = tr('I cannot find the site settings on GitHub.', 'Je ne trouve pas les réglages du site sur GitHub.', 'GitHub에서 사이트 설정을 찾을 수 없습니다.');
    else { $mode = ($_POST['mode'] ?? '') === 'clips' ? 'clips' : 'films'; $new = set_field(set_field($txt, 'REEL SECONDS', (string)$n), 'REEL PASSAGES', $mode);
      if ($new === $txt) { header('Location: cms.php?settings&ok=0#passages'); exit; }
      $msg = write_file('content/_site/site.txt', $new, $sha, "CMS: reel $mode, $n s"); if (!$msg) { header('Location: cms.php?settings&ok=1#passages'); exit; } }
  }
  if ($a === 'todo') {                            /* the translations that waited (no key, or DeepL did not answer), for every work */
    $s = tr_state(); $by = []; foreach ($s as $k => $v) if (!empty($v['todo'])) { [$w, $h, $o] = explode('|', $k); $by[$w][] = [$h, $o, $v['todo']]; }
    $n = 0; $left = 0;
    foreach ($by as $w => $list) { $path = "content/$w/work.txt"; [$txt, $sha] = read_file($path); if ($txt === null) continue; $new = $txt;
      foreach ($list as [$h, $o, $lg]) { $src = (string)part_of($new, $h, $lg); $out = $src === '' ? [] : deepl(explode("\n", str_replace('· ', '', $src)), $lg, $o);
        if ($out === null) { $left++; continue; }
        if ($out) { $new = set_part($new, $h, $o, implode("\n", $out)); $s["$w|$h|$o"] = ['h' => md5((string)part_of($new, $h, $o)), 'auto' => 1]; $n++; } else unset($s["$w|$h|$o"]['todo']); }
      if ($new !== $txt && ($e = write_file($path, $new, $sha, "CMS: $w translations"))) { $msg = $e; break; } }
    tr_keep($s); if (!$msg) { header('Location: cms.php?trn=' . $n . '&left=' . $left); exit; }
  }
  $back = function ($sec, $ok = 1) { header('Location: cms.php?settings&ok=' . $ok . '#' . $sec); exit; };
  $NOSITE = tr('I cannot find the site settings on GitHub.', 'Je ne trouve pas les réglages du site sur GitHub.', 'GitHub에서 사이트 설정을 찾을 수 없습니다.');
  if ($a === 'folio1') {                          /* the word Folio of the list: this work in the portfolio or not */
    $w = preg_replace('/[^a-z0-9\-]/', '', (string)($_POST['w'] ?? '')); [$F, $sha] = folio_get();
    if ($w !== '') { [$keys, $listed] = folio_keys($F); $key = $keys[$w] ?? $w; $on = isset($keys[$w]) && !in_array($key, $F['off'] ?? [], true);
      $F['off'] = array_values(array_diff($F['off'] ?? [], [$key])); $F['add'] = array_values(array_diff($F['add'] ?? [], [$w]));
      if ($on) $F['off'][] = $key; elseif (!isset($listed[$w])) $F['add'][] = $w;
      $msg = folio_put($F, $sha, "CMS: $w " . ($on ? 'out of the portfolio' : 'in the portfolio'));
      if (!$msg) { header('Location: cms.php#s-' . $w); exit; } }
  }
  if ($a === 'folio') {                           /* the tab Portfolio: everything it changed, saved as one file */
    $in = json_decode((string)($_POST['data'] ?? ''), true); [$was, $sha] = folio_get(); $F = [];
    if (is_array($in)) { $sl = fn($v) => array_values(array_unique(array_filter((array)$v, fn($x) => is_string($x) && preg_match('/^[a-z0-9\-]{1,80}$/', $x))));
      foreach (['off', 'add'] as $k) $F[$k] = $was[$k] ?? [];
      foreach ((array)($in['cols'] ?? []) as $key => $n) if ((int)$n === 3 && preg_match('/^[a-z0-9\-]{1,80}$/', (string)$key)) $F['cols'][$key] = 3;
      foreach (['order', 'work'] as $k) $F[$k] = $sl($in[$k] ?? []);
      foreach ((array)($in['text'] ?? []) as $key => $by) foreach ((array)$by as $l => $fields) if (preg_match('/^[a-z0-9\-]{1,80}$/', (string)$key) && in_array($l, ['fr', 'en', 'kr'], true))
        foreach ((array)$fields as $n => $v) if (in_array($n, ['title', 'info', 'text', 'view', 'notes', 'intro', 'about', 'about2', 'quote'], true) && is_string($v) && strlen($v) < 20000) $F['text'][$key][$l][$n] = str_replace("\r", '', $v);
      $pt = fn($v, $lo, $hi) => max($lo, min($hi, round((float)$v, 1)));   /* a frame on the page, in points */
      $frame = fn($v) => is_array($v) && count($v) === 4 ? [$pt($v[0] ?? 0, -900, 900), $pt($v[1] ?? 0, -600, 600), $pt($v[2] ?? 0, 10, 1800), $pt($v[3] ?? 0, 10, 1200)] : null;
      foreach ((array)($in['box'] ?? []) as $key => $by) foreach ((array)$by as $n => $v)
        if (preg_match('/^[a-z0-9\-]{1,80}$/', (string)$key) && preg_match('/^(left|right|head|notes|body[23]?|quote|part[1-9])$/', (string)$n) && ($b = $frame($v))) $F['box'][$key][$n] = $b;
      foreach ((array)($in['img'] ?? []) as $key => $v) if (preg_match('/^[a-z0-9\-]{1,80}$/', (string)$key) && is_array($v)) { $o = [];
        if (is_string($v['src'] ?? null) && preg_match('#^img/[\w\-./]+\.(jpe?g|png|webp)$#i', $v['src']) && strpos($v['src'], '..') === false) $o['src'] = $v['src'];
        if ($b = $frame($v['box'] ?? null)) $o['box'] = $b;
        foreach (['px', 'py'] as $k) if (isset($v[$k]) && (float)$v[$k] != 50) $o[$k] = $pt($v[$k], 0, 100);
        if (!empty($v['z']) && (float)$v['z'] != 1) $o['z'] = max(1, min(8, round((float)$v['z'], 3)));
        if ($o) $F['img'][$key] = $o; }
      foreach ((array)($in['hide'] ?? []) as $key => $names) if (preg_match('/^[a-z0-9\-]{1,80}$/', (string)$key)) foreach ((array)$names as $n) if (is_string($n) && preg_match('/^(left|right|head|notes|body[23]?|quote|part[1-9])$/', $n)) $F['hide'][$key][] = $n;
      foreach ((array)($in['blocks'] ?? []) as $key => $list) if (preg_match('/^[a-z0-9\-]{1,80}$/', (string)$key)) foreach ((array)$list as $b) if (is_array($b) && preg_match('/^x[a-z0-9]{1,20}$/', (string)($b['id'] ?? '')) && ($box = $frame($b['box'] ?? null))) {
        $t = []; foreach (['fr', 'en', 'kr'] as $l) { $v = $b['text'][$l] ?? ''; if (is_string($v) && $v !== '' && strlen($v) < 20000) $t[$l] = str_replace("\r", '', $v); }
        $F['blocks'][$key][] = ['id' => $b['id'], 'box' => $box, 'text' => (object)$t]; }
      $msg = folio_put($F, $sha, 'CMS: portfolio'); } else $msg = 'folio ?';
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(['ok' => !$msg, 'msg' => $msg], JSON_UNESCAPED_UNICODE); exit;
  }
  if ($a === 'cv') {                              /* the CV edited on its page: the part of cv.txt for one language is written again */
    $l = strtoupper((string)($_POST['l'] ?? '')); $in = json_decode((string)($_POST['data'] ?? ''), true);
    $one = fn($v) => trim(str_replace(["\r", "\n", '|'], [' ', ' ', '/'], mb_substr((string)$v, 0, 2000)));
    [$txt, $sha] = read_file('content/_site/cv.txt'); $msg = 'cv ?';
    if ($txt !== null && in_array($l, ['FR', 'EN', 'KR'], true) && is_array($in) && $one($in['intro'] ?? '') !== '') {
      $new = [$l, '', $one($in['intro']), ''];
      foreach ((array)($in['parts'] ?? []) as $p) { $rows = [];
        foreach ((array)($p['rows'] ?? []) as $r) { $r = array_map($one, array_pad(array_slice(array_values((array)$r), 0, 3), 3, '')); if (implode('', $r) !== '') $rows[] = trim(implode(' | ', $r)); }
        $t = $one($p['title'] ?? ''); if (preg_match('/^(FR|EN|KR)$/', $t)) $t .= '.'; if ($t === '' && !$rows) continue; if ($t !== '') $new[] = $t; array_push($new, ...$rows); $new[] = ''; }
      $lines = preg_split('/\r\n|\n|\r/', $txt); $from = null; $to = count($lines);
      foreach ($lines as $i => $x) if (preg_match('/^(FR|EN|KR)$/', trim($x))) { if ($from !== null) { $to = $i; break; } if (trim($x) === $l) $from = $i; }
      if ($from !== null) { $new[] = ''; array_splice($lines, $from, $to - $from, $new); $msg = write_file('content/_site/cv.txt', rtrim(implode("\n", $lines)) . "\n", $sha, 'CMS: CV'); } }
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(['ok' => !$msg, 'msg' => $msg], JSON_UNESCAPED_UNICODE); exit;
  }
  if ($a === 'links') {                           /* the links found broken when the PDFs were last made (tools/portfolio/build.py) */
    session_write_close();
    $j = json_decode((string)@file_get_contents('https://raw.githubusercontent.com/' . REPO . '/pdf/links.json', false, stream_context_create(['http' => ['header' => "User-Agent: jjpo.us\r\n", 'timeout' => 10]])), true);
    $out = ['ok' => true, 'bad' => (array)($j['bad'] ?? [])];
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($out); exit;
  }
  if (in_array($a, ['index', 'reel', 'order'], true)) {   /* the two words of the list: Index (in the list of the works, INDEX) and Reel, each on its own; and the place in the index.
     The reel plays the index, and REEL ONLY (in the reel without the index), but not REEL OFF (in the index without the reel) */
    $w = preg_replace('/[^a-z0-9\-]/', '', (string)($_POST['w'] ?? '')); [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null || $w === '') $msg = $NOSITE;
    else { $ix = field($txt, 'INDEX'); $i = array_search($w, $ix, true); $ro = array_diff(field($txt, 'REEL ONLY'), [$w]); $rx = array_diff(field($txt, 'REEL OFF'), [$w]);
      $reel = in_array($w, field($txt, 'REEL OFF'), true) ? false : $i !== false || in_array($w, field($txt, 'REEL ONLY'), true);
      if ($a === 'order') { $j = $i === false ? false : $i + (($_POST['d'] ?? '') === 'up' ? -1 : 1);
        if ($j !== false && $j >= 0 && $j < count($ix)) { [$ix[$i], $ix[$j]] = [$ix[$j], $ix[$i]]; } }
      elseif ($a === 'reel') $reel = !$reel;
      elseif ($i !== false) array_splice($ix, $i, 1);
      else { $yr = fn($x) => preg_match('/^YEAR\s*\R\s*(\d{4})/m', (string)@file_get_contents("$CACHE/content/$x/work.txt"), $mm) ? (int)$mm[1] : 0;   /* back in the list at the place of its year */
        $y = $yr($w); $pos = count($ix); foreach ($ix as $n => $x) if ($yr($x) < $y) { $pos = $n; break; } array_splice($ix, $pos, 0, [$w]); }
      $in = in_array($w, $ix, true); if ($reel && !$in) $ro[] = $w; if (!$reel && $in) $rx[] = $w;
      $new = set_field(set_field(set_field($txt, 'INDEX', implode("\n", $ix)), 'REEL ONLY', implode("\n", $ro)), 'REEL OFF', implode("\n", $rx));
      $msg = write_file('content/_site/site.txt', $new, $sha, "CMS: $w " . ($a === 'order' ? 'moved' : ($a === 'reel' ? ($reel ? 'in the reel' : 'out of the reel') : ($in ? 'in the index' : 'out of the index'))));
      if (!$msg) { header('Location: cms.php' . ($a === 'order' ? '?settings#order' : '#s-' . $w)); exit; } }
  }
  if ($a === 'about') {                           /* the Video artist page: its text, the collaborators, the contact */
    [$txt, $sha] = read_file('content/_site/site.txt');
    if ($txt === null) $msg = $NOSITE;
    else { $norm = fn($v) => trim(preg_replace('/\n{2,}/', "\n", preg_replace('/[ \t]+\n/', "\n", str_replace(["\r\n", "\r"], "\n", (string)$v)))); $new = $txt;
      foreach (['FR', 'EN', 'KR'] as $L) { $v = $norm($_POST['ab'][$L] ?? ''); if ($norm(part_of($new, 'ABOUT', $L) ?? '') !== $v) $new = set_part($new, 'ABOUT', $L, $v); }
      $co = array_values(array_filter(array_map('trim', explode("\n", $norm($_POST['collab'] ?? ''))), 'strlen')); $new = set_field($new, 'COLLABORATORS', implode("\n", $co));
      $mail = trim((string)($_POST['mail'] ?? '')); $ig = trim((string)($_POST['ig'] ?? ''));
      if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) $msg = tr('This e-mail address is not valid.', "Cette adresse e-mail n'est pas valable.", '올바른 이메일 주소가 아닙니다.');
      else { $keep = array_values(array_filter(field($new, 'CONTACT'), fn($l) => strpos($l, 'mail:') !== 0 && strpos($l, '@') === false && stripos($l, 'instagram.com') === false));
        $ct = array_merge($mail !== '' ? ['mail:' . base64_encode(strrev($mail))] : [], $ig !== '' ? [preg_match('#^https?://#', $ig) ? $ig : 'https://www.instagram.com/' . ltrim($ig, '@') ] : [], $keep);   /* the address never in clear on GitHub nor in the page */
        $new = set_field($new, 'CONTACT', implode("\n", $ct));
        if ($new === $txt) $back('about', 0);
        $msg = write_file('content/_site/site.txt', $new, $sha, 'CMS: Video artist page'); if (!$msg) $back('about'); } }
  }
  if ($a === 'names' || $a === 'subs') {          /* the names in Korean (names.txt, "Latin = 한글") and the reel lines (subtitles.txt, "EN | FR | KR"), as tables */
    $file = $a === 'names' ? 'names' : 'subtitles'; [$txt, $sha] = read_file("content/_site/$file.txt");
    if ($txt === null) $msg = $NOSITE;
    else { $lines = preg_split('/\r\n|\n|\r/', rtrim($txt)); $head = []; $rows = []; $sep = $a === 'names' ? ' = ' : ' | ';
      $h0 = true; foreach ($lines as $l) { if ($h0) { if (trim($l) === '') { $h0 = false; continue; } $head[] = $l; continue; } if (trim($l) === '') continue; $rows[] = array_map('trim', explode(trim($sep), $l)); }   /* the first paragraph explains the file: kept as it is */
      $cl = fn($v) => trim(str_replace(['=', '|', "\n", "\r"], ' ', (string)$v));
      $A = (array)($_POST['c0'] ?? []); $B = (array)($_POST['c1'] ?? []); $C = (array)($_POST['c2'] ?? []); $got = [];
      foreach ($A as $i => $x) { $x = $cl($x); if ($x === '') continue; $got[$x] = $a === 'names' ? [$x, $cl($B[$i] ?? '')] : [$x, $cl($B[$i] ?? ''), $cl($C[$i] ?? '')]; }
      if (($_POST['all'] ?? '') === '1') $rows = array_values($got);                 /* the whole table, from the settings */
      else { foreach ($rows as $n => $r) if (isset($got[$r[0]])) { $rows[$n] = $got[$r[0]]; unset($got[$r[0]]); } foreach ($got as $r) $rows[] = $r; }   /* the names of one work: changed in place, new ones added */
      $out = implode("\n", $head); $out = rtrim($out) . "\n\n" . implode("\n", array_map(fn($r) => $a === 'names' ? $r[0] . ' =' . ($r[1] !== '' ? ' ' . $r[1] : '') : implode(' | ', $r), $rows)) . "\n";
      if ($out === $txt) { if ($slug) { header("Location: cms.php?w=$slug&ok=0"); exit; } $back($file, 0); }
      $msg = write_file("content/_site/$file.txt", $out, $sha, "CMS: $file"); if (!$msg) { if ($slug) { header("Location: cms.php?w=$slug&ok=1#names"); exit; } $back($file); } }
  }
  if ($a === 'report') {                          /* the report by mail: how often, to whom, in the language of the CMS */
    $f = in_array($_POST['f'] ?? '', ['month', 'week'], true) ? $_POST['f'] : ''; $to = trim((string)($_POST['to'] ?? ''));
    if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) $msg = tr('This e-mail address is not valid.', "Cette adresse e-mail n'est pas valable.", '올바른 이메일 주소가 아닙니다.');
    else { sets_put(['report' => $f, 'report_to' => $to, 'report_lang' => $LANG]);
      if (!empty($_POST['test'])) { if ($to === '') $back('report', 'nomail'); [$sub, $body] = st_report(st_day(time() - 30 * 86400), st_day(), $LANG); $back('report', st_mail($to, $sub, $body) ? 'sent' : 'notsent'); }
      $back('report'); }
  }
  if ($a === 'site') {                            /* which site jjpo.us shows: the new one or the old one (Indexhibit), at once (see rt_set in index.php) */
    $w = ($_POST['site'] ?? '') === 'old' ? 'old' : 'new'; $r = rt_set($w); $t = time();
    if ($r === 'busy') $back('site', 'sitebusy');
    sets_put($r === '' ? ['site' => $w, 'site_at' => $t, 'site_done' => $t, 'site_error' => '', 'site_301' => !empty($_POST['p301']) && $w === 'new'] : ['site_error' => $r]);
    $back('site', $r === '' ? 'site' : 'siteerr');
  }
  if ($a === 'verif') {                           /* the codes of Google Search Console and Naver Search Advisor: the code alone, or the whole line they give */
    $code = function ($v) { $v = (string)$v; if (preg_match('/content\s*=\s*["\']([^"\']+)/i', $v, $m)) $v = $m[1]; return preg_replace('/[^A-Za-z0-9_\-]/', '', trim($v)); };
    sets_put(['verify_google' => $code($_POST['google'] ?? ''), 'verify_naver' => $code($_POST['naver'] ?? '')]); $back('verif');
  }
  if ($a === 'save' && ($slug || in_array($site, ['site', 'names', 'subtitles', 'portfolio', 'cv', 'passages'], true))) {
    $path = $slug ? "content/$slug/work.txt" : "content/_site/$site.txt";
    $msg = write_file($path, (string)$_POST['text'], (string)$_POST['sha'] ?: null, 'CMS: ' . ($slug ?: $site));
    if (!empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');   /* saved by itself: the new version's fingerprint goes back for the next one */
      $sh_ = json_decode((string)@file_get_contents("$CACHE/shas.json"), true) ?: []; echo json_encode($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'sha' => $sh_[$path] ?? ''], JSON_UNESCAPED_UNICODE); exit; }
    if (!$msg) { header('Location: cms.php?' . ($slug ? "w=$slug" : "site=$site") . '&ok=1'); exit; }
  }
  if ($a === 'new') {
    $t = trim((string)$_POST['title']); $s = slugify($t);
    if ($s === '') $msg = tr('A title is needed.', 'Il faut un titre.', '제목이 필요합니다.');
    else { [$exists] = read_file("content/$s/work.txt");
      if ($exists !== null) $msg = tr('This work already exists.', 'Cette œuvre existe déjà.', '이미 있는 작품입니다.');
      else { $txt = "TITLE\nEN $t\n\nTYPE\nEN \nFR \nKR \n\nDURATION\n\n\nFORMAT\n\n\nYEAR\n" . date('Y') . "\n\nTEXT\nFR \n\nEN \n\nKR \n\nBUNNY ID\n\n\nCREDITS\nFR\n\nEN\n\nKR\n\nIMAGES\n$s\n";
        $msg = write_file("content/$s/work.txt", $txt, null, "CMS: new work $s");
        if (!$msg) { @mkdir("$IMG/$s", 0755, true); header("Location: cms.php?w=$s&ok=1"); exit; } } }
  }
  if (in_array($a, ['upload', 'pic', 'still', 'stills', 'trim'], true) && $slug) {
    [$txt, $sha] = read_file("content/$slug/work.txt");
    if ($txt === null) $msg = tr('I cannot find this work on GitHub.', 'Je ne trouve pas cette œuvre sur GitHub.', 'GitHub에서 이 작품을 찾을 수 없습니다.');
    else {
      $name = field($txt, 'IMAGES')[0] ?? '';
      if ($name === '') { $name = $slug; $txt = set_field($txt, 'IMAGES', $name); $msg = write_file("content/$slug/work.txt", $txt, $sha, "CMS: $slug pictures"); [$txt, $sha] = read_file("content/$slug/work.txt"); }
      $name = preg_replace('/[^a-z0-9\-]/', '', $name); $dir = "$IMG/$name"; @mkdir($dir, 0755, true);
      if ($a === 'upload') {
        $n = tagged_max($name); foreach (pics($name) as $p) $n = max($n, $p['n']); $added = 0;
        $F = $_FILES['f'] ?? null;
        foreach (($F['tmp_name'] ?? []) as $i => $tmp) {
          if ($F['error'][$i] !== UPLOAD_ERR_OK) { $msg = $F['error'][$i] === UPLOAD_ERR_INI_SIZE ? tr('A file is larger than the server allows (' . ini_get('upload_max_filesize') . ').', 'Un fichier dépasse la taille permise par le serveur (' . ini_get('upload_max_filesize') . ').', '서버가 허용하는 크기(' . ini_get('upload_max_filesize') . ')보다 큰 파일이 있습니다.') : tr('A file did not arrive.', "Un fichier n'est pas arrivé.", '파일 하나가 도착하지 않았습니다.'); continue; }
          $ext = strtolower(pathinfo($F['name'][$i], PATHINFO_EXTENSION));
          $dest = $dir . '/jean-julien-pous--' . $name . '--' . (++$n);
          foreach (['jpg', 'png', 'webp', 'mp4'] as $x_) hist_pic("$dest.$x_");
          if ($ext === 'mp4') { $hd_ = (string)@file_get_contents($tmp, false, null, 0, 12); if (substr($hd_, 4, 4) !== 'ftyp') { $msg = $F['name'][$i] . tr(' is not a real MP4.', ' n’est pas un vrai MP4.', ': 진짜 MP4 파일이 아닙니다.'); $n--; continue; } move_uploaded_file($tmp, "$dest.mp4"); $added++; continue; }   /* judged by what it holds, not by its name */
          $z = @getimagesize($tmp); $im = false; @ini_set('memory_limit', '1024M');   /* its size first: a picture too large for the memory is reduced by Imagick, or kept as it is for the site to prepare, never opened whole */
          $ml = (string)ini_get('memory_limit'); $mn = (int)$ml * (stripos($ml, 'g') ? 1 << 30 : (stripos($ml, 'm') ? 1 << 20 : 1)); $left = $ml === '-1' ? 4 << 30 : $mn - memory_get_usage(true);
          if ($z && $z[0] * $z[1] * 5.2 + filesize($tmp) * 2 + (24 << 20) < $left) $im = @imagecreatefromstring(file_get_contents($tmp));
          elseif (class_exists('Imagick')) { try { $mk = new Imagick(); $mk->setOption('jpeg:size', '3840x3840'); $mk->readImage($tmp); $mk->thumbnailImage(min(3840, $mk->getImageWidth()), 0); $mk->setImageFormat('png'); $im = @imagecreatefromstring($mk->getImageBlob()); $mk->clear(); } catch (\Throwable $e) { $im = false; } }
          if (!$im && $z && in_array($z[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) { move_uploaded_file($tmp, $dest . '.' . ($ext === 'jpeg' ? 'jpg' : $ext)); $added++; $msg = $F['name'][$i] . tr(' is very large: kept as it is, the site makes its web sizes when it can.', ' est très grande : gardée telle quelle, le site en fait les tailles web quand il le peut.', ': 매우 큰 이미지입니다. 원본 그대로 보관하고, 사이트가 웹용 크기를 만듭니다.'); continue; }
          if (!$im && $ext === 'tif' || !$im && $ext === 'tiff') { $msg = $F['name'][$i] . tr(' is a TIFF, which this server cannot read: send it as JPG.', ' est un TIFF, que ce serveur ne sait pas lire : envoie-la en JPG.', ': 이 서버는 TIFF를 읽을 수 없습니다. JPG로 보내주세요.'); $n--; continue; }
          if (!$im) { $msg = $F['name'][$i] . tr(' is not a picture I can read (JPG, PNG or WebP).', " n'est pas une image que je sais lire (JPG, PNG ou WebP).", ': 읽을 수 없는 이미지입니다 (JPG, PNG, WebP만 가능).'); $n--; continue; }
          if (!imageistruecolor($im)) imagepalettetotruecolor($im);
          $w = imagesx($im); $h = imagesy($im); $alpha = has_alpha($im);   /* a transparent PNG or WebP stays transparent, in PNG */
          if ($w > 3840) { $W = 3840; $H = (int)round($h * $W / $w); $s2 = imagecreatetruecolor($W, $H);
            if ($alpha) { imagealphablending($s2, false); imagesavealpha($s2, true); imagefill($s2, 0, 0, imagecolorallocatealpha($s2, 0, 0, 0, 127)); }
            imagecopyresampled($s2, $im, 0, 0, 0, 0, $W, $H, $w, $h); $im = $s2; }
          if ($alpha) { imagealphablending($im, false); imagesavealpha($im, true); imagepng($im, "$dest.png", 6); }
          else imagejpeg($im, "$dest.jpg", 90);
          $added++;
        }
        if ($added) { header("Location: cms.php?w=$slug&ok=" . $added . "&prep=1"); exit; }
      }
      if ($a === 'still') {                        /* a picture taken from a film: with its number, it takes the place of the one before; without, a new one */
        $json = function ($x) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; };
        @ini_set('memory_limit', '1024M'); $tmp = (string)($_FILES['f']['tmp_name'] ?? ''); $im = $tmp !== '' && is_uploaded_file($tmp) ? @imagecreatefromstring((string)file_get_contents($tmp)) : false;
        if (!$im) $json(['ok' => false, 'msg' => tr('The picture did not arrive.', 'L’image n’est pas arrivée.', '')]);
        $n = (int)($_POST['n'] ?? 0); $u_ = preg_replace('/[^a-z0-9]/', '', (string)($_POST['u'] ?? '')); $um_ = $u_ !== '' ? "$CACHE/still-" . md5("$name|$u_") : '';   /* a new picture sent twice keeps one number */
        if ($n <= 0 && $um_ !== '' && is_file($um_)) $n = (int)file_get_contents($um_); $old = null; $max = tagged_max($name); foreach (pics($name) as $p) { $max = max($max, $p['n']); if ($n > 0 && $p['n'] === $n && $p['ext'] !== 'mp4') $old = $p; }
        if ($old) $to = preg_replace('/\.\w+$/', '.jpg', $old['file']); else { if ($n <= 0) $n = $max + 1; $to = "jean-julien-pous--$name--$n.jpg"; }
        if ($um_ !== '') @file_put_contents($um_, (string)$n);
        hist_pic("$dir/$to");
        if (!is_dir($dir)) @mkdir($dir, 0755, true); if (imagesx($im) > 3840) $im = imagescale($im, 3840);
        $fail_ = fn() => $json(['ok' => false, 'msg' => tr('The picture could not be written.', 'L’image n’a pas pu être écrite.', '')]);
        if (!imagejpeg($im, "$dir/$to.new", 90)) { @unlink("$dir/$to.new"); $fail_(); }   /* the new one first: the old one is erased only when it is there */
        if ($old) { if (!still_away($name, $old['file'])) { @unlink("$dir/$to.new"); $json(['ok' => false, 'msg' => tr('The server did not let the picture be replaced.', 'Le serveur n’a pas laissé remplacer l’image.', '')]); } sq_put($slug, $n, null); }
        if (!rename("$dir/$to.new", "$dir/$to")) $fail_();
        $json(['ok' => true, 'n' => $n, 'file' => $to]);
      }
      if ($a === 'trim') {                         /* a line along an edge of a film: hidden in the players of the site, the film on Bunny untouched */
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $g_ = (string)($_POST['g'] ?? '');
        $v_ = array_map('intval', [$_POST['t'] ?? 0, $_POST['r'] ?? 0, $_POST['b'] ?? 0, $_POST['l'] ?? 0, $_POST['w'] ?? 0, $_POST['h'] ?? 0]);
        $ok_ = preg_match('/^[0-9a-f-]{36}$/', $g_) && max(array_slice($v_, 0, 4)) <= 6 && min($v_) >= 0;
        $er_ = !$ok_ ? 'bad' : trim_put($g_, max(array_slice($v_, 0, 4)) && $v_[4] > 40 && $v_[5] > 40 ? $v_ : null);
        echo json_encode(['ok' => $er_ === '', 'msg' => $er_], JSON_UNESCAPED_UNICODE); exit;
      }
      if ($a === 'stills') {                       /* where each picture was taken (stills.txt), and those taken away */
        $json = function ($x) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; };
        $rows = json_decode((string)($_POST['rows'] ?? ''), true); $del = array_filter(array_map('intval', (array)json_decode((string)($_POST['del'] ?? '[]'), true))); if (!is_array($rows)) $json(['ok' => false]);
        [$st, $ssha] = read_file('content/_site/stills.txt'); $keep = array_filter(preg_split('/\r\n|\n|\r/', rtrim((string)$st)), fn($l) => trim($l) !== '' && trim(explode('|', $l)[0]) !== $slug); if (!$keep) $keep = ['# The pictures of the grids taken from the films: work | number of the picture | film on Bunny | seconds'];
        foreach ($rows as $r) if (is_array($r) && (int)($r['n'] ?? 0) > 0 && preg_match('/^[0-9a-f-]{36}$/', (string)($r['g'] ?? '')) && is_numeric($r['t'] ?? null)) $keep[] = $slug . ' | ' . (int)$r['n'] . ' | ' . $r['g'] . ' | ' . round((float)$r['t'], 3) . (!empty($r['k']) ? ' | keep' : '');   /* keep: JJ's own file, only placed on the film, never taken again */
        $files = ['content/_site/stills.txt' => implode("\n", $keep) . "\n"]; $was = ['content/_site/stills.txt' => $ssha];
        if ($del) { $t2 = $txt; foreach (['HIDE', 'STAR'] as $H) { $l = marks($txt, $H); if (array_intersect($l, $del)) $t2 = set_field($t2, $H, implode(', ', array_diff($l, $del))); } if ($t2 !== $txt) { $files["content/$slug/work.txt"] = $t2; $was["content/$slug/work.txt"] = $sha; } }
        $er = write_files($files, "CMS: $slug pictures of the film", $was); if ($er) $json(['ok' => false, 'msg' => $er]);
        foreach (pics($name) as $p) if (in_array($p['n'], $del, true) && $p['ext'] !== 'mp4') still_away($name, $p['file']);
        foreach (pics($name) as $p) if ($p['ext'] !== 'mp4') foreach ($rows as $r) if (is_array($r) && (int)($r['n'] ?? 0) === $p['n'] && is_numeric($r['t'] ?? null)) if (hist_pic("$IMG/$name/" . $p['file']) || true) tm_write("$IMG/$name/" . $p['file'], (float)$r['t'], (string)($r['g'] ?? ''));
        $json(['ok' => true]);
      }
      if ($a === 'clipimg') {                      /* the still of a clip, taken at its middle by JJ's browser: shown on the site while the clip loads */
        $f = basename((string)($_POST['file'] ?? '')); $t_ = $_FILES['img']['tmp_name'] ?? ''; $ok_ = false;
        if (preg_match('/\.mp4$/i', $f) && array_filter(all_pics($name), fn($x) => $x['file'] === $f) && $t_ !== '' && is_uploaded_file($t_) && filesize($t_) < 3000000 && ($z_ = @getimagesize($t_)) && $z_[2] === IMAGETYPE_JPEG) {
          $to_ = clip_still($name, $f); @mkdir(dirname($to_), 0755, true); $ok_ = move_uploaded_file($t_, $to_); if ($ok_) @chmod($to_, 0644); }
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => $ok_]); exit;
      }
      if ($a === 'pic') {                          /* hide or show a picture, or change its size on the planche */
        $f = basename((string)$_POST['file']); $p = array_values(array_filter(all_pics($name), fn($x) => $x['file'] === $f))[0] ?? null;
        if (!$p && preg_match(LETTER, $f)) { $f = preg_replace(LETTER, '$1$2$3', preg_replace('/^[1-3]-/', '', $f)); $p = array_values(array_filter(all_pics($name), fn($x) => $x['file'] === $f))[0] ?? null; }   /* a page still holding the old name */
        if (!$p && !empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'msg' => tr('This picture is no longer under that name: reload the page.', 'Cette image n’est plus sous ce nom : recharge la page.', '') . ' (' . $f . ')'], JSON_UNESCAPED_UNICODE); exit; }
        if ($p && !empty($_POST['cut'])) {          /* a line along an edge, cut away when JJ says so */
          $ok_ = !preg_match('/\.mp4$/i', $p['file']) && band_cut($name, $p['file']);
          if (!empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => $ok_, 'msg' => $ok_ ? '' : tr('The picture could not be cut.', 'L’image n’a pas pu être recadrée.', '')], JSON_UNESCAPED_UNICODE); exit; }
        }
        if ($p && isset($_POST['crop'])) {         /* the crop tool: for good */
          $ok_ = !preg_match('/\.mp4$/i', $p['file']) && frame_cut($name, $p['file'], (string)$_POST['crop']);
          $sk_ = $p['kind'] === 'making' ? $p['file'] : ($p['n'] > 0 ? $p['n'] : ''); if ($ok_ && $sk_ !== '') sq_put($slug, $sk_, null);   /* the square chosen before no longer falls at the same place */
          header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(['ok' => $ok_, 'msg' => $ok_ ? '' : tr('The picture could not be cropped.', 'L’image n’a pas pu être recadrée.', '')], JSON_UNESCAPED_UNICODE); exit;
        }
        if ($p && !empty($_POST['del'])) {         /* the bin: the picture is erased (a clip goes to img/_trash/<work>/); its star, eye and place in the film go with it */
          $film = false;
          if (!still_away($name, $p['file'])) $msg = tr('The server did not let the picture be removed.', 'Le serveur n’a pas laissé supprimer l’image.', '');
          elseif (!array_filter(all_pics($name), fn($x) => $x['key'] === $p['key'])) {   /* no other file holds the same number (a clip and a picture can share one) */
            $files = []; $was = []; $t2 = $txt; foreach (['HIDE', 'STAR'] as $H) { $l = marks($t2, $H); if (in_array($p['key'], $l, true)) $t2 = set_field($t2, $H, implode(', ', array_diff($l, [$p['key']]))); }
            if ($t2 !== $txt) { $files["content/$slug/work.txt"] = $t2; $was["content/$slug/work.txt"] = $sha; }
            if ($p['n'] > 0 && !$p['clip']) { [$st, $ssha] = read_file('content/_site/stills.txt'); $lines = preg_split('/\r\n|\n|\r/', rtrim((string)$st));
              $keep = array_values(array_filter($lines, function ($l) use ($slug, $p) { $c = array_map('trim', explode('|', $l)); return !(count($c) > 1 && $c[0] === $slug && (int)$c[1] === $p['n']); }));
              if (count($keep) < count($lines)) { $film = true; $files['content/_site/stills.txt'] = implode("\n", $keep) . "\n"; $was['content/_site/stills.txt'] = $ssha; } }
            if ($p['n'] > 0 && !$p['clip']) sq_put($slug, $p['n'], null);
            if ($p['kind'] === 'making') sq_put($slug, $p['file'], null);
            if ($files) { $msg = write_files($files, "CMS: $slug picture removed", $was); if (!$msg) $txt = $t2; }
          }
          if (!empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
            echo json_encode($msg ? ['ok' => false, 'msg' => $msg, 'gone' => !is_file("$dir/" . $p['file'])] : ['ok' => true, 'film' => $film], JSON_UNESCAPED_UNICODE); exit; }
          if (!$msg) { header("Location: cms.php?w=$slug#pictures"); exit; }
        }
        elseif ($p && isset($_POST['tag']) && !$p['clip']) {   /* the word typed under the picture */
          [$to_, $msg] = retag($slug, $name, $p, (string)$_POST['tag'], $txt, $sha);
          header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
          echo json_encode($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'file' => $to_, 'same' => $to_ === $f], JSON_UNESCAPED_UNICODE); exit;
        }
        elseif ($p) {
          $sqk_ = $p['kind'] === 'making' ? (strpos($p['file'], '|') === false ? $p['file'] : '') : ($p['n'] > 0 ? $p['n'] : '');   /* the making of is known by its file name */
          if (isset($_POST['sq']) && $sqk_ !== '' && !$p['clip'] && preg_match('/^(0(?:\.\d+)?|1(?:\.0+)?),(0(?:\.\d+)?|1(?:\.0+)?)$/', (string)$_POST['sq'], $m_)) $msg = sq_put($slug, $sqk_, [$m_[1], $m_[2]]);
          if (isset($_POST['hide'])) {   /* the eye: one tap puts the number in or takes it out */
            $l = marks($txt, 'HIDE'); $l = in_array($p['key'], $l, true) ? array_values(array_diff($l, [$p['key']])) : array_merge($l, [$p['key']]); natsort($l);
            $msg = write_file("content/$slug/work.txt", $txt2 = set_field($txt, 'HIDE', implode(', ', $l)), $sha, "CMS: $slug hide");
            if (!$msg) $txt = $txt2;   /* what was written, not a read again: GitHub can still answer with the old file for a moment */
          }
          if (isset($_POST['star'])) {   /* the star (large, always in the grid): lit by a number in STAR, or by a letter in the file name; a tap takes both away */
            $l = marks($txt, 'STAR'); $in = in_array($p['key'], $l, true); $big = $p['kind'] === 'grid' && !$p['clip'] && preg_match(LETTER, $f);
            $l = $in ? array_values(array_diff($l, [$p['key']])) : ($big ? $l : array_merge($l, [$p['key']])); natsort($l);
            if ($in || !$big) { $msg = write_file("content/$slug/work.txt", $txt2 = set_field($txt, 'STAR', implode(', ', $l)), $sha, "CMS: $slug star"); if (!$msg) $txt = $txt2; }
            if (!$msg && $big) {
              $to = preg_replace(LETTER, '$1$2$3', preg_replace('/^[1-3]-/', '', $f));
              hist_pic("$dir/$f"); hist_pic("$dir/$to");
              if ($to !== $f && is_file("$dir/$to")) { $b_ = "$IMG/_trash/$name"; if (!is_dir($b_)) @mkdir($b_, 0755, true); @rename("$dir/$to", "$b_/" . date('Ymd-His') . "-$to"); }   /* an older picture of that name, already hidden by this one: set aside */
              if (!file_exists("$dir/$to") && rename("$dir/$f", "$dir/$to")) {
                $a0 = preg_replace('/\.\w+$/', '', $f); $b0 = preg_replace('/\.\w+$/', '', $to);   /* the sizes already made follow the picture */
                foreach (glob("$IMG/_t/*/$name/" . $a0 . '.*') ?: [] as $t) @rename($t, dirname($t) . '/' . $b0 . substr($t, strrpos($t, '.')));
                $f = $to;
              } else $msg = tr('The star could not be removed: the file cannot be renamed.', 'L’étoile n’a pas pu être retirée : le fichier ne peut pas être renommé.', '');
            }
          }
          if (!empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
            echo json_encode($msg ? ['ok' => false, 'msg' => $msg] : ['ok' => true, 'hide' => marks($txt, 'HIDE'), 'star' => stars($txt, $name), 'file' => $f], JSON_UNESCAPED_UNICODE); exit; }
          if (!$msg) { header("Location: cms.php?w=$slug#p" . $p['n']); exit; }
        }
      }
    }
  }
}

/* ---------- pages ---------- */
const ICON_GEAR = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>';
const ICON_UPD = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"><path d="M19.5 12a7.5 7.5 0 1 1-2.2-5.3"/><path d="M19.5 4.5v3.5H16"/></svg>';
const ICON_STATS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"><path d="M5 20v-7M12 20V5M19 20v-11"/></svg>';
/* the three words of the list of the works, as signs: the reel (a film strip), the index (lines), the portfolio (a page with its corner folded) */
const ICON_REEL = '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7.5 4v16M16.5 4v16M3 9.3h4.5M3 14.7h4.5M16.5 9.3H21M16.5 14.7H21"/></svg>';
const ICON_INDEX = '<svg viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>';
const ICON_FOLIO = '<svg viewBox="0 0 24 24"><path d="M6 3h8l5 5v13H6zM14 3v5h5"/></svg>';
const ICON_STAR = '<svg viewBox="0 0 24 24"><path d="M12 3.2l2.6 5.5 6 .8-4.4 4.2 1.1 6L12 16.8l-5.3 2.9 1.1-6-4.4-4.2 6-.8z"/></svg>';

/* Bunny Stream, read only: the library's statistics (views and watch time by day and by country, a year at most) and the views of each film.
   The key is the library's API key (or a key allowed to read its statistics); kept six hours in cache/bunny-stats.json, never the key */
function bunny_get($path) { $k = (string)($GLOBALS['BUNNYKEY'] ?? ''); if ($k === '') return [0, null];
  $ctx = stream_context_create(['http' => ['method' => 'GET', 'ignore_errors' => true, 'timeout' => 20, 'header' => "AccessKey: $k\r\nAccept: application/json\r\nUser-Agent: jjpo.us cms\r\n"]]);
  $r = @file_get_contents('https://video.bunnycdn.com/library/644842/' . $path, false, $ctx); $hd = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);
  $c = isset($hd[0]) && preg_match('/\s(\d{3})\s/', $hd[0], $m) ? (int)$m[1] : 0; return [$c, $c === 200 ? json_decode((string)$r, true) : null]; }
/* the names of the films on Bunny, by id: from the library's list, one by one for the films not in it yet (cms.php?bname=) */
function bunny_names() { global $CACHE; $n = json_decode((string)@file_get_contents("$CACHE/bunny-names.json"), true) ?: []; foreach ((array)((json_decode((string)@file_get_contents("$CACHE/bunny-stats.json"), true) ?: [])['films'] ?? []) as $x) if (!empty($x[2]) && ($x[0] ?? '') !== '') $n[$x[2]] = preg_replace('/\.(mp4|mov|mkv|webm|m4v)$/i', '', (string)$x[0]); return $n; }
function bunny_name($g) { global $CACHE; $n = bunny_names(); if (!empty($n[$g])) return $n[$g]; [$c, $j] = bunny_get('videos/' . $g); $t = $c === 200 ? (string)($j['title'] ?? '') : '';
  if ($t === '' && preg_match('#<title>([^<]+)</title>#i', (string)@file_get_contents("https://player.mediadelivery.net/embed/644842/$g", false, stream_context_create(['http' => ['timeout' => 8]])), $m)) $t = html_entity_decode($m[1]);
  $t = trim(preg_replace('/\.(mp4|mov|mkv|webm|m4v)$/i', '', $t)); if ($t !== '') { $f = "$CACHE/bunny-names.json"; $o = json_decode((string)@file_get_contents($f), true) ?: []; $o[$g] = $t; @file_put_contents($f, json_encode($o, JSON_UNESCAPED_UNICODE), LOCK_EX); } return $t; }
function bunny_stats($force = false) { global $CACHE; $f = "$CACHE/bunny-stats.json"; $o = json_decode((string)@file_get_contents($f), true);
  if (!$force && is_array($o) && time() - (int)($o['t'] ?? 0) < 6 * 3600) return $o;
  if (empty($GLOBALS['BUNNYKEY'])) return is_array($o) ? $o : null;
  $n = ['t' => time(), 'days' => [], 'c30' => [], 'c365' => [], 'films' => []];
  foreach ([365 => 'c365', 30 => 'c30'] as $d => $ck) { [$c, $j] = bunny_get('statistics?dateFrom=' . gmdate('Y-m-d\T00:00:00\Z', time() - ($d - 1) * 86400) . '&dateTo=' . gmdate('Y-m-d\T23:59:59\Z'));
    if ($c !== 200 || !is_array($j)) { $n['error'] = $c; break; }
    if ($d === 365) { foreach ((array)($j['viewsChart'] ?? []) as $k => $v) $n['days'][substr((string)$k, 0, 10)][0] = (int)$v; foreach ((array)($j['watchTimeChart'] ?? []) as $k => $v) $n['days'][substr((string)$k, 0, 10)][1] = (int)$v; }
    foreach ((array)($j['countryViewCounts'] ?? []) as $k => $v) $n[$ck][strtoupper((string)$k)][0] = (int)$v; foreach ((array)($j['countryWatchTime'] ?? []) as $k => $v) $n[$ck][strtoupper((string)$k)][1] = (int)$v; }
  if (empty($n['error'])) for ($pg = 1; $pg <= 5; $pg++) { [$c, $j] = bunny_get("videos?page=$pg&itemsPerPage=100&orderBy=date"); if ($c !== 200 || empty($j['items'])) break;
    foreach ($j['items'] as $v) if (!empty($v['guid'])) $n['films'][] = [(string)($v['title'] ?? ''), (int)($v['views'] ?? 0), (string)$v['guid'], (int)($v['totalWatchTime'] ?? 0)]; if (count($j['items']) < 100) break; }
  if (!empty($n['error']) && is_array($o)) { $o['error'] = $n['error']; return $o; }
  $n['days'] = array_merge((array)($o['days'] ?? []), $n['days']); ksort($n['days']);   /* kept here day after day: the history goes beyond Bunny's year */
  @file_put_contents($f, json_encode($n)); return $n; }
function bunny_form($k) { global $SEC; $has = !empty($GLOBALS['BUNNYKEY']); $b = $_GET['bun'] ?? null; $at = (int)($SEC['bunny_at'] ?? 0); $exp = $at ? $at + 365 * 86400 : 0;
  $why = fn($c) => $c === '401' ? tr('the key is refused', 'la clé est refusée', '키가 거부됨') : ($c === '403' ? tr('the key cannot read the statistics: give it the Statistics permission of the library', 'la clé ne peut pas lire les statistiques : donne-lui la permission Statistics de la bibliothèque', '키에 통계 권한이 없음: 라이브러리의 Statistics 권한을 주세요') : ($c === '0' ? tr('Bunny did not answer, try again later', 'Bunny n’a pas répondu, réessaie plus tard', 'Bunny 응답 없음, 나중에 다시 시도') : tr('answer ', 'réponse ', '응답 ') . $c));
  return '<form method="post" autocomplete="off" class="fields" id="bunny"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="bunnykey"><h3>' . tr('Bunny key (statistics of the films)', 'Clé Bunny (statistiques des films)', 'Bunny 키 (영상 통계)') . '</h3>'
    . ($b === 'yes' ? '<p class="ok">' . tr('Yes, Bunny answers.', 'Oui, Bunny répond.', '네, Bunny가 응답합니다.') . '</p>' : ($b !== null && $b !== 'saved' && $b !== 'del' ? '<p class="msg">' . tr('No: ', 'Non : ', '아니요: ') . e($why((string)$b)) . '.</p>' : ($b === 'saved' ? '<p class="ok">' . tr('Saved.', 'Enregistrée.', '저장했습니다.') . '</p>' : '')))
    . '<div class="fld"><label>' . ($has ? tr('Saved. Paste to replace.', 'Enregistrée. Coller pour remplacer.', '저장됨. 바꾸려면 붙여넣기.') : tr('Statistics key, library 644842', 'Clé Statistics, bibliothèque 644842', 'Statistics 키, 라이브러리 644842')) . '</label><input type="password" name="bunny" autocomplete="off" spellcheck="false"></div>'
    . ($has && $exp ? '<p' . ($exp - time() < 30 * 86400 ? ' class="msg"' : '') . '><small>' . ($exp - time() < 30 * 86400 ? tr('The key expires soon, around ', 'La clé expire bientôt, vers le ', '키가 곧 만료됩니다: ') : tr('Key valid until about ', 'Clé valable jusque vers le ', '키 유효 기한 (대략): ')) . date('d/m/Y', $exp) . tr(' if it was made for a year.', ' si elle a été faite pour un an.', ' (1년짜리 키 기준)') . '</small></p>' : '')
    . '<div class="acts"><button>' . tr('Save', 'Enregistrer', '저장') . '</button>' . ($has ? '<button form="bunny-try">' . tr('Try', 'Essayer', '시험') . '</button><button class="lnk" form="bunny-del" onclick="return confirm(' . e(json_encode(tr('Remove it?', 'Retirer ?', '지울까요?'))) . ')">' . tr('Remove', 'Retirer', '지우기') . '</button>' : '') . '</div></form>'
    . ($has ? '<form method="post" id="bunny-try" hidden><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="bunnykey"><input type="hidden" name="try" value="1"></form>'
      . '<form method="post" id="bunny-del" hidden><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="bunnykey"><input type="hidden" name="del" value="1"></form>' : ''); }
/* the translation routine (and the DeepL key while one is saved): shown in the settings */
function keys_forms() { global $DEEPL, $FIRE, $SEC, $msg; ?>
  <?php if ($SEC) { $dg = $_GET['deepl'] ?? null; ?>
  <?php if ($DEEPL !== '') { ?><form method="post" autocomplete="off" id="deepl"><h2><?= tr('DeepL key', 'Clé DeepL', 'DeepL 키') ?></h2><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><input type="hidden" name="a" value="deepl">
  <?php if ($dg !== null) echo '<p class="' . ($dg === '2' ? 'msg' : 'ok') . '">' . ($dg === '0' ? tr('Key removed.', 'Clé retirée.', '키를 지웠습니다.') : ($dg === '1' ? tr('Key saved, DeepL answers.', 'Clé enregistrée, DeepL répond.', '키를 저장했고 DeepL이 응답합니다.') : tr('Key saved, but DeepL refused it: check it.', "Clé enregistrée, mais DeepL l'a refusée : vérifie-la.", '키를 저장했지만 DeepL이 거부했습니다. 확인해 주세요.'))) . '</p>'; ?>
  <p><?= $DEEPL !== '' ? tr('Saved. Paste to replace.', 'Enregistrée. Coller pour remplacer.', '저장됨. 바꾸려면 붙여넣기.') : tr('Free DeepL API key', 'Clé API DeepL gratuite', '무료 DeepL API 키') ?><br>
  <input type="password" name="deepl" autocomplete="off" spellcheck="false"><br><small><a href="https://www.deepl.com/your-account/keys" target="_blank" rel="noopener"><?= tr('Your keys on DeepL', 'Tes clés sur DeepL', 'DeepL의 내 키') ?></a></small></p>
  <button><?= tr('Save', 'Enregistrer', '저장') ?></button></form>
  <form method="post" class="inl"><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><input type="hidden" name="a" value="deepl"><input type="hidden" name="del" value="1"><button class="lnk"><?= tr('Remove the DeepL key', 'Retirer la clé DeepL', 'DeepL 키 지우기') ?></button></form><?php } ?>
  <form method="post" autocomplete="off" id="fire"><h2><?= tr('Translation', 'Traduction', '번역') ?></h2><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><input type="hidden" name="a" value="fire_set">
  <?php if (!empty($msg) && in_array($_POST['a'] ?? '', ['fire_set', 'deepl'], true)) echo '<p class="msg">' . e($msg) . '</p>'; ?>
  <?php $fg = $_GET['fire'] ?? null; if ($fg !== null) echo '<p class="' . (strpos($fg, 'no') === 0 ? 'msg' : 'ok') . '">' . ($fg === 'yes' ? tr('Yes, the routine answers.', 'Oui, la routine répond.', '네, 루틴이 응답합니다.') : (strpos($fg, 'no') === 0 ? tr('No, the routine does not answer (', 'Non, la routine ne répond pas (', '아니요, 루틴이 응답하지 않습니다 (') . e(substr($fg, 2)) . ').' : ($fg === '1' ? tr('Saved.', 'Enregistré.', '저장했습니다.') : tr('Removed.', 'Retiré.', '지웠습니다.')))) . '</p>'; ?>
  <p><?= !empty($FIRE) ? tr('Saved. Paste to replace.', 'Enregistrée. Coller pour remplacer.', '저장됨. 바꾸려면 붙여넣기.') : tr('Routine address and token', 'Adresse et jeton de la routine', '루틴 주소와 토큰') ?></p>
  <input type="text" name="fire_url" autocomplete="off" spellcheck="false" value="<?= e((string)($_POST['fire_url'] ?? ($FIRE['url'] ?? ''))) ?>" placeholder="https://api.anthropic.com/v1/claude_code/routines/trig_…/fire"><br><input type="password" name="fire_token" autocomplete="off" spellcheck="false" placeholder="<?= tr('Token', 'Jeton', '토큰') ?>"><br>
  <div class="acts"><button><?= tr('Save', 'Enregistrer', '저장') ?></button><?php if (!empty($FIRE)) { ?><button form="fire-try"><?= tr('Try', 'Essayer', '시험') ?></button><button class="lnk" form="fire-del" onclick="return confirm(<?= e(json_encode(tr('Remove it?', 'Retirer ?', '지울까요?'))) ?>)"><?= tr('Remove', 'Retirer', '지우기') ?></button><?php } ?></div></form>
  <?php if (!empty($FIRE)) { ?><form method="post" id="fire-try" hidden><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><input type="hidden" name="a" value="fire_test"></form>
  <form method="post" id="fire-del" hidden><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><input type="hidden" name="a" value="fire_set"><input type="hidden" name="del" value="1"></form><?php } ?><?php } ?>
<?php }
/* a translation waiting (todo) is done once the site's own copy of the file shows another text in that language: the asterisk goes then, not before */
function tr_sync() { global $CACHE; $s = tr_state(); $ch = false;
  foreach ($s as $k => $v) { if (empty($v['todo']) || empty($v['th'])) continue; [$w, $h, $o] = explode('|', $k); $t = @file_get_contents($CACHE . '/' . (in_array($w, ['about', '_site', 'site'], true) ? 'content/_site/site.txt' : "content/$w/work.txt")); if ($t === false) continue;
    $cur = (string)part_of($t, $h, $o); if ($cur !== '' && md5($cur) !== $v['th']) { $s[$k] = ['h' => md5($cur), 'auto' => 1]; $ch = true; } }
  if ($ch) tr_keep($s); return $s; }
if (signed_in()) { $TS_ = tr_sync(); $LSTAR = []; $wq_ = (string)($_GET['w'] ?? '');
  foreach ($TS_ as $k => $v) if (!empty($v['todo'])) { [$w, $h, $o] = explode('|', $k); if ($wq_ === '' || $w === $wq_) $LSTAR[$o] = 1; } }
/* the page shown: index (the works), work, sub (one file alone), settings, stats */
define('PG', $slug ? (isset($_GET['raw']) ? 'sub' : 'work') : ($site ? 'sub' : (isset($_GET['settings']) ? 'settings' : (isset($_GET['stats']) ? 'stats' : (isset($_GET['folio']) ? 'folio' : 'index')))));
/* on a computer the list and the work are one page: Works opens the last work seen (cookie cw, set there only) */
if (PG === 'index' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !array_diff_key($_GET, ['lang' => 1, 'y' => 1]) && signed_in() && $READY && $TOKEN !== '' && preg_match('/^[a-z0-9-]{1,80}$/', (string)($_COOKIE['cw'] ?? '')) && is_file("$CACHE/content/" . $_COOKIE['cw'] . '/work.txt')) { header('Cache-Control: no-store'); header('Location: cms.php?w=' . $_COOKIE['cw'], true, 302); exit; }
/* what is being done, said at the top while the page is still being made, and everything before it sent */
function step_($t) { echo '<script>cmsStep(' . json_encode($t, JSON_UNESCAPED_UNICODE) . ')</script>'; while (ob_get_level() > 0 && @ob_end_flush()); @flush(); ob_start('th_out'); }   /* what follows goes through the theme too */
/* the works, the most recent first, then by title: only the order of this list (the site keeps the order of the settings) */
function works_list() { global $CACHE; $all = []; $YR = []; foreach (glob($CACHE . '/content/*/work.txt') ?: [] as $f) { $s = basename(dirname($f)); if ($s[0] === '_') continue; $wt = (string)file_get_contents($f); $all[$s] = title_of($wt) ?: $s;
    $YR[$s] = preg_match('/^YEAR\s*\R\s*(\d{4})/m', $wt, $mm) ? (int)$mm[1] : 0; }
  $list = array_keys($all); usort($list, fn($a_, $b_) => [$YR[$b_], mb_strtolower($all[$a_])] <=> [$YR[$a_], mb_strtolower($all[$b_])]); return [$list, $all, $YR]; }
/* a work with a film and a picture of the grid whose moment in it is not known (stills.txt, else what the picture itself holds, near its start) */
function no_moment($s) { global $CACHE, $IMG; static $all = null; $wt = (string)@file_get_contents("$CACHE/content/$s/work.txt");
  $films = []; foreach (field($wt, 'BUNNY ID') as $fl) { $g = trim(explode('|', preg_replace('/^\(hidden\)\s*/i', '', trim($fl)))[0]); if (preg_match('/^[0-9a-f-]{36}$/', $g)) $films[$g] = 1; }
  if (!$films) return false;
  if ($all === null) { $all = []; $t = (string)@file_get_contents("$CACHE/content/_site/stills.txt"); foreach (preg_split('/\r\n|\n|\r/', (string)$t) as $l) { $p = array_map('trim', explode('|', $l)); if (count($p) >= 4 && is_numeric($p[3])) $all[$p[0]][(int)$p[1]] = $p[2]; } }
  $name = preg_replace('/[^a-z0-9\-]/', '', field($wt, 'IMAGES')[0] ?? $s);
  foreach (pics($name) as $x) { if ($x['ext'] === 'mp4' || $x['n'] < 1 || is_photo($x['file']) || in_array(tag_of($x['file']), ['poster', 'affiche'], true) || isset($films[$all[$s][$x['n']] ?? ''])) continue;
    $tm = tm_find((string)@file_get_contents("$IMG/$name/" . $x['file'], false, null, 0, 4096)); if (!$tm || !isset($films[$tm[3]])) return true; }
  return false; }
/* ---------- the list of the works, on the left of an open work, or alone on a phone ---------- */
function works_html($cur = '') { global $CACHE, $DEEPL; $k = e(csrf());
  /* ---------- the list of the works: the stars (how often in the reel), the title, the eye (shown on the site or not) ---------- */
  $site_txt = @file_get_contents($CACHE . '/content/_site/site.txt');   /* the site's own copy of the texts, kept by content.php */
  $order = []; if ($site_txt) { $in = false; foreach (preg_split('/\r\n|\n|\r/', $site_txt) as $l) { $t = trim($l); if (preg_match('/^[A-Z ]+$/', $t)) { $in = $t === 'INDEX'; continue; } if ($in && $t !== '') $order[] = $t; } }
  [$list, $all, $YR] = works_list();
  if (($bs = bunny_state()) !== '') echo '<p class="msg">' . $bs . '</p>';
  if (isset($_GET['trn'])) echo '<p class="ok">' . tr('Translated: ', 'Traduits : ', '번역 완료: ') . (int)$_GET['trn'] . ((int)($_GET['left'] ?? 0) ? tr(', still waiting: ', ', encore en attente : ', ', 남은 것: ') . (int)$_GET['left'] : '') . '</p>';
  $TD = []; foreach (tr_state() as $kk => $vv) if (!empty($vv['todo'])) $TD[explode('|', $kk)[0]] = 1;
  if ($TD) echo '<form method="post"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="todo"><small>' . tr('To translate: ', 'À traduire : ', '번역 대기: ') . e(implode(', ', array_map(fn($w) => $all[$w] ?? $w, array_keys($TD)))) . '</small> '
    . ($DEEPL === '' ? '<small>' . tr('they will follow', 'elles suivront', '곧 이어집니다') . '</small>' : '<button>' . tr('Translate now', 'Traduire maintenant', '지금 번역') . '</button>') . '</form>';
  $ST = []; foreach (preg_split('/\r\n|\n|\r/', (string)$site_txt) as $l) if (preg_match('/^([a-z0-9-]+)\s+([0-3])$/', trim($l), $m)) $ST[$m[1]] = (int)$m[2];
  echo '<div class="list works">';
  $RO = field((string)$site_txt, 'REEL ONLY'); $RX = field((string)$site_txt, 'REEL OFF');
  $FO = json_decode((string)@file_get_contents($CACHE . '/content/_site/folio.txt'), true) ?: []; [$FK] = folio_keys($FO);
  foreach ($list as $s) { $n = $ST[$s] ?? 1; $on = in_array($s, $order, true); $ro = !in_array($s, $RX, true) && ($on || in_array($s, $RO, true));
    $sw = fn($a, $v, $l, $tt) => '<form method="post" class="sw"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="' . $a . '"><input type="hidden" name="w" value="' . e($s) . '"><button aria-pressed="' . ($v ? 'true' : 'false') . '" title="' . e($tt) . '" aria-label="' . e($tt) . '">' . $l . '</button></form>';
    $folio = $sw('folio1', isset($FK[$s]) && !in_array($FK[$s], $FO['off'] ?? [], true), ICON_FOLIO, tr('In the portfolio', 'Dans le portfolio', '포트폴리오에 있음'));
    if (field((string)@file_get_contents("$CACHE/content/$s/work.txt"), 'OFFLINE')) {   /* in the portfolio only: no Reel, no stars, no Index */
      echo '<div class="row' . ($s === $cur ? ' at' : '') . '" id="s-' . e($s) . '" data-i="1"><a href="cms.php?w=' . e($s) . '" title="' . e($all[$s]) . '"><b>' . e($all[$s]) . (!empty($TD[$s]) ? '*' : '') . '</b></a><span class="yr">' . preg_replace('/(19|20)(?=\d\d)/', '<i>$1</i>', (string)($YR[$s] ?: '')) . '</span><span></span><span></span><span></span>' . $folio . '</div>'; continue; }
    echo '<div class="row' . ($on || $ro ? '' : ' off') . ($ro ? '' : ' noreel') . ($s === $cur ? ' at' : '') . '" id="s-' . e($s) . '" data-i="1"><a href="cms.php?w=' . e($s) . '" title="' . e($all[$s]) . '"><b>' . e($all[$s]) . (!empty($TD[$s]) ? '*' : '') . '</b>' . (no_moment($s) ? '<i class="nt" title="' . e(tr('Pictures without a known moment in the film', 'Des images sans moment connu dans le film', '')) . '"></i>' : '') . '</a><span class="yr">' . preg_replace('/(19|20)(?=\d\d)/', '<i>$1</i>', (string)($YR[$s] ?: '')) . '</span>' . $sw('reel', $ro, ICON_REEL, tr('Can be drawn in the reel', 'Peut être tirée dans la reel', '릴에 나올 수 있음')) . '<form method="post" class="stars" title="' . tr('How often in the reel', 'Présence dans la reel', '릴에 나오는 정도') . '"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="stars"><input type="hidden" name="w" value="' . e($s) . '">';
    $lbl = e(tr('How often in the reel', 'Présence dans la reel', '릴에 나오는 정도') . ': ' . $n . '/3');
    echo '<button aria-label="' . $lbl . '">'; for ($i = 1; $i <= 3; $i++) echo '<i' . ($i <= $n ? ' class="on"' : '') . '>' . ICON_STAR . '</i>'; echo '</button>';
    echo '</form>' . $sw('index', $on, ICON_INDEX, tr('In the list of the works (Selected works)', 'Dans la liste des œuvres (Œuvres choisies)', '작품 목록에 있음')) . $folio . '</div>'; }
  echo '</div>';
  ?>
  <details style="margin-top:1.4em"><summary class="lnk">+ <?= tr('New work', 'Nouvelle œuvre', '새 작품') ?></summary>
  <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="new"><input type="text" name="title" placeholder="<?= tr('Title in English', 'Titre en anglais', '영어 제목') ?>"><br><button><?= tr('Create', 'Créer', '만들기') ?></button></form></details>
<?php }
/* the tab Portfolio: every page as it will print (drawn by folio.js, as in the PDFs), dragged into order, opened to correct its words and place its picture */
function folio_page() { global $LANG;
?>
<div id="fo"><nav class="fo-t"><button type="button" data-v="p" class="on">Portfolio</button><button type="button" data-v="cv">CV</button><?= pdf_rows() ?></nav>
  <div id="fo-lr" hidden></div>
  <div id="fo-g" class="fo-g"></div><div id="fo-e" hidden></div>
  <div id="fo-c" hidden><div id="fo-cv"></div></div></div>
<style>.fo-t{display:flex;gap:18px;margin:0 0 10px;align-items:baseline;position:sticky;top:0;z-index:7;background:#000;box-shadow:0 -30px 0 #000;padding:6px 0}@media (max-width:899px){.fo-t{box-shadow:none;top:52px!important}.fo-bar{top:86px!important}}   #fo-pdf{margin-left:auto;font-size:14px}#fo-pdf small{color:#777;margin-left:8px}.fo-t button,.fo-x,.fo-r{all:unset;cursor:pointer;color:#777}.fo-t button.on{color:#fff}
.fo-g[hidden],#fo-c[hidden],#fo-e[hidden]{display:none!important}.fo-g{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:18px 14px}.fo-p{cursor:pointer;min-width:0}.fo-p[draggable=true]{cursor:grab}.fo-p.drag{opacity:.3}.fo-p.over .fo-v{outline:2px solid #0097a7}
.fo-v{position:relative;width:100%;aspect-ratio:907.09/566.93;overflow:hidden;background:white;box-shadow:0 0 0 1px #333}.fo-p small{color:#777;font-size:12px}.fo-p.long small::after{content:' ●';color:#ff3b30}
.fo-w{position:relative}.fo-w>svg,.fo-s svg{width:26px;height:26px;overflow:visible;transition:width .4s cubic-bezier(.22,.8,.3,1),height .4s cubic-bezier(.22,.8,.3,1),opacity .25s}
.fo-w>svg path,.fo-s path{stroke-width:1px;vector-effect:non-scaling-stroke;fill:none;shape-rendering:crispEdges}.fo-w>svg{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);opacity:0;pointer-events:none}.fo-w>svg path{stroke:white}.fo-v{transition:filter .25s}.fo-p:hover .fo-v{filter:brightness(.5)}
.fo-p:hover .fo-w>svg{opacity:1;width:40px;height:40px}.fo-s{all:unset;cursor:pointer;width:40px;height:40px;display:flex;align-items:center;justify-content:center;margin-left:-7px}.fo-s path{stroke:#fff}.fo-s:hover svg{width:40px;height:40px}.fo-s:focus-visible{outline:1px solid #888}
.fo-bar{display:flex;flex-wrap:wrap;align-items:center;gap:18px;position:sticky;top:34px;z-index:5;background:#000}.fo-bar .fo-r{font-size:16px;line-height:0;padding:12px 0}.fo-bar .fo-r svg{width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:1.3}.fo-bar label{font-size:13px;color:#999}
#fo-e{position:relative}.fo-tip{position:absolute;z-index:6;display:flex;gap:2px;align-items:center;background:#111;border:1px solid #444;padding:2px 6px;white-space:nowrap}.fo-tip[hidden],.fo-tip [hidden]{display:none}.fo-tip .fo-r{font-size:16px;line-height:1;padding:8px 9px;color:#bbb}.fo-tip .fo-r:hover{color:#fff}.fo-tip svg{width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:1.3;vertical-align:-3px}#fo-e .fo-v{z-index:0}#fo-e .fo-v{overflow:visible}#fo-e .fo-v{clip-path:inset(-14px)}#fo-e .fo-u{scroll-margin-top:100px;margin-bottom:28px}#fo-e .big{max-width:1200px;margin:10px 0}#fo-e .big+.big{max-width:420px}.fo-bar .fo-gr{opacity:.4}.fo-bar .fo-gr.on{opacity:1}.fo-add{display:flex;gap:18px;font-size:13px;margin-top:6px}.fo-add [hidden]{display:none}#fo-e .fo-long{display:block;color:#ff3b30}#fo-e .fo-u>.f{display:block;margin:12px 0;font-size:13px;color:#999}
#fo-e .pics{display:flex;flex-wrap:wrap;gap:6px;max-width:900px}#fo-e .pics button{all:unset;cursor:pointer;box-shadow:0 0 0 1px #333}#fo-e .pics button.on{box-shadow:0 0 0 2px #0097a7}#fo-e .pics img{display:block;height:54px}
#fo-c{position:relative}#fo-cv{max-width:1240px}#fo-lr{font-size:13px;margin:0 0 16px;overflow-wrap:anywhere}#fo-lr p{margin:2px 0}#fo-lr .bad{color:#ff3b30}</style>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Gelasio:ital,wght@0,400;0,700;1,400&family=Noto+Serif+KR:wght@400;700&display=swap">
<script src="cms.php?fjs=1"></script>
<script>addEventListener('DOMContentLoaded',async()=>{
  let L=<?= json_encode($LANG) ?>, cur=null;
  const K=<?= json_encode(csrf()) ?>, W={en:{ft:'Title',fy:'Year',fp:'Place',link:'Link',wait:'Loading…',no:'Not loaded',ing:'Saving…',ok:'Saved',ko:'Not saved',long:'Text too long for the page',own:'Text of the work',undo:'Back to the original',left:'Align left',centre:'Centre',right:'Align right',justify:'Justify',lbio:'Linked to the biography of the site',lwork:'Linked to the work',move:'Move',size:'Size',crop:'Crop (double-click)',grid:'Grid',snap:'Snap to grid',row:'Row',sect:'Section',aside:'Set aside',back:'Back on the page',newb:'Text block',c2:'2 columns',c3:'3 columns',del:'Remove the block',restore:'Removed blocks',title:'Title',info:'Facts',text:'Text',view:'Link line',notes:'Notes',intro:'Cover',about:'Column 1',about2:'Column 2',quote:'Quote'},fr:{ft:'Titre',fy:'Année',fp:'Lieu',link:'Lien',wait:'Chargement…',no:'Pas chargé',ing:'Enregistrement…',ok:'Enregistré',ko:'Pas enregistré',long:'Le texte déborde de la page',own:'Texte de l\'œuvre',undo:'Revenir à l\'original',left:'Aligner à gauche',centre:'Centrer',right:'Aligner à droite',justify:'Justifier',lbio:'Lié à la bio du site',lwork:'Lié à l\'œuvre',move:'Déplacer',size:'Taille',crop:'Recadrer (double-clic)',grid:'Grille',snap:'Aimanter à la grille',aside:'Écarter de la page',back:'Remettre sur la page',row:'Ligne',sect:'Rubrique',newb:'Bloc de texte',c2:'2 colonnes',c3:'3 colonnes',del:'Enlever le bloc',restore:'Blocs enlevés',title:'Titre',info:'Fiche',text:'Texte',view:'Ligne du lien',notes:'Notes',intro:'Couverture',about:'Colonne 1',about2:'Colonne 2',quote:'Citation'}};
  let T=W[L==='fr'?'fr':'en'];
  const $=id=>document.getElementById(id), G=$('fo-g'), E=$('fo-e'), C=$('fo-c'), st=document.getElementById('autos'), enc=encodeURIComponent, mk=(t,c,x)=>{ const e=document.createElement(t); if(c) e.className=c; if(x!==undefined) e.textContent=x; return e; };
  if(!window.Folio){ G.textContent=T.no; return; } G.textContent=T.wait;
  let D; try{ D=await (await fetch('content.php?portfolio=1',{cache:'no-store',credentials:'same-origin'})).json(); if(!D.site.portfolio) throw 0; }catch(e){ G.textContent=T.no; return; }
  const F=D.site.folio= D.site.folio&&!Array.isArray(D.site.folio)? D.site.folio : {}; ['off','add','order','work'].forEach(n=>F[n]=F[n]||[]); ['text','img','box','hide','blocks','cols'].forEach(n=>{ if(!F[n]||Array.isArray(F[n])) F[n]={}; });
  /* never an original: each picture at the size it is shown */
  const sizes={}; Object.values(D.works).forEach(w=>(w.pictures||[]).forEach(p=>sizes[w.dir+p.file.replace(/\.\w+$/,'')]=p));
  let RW=480;
  Folio.res=src=>{ let m; if((m=src.match(/content\/_site\/portfolio\/cut\/([^\/?]+)$/))) return 'cms.php?cut='+enc(m[1])+'&w='+(RW>480?1200:480); if(/^https?:/.test(src)) return src;
    if((m=src.match(/^img\/_t\/(\d+)\/(.+)\.(jpg|png)$/))){ const p=sizes[m[2]]; if(!p) return src; const s=(p.sizes||[]).slice().sort((a,b)=>a-b).find(x=>x>=RW)||+m[1]; return 'img/_t/'+s+'/'+m[2]+'.'+m[3]; }
    if((m=src.match(/^img\/([a-z0-9-]+\/[^\/]+\.(jpe?g|png|webp))$/i))) return 'cms.php?pv='+enc(m[1])+'&w='+(RW>480?960:480); return src; };
  /* a picture on its way: a grey block of its size, filling from the left as the bytes arrive. Once here it is kept, so a page drawn again shows it at once */
  const PIX='data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', got={};
  const pull=src=>got[src]||(got[src]=(o=>{ o.done=(async()=>{ try{ const res=await fetch(src,{credentials:'same-origin'}); if(!res.ok||!res.body) throw 0; const all=+res.headers.get('Content-Length')||0, rd=res.body.getReader(), parts=[]; let n=0;
        for(;;){ const {done,value}=await rd.read(); if(done) break; parts.push(value); n+=value.length; o.at=all?Math.min(1,n/all):1-Math.exp(-n/2e5); o.on.forEach(f=>f(o.at)); }
        o.url=URL.createObjectURL(new Blob(parts,{type:res.headers.get('Content-Type')||'image/jpeg'})); }catch(e){ o.url=src; delete got[src]; } o.on.clear(); return o.url; })(); return o; })({at:0,on:new Set(),url:'',done:null}));
  /* the size asked for follows the size on the screen: the smallest that gives at least 7 pixels out of 10 */
  const fitted=(src,w)=>{ const pick=a=>a.find(x=>x>=.7*w)||a[a.length-1]; let m;
    if((m=src.match(/^(cms\.php\?cut=.*&w=)\d+$/))) return m[1]+pick([480,960,1200]);
    if((m=src.match(/^(cms\.php\?pv=.*&w=)\d+$/))) return m[1]+pick([480,960,1600]);
    if((m=src.match(/^img\/_t\/\d+\/(.+)\.(jpg|png)$/))){ const p=sizes[m[1]]; if(p&&p.sizes?.length) return 'img/_t/'+pick(p.sizes.slice().sort((a,b)=>a-b))+'/'+m[1]+'.'+m[2]; } return src; };
  /* and nothing is asked for before it comes into sight */
  const sight=new IntersectionObserver(list=>list.forEach(x=>{ if(x.isIntersecting){ sight.unobserve(x.target); x.target.go(); } }),{rootMargin:'200px'});
  const load=img=>{ const base=img.dataset.src, at=()=>{ const w=img.getBoundingClientRect().width; return w?fitted(base,w):''; }; img.removeAttribute('data-src'); const o=got[at()]; if(o&&o.url){ img.src=o.url; return; }
    const p=img.parentElement, box=p.classList.contains('pc')?p:img, was=img.style.height; img.dataset.l=1; if(img.dataset.ph) img.style.height=img.dataset.ph+'pt'; else if(img.classList.contains('fw')) img.style.height=(Folio.H-198)+'pt';
    const fill=f=>{ const x=(f*100).toFixed(1)+'%'; box.style.background='linear-gradient(90deg,#bdbdbd '+x+',#e6e6e6 '+x+')'; }; fill(0);
    img.ready=new Promise(ok=>{ img.go=()=>{ const q=pull(at()||base); fill(q.at); q.on.add(fill); q.done.then(url=>{ img.onload=img.onerror=()=>{ img.onload=img.onerror=null; img.style.height=was; box.style.background=''; delete img.dataset.l; ok(); }; img.src=url; }); }; }); sight.observe(img); };
  /* a page in its own shadow, so that the styles of the CMS do not touch it */
  const PW=Folio.W*4/3, PH=Folio.H*4/3;
  const fit=new ResizeObserver(list=>list.forEach(x=>{ const p=x.target.shadowRoot&&x.target.shadowRoot.querySelector('.pg'); if(p) p.style.transform='scale('+x.contentRect.width/PW+')'; }));
  const draw=(host,html,big)=>{ RW=big?1200:480; const r=host.shadowRoot||host.attachShadow({mode:'open'}); r.innerHTML='<style>'+Folio.CSS+'.pg{position:absolute;left:0;top:0;transform-origin:0 0}.pg a{pointer-events:none}img{user-select:none;-webkit-user-drag:none}img[data-l]{display:block}</style><div class="pg">'+html.replace(/<img([^>]*?) src="([^"]*)"/g,'<img$1 src="'+PIX+'" data-src="$2"')+'</div>'; r.querySelector('.pg').style.transform='scale('+(host.clientWidth||230)/PW+')'; fit.observe(host); r.querySelectorAll('img[data-src]').forEach(load); Folio.flow(r); document.fonts.ready.then(()=>{ if(!r.activeElement) Folio.flow(r); }); return r; };
  const long=async r=>{ await Promise.all([...r.querySelectorAll('img')].map(i=>i.ready||i.complete?i.ready:new Promise(ok=>{ i.addEventListener('load',ok); i.addEventListener('error',ok); })));
    const pg=r.querySelector('.pg'); if(!pg) return false; const a=pg.getBoundingClientRect(), s=a.height/PH, P=[...pg.querySelectorAll('.fw')].map(i=>i.getBoundingClientRect());
    const fl=pg.querySelectorAll('.flow'), c=fl.length>1?fl[fl.length-1]:null, Q=pg.querySelector('.qu'); if(c){ const qq=Q&&Q.getBoundingClientRect(), end=c.lastElementChild; if(end&&(end.offsetTop+end.offsetHeight>c.clientHeight+1||qq&&[...c.children].some(p=>[...p.getClientRects()].some(x=>x.bottom>qq.top+2&&x.right>qq.left&&x.left<qq.right)))) return true; }
    return [...pg.querySelectorAll('.bx')].some(b=>{ const q=b.getBoundingClientRect(); return q.bottom>a.bottom+1||!b.classList.contains('own')&&P.some(p=>q.bottom>p.top+7*s&&q.top<p.bottom&&q.right>p.left&&q.left<p.right); }); };
  /* saved by itself */
  let tm=0, q=Promise.resolve(), dirty=false;
  const say=(t,bad)=>{ if(!st) return; st.textContent=t; st.style.color=bad?'#ff3b30':''; st.style.opacity=1; clearTimeout(say.t); if(!bad) say.t=setTimeout(()=>st.style.opacity=0,2200); };
  const send=()=>{ clearTimeout(tm); if(!dirty) return q; dirty=false; const fd=new FormData(); fd.set('k',K); fd.set('a','folio'); fd.set('data',JSON.stringify(F)); say(T.ing);
    return q=q.then(async()=>{ try{ const j=await (await fetch('cms.php',{method:'POST',body:fd,credentials:'same-origin',keepalive:fd.get('data').length<60000})).json(); if(!j.ok) throw j.msg; say(T.ok); }catch(e){ dirty=true; say(typeof e==='string'?e:T.ko,1); } }); };
  const save=()=>{ dirty=true; clearTimeout(tm); tm=setTimeout(send,1200); }; addEventListener('pagehide',send);
  const MOVES=k=>k!=='cover'&&k!=='about'&&k!=='cv';
  /* every page, small */
  let dragged=null;
  const grid=()=>{ const P=Folio.pages(D,L); G.textContent=''; const seen={};
    P.forEach((p,n)=>{ const c=mk('div','fo-p'), v=mk('div','fo-v'), no=mk('small','',String(n+1)), w=mk('div','fo-w'); w.append(v); w.insertAdjacentHTML('beforeend',sign(1)); c.dataset.key=p.key; c.append(w,no); G.append(c); const r=draw(v,p.html); long(r).then(x=>{ if(x){ c.classList.add('long'); no.title=T.long; } });
      c.onclick=()=>open(p.key);
      if(MOVES(p.key)&&!seen[p.key]){ seen[p.key]=1; c.draggable=true;
        c.ondragstart=e=>{ dragged=p.key; c.classList.add('drag'); e.dataTransfer.effectAllowed='move'; e.dataTransfer.setData('text/plain',p.key); }; c.ondragend=()=>{ dragged=null; c.classList.remove('drag'); };
        c.ondragover=e=>{ if(dragged&&dragged!==p.key){ e.preventDefault(); c.classList.add('over'); } }; c.ondragleave=()=>c.classList.remove('over');
        c.ondrop=e=>{ e.preventDefault(); c.classList.remove('over'); if(!dragged||dragged===p.key) return; const keys=Folio.list(D,L).map(x=>x.key), from=keys.indexOf(dragged), to=keys.indexOf(p.key); keys.splice(from,1); keys.splice(to,0,dragged);
          F.order=keys.concat(F.order.filter(k=>!keys.includes(k))); save(); grid(); }; } }); };
  /* one page, large, with its words and its picture */
  const mine=(key)=>((F.text[key]=F.text[key]||{})[L]=F.text[key][L]||{});
  const tidy=()=>{ Object.keys(F.text).forEach(k=>{ Object.keys(F.text[k]).forEach(l=>{ if(!Object.keys(F.text[k][l]).length) delete F.text[k][l]; }); if(!Object.keys(F.text[k]).length) delete F.text[k]; }); };
  /* the site's two signs: − goes back, + goes in */
  const sign=plus=>'<svg viewBox="-1 -1 2 2" aria-hidden="true"><path d="M-1 0H1'+(plus?'M0 -1V1':'')+'"/></svg>';
  /* what is written in a zone of the page, back into the plain text it came from: one line per paragraph, **bold**, *italic*, [word](address) */
  const ser=(el,links)=>{ const out=[]; let cur='', pre=''; const flush=()=>{ out.push(cur.trim()? pre+cur : cur); cur=''; };
    const code=n=>{ const a=(n.style&&n.style.textAlign)||n.getAttribute('align')||''; return a==='center'?'{c}' : a==='right'||a==='end'?'{r}' : a==='justify'?'{j}' : ''; };
    const inner=n=>{ let t=''; n.childNodes.forEach(c=>{ t+=c.nodeType===3? c.data : c.nodeName==='BR'? '' : mark(c,inner(c)); }); return t; };
    const mark=(c,t)=>{ if(!t.trim()) return t; const href=c.getAttribute('href')||''; if(c.nodeName==='A') return links&&/^(https?:|mailto:)/.test(href)? '['+t+']('+href+')' : t;
      if(/^(B|STRONG)$/.test(c.nodeName)) return '**'+t+'**'; if(/^(I|EM)$/.test(c.nodeName)) return '*'+t+'*'; return t; };
    const walk=n=>n.childNodes.forEach(c=>{ if(c.nodeType===3){ cur+=c.data; return; } if(c.nodeName==='BR'){ if(c.nextSibling) flush(); return; }
      if(/^(P|DIV|LI)$/.test(c.nodeName)){ if(cur) flush(); const was=pre; if(c.style.textAlign||c.getAttribute('align')) pre=code(c); walk(c); flush(); pre=was; return; } cur+=mark(c,inner(c)); });
    pre=code(el); walk(el); if(cur) flush();
    return out.join('\n').split('\n').map(x=>x.trim()? x.replace(/\s+$/,'') : '').join('\n').replace(/\n+$/,''); };
  /* every page one under the other, large: it opens on the one clicked and scrolls to those before and after. A page is drawn only as it comes near */
  let near=null, at=null, cropEnd=null;
  const current=()=>{ let best=cur, d=1e9; E.querySelectorAll('.fo-u').forEach(u=>{ const r=u.getBoundingClientRect(), x=Math.abs(r.top+Math.min(r.height,innerHeight)/2-innerHeight/2); if(x<d){ d=x; best=u.dataset.key; } }); return best; };
  const open=key=>{ cur=key; at=null; cropEnd&&cropEnd(); G.hidden=true; E.hidden=false; E.textContent=''; if(near) near.disconnect(); const site=D.site.portfolio;
    const bar=mk('div','fo-bar'), back=mk('button','fo-s'); back.type='button'; back.innerHTML=sign(0); back.onclick=()=>{ cropEnd&&cropEnd(); const k=current(); send(); near.disconnect(); E.hidden=true; G.hidden=false; grid(); const c=G.querySelector('[data-key="'+k+'"]'); if(c) c.scrollIntoView({block:'center'}); }; bar.append(back); E.append(bar);
    const grd=mk('button','fo-r fo-gr'); grd.type='button'; grd.title=T.grid; grd.innerHTML='<svg viewBox="0 0 24 24"><path d="M4 4h16v16H4zM4 9.3h16M4 14.6h16M9.3 4v16M14.6 4v16"/></svg>';
    let shown=true; try{ shown=localStorage.getItem('fogrid')!=='0'; }catch(e){} grd.classList.toggle('on',shown); bar.append(grd);
    grd.onclick=()=>{ shown=!shown; try{ localStorage.setItem('fogrid',shown?'1':'0'); }catch(e){} grd.classList.toggle('on',shown); E.querySelectorAll('.fo-v').forEach(v=>v.shadowRoot?.querySelectorAll('.gd').forEach(g=>g.style.display=shown?'':'none')); };
    /* the magnet: blocks moved and sized stick to the grid, or go anywhere */
    const mag=mk('button','fo-r fo-gr'); mag.type='button'; mag.title=T.snap; mag.innerHTML='<svg viewBox="0 0 24 24"><path d="M5 4h4v8a3 3 0 0 0 6 0V4h4v8a7 7 0 0 1-14 0zM5 8h4M15 8h4"/></svg>';
    let stick=true; try{ stick=localStorage.getItem('fosnap')!=='0'; }catch(e){} mag.classList.toggle('on',stick); bar.append(mag);
    mag.onclick=()=>{ stick=!stick; try{ localStorage.setItem('fosnap',stick?'1':'0'); }catch(e){} mag.classList.toggle('on',stick); };
    const pageOf=k=>site.pages.find(p=>((p.works||[])[0]||'research')===k), work=k=>F.work.includes(k);
    /* what a zone says when nothing was rewritten */
    const dflt=(k,owner,n)=>{ let v; if(k==='cover'||k==='about') v=Folio.frontBase(site.front,L)[n];
      else if(owner===k) v=Folio.base(D,pageOf(k),L,work(k))[n]; else v=Folio.partBase(pageOf(k).parts.find(p=>p.slug===owner),L,D)[n];
      v=String(v||''); return n==='text'? v.split('\n').filter(x=>x.trim()).join('\n') : v; };
    /* the tools float over the block being written */
    const tip=mk('div','fo-tip'); tip.hidden=true; E.append(tip);
    const tool=(html,title,run)=>{ const b=mk('button','fo-r'); b.type='button'; b.innerHTML=html; b.title=title; b.onmousedown=e=>e.preventDefault(); b.onclick=run; tip.append(b); return b; };
    const cmd=(c,v)=>{ document.execCommand('styleWithCSS',false,false); document.execCommand(c,false,v); };
    tool('<b>B</b>','Ctrl+B',()=>cmd('bold')); tool('<i>I</i>','Ctrl+I',()=>cmd('italic'));
    /* on a link: its address is offered to be changed, or emptied to take the link off */
    const addLink=()=>{ const z=at&&at.z; if(!z) return; const sel=z.getRootNode().getSelection?.()||document.getSelection(), n=sel&&sel.anchorNode, a=n&&z.contains(n)?(n.nodeType===1?n:n.parentElement).closest('a'):null;
      const u=prompt(T.link,a?a.getAttribute('href'):'https://'); if(u===null) return; const ok=/^(https?:\/\/|mailto:)[^\s)]+$/.test(u)&&u!=='https://';
      if(!a){ if(ok) cmd('createLink',u); return; } if(ok) a.setAttribute('href',u); else if(!u||u==='https://') a.replaceWith(...a.childNodes); else return; z.oninput(); };
    tool('<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/></svg>',T.link,addLink);
    const lines=d=>'<svg viewBox="0 0 24 24"><path d="'+d+'"/></svg>';
    const als=[['justifyLeft',T.left,'M4 6h16M4 10h10M4 14h16M4 18h10'],['justifyCenter',T.centre,'M4 6h16M7 10h10M4 14h16M7 18h10'],['justifyRight',T.right,'M4 6h16M10 10h10M4 14h16M10 18h10'],['justifyFull',T.justify,'M4 6h16M4 10h16M4 14h16M4 18h10']]
      .map(([c,t,d])=>tool(lines(d),t,()=>{ document.execCommand(c,false,null); if(at&&at.z) at.z.oninput(); }));
    const un=tool('↺',T.undo,()=>{ if(!at) return; delete mine(at[1])[at[2]]; const bk=Folio.boxKey(D,at[0]); if(F.box[bk]&&at.b) delete F.box[bk][at.b]; tidy(); save(); un.hidden=true; tip.hidden=true; units[at[0]](); }); un.hidden=true;
    const place=()=>{ if(!at||!at.z||tip.hidden) return; const a=(at.z.closest('.bx')||at.z).getBoundingClientRect(), o=E.getBoundingClientRect(); tip.style.left=Math.max(0,Math.min(o.width-tip.offsetWidth,a.left-o.left))+'px'; tip.style.top=(a.top-o.top-tip.offsetHeight-10)+'px'; };
    const changed=()=>at&&((F.text[at[1]]||{})[L]?.[at[2]]!==undefined||!!(at.b&&F.box[Folio.boxKey(D,at[0])]?.[at.b]));
    const check=(h,r)=>long(r).then(x=>{ h.querySelector('.fo-long').textContent=x?T.long:''; });
    const scale=v=>v.clientWidth/PW*4/3;   /* screen pixels per point of the page */
    const pt=n=>Math.round(n*7.5)/10;      /* page pixels (96 per inch) back to points */
    /* the grid under the hand: margins of 2 cm, one gutter in the middle, squares that touch */
    const geo=k=>{ const G=Folio.grid(Folio.colsOf(D,k)), xs=[], ys=[]; for(let i=0;i<G.n;i++) for(let c=0;c<G.per;c++) xs.push(G.x(i)+c*G.cw); for(let j=0;j<G.rows;j++) ys.push(G.m+j*G.rh); return Object.assign(G,{xs,ys}); };
    const guides=k=>{ const G=geo(k); let lines='', frame=''; for(let n=0;n<G.n;n++){ const x=G.x(n); for(let i=1;i<G.per;i++) lines+='M'+(x+i*G.cw)+' '+G.m+'V'+(Folio.H-G.m); for(let j=1;j<G.rows;j++) lines+='M'+x+' '+(G.m+j*G.rh)+'h'+G.w; frame+='<rect class="mg" x="'+x+'" y="'+G.m+'" width="'+G.w+'" height="'+(Folio.H-2*G.m)+'"/>'; }
      return '<svg class="gd" style="display:'+(shown?'':'none')+'" viewBox="0 0 '+Folio.W+' '+Folio.H+'"><path d="'+lines+'"/>'+frame+'</svg>'; };
    const snap=(v,a)=>a.reduce((b,x)=>Math.abs(x-v)<Math.abs(b-v)?x:b,a[0]);
    const EDIT='<style>.ed{outline:1px solid transparent;outline-offset:0;min-height:12.7pt;cursor:text}.ed:hover{outline-color:#0097a755}.ed:focus{outline-color:#0097a7}.pg a{pointer-events:auto;cursor:text}'
      +'.gd{position:absolute;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:1}.gd rect,.gd path{fill:none;stroke:#0097a7;stroke-opacity:.22;stroke-width:1px;vector-effect:non-scaling-stroke}.gd .mg{stroke-opacity:.55}'
      +'.h{position:absolute;width:9pt;height:9pt;box-sizing:border-box;background:white;border:1px solid #0097a7;opacity:0;z-index:3;touch-action:none}.bx:hover>.h,.bx:focus-within>.h{opacity:1}.h.mv{right:-11pt;top:-11pt;cursor:move;border-radius:50%}.h.pic[hidden]{display:none}.h.pic{opacity:1;width:14pt;height:14pt;z-index:4}.h.pic.mv,.h.pic.sz{right:auto;bottom:auto;top:0}.h.sz{right:-11pt;bottom:-11pt;cursor:nwse-resize}.h.rm{left:-11pt;bottom:-11pt;border-radius:50%;width:11pt;height:11pt;font:10pt/9pt sans-serif;text-align:center;color:black;cursor:pointer}.own{background:#fffc}.own>.ed:empty{outline:1px dashed #0097a7;height:100%}.cb{position:absolute;z-index:4;width:20pt;height:20pt;padding:0;box-sizing:border-box;display:flex;align-items:center;justify-content:center;border:1px solid #0097a7;border-radius:50%;background:white;cursor:pointer;line-height:0}.cb[hidden]{display:none}.cb svg{flex:none;width:12pt;height:12pt;fill:none;stroke:black;stroke-width:1.5}'
      +'.flow[data-next]:empty{outline:1px dashed #0097a755}.ln{position:absolute;font:11pt/12.7pt sans-serif;color:#0097a7;text-decoration:none!important;pointer-events:auto!important;cursor:pointer!important;z-index:3}.pc,img.fw,img.bleed{cursor:pointer}'
      +'.cr{position:absolute;z-index:6;touch-action:none}.cr img{position:absolute;max-width:none}.cr .dim{opacity:.3;cursor:grab}.cr .in{position:absolute;overflow:hidden;cursor:grab}.cr .fr{position:absolute;pointer-events:none;outline:1px solid #0097a7}'
      +'.cr i{position:absolute;width:11pt;height:11pt;box-sizing:border-box;touch-action:none}.cr i.c{border:0 solid black;filter:drop-shadow(0 0 1px white)}.cr .re{position:absolute;width:18pt;height:18pt;padding:0;border:1px solid #0097a7;border-radius:50%;background:white;color:black;font:12pt/1 sans-serif;cursor:pointer;z-index:2}.cr i.z{background:#0097a7;border:1px solid white;border-radius:50%}</style>';
    /* a block is moved and sized along the grid */
    const own=(vk,id)=>(F.blocks[vk]||[]).find(b=>b.id===id);
    const handles=(k,h,r,vk)=>r.querySelectorAll('.bx[data-b]').forEach(b=>{ const name=b.dataset.b;
      const x=mk('div','h rm','×'); x.title=T.del; if(k!=='cv') b.append(x); x.onpointerdown=e=>{ e.preventDefault(); e.stopPropagation(); };
      x.onclick=e=>{ e.stopPropagation(); if(own(vk,name)){ F.blocks[vk]=F.blocks[vk].filter(q=>q.id!==name); if(!F.blocks[vk].length) delete F.blocks[vk]; } else { F.hide[k]=(F.hide[k]||[]).concat(name); const bk=Folio.boxKey(D,k); if(F.box[bk]) delete F.box[bk][name]; } tip.hidden=true; save(); units[k](); };
      const G=geo(k); ['mv','sz'].forEach(kind=>{ const d=mk('div','h '+kind); d.title=kind==='mv'?T.move:T.size; b.append(d);
        d.onpointerdown=e=>{ e.preventDefault(); e.stopPropagation(); d.setPointerCapture(e.pointerId); const s=scale(h.firstChild), x0=pt(b.offsetLeft), y0=pt(b.offsetTop), w0=pt(b.offsetWidth), h0=pt(b.offsetHeight), fx=e.clientX, fy=e.clientY, col=b.querySelector('.flow'); let box=null;
          d.onpointermove=ev=>{ const dx=(ev.clientX-fx)/s, dy=(ev.clientY-fy)/s; if(!box&&Math.abs(dx)+Math.abs(dy)<3) return; let x=x0, y=y0, w=w0, hh=h0;
            if(!stick){ if(kind==='mv'){ x=x0+dx; y=y0+dy; } else { w=Math.max(20,w0+dx); hh=Math.max(13,h0+dy); } }
            else if(kind==='mv'){ x=snap(x0+dx,G.xs); y=snap(y0+dy,G.ys); } else { w=Math.max(G.cw,snap(x0+w0+dx,G.xs.map(v=>v+G.cw))-x0); hh=Math.max(G.rh,snap(y0+h0+dy,G.ys.map(v=>v+G.rh))-y0); }
            box=[x,y,w,hh].map(v=>Math.round(v*10)/10); Object.assign(b.style,{left:box[0]+'pt',top:box[1]+'pt',width:box[2]+'pt',height:box[3]+'pt'}); if(col) col.style.height=box[3]+'pt'; };
          d.onpointerup=d.onpointercancel=()=>{ d.onpointermove=d.onpointerup=d.onpointercancel=null; if(!box) return; const q=own(vk,name); if(q) q.box=box; else { const bk=Folio.boxKey(D,k); (F.box[bk]=F.box[bk]||{})[name]=box; } save(); if(col||k==='cv') units[k](); else check(h,r); }; }; }); });
    /* ↗ : words that are not written here, they come from the work or from the site; a click goes there */
    const mark=(bx,top,left,to,title,w)=>{ const a=mk('a','ln','↗'); a.href=to; a.title=title; a.style.top=top+'px'; a.style.left=left; if(w) a.dataset.of=w; a.onclick=e=>{ e.stopPropagation(); e.preventDefault(); send().then(()=>location.href=a.href); }; bx.append(a); };
    const linked=(k,r)=>{ r.querySelectorAll('.toc[data-w]').forEach(p=>{ const bx=p.closest('.bx'), w=p.dataset.w; if(!bx.querySelector(':scope>.ln[data-of="'+w+'"]')) mark(bx,p.offsetTop,'-13pt','cms.php?w='+enc(w)+'#f-TITLE',T.lwork,w); });
      r.querySelectorAll('.ed').forEach(z=>{ const [owner,n]=z.dataset.f.split('|'), bx=z.closest('.bx'); if((F.text[owner]||{})[L]?.[n]!==undefined||!bx||(owner!==k&&owner!=='about')) return;
      const src=Folio.from(D,owner==='about'?null:pageOf(k),L,work(k),n); if(!src||bx.querySelector(':scope>.ln[data-of="'+n+'"]')||(z.hasAttribute('data-next')&&!z.textContent)) return; mark(bx,z.offsetTop,'-13pt',src==='bio'?'cms.php?settings#about':'cms.php?w='+enc(k)+'#f-'+(n==='title'?'TITLE':'TEXT'),src==='bio'?T.lbio:T.lwork,n); }); };
    const wire=(k,h,r)=>{ r.querySelectorAll('.ed').forEach(z=>{ const id=z.dataset.f.split('|'), single=id[1]==='title'||id[1]==='view';
      z.contentEditable='true'; z.spellcheck=false; z.lang=L==='kr'?'ko':L;
      z.onfocus=()=>{ at=[k,...id]; at.z=z; at.b=z.closest('.bx')?.dataset.b; un.hidden=!changed(); tip.hidden=false; place(); };
      z.onblur=()=>setTimeout(()=>{ const now=z.getRootNode().activeElement; if(at&&at.z===z&&now!==z) tip.hidden=true; if(z.classList.contains('flow')&&z.dataset.typed&&!now?.classList.contains('flow')){ delete z.dataset.typed; units[k](); } },150);
      z.onpaste=e=>{ e.preventDefault(); const t=e.clipboardData.getData('text/plain'); document.execCommand('insertText',false,single? t.replace(/\s+/g,' ') : t); };
      z.onkeydown=e=>{ if(single&&e.key==='Enter') e.preventDefault();
        /* bold, italic, link: taken back from the browser while writing (Firefox would open its bookmarks or the page information) */
        const c=e.key.toLowerCase(); if((e.ctrlKey||e.metaKey)&&!e.altKey&&!e.shiftKey&&(c==='b'||c==='i'||c==='k'||c==='u')){ e.preventDefault(); e.stopPropagation(); if(c==='b') cmd('bold'); else if(c==='i') cmd('italic'); else if(c==='k') addLink(); } };
      z.oninput=()=>{ const Z=[...r.querySelectorAll('.ed[data-f="'+z.dataset.f+'"]')]; if(z.classList.contains('flow')) Z.forEach(x=>x.dataset.typed=1);
        /* a paragraph cut between the two linked blocks is one paragraph again */
        let v=Z.map((x,i)=>{ const t=ser(x,id[1]!=='title'); return i&&x.firstElementChild?.classList.contains('cont')&&t? '\u0001'+t.replace(/^\{[crj]\}/,'') : t; }).filter((x,i,a)=>x||a.length===1).join('\n').replace(/\n\u0001/g,' ').replace(/\u0001/g,'');
        if(id[1]==='text'||id[1]==='about') v=v.split('\n').filter(x=>x.trim()).join('\n');
        if(id[1][0]==='@'){ const q=own(id[0],id[1].slice(1)); if(q){ q.text=Object.assign({},q.text); if(v) q.text[L]=v; else delete q.text[L]; save(); } place(); return; }
        const m=mine(id[0]); if(v===dflt(k,...id)) delete m[id[1]]; else { m[id[1]]=v; z.closest('.bx')?.querySelector(':scope>.ln[data-of="'+id[1]+'"]')?.remove(); } linked(k,r); tidy(); save(); un.hidden=!changed(); check(h,r); place(); }; });
      r.addEventListener('click',e=>{ const a=e.target.closest('a'); if(a&&!a.classList.contains('ln')) e.preventDefault(); });
      /* a picture is moved and sized like a block; what it shows is kept */
      r.querySelectorAll('.pc,img.fw').forEach(el=>{ const pg=r.querySelector('.pg');
        const hs=['mv','sz'].map(kind=>{ const d=mk('div','h pic '+kind); d.title=kind==='mv'?T.move:T.size; pg.append(d);
          d.onpointerdown=e=>{ if(el.tagName==='IMG'&&el.dataset.l) return; e.preventDefault(); e.stopPropagation(); d.setPointerCapture(e.pointerId); const s=scale(h.firstChild), x0=pt(el.offsetLeft), y0=pt(el.offsetTop), w0=pt(el.offsetWidth), h0=pt(el.offsetHeight), fx=e.clientX, fy=e.clientY, G=geo(k); let box=null;
            d.onpointermove=ev=>{ const dx=(ev.clientX-fx)/s, dy=(ev.clientY-fy)/s; if(!box&&Math.abs(dx)+Math.abs(dy)<3) return; let x=x0, y=y0, w=w0, hh=h0;
              if(kind==='mv'){ x=x0+dx; y=y0+dy; if(stick){ x=snap(x,G.xs.concat(0)); y=snap(y,G.ys.concat(0)); } } else { w=Math.max(30,w0+dx); hh=Math.max(20,h0+dy); if(stick){ w=Math.max(G.cw,snap(x0+w,G.xs.map(v=>v+G.cw).concat(Folio.W))-x0); hh=Math.max(G.rh,snap(y0+hh,G.ys.map(v=>v+G.rh).concat(Folio.H))-y0); } }
              box=[x,y,w,hh].map(v=>Math.round(v*10)/10); if(el.tagName!=='IMG') Object.assign(el.style,{left:box[0]+'pt',top:box[1]+'pt',width:box[2]+'pt',height:box[3]+'pt'}); else Object.assign(el.style,{left:box[0]+'pt',top:box[1]+'pt',bottom:'auto',width:box[2]+'pt',height:box[3]+'pt',objectFit:'cover'}); place_(); };
            d.onpointerup=d.onpointercancel=()=>{ d.onpointermove=d.onpointerup=d.onpointercancel=null; if(!box) return; F.img[el.dataset.i]=Object.assign({},F.img[el.dataset.i],{box}); save(); units[k](); }; }; return d; });
        const place_=()=>{ const cb=el.cb, x=pt(el.offsetLeft), y=pt(el.offsetTop), R=Math.min(Folio.W,x+pt(el.offsetWidth)), B=Math.min(Folio.H,y+pt(el.offsetHeight)), at_=(n,l,t)=>{ n.style.left=l+'pt'; n.style.top=t+'pt'; };
          at_(hs[1],R-20,B-20); at_(hs[0],R-50,Math.max(0,y)+8); if(cb) at_(cb,R-26,Math.max(0,y)+6); };
        el.place_=place_; });
      r.querySelectorAll('.pc,img.fw,img.bleed').forEach(el=>{ el.title=T.crop; el.ondblclick=e=>{ e.preventDefault(); crop(k,h,r,el); };
        const b=mk('button','cb'); b.type='button'; b.title=T.crop; b.innerHTML='<svg viewBox="0 0 24 24"><path d="M7 2v15h15M2 7h15v15"/></svg>'; b.onclick=()=>crop(k,h,r,el);
        const put=()=>{ b.style.left='calc('+Math.max(0,Math.min(Folio.W*4/3-28,el.offsetLeft+el.offsetWidth-28))+'px - 4pt)'; b.style.top=(Math.max(0,el.offsetTop)+8)+'px'; el.cb=b; if(!b.isConnected) r.querySelector('.pg').append(b); if(el.place_) el.place_(); };
        const img=el.tagName==='IMG'?el:el.querySelector('img'); if(img.complete&&img.naturalWidth) put(); else img.addEventListener('load',put); }); };
    /* cropping, as in Google Slides: the whole picture shows, dimmed; its frame is pulled by the black corners and sides, the picture slides behind it, the round handle sizes it */
    const crop=(k,h,r,el)=>{ cropEnd&&cropEnd(); tip.hidden=true; const pg=r.querySelector('.pg'), img=el.tagName==='IMG'?el:el.querySelector('img'), key=el.dataset.i; if(!img||img.dataset.l||!img.naturalWidth) return;
      const PX=Folio.W, PY=Folio.H, ar=img.naturalWidth/img.naturalHeight, set=Object.assign({},F.img[key]);
      let f={x:pt(el.offsetLeft),y:pt(el.offsetTop),w:pt(el.offsetWidth),h:pt(el.offsetHeight)}, R;
      if(el.matches('img.fw')){ R={...f}; const x=Math.max(0,f.x), y=Math.max(0,f.y); f={x,y,w:Math.min(PX,f.x+f.w)-x,h:Math.min(PY,f.y+f.h)-y}; }
      else { const z=set.z||1, px=(set.px??50)/100, py=(set.py??50)/100, w=Math.max(f.w,f.h*ar)*z; R={w,h:w/ar}; R.x=f.x+px*(f.w-R.w); R.y=f.y+py*(f.h-R.h); }
      const ov=mk('div','cr'), dim=mk('img','dim'), inn=mk('div','in'), lit=mk('img'), fr=mk('div','fr'); dim.src=lit.src=img.currentSrc||img.src; inn.append(lit); ov.append(dim,inn,fr); pg.append(ov); el.style.visibility='hidden'; const cbs=[...pg.querySelectorAll('.cb,.h.pic')]; cbs.forEach(b=>b.hidden=true); let moved=false;
      const box=(e,x,y,w,h)=>Object.assign(e.style,{left:x+'pt',top:y+'pt',width:w+'pt',height:h+'pt'});
      const zz=mk('i','z'), H=[['nw',0,0],['n',.5,0],['ne',1,0],['e',1,.5],['se',1,1],['s',.5,1],['sw',0,1],['w',0,.5]].map(([n,a,b])=>{ const i=mk('i','c'); i.style.borderWidth=[b===0?3:0,a===1?3:0,b===1?3:0,a===0?3:0].map(v=>v+'pt').join(' '); i.style.cursor=n+'-resize'; ov.append(i); return [i,n,a,b]; }); ov.append(zz);
      const re=mk('button','re','↺'); re.type='button';
      const show=()=>{ box(dim,R.x,R.y,R.w,R.h); box(inn,f.x,f.y,f.w,f.h); box(lit,R.x-f.x,R.y-f.y,R.w,R.h); box(fr,f.x,f.y,f.w,f.h); H.forEach(([i,n,a,b])=>{ i.style.left='calc('+(f.x+a*f.w)+'pt - '+a*11+'pt)'; i.style.top='calc('+(f.y+b*f.h)+'pt - '+b*11+'pt)'; }); zz.style.left=(Math.max(12,Math.min(PX-12,R.x+R.w))-5.5)+'pt'; zz.style.top=(Math.max(12,Math.min(PY-12,R.y+R.h))-5.5)+'pt'; re.style.left=(f.x+f.w-28)+'pt'; re.style.top=(f.y+10)+'pt'; };
      const clamp=(v,a,b)=>Math.max(a,Math.min(b,v));
      const drag=(node,run)=>node.onpointerdown=e=>{ e.preventDefault(); e.stopPropagation(); node.setPointerCapture(e.pointerId); const s=scale(h.firstChild), f0={...f}, R0={...R}, fx=e.clientX, fy=e.clientY;
        node.onpointermove=ev=>{ moved=true; run((ev.clientX-fx)/s,(ev.clientY-fy)/s,f0,R0); show(); }; node.onpointerup=node.onpointercancel=()=>{ node.onpointermove=node.onpointerup=node.onpointercancel=null; }; };
      const slide=(dx,dy,f0,R0)=>{ R.x=clamp(R0.x+dx,f.x+f.w-R.w,f.x); R.y=clamp(R0.y+dy,f.y+f.h-R.h,f.y); };
      drag(dim,slide); drag(inn,slide);
      H.forEach(([i,n])=>drag(i,(dx,dy,f0,R0)=>{ const lo=0, to=0, hi=PX, bo=PY; let x1=f0.x, y1=f0.y, x2=f0.x+f0.w, y2=f0.y+f0.h;
        if(n.includes('w')) x1=clamp(x1+dx,lo,x2-20); if(n.includes('e')) x2=clamp(x2+dx,x1+20,hi); if(n.includes('n')) y1=clamp(y1+dy,to,y2-20); if(n.includes('s')) y2=clamp(y2+dy,y1+20,bo); f={x:x1,y:y1,w:x2-x1,h:y2-y1};
        /* a frame larger than the picture: the picture is enlarged to fill it */
        const g=Math.max(1,f.w/R0.w,f.h/R0.h), w=R0.w*g, hh=R0.h*g; R={w,h:hh,x:clamp(R0.x-(w-R0.w)/2,f.x+f.w-w,f.x),y:clamp(R0.y-(hh-R0.h)/2,f.y+f.h-hh,f.y)}; }));
      drag(zz,(dx,dy,f0,R0)=>{ const min=Math.max((f.x+f.w-R0.x)/R0.w,(f.y+f.h-R0.y)/R0.h), k2=clamp((R0.w+dx)/R0.w,min,4000/R0.w); R={x:R0.x,y:R0.y,w:R0.w*k2,h:R0.h*k2}; });
      /* back to the framing of the deck */
      re.title=T.undo; ov.append(re); re.onpointerdown=e=>e.stopPropagation(); re.onclick=()=>{ done(false); if(set.src) F.img[key]={src:set.src}; else delete F.img[key]; save(); units[k](); };
      show();
      const done=keep=>{ cropEnd=null; removeEventListener('pointerdown',out,true); removeEventListener('keydown',keyd,true); ov.remove(); el.style.visibility=''; cbs.forEach(b=>b.hidden=false); if(!keep||!moved) return;
        const o={}; if(set.src) o.src=set.src; const base=Math.max(f.w,f.h*ar), rn=n=>Math.round(n*10)/10; o.box=[f.x,f.y,f.w,f.h].map(rn); o.z=Math.round(R.w/base*1000)/1000; if(o.z<=1) delete o.z;
        const at_=(a,b)=>Math.abs(b)<.05?50:Math.round(clamp(a/b,0,1)*1000)/10; o.px=at_(f.x-R.x,R.w-f.w); o.py=at_(f.y-R.y,R.h-f.h); F.img[key]=o; save(); units[k](); };
      const out=e=>{ if(!e.composedPath().includes(ov)) done(true); }, keyd=e=>{ if(e.key==='Enter'||e.key==='Escape'){ e.preventDefault(); e.stopPropagation(); done(e.key==='Enter'); } };
      addEventListener('pointerdown',out,true); addEventListener('keydown',keyd,true); cropEnd=()=>done(true); };
    /* one page of the list (with its second, full-picture page when it has one), and what goes with it under it */
    const units={}, drawn=new Set();
    near=new IntersectionObserver(list=>list.forEach(x=>{ if(x.isIntersecting){ const k=x.target.dataset.key; near.unobserve(x.target); if(!drawn.has(k)){ drawn.add(k); units[k](); } } }),{rootMargin:'900px 0px'});
    const all=Folio.pages(D,L);
    [...new Set(all.map(p=>p.key))].forEach(k=>{ const u=mk('div','fo-u'), views=mk('div'), pg=pageOf(k); u.dataset.key=k; u.append(views); E.append(u);
      all.filter(p=>p.key===k).forEach((p,i)=>{ const h=mk('div','big'), v=mk('div','fo-v'); v.setAttribute('contenteditable','false'); h.append(v,mk('small','fo-long')); views.append(h); if(k==='cv') return;
        const row=mk('div','fo-add'), add=mk('button','fo-r','+ '+T.newb), res=mk('button','fo-r','↺ '+T.restore); add.type=res.type='button'; row.append(add); if(!i){ row.append(res); res.hidden=!(F.hide[k]||[]).length; h.res=res;
          /* two or three columns, page by page (a triptych has its three) */
          const pg=pageOf(k); if(k==='about'||(pg&&!(pg.parts&&pg.parts.length))){ const word=()=>Folio.colsOf(D,k)===3?T.c2:T.c3, col=mk('button','fo-r',word()); col.type='button'; row.append(col); col.onclick=()=>{ if(F.cols[k]) delete F.cols[k]; else F.cols[k]=3; col.textContent=word(); tip.hidden=true; save(); units[k](); }; } } h.append(row);
        add.onclick=()=>{ const id='x'+Date.now().toString(36), G=geo(k), box=[G.x(1),G.ys[G.rows-2],G.w,2*G.rh].map(n=>Math.round(n*10)/10); (F.blocks[p.vk]=F.blocks[p.vk]||[]).push({id,box,text:{}}); save(); units[k](); h.firstChild.shadowRoot.querySelector('.ed[data-f="'+p.vk+'|@'+id+'"]')?.focus(); };
        res.onclick=()=>{ delete F.hide[k]; save(); units[k](); }; });
      const show=()=>{ const P=Folio.pages(D,L).filter(p=>p.key===k); P.forEach((p,i)=>{ const h=views.children[i]; if(!h) return; const r=draw(h.firstChild,EDIT+(k==='cv'?CVE:'')+p.html+guides(k),true); if(k==='cv'){ cvWire(r,()=>units.cv(),E); Folio.flow(r); handles(k,h,r,p.vk); return; } wire(k,h,r); handles(k,h,r,p.vk); if(h.res) h.res.hidden=!(F.hide[k]||[]).length; linked(k,r); check(h,r); }); };
      units[k]=show;
      if(pg&&!(pg.parts&&pg.parts.length)){
        if(pg.works&&Object.keys(pg.text||{}).length&&(D.works[pg.works[0]]||{})['text-'+L]){ const lab=mk('label','f'), c=mk('input'); c.type='checkbox'; c.checked=work(k); lab.append(c,' '+T.own); u.append(lab);
          c.onchange=()=>{ F.work=F.work.filter(x=>x!==k); if(c.checked) F.work.push(k); delete mine(k).text; tidy(); save(); show(); }; }
        /* the picture: the one of the deck, or another of the work */
        const w=pg.works&&D.works[pg.works[0]]; if(w&&(w.pictures||[]).length){ const strip=mk('div','pics'); u.append(strip);
          const mark=()=>strip.querySelectorAll('button').forEach(b=>b.classList.toggle('on',b.dataset.src===(F.img[k]?.src||'')));
          /* another picture takes the same frame */
          const pick=(src,thumb)=>{ const b=mk('button'); b.type='button'; b.dataset.src=src; const i=mk('img'); i.loading='lazy'; i.alt=''; i.src=thumb; b.append(i); strip.append(b); b.onclick=()=>{ const s=F.img[k]||{}, o={}; if(src) o.src=src; if(s.box) o.box=s.box; if(o.src||o.box) F.img[k]=o; else delete F.img[k]; mark(); save(); show(); }; };
          const first=(pg.cut||[]).find(c=>!c.alone)||pg.img; if(first){ RW=480; pick('',Folio.res(first.src)); }
          w.pictures.forEach(p=>{ const s=(p.sizes||[]).slice().sort((a,b)=>a-b); if(!s.length) return; const stem=w.dir+p.file.replace(/\.\w+$/,''), ext=p.a?'.png':'.jpg'; pick('img/_t/'+(s.includes(2400)?2400:s[s.length-1])+'/'+stem+ext,'img/_t/'+s[0]+'/'+stem+ext); });
          mark(); } } });
    E.querySelectorAll('.fo-u').forEach(u=>near.observe(u));
    const first=E.querySelector('.fo-u[data-key="'+key+'"]'); if(first) first.scrollIntoView({block:'start'}); };
  const tab=v=>{ document.querySelectorAll('.fo-t button[data-v]').forEach(b=>b.classList.toggle('on',b.dataset.v===v)); if(!E.hidden) send(); E.hidden=true; G.hidden=v!=='p'; C.hidden=v!=='cv';
    if(v==='p') grid(); else cvDraw(); };
  /* the CV, written on its own sheets */
  const cvModel=()=>D.site['cv-'+L]||(D.site['cv-'+L]={intro:'',parts:[]});
  let ct=0, cdirty=null;
  const cvSend=()=>{ clearTimeout(ct); if(!cdirty) return q; const l=cdirty; cdirty=null; const fd=new FormData(); fd.set('k',K); fd.set('a','cv'); fd.set('l',l); fd.set('data',JSON.stringify(Folio.cvPack(D,l,D.site['cv-'+l]))); say(T.ing);
    return q=q.then(async()=>{ try{ const j=await (await fetch('cms.php',{method:'POST',body:fd,credentials:'same-origin'})).json(); if(!j.ok) throw j.msg; say(T.ok); }catch(e){ cdirty=l; say(typeof e==='string'?e:T.ko,1); } }); };
  const cvSave=()=>{ cdirty=L; clearTimeout(ct); ct=setTimeout(cvSend,1500); }; addEventListener('pagehide',cvSend);
  /* the CV cells wherever they are shown (its own tab, or its page in the portfolio): written in place, set aside, brought back */
  const CVE='<style>[data-c]{outline:1px solid transparent;cursor:text;min-height:13pt}[data-c]:hover{outline-color:#0097a755}[data-c]:focus{outline-color:#0097a7}.cva a,.cvl a{pointer-events:auto;cursor:text}'
    +'.cvr{position:relative}.cvr>.ln{position:absolute;top:0;text-decoration:none;color:#00f;font:8pt/11.4pt sans-serif;cursor:pointer}.cvr>.c1{left:121pt}.cvr>.c0,.cvr>.c2{opacity:0}.cvr>.c0{left:80pt}.cvr>.c2{left:291pt}.cvr:hover>.ln{opacity:1}.cvl .cvr>.ln{top:0}.cvl .cvr>.c1{left:97pt}.cvl .cvr>.c0{left:53pt}.cvl .cvr>.c2{left:247pt}.cvl .add{padding-left:62pt}'
    +'.x{position:absolute;right:-18pt;top:0;opacity:0;border:0;background:none;cursor:pointer;font:11pt/12pt sans-serif;color:#000}.cvr:hover>.x{opacity:.7}.add{display:block;border:0;background:none;padding:3pt 0 0 92pt;cursor:pointer;font:9pt sans-serif;color:#0097a7;opacity:0;height:0;position:relative;z-index:2}.cvp:hover>.add{opacity:1}</style>';
  const cvTip=host=>{ let tip=host.querySelector(':scope>.fo-tip.cvt'); if(tip) return tip; tip=mk('div','fo-tip cvt'); tip.hidden=true; host.append(tip);
    const cmd=(c,v)=>{ document.execCommand('styleWithCSS',false,false); document.execCommand(c,false,v); };
    const sel=()=>{ const z=tip.z; return z&&(z.getRootNode().getSelection?.()||document.getSelection()); };
    const link=()=>{ const s=sel(), n=s&&s.anchorNode, z=tip.z; if(!z||!n||!z.contains(n)) return z&&z.querySelector('a'); return (n.nodeType===1?n:n.parentElement).closest('a'); };
    const run=fn=>{ const z=tip.z; if(!z) return; z.dataset.rich=1; fn(z); z.oninput(); tip.sync(); };
    const btn=(html,title,f)=>{ const b=mk('button','fo-r'); b.type='button'; b.innerHTML=html; b.title=title; b.onmousedown=e=>e.preventDefault(); b.onclick=f; tip.append(b); return b; };
    tip.fmt=c=>run(()=>cmd(c));
    tip.link=()=>run(z=>{ const a=link(), u=prompt(T.link,a?a.getAttribute('href'):'https://'); if(u===null) return; const ok=/^(https?:\/\/|mailto:)[^\s)]+$/.test(u)&&u!=='https://';
      if(a){ if(ok) a.setAttribute('href',u); else if(!u||u==='https://') a.replaceWith(...a.childNodes); return; } if(!ok) return; const s=sel(); if(s.isCollapsed) s.selectAllChildren(z); cmd('createLink',u); });
    btn('<b>B</b>','Ctrl+B',()=>tip.fmt('bold')); btn('<i>I</i>','Ctrl+I',()=>tip.fmt('italic'));
    btn('<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/></svg>',T.link,()=>tip.link());
    const go=btn('↗',T.link,()=>{ const a=link(); if(a) window.open(a.href,'_blank','noopener'); });
    tip.sync=()=>{ const a=link(); go.hidden=!a; go.title=a?a.getAttribute('href'):''; };
    tip.show=z=>{ tip.z=z; tip.hidden=false; tip.sync(); const a=z.getBoundingClientRect(), o=host.getBoundingClientRect(); tip.style.left=Math.max(0,Math.min(o.width-tip.offsetWidth,a.left-o.left))+'px'; tip.style.top=(a.top-o.top-tip.offsetHeight-6)+'px'; };
    return tip; };
  const cvWire=(r,redraw,host)=>{ const M=cvModel(), tip=cvTip(host); tip.hidden=true;
    const again=()=>{ cvSave(); redraw(); };
    r.querySelectorAll('.cvp').forEach(sec=>{ const i=+sec.dataset.p, p=M.parts[i];
      sec.querySelectorAll('.cvr').forEach(row=>{ const j=+row.dataset.r, off=row.classList.contains('off'); row.dataset.p=i;
        /* ↗ : before each cell that comes from a work, the way to its field. Writing here changes the CV only, never the work */
        const tie=()=>{ row.querySelectorAll(':scope>.ln').forEach(a=>a.remove()); const k=!off&&Folio.cvWork(D,L,p.rows[j]||[]); if(!k) return;
          [[1,'TITLE',T.ft],[k.year&&0,'YEAR',T.fy],[k.place&&2,'PLACE',T.fp]].forEach(([c,h,n])=>{ if(c===false) return; const a=mk('a','ln c'+c,'↗'); a.href='cms.php?w='+enc(k.slug)+'#f-'+h; a.title=n; a.onclick=e=>{ e.stopPropagation(); e.preventDefault(); cvSend().then(()=>location.href=a.href); }; row.append(a); }); };
        tie(); row.addEventListener('input',tie);
        const button=(cls,sign,title,f)=>{ const x=mk('button','x '+cls,sign); x.title=title; x.type='button'; x.onclick=f; row.append(x); };
        if(off){ button('back','←',T.back,()=>{ const q=p.rows[j]; q[0]=q[0].replace(/^~\s*/,''); again(); });
          button('del','×',T.del,()=>{ p.rows.splice(j,1); if(!p.rows.length) M.parts.splice(i,1); again(); }); }
        else button('aside','→',T.aside,()=>{ while(p.rows.length<=j) p.rows.push(['','','']); const q=p.rows[j]; if(!q.join('').trim()){ p.rows.splice(j,1); if(!p.rows.length) M.parts.splice(i,1); return again(); }
          /* the year it showed stays with the rows under it */
          const next=p.rows.slice(j+1).find(x=>!/^~/.test(x[0]||'')); if(q[0]&&next&&!next[0]) next[0]=q[0]; q[0]='~'+(q[0]||''); again(); }); });
      if(sec.classList.contains('none')) return;
      const add=mk('button','add','+ '+T.row); add.type='button'; add.onclick=()=>{ p.rows.push(['','','']); again(); }; sec.append(add); });
    const last=[...r.querySelectorAll('.cvp:not(.none)')].pop(); if(last){ const ns=mk('button','add','+ '+T.sect); ns.type='button'; ns.onclick=()=>{ M.parts.push({title:T.sect,rows:[['','','']]}); again(); }; last.append(ns); }
    r.querySelectorAll('[data-c]').forEach(z=>{ const c=z.dataset.c, row=z.closest('.cvr'); if(c==='t'&&!z.textContent) return;
      const fmt=c==='1'||c==='2', sec=()=>M.parts[+(row||z.closest('.cvp')).dataset.p];
      if(c==='1'&&/\]\(|\*/.test((sec().rows[+row.dataset.r]||[])[1]||'')) z.dataset.rich=1;
      z.contentEditable='true'; z.spellcheck=false;
      z.onfocus=()=>{ if(fmt) tip.show(z); else tip.hidden=true; }; z.onmouseup=z.onkeyup=()=>{ if(fmt) tip.sync(); };
      z.onblur=()=>setTimeout(()=>{ if(tip.z===z&&z.getRootNode().activeElement!==z) tip.hidden=true; },200);
      z.onkeydown=e=>{ if(e.key==='Enter'){ e.preventDefault(); z.blur(); return; } const k=e.key.toLowerCase(); if((e.ctrlKey||e.metaKey)&&!e.altKey&&['b','i','k','u'].includes(k)){ e.preventDefault(); e.stopPropagation(); if(!fmt) return;
          if(k==='b') tip.fmt('bold'); else if(k==='i') tip.fmt('italic'); else if(k==='k') tip.link(); } };
      z.onpaste=e=>{ e.preventDefault(); document.execCommand('insertText',false,e.clipboardData.getData('text/plain').replace(/\s+/g,' ')); };
      z.oninput=()=>{ /* a title stays plain words (the page sets it in italics and links it) until it is given its own style or link */
        let v=(c==='2'||(c==='1'&&z.dataset.rich)? ser(z,true) : z.textContent).replace(/\n/g,' ');
        if(c==='name'||c==='intro'){ const n=r.querySelector('[data-c="name"]'), i=r.querySelector('[data-c="intro"]'); if(!n||!i) return; M.intro=n.textContent.trim()+(i.textContent.trim()?'. '+i.textContent.trim().replace(/(\S)@(\S)/g,'$1 (at) $2'):''); }
        else { const p=sec(); if(c==='t') p.title=v; else { const j=+row.dataset.r; while(p.rows.length<=j) p.rows.push(['','','']); if(c==='0'&&row.classList.contains('off')) v='~'+v; p.rows[j][+c]=v; } }
        cvSave(); }; });
    r.addEventListener('click',e=>{ const a=e.target.closest('a'); if(a&&!a.classList.contains('ln')) e.preventDefault(); }); };
  /* its own tab: the A4 sheet, and on its right what is set aside, struck through, each at the height of its section */
  const cvDraw=()=>{ const h=$('fo-cv'), r=h.shadowRoot||h.attachShadow({mode:'open'}), W=595.28*4/3, AW=470;
    r.innerHTML='<style>'+Folio.CSS+'.cva{position:relative;width:595.28pt}.cva .sheet{margin-bottom:18px;box-shadow:0 0 0 1px #8884;overflow:visible}'
      +'.aside{position:absolute;left:'+(W+44)+'px;top:0;width:'+(AW-70)+'px}.aside>div{position:absolute;left:0;width:100%;font:9.5pt/11.4pt Georgia,Gelasio,serif}.aside b{display:block;font-weight:normal;color:#888}'
      +'.aside .cvr{display:grid;grid-template-columns:38pt 1fr;column-gap:4pt;color:#888;text-decoration:line-through;margin-bottom:2pt}.aside [data-c="t"]{display:none}.aside [data-c="0"]{grid-row:span 2}.aside [data-c="2"]{grid-column:2}.aside [data-c]:focus{text-decoration:none;color:#000}.aside a{color:inherit}'
      +'.aside .x{opacity:.7;color:#888}.aside .back{right:auto;left:-18pt}.cvp.none{display:none}</style>'+CVE+Folio.cv(D,L,true);
    cvWire(r,cvDraw,C);
    const a=r.querySelector('.cva'), aside=mk('div','aside'), groups=[];
    r.querySelectorAll('.cvp').forEach(sec=>{ const off=[...sec.querySelectorAll('.cvr.off')]; if(!off.length) return; const g=mk('div'); if(sec.classList.contains('none')) g.append(mk('b','',(cvModel().parts[+sec.dataset.p]||{}).title||'')); g.append(...off); aside.append(g); groups.push([sec,g]); });
    a.append(aside);
    const lay=()=>{ a.style.zoom=''; Folio.flow(r); const top=a.getBoundingClientRect().top; let y=0;
      groups.forEach(([sec,g])=>{ const t=sec.classList.contains('none')? y : Math.max(y,(sec.querySelector('.cvr')||sec).getBoundingClientRect().top-top); g.style.top=t+'px'; y=t+g.offsetHeight+8; }); a.style.minHeight=y+'px'; zoom(); };
    const zoom=()=>{ const x=r.querySelector('.cva'); if(x&&h.clientWidth) x.style.zoom=Math.min(1.2,h.clientWidth/(W+AW)); };
    lay(); document.fonts.ready.then(()=>{ if(!r.activeElement) lay(); }); if(h.ro) h.ro.disconnect(); h.ro=new ResizeObserver(zoom); h.ro.observe(h); };
  /* the links the last PDFs found broken: nothing is shown when all of them answer */
  const lr=$('fo-lr'), links=async()=>{ if(!lr.isConnected) return clearInterval(window.foLinks); if(document.hidden) return;
    try{ const fd=new FormData(); fd.set('k',K); fd.set('a','links'); const j=await (await fetch('cms.php',{method:'POST',body:fd,credentials:'same-origin'})).json(); if(!j.ok) return;
      lr.textContent=''; lr.hidden=!j.bad.length;
      j.bad.forEach(x=>{ const p=mk('p','bad'), a=mk('a','',x.u); a.href=x.u; a.target='_blank'; a.rel='noopener'; p.append(a,' · '+(x.c||'×')+' · '+x.at.join(', ')); lr.append(p); });
    }catch(e){} };
  clearInterval(window.foLinks); window.foLinks=setInterval(links,120000); links();
  const pdf=()=>{ const a=$('fo-pdf'); if(a) a.href='index.php?pdf='+(C.hidden?'portfolio':'cv')+'-'+L; };
  document.querySelectorAll('.fo-t button[data-v]').forEach(b=>b.onclick=()=>{ tab(b.dataset.v); pdf(); });
  /* FR / EN / 한 at the top: what is shown follows at once */
  document.addEventListener('cmslang',e=>{ send(); L=e.detail; T=W[L==='fr'?'fr':'en']; pdf(); if(!E.hidden) open(current()); else if(!C.hidden) tab('cv'); else grid(); });
  grid(); });</script>
<?php }

/* themes: every grey written in the styles (#000, #222, #ddd…) becomes a variable, given its value for dark, light and grey; the colours stay.
   The page inside (the site) is not touched */
const GREYS = '/#(?:([0-9a-f])\1\1|([0-9a-f]{2})\2\2)(?![0-9a-z_-])/i';
function th_var($css) { return preg_replace_callback(GREYS, fn($m) => 'var(--g' . hexdec($m[1] !== '' ? $m[1] . $m[1] : $m[2]) . ')', $css); }
function th_out($html) { return preg_replace_callback('#(<style>)(.*?)(</style>)|( style=")([^"]*)(")#s', fn($m) => isset($m[4]) ? $m[4] . th_var($m[5]) . $m[6] : $m[1] . th_var($m[2]) . $m[3], $html); }
function th_defs() { preg_match_all(GREYS, (string)file_get_contents(__FILE__), $m, PREG_SET_ORDER); $v = [0 => 1, 255 => 1];
  foreach ($m as $x) $v[hexdec($x[1] !== '' ? $x[1] . $x[1] : $x[2])] = 1;
  $set = function ($f) use ($v) { $o = ''; foreach (array_keys($v) as $n) { $g = (int)round($f($n)); $o .= "--g$n:rgb($g,$g,$g);"; } return $o; };
  return ':root{color-scheme:dark;' . $set(fn($n) => $n) . '}html[data-th=light]{color-scheme:light;' . $set(fn($n) => 250 - $n * 232 / 255) . '}html[data-th=grey]{color-scheme:light;' . $set(fn($n) => 205 - $n * 195 / 255) . '}html[data-th=slate]{color-scheme:dark;' . $set(fn($n) => 42 + 190 * pow($n / 255, .85)) . '}'; }   /* grey: light grey; slate: a dark grey, as in Photoshop or Resolve */
ob_start('th_out');
?><!DOCTYPE html><html lang="<?= $LANG === 'kr' ? 'en' : $LANG ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>CMS · Jean-Julien Pous</title>
<script>try{document.documentElement.dataset.th=localStorage.getItem("cmsth")||"dark"}catch(e){}</script><style id="th"><?= th_defs() ?></style>
<style>
.works .nt{display:inline-block;width:6px;height:6px;border-radius:50%;background:#ff3b30;margin-left:7px;vertical-align:middle}.works .nt[hidden]{display:none}
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;background:#000;color:#ddd;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans KR","Apple SD Gothic Neo","Malgun Gothic",sans-serif;padding:0 5vw 20vh;max-width:920px;letter-spacing:.005em}
a{color:#fff;text-decoration:none}a:hover{text-decoration:underline}
header{display:flex;gap:1.2em;align-items:center;padding:6vw 0 4vw;flex-wrap:wrap;font-size:15px}header .hs{color:#fff;text-decoration:none;font-weight:normal}header .sp{flex:1}
h1{font-weight:600;color:#fff;font-size:26px;margin:.3em 0 .8em;letter-spacing:-.01em}h2{font-weight:600;color:#fff;font-size:19px;margin:2.4em 0 .8em}
.list a{display:block;padding:.75em 0;border-top:1px solid #222}.list .row{display:flex;align-items:center;gap:.6em;border-top:1px solid #222}.list .row a{flex:1;border-top:0}
.stars{display:flex;flex:none}.stars button{all:unset;cursor:pointer;display:grid;grid-template-columns:13px 13px;justify-content:center;width:32px;padding:6px 0}.stars i{line-height:0}.stars i:first-child{grid-column:1/-1;justify-self:center}.stars svg{width:13px;height:13px;overflow:visible;fill:none;stroke:#4a4a4a;stroke-width:var(--px);stroke-linejoin:round}.stars svg path{vector-effect:non-scaling-stroke}.stars .on svg{stroke:#fff;fill:#fff}.list span{color:#666;font-size:14px;margin-left:.5em}
header .ic{line-height:0;color:#999}header button.ic{all:unset;cursor:pointer;line-height:0;color:#999;position:relative}header button.ic:hover{color:#fff}header .upd.new::after{content:'';position:absolute;top:-1px;right:-3px;width:5px;height:5px;border-radius:50%;background:#fff}header .upd.busy svg{animation:updspin 1s linear infinite}@keyframes updspin{to{transform:rotate(360deg)}}header .ic:hover{color:#fff}header .ic svg{width:21px;height:21px}
.row.off>a{color:#666}.works .sw button{all:unset;cursor:pointer;display:flex;justify-content:center;width:32px;padding:8px 0;color:#444}.works .sw svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:var(--px);stroke-linejoin:round}.works .sw svg *{vector-effect:non-scaling-stroke}.works .sw button:hover{color:#aaa}.works .sw button[aria-pressed=true]{color:#fff}
.works .row>a{display:flex;align-items:center;min-width:0}.works .row>a b{font-weight:normal;padding-bottom:7px;margin-bottom:-7px;min-width:0;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}.works .row>a .nt{flex:none}.works .row{display:grid;grid-template-columns:minmax(0,1fr) 34px 32px 32px 32px 32px;align-items:center;gap:0 .3em}.works .row a{padding:.8em 0;grid-column:1;grid-row:1}.works .yr{color:#aaa;font-size:15px;text-align:right;font-variant-numeric:tabular-nums}.row.off .yr{color:#444}
.works .yr i{font-style:normal}@media (max-width:480px){.works .yr i{display:none}.works .row{grid-template-columns:minmax(0,1fr) 20px 32px 32px 32px 32px}}
.row.noreel .stars{visibility:hidden}@media (min-width:900px){#secs [data-s=film]{display:none}}@media (max-width:899px){#page iframe{display:block;width:100%;height:calc(100dvh - 104px);border:0;background:#000}}.xt{display:flex;flex-wrap:wrap;gap:6px}.xt img,.xt video{height:150px;width:auto;max-width:100%;background:#111;display:block}
.film .fu{display:flex;flex:1;gap:14px;align-items:baseline;min-width:0}.film .fu a{flex:0 1 auto;max-width:55%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:15px}.film .fu a::after{content:' ↗';color:#777}.film .fu input{flex:1;min-width:0;max-width:none}.film .fu .hv{align-self:center;color:#fff}.film .fu .hv.off{color:#666}.film .fu .hv svg{display:block;width:17px;height:17px;fill:none;stroke:currentColor;stroke-width:1.2}.film .fu .hv line.x{display:none}.film .fu .hv.off line.x{display:inline}.works .stars{justify-content:center}.works .sw{justify-self:end}
.list .row small{color:#666;margin:0 .6em}.lnk{color:#aaa;cursor:pointer;font-size:15px;white-space:nowrap}.lnk:hover{color:#fff}.list .row .lnk{margin-left:auto}
.grid2 textarea{min-height:0}.tbl{width:100%;border-collapse:collapse}.tbl td{padding:3px 6px 3px 0}.tbl input{width:100%;max-width:none;padding:8px}
.fx{display:flex;gap:.6em;flex-wrap:wrap;align-items:center}.ord button{all:unset;cursor:pointer;color:#999;padding:6px 8px}.ord button:hover{color:#fff}
select{background:#0b0b0b;color:#eee;border:1px solid #333;padding:10px;font:16px inherit}
.nums{display:grid;grid-template-columns:repeat(3,1fr);gap:1em;margin:1em 0}.nums b{display:block;color:#fff;font-weight:normal;font-size:28px}.nums small{display:block}
.bars{display:flex;align-items:flex-end;gap:2px;height:120px;margin:1em 0 .3em}.bars i{flex:1;background:#fff;min-height:1px;position:relative}.bars i.z{background:#333}.bars i.g{background:none;border-bottom:1px dotted #444}
.kv{width:100%;border-collapse:collapse;font-size:16px}.kv td{padding:6px 0;border-top:1px solid #1a1a1a}.kv td:last-child{text-align:right;color:#fff;white-space:nowrap;padding-left:1em}.kv td small{display:block}
.per{color:#555}.per a{color:#888;text-decoration:none}.per a.on{color:#fff;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:4px}.per b{color:#fff;font-weight:normal}
@media (max-width:600px){.nums{grid-template-columns:1fr 1fr}.nums div:last-child{grid-column:1/-1}}
textarea{width:100%;min-height:70vh;background:#0b0b0b;color:#eee;border:1px solid #333;padding:14px;font:16px/1.55 inherit;resize:vertical}
input[type=text],input[type=password]{width:100%;max-width:420px;background:#0b0b0b;color:#eee;border:1px solid #333;padding:12px;font:17px inherit}
button,.bt{background:none;color:#fff;border:1px solid #fff;padding:10px 18px;font:16px inherit;cursor:pointer;margin:.6em .4em .6em 0}
.bar{position:sticky;bottom:0;background:#000;padding:8px 0;border-top:1px solid #222}
.msg{color:#fff;border-left:1px solid #fff;padding-left:12px;margin:1em 0}.ok{color:#9c9}
#undo{all:unset;cursor:pointer;color:#999;font-size:14px;margin-left:1.4em}#undo[hidden]{display:none}#undo:hover{color:#fff}#redo{all:unset;cursor:pointer;color:#999;font-size:14px;margin-left:1.4em}#redo[hidden]{display:none}#redo:hover{color:#fff}#autos{color:#999;font-size:13px;margin-left:1em;transition:opacity .4s;opacity:0}
.pics{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 18px}.pics figure{margin:0}.pics figure>div{position:relative;height:170px;min-width:96px}.pics figure>div::after{content:"";position:absolute;left:0;bottom:0;height:1px;width:0;background:#fff;pointer-events:none}.pics figure>div.going::after{width:85%;transition:width 7s cubic-bezier(.1,.7,.2,1)}.pics figure>div.done::after{width:100%;opacity:0;transition:width .3s,opacity .4s .5s}.edsk i{display:block;height:30px;margin-top:6px}.edsk i:first-child{position:relative;height:auto;aspect-ratio:16/9;max-height:44vh;width:100%}.edsk i:first-child::after{content:'';position:absolute;left:0;bottom:0;height:1px;width:0;background:#fff;animation:ln 7s cubic-bezier(.1,.7,.2,1) forwards}@keyframes ln{to{width:85%}}#page{position:relative}#page.wait::after{content:"";position:absolute;left:var(--m);top:56px;height:1px;width:0;background:#fff;animation:pln 7s cubic-bezier(.1,.7,.2,1) forwards;pointer-events:none}@keyframes pln{to{width:calc(85% - 2 * var(--m))}}.pics img,.pics video{aspect-ratio:auto 16/9;height:170px;width:auto;max-width:100%;display:block;object-fit:contain}
.pics span{position:absolute;right:0;bottom:0;display:flex;filter:drop-shadow(0 0 2px #000) drop-shadow(0 0 3px #0009)}.pics span button{all:unset;cursor:pointer;width:22px;height:22px;padding:11px;line-height:0;color:#fff;opacity:.85}.pics span button:hover{opacity:1}.pics svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.3;stroke-linejoin:round}.pics .on svg{fill:currentColor}.pics .x{display:none}.pics .off .x{display:inline}.pics .off img,.pics .off video{opacity:.25}
#grid .pics{display:block}#grid .pics figure{margin:0 0 22px}#grid .pics figure>div{height:auto;width:fit-content;max-width:100%;min-width:140px;overflow:hidden}#grid .pics img,#grid .pics video{height:auto;width:auto;max-width:100%;max-height:85vh}#grid .pics figure>div[style] img{width:100%}#grid .pics figure>div.cl{background:center/contain no-repeat}#grid .pics figure>div.cl video{position:absolute;inset:0;width:100%;height:100%;max-height:none;object-fit:contain;opacity:0}#grid .pics figure>div.cl.ready{background-image:none!important}#grid .pics figure>div.cl.ready video{opacity:1}#grid .pics figure.off>div.cl.ready video{opacity:.25}
#grid .pics input.tg{display:block;width:220px;max-width:100%;font-size:13px;color:#999;margin-top:2px}#grid .pics button[disabled]{cursor:default}#grid .pics .sq{display:none;position:absolute;box-sizing:border-box;border:1px solid white;box-shadow:0 0 0 9999px rgba(0,0,0,.5);cursor:grab}#grid .pics .sq:active{cursor:grabbing}#grid .pics span{z-index:2;left:50%;top:50%;right:auto;bottom:auto;width:max-content;transform:translate(-50%,-50%)}

.fields .fld{margin:0 0 24px}.fields label{display:block;color:#aaa;font-size:14px;margin-bottom:6px}.fields .fld>label{display:inline}
.lt{display:flex;gap:1.1em;margin:.3em 0 .7em;font-size:15px}.lt button{all:unset;cursor:pointer;color:#777;padding:2px 0}.lt button.on{color:#fff;border-bottom:1px solid #fff}.lt i{font-style:normal;color:#666;font-size:12px;margin-left:.35em}
.fields label.chk{display:inline-block;color:inherit;font-size:inherit;margin-right:1.4em}
.fields input[type=text]{max-width:none}.fields textarea{min-height:0}.fields .also{font-size:14px;color:#888;margin-top:4px}.fields .also label{display:inline;margin-right:10px}
.film{display:flex;align-items:center;gap:8px;margin:0 0 8px}.film input[type=text]{flex:1;min-width:0;margin:0}.film button{flex:none;width:36px;height:36px;padding:0;margin:0;line-height:1;font-size:18px}.fm{border-color:#555;color:#aaa}@media (pointer:coarse){.film button{width:44px;height:44px}}
.fields .todo{color:#ffc400;font-size:13px}.fields .auto{color:#666;font-size:13px}
.hid{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px}.pic{position:relative}
.pic img,.pic video{width:100%;aspect-ratio:1;object-fit:cover;display:block;background:#111;opacity:.35}
.pic .hd{margin-top:4px;padding:4px 8px;font-size:13px;border-color:#555;color:#aaa}
.n{position:absolute;top:4px;left:6px;color:#fff;font-size:13px;mix-blend-mode:difference}
small{color:#999;font-size:14px;line-height:1.5}
.setw{display:flex;flex-direction:column}.setw>#about{order:11}.setw>#order{order:12}.setw>#pdfs{order:13}.setw>#names{order:14}.setw>#passages{order:21}.setw>#subtitles{order:22}.setw>#traduction{order:31}.setw>#report{order:32}.setw>#verif{order:33}.setw>#acces{order:34}#services{order:35}.setw>#site{order:36}.inl{display:inline-block;margin:0 1.2em .6em 0}button.lnk{all:unset;cursor:pointer;color:#999;text-decoration:underline;text-underline-offset:3px}.lang{font-size:15px}.lang a{color:inherit;margin:0 .15em;text-decoration:none;font-weight:normal}
/* ---------- the frame: titles in Georgia, small words in sans serif; levels side by side, the - and the + slide from one to the next ---------- */
:root{--m:clamp(18px,2.6vw,48px);--ez:cubic-bezier(.65,0,.35,1);--se:Georgia,'Times New Roman','Noto Serif KR','Nanum Myeongjo',serif}
h1,h2,#secs button,.works .row>a,#order .row>a,header .hs{font-weight:normal;letter-spacing:0}
/* Georgia: the titles of the works, and what is written on the site, only (JJ, 28/12) */
.wt,.works .row>a,#order .row>a,#texts .fld input[type=text],#texts .fld textarea,#about textarea,#passages textarea,#names input[type=text]{font-family:var(--se)!important}
#texts .fld[data-h="BUNNY ID"] input,#texts .fld[data-h="OLD URL"] input,#texts .fld[data-h="PLAYER"] input{font-family:inherit!important}
h1{font-size:28px;line-height:1.2;margin:0 0 .5em}h2{font-size:21px;line-height:1.3;margin:0 0 .5em}h3{font-size:14px;font-weight:600;color:#fff;margin:16px 0 6px}p{margin:.5em 0}
.app{font-size:15px;line-height:1.5;max-width:none;padding:0}
.app header{height:60px;padding:0 var(--m);flex:none;flex-wrap:nowrap;font-size:16px}.app header .lang{white-space:nowrap}.app header .lang a{padding:8px 4px}
.app button,.app .bt{font-size:14px;padding:7px 14px;margin:.3em .4em .3em 0}.app input[type=text],.app input[type=password]{font-size:15px;padding:8px 10px}.app textarea{font:15px/1.5 inherit;font-family:inherit;padding:10px;display:block}.app select{padding:7px 10px;font-size:14px}
.app .fields .fld{margin:0 0 14px}.app .fields label{font-size:13px;margin-bottom:3px}.app small{font-size:13px}.app .bar{padding:6px 0;margin-top:8px;z-index:3}
#rail{transition:transform .5s var(--ez),opacity .35s}.app:not(.rdy) #rail{opacity:0}
.app.to-r #rail{transform:translateX(-28vw);opacity:0}.app.to-l #rail{transform:translateX(28vw);opacity:0}
.app.fr-r #rail{animation:frr .55s var(--ez)}.app.fr-l #rail{animation:frl .55s var(--ez)}@keyframes frr{from{transform:translateX(28vw);opacity:0}}@keyframes frl{from{transform:translateX(-28vw);opacity:0}}
.sec.si{animation:si .4s cubic-bezier(.22,.8,.3,1)}@keyframes si{from{transform:translateX(40px);opacity:0}}
#wait{position:fixed;left:50%;top:50%;width:44px;height:1px;margin-left:-22px;background:#fff;opacity:0;pointer-events:none}.to-r #wait,.to-l #wait{animation:wt 1.1s ease-in-out .3s infinite}@keyframes wt{0%,100%{opacity:0;transform:scaleX(.2)}50%{opacity:.8;transform:none}}
@media (prefers-reduced-motion:reduce){#rail,.sec{animation:none!important;transition:none!important}}
/* one real pixel of the screen, as the site's lines (JJ, 29/12) */
:root{--px:1px}@media (min-resolution:1.5dppx){:root{--px:.5px}}@media (min-resolution:2.5dppx){:root{--px:.3333px}}@media (min-resolution:3.5dppx){:root{--px:.25px}}
#pm{position:fixed;z-index:8;display:flex;height:0}#pm .pl{display:none!important}@media (min-width:900px){#pm{display:none}}#pm button{all:unset;cursor:pointer;position:absolute;top:0;padding:12px;transform:translate(-50%,-50%);line-height:0;transition:opacity .35s}#pm .mi{left:-26px}#pm .pl{left:26px}
#pm svg{width:26px;height:26px;overflow:visible;transition:width .4s cubic-bezier(.22,.8,.3,1),height .4s cubic-bezier(.22,.8,.3,1)}#pm path{stroke:#fff;stroke-width:var(--px);vector-effect:non-scaling-stroke;fill:none;shape-rendering:crispEdges}
#pm .no{opacity:0;pointer-events:none}#pm button:focus-visible{outline:1px solid #888}@media (hover:hover){#pm button:hover svg{width:40px;height:40px}}
#secs button{all:unset;display:block;box-sizing:border-box;width:100%;cursor:pointer;font-size:19px;line-height:1.25;padding:6px 0;color:#fff;opacity:.55;transition:opacity .25s}#secs button:hover,#secs button.on{opacity:1}#secs button:focus-visible{outline:1px solid #888;outline-offset:2px}
#secs button.on span{background:linear-gradient(#fff,#fff) 0 100%/100% 1px no-repeat}#secs button.flag::after{content:'';display:inline-block;width:5px;height:5px;border-radius:50%;background:#fff;margin-left:.5em;vertical-align:middle}
@media (min-width:900px){#secs{position:sticky;top:-14px;margin-top:-14px;padding:14px 0 1px;background:#000;z-index:1}}#secs .see{font-size:13px;color:#999;display:block;margin:0 0 12px}
.works .row>a{font-size:18px;line-height:1.25;padding:6px 0}@media (min-width:900px){#secs button:not(#lt) svg{display:none}}.works .row{border-top:0;gap:0 .3em}.works .row{scroll-margin:36px 0 8px}.works .row:hover a,.works .row.at a{text-decoration:none}.works .stars button{margin:0}.works .yr{font-size:13px}
.works form.wait{opacity:.35;pointer-events:none}.works .row.at>a{background:linear-gradient(#fff,#fff) 0 calc(100% - 3px)/0 1px no-repeat}
#list .works .row{height:44px;box-sizing:border-box}#order .row>a{font-size:17px;padding:3px 0}#order .row{border-top:0}#order .ord button{padding:3px 8px;margin:0}
.kv{font-size:14px}.kv td{padding:4px 0}.nums{margin:.5em 0}.nums b{font-size:30px;line-height:1.2}.note{margin-top:1em}
.tbl td{padding:2px 8px 2px 0}.app .tbl input{padding:6px 8px}.sec h3:first-child{margin-top:0}
#updtip{display:none;position:fixed;top:48px;right:var(--m);z-index:10;background:#000;border:1px solid #444;padding:8px 12px;font-size:12px;line-height:1.6;color:#ddd;white-space:pre-wrap;max-width:min(520px,90vw);pointer-events:none}#updtip.on{display:block}
#updmsg{position:fixed;top:48px;right:var(--m);z-index:9;background:#000;margin:0;padding:6px 0 6px 12px}
.app header{gap:1.5em;font-size:17px}#sp,#more,#menu{display:none}@media (max-width:899px){#sp,#more{display:block}}.app header .hs svg{display:none;width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:var(--px,1px)}.app header .hs svg *{vector-effect:non-scaling-stroke}@media (max-width:899px){.app header .hs svg{display:block}.app header .hs svg+span{display:none}.app header a.hs[aria-label]{padding-bottom:2px}}#undo svg,#redo svg{display:none;width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:var(--px,1px)}#undo svg path,#redo svg path{vector-effect:non-scaling-stroke}@media (max-width:899px){#undo svg,#redo svg{display:block}#undo svg+span,#redo svg+span{display:none}}.app header .hs{opacity:.55;transition:opacity .25s}.app header .hs:hover,.app header .hs.on{opacity:1;text-decoration:none}.app header .hs.on{background:linear-gradient(#fff,#fff) 0 100%/100% 1px no-repeat}.app header .lang{margin-left:.6em;font-size:14px}.app header .lang a{color:#999}.app header .lang a:hover{color:#fff;text-decoration:none}.app header .upd svg{width:18px;height:18px}
.pg-settings h1,.pg-stats h1{display:none}#secs .gr{display:block;color:#666;font-size:12px;margin:18px 0 3px}#secs .gr:first-child{margin-top:0}
.app input,.app textarea,.app select{accent-color:#fff}.app input[type=text],.app input[type=password],.app input[type=number]{background:none;border:0;border-bottom:1px solid #333;padding:5px 0;border-radius:0;color:#fff;font-family:inherit}.app textarea{background:none;border:1px solid #222;color:#ddd}.app input:focus,.app textarea:focus{outline:0;border-color:#999}.app .tbl input{padding:4px 0}
.app button,.app .bt{border-color:#666}.app button:hover{border-color:#fff}.app .bar{border-top:0}.app .bar button{border-color:#fff}.app .film button{border:0;color:#999;padding:4px 6px;margin:0}.app .film button:hover{color:#fff}
.app input[type=file]{color:#777;font-size:13px}.app ::file-selector-button{background:none;color:#fff;border:1px solid #666;padding:7px 14px;font:14px inherit;margin-right:10px;cursor:pointer}.app input[type=range]{height:2px;appearance:none;background:#444}.app input[type=range]::-webkit-slider-thumb{appearance:none;width:3px;height:18px;background:#fff}.app input[type=range]::-moz-range-thumb{width:3px;height:18px;background:#fff;border:0;border-radius:0}
.app .acts{display:flex;align-items:center;gap:8px;margin-top:10px}.app .acts button{margin:0}.app .acts .lnk{border:0;padding:7px 6px;font-size:14px}
.app .big{font-size:19px}.app details>summary{list-style:none}.app details>summary::-webkit-details-marker{display:none}.app details>summary::after{content:' +'}.app details[open]>summary::after{content:' −'}.app details{margin:10px 0}.pdfs2{display:flex;flex-wrap:wrap;gap:6px 34px;align-items:baseline;margin:0 0 18px}.pdfs2 b{font-weight:normal;margin-right:.5em}.pdfs2 a{margin-right:.4em}.pdfs2 small{color:#777}
@media (min-width:900px){
  body.app{height:100vh;height:100dvh;overflow:hidden;display:flex;flex-direction:column;overscroll-behavior-x:none}#pm{left:50%;top:30px}@media (max-width:1240px){#pm{left:auto;right:80px}}
  #rail{flex:1;min-height:0;display:flex}#side{flex:none;width:clamp(230px,20vw,360px);overflow-y:auto;padding:14px 20px 40px var(--m);scrollbar-width:none}
  #cont{flex:1;min-width:0;overflow-y:auto;scrollbar-gutter:stable;scrollbar-width:thin;scrollbar-color:#333 transparent;padding:14px var(--m) 40px}#side+#cont{padding-left:28px}
  #side~#cont .sec>h2,#side~#cont .sec>form>h2{display:none}
  /* the works on the left, the one open on the right, its parts above it */
  .pg-index #cont{flex:0 0 clamp(380px,34vw,600px);padding-right:20px}.pg-work #rail{display:grid;grid-template:auto minmax(0,1fr)/clamp(380px,34vw,600px) minmax(0,1fr)}.pg-work #side{display:contents}
  #list{grid-area:1/1/3/2;overflow-y:auto;padding:4px 20px 40px var(--m);scrollbar-width:thin;scrollbar-color:#222 transparent}.pg-work #cont{grid-area:2/2;padding-top:4px}
  .pg-work #secs{grid-area:1/2;position:static;margin:0;padding:12px var(--m) 14px 28px;display:flex;gap:26px;align-items:baseline}.pg-work #secs h1{display:none}.pg-work #secs button{width:auto;padding:0}.pg-work #secs .see{order:9;margin:0 0 0 auto}
  #list .row>a{font-size:17px}#list .row.at>a{text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:5px;color:#fff}
  @media (max-width:1320px){#list .yr{display:none}#list .row{grid-template-columns:minmax(0,1fr) 32px 32px 32px 32px}}
  /* the list of works folds (the three lines): on a narrow window the page keeps its width and slides to the right */
  .pg-work #rail{--lw:clamp(380px,34vw,600px);grid-template-columns:var(--lw) minmax(0,1fr);transition:grid-template-columns .25s;overflow:hidden}
  .pg-work #list{min-width:0;transition:padding .25s,visibility .25s}.nolist .pg-work #rail{--lw:0px}.nolist .pg-work #list{padding-left:0;padding-right:0;visibility:hidden}
  .nolist .pg-work #secs{padding-left:calc(var(--m) + 52px)}.nolist .pg-work #cont{padding-left:var(--m)}.nolist .pg-work #cont:has(#page:not([hidden])){padding-left:0}
  /* the button stays at the same place, above the list, whatever its width; one dot after each line: the names, two: everything */
  .pg-work #rail{position:relative}.pg-work #list{grid-area:2/1}
  .pg-work #secs #lt{all:unset;position:absolute;left:var(--m);top:13px;z-index:2;cursor:pointer;line-height:0;padding:6px 4px 6px 0}#lt svg{width:28px;height:14px;stroke:#fff;stroke-width:1.4;fill:none}
  #lt .d{stroke:none;fill:#fff;visibility:hidden}#lt[data-n="1"] .d1,#lt[data-n="2"] .d{visibility:visible}
  #edp{margin:6px 0 22px}#edp .jjed video{max-height:44vh}
  /* three steps: folded, the names alone, everything (year, reel, stars, eye) */
  .names .pg-work #rail{--lw:clamp(230px,19vw,320px)}.names .pg-work #list .row{grid-template-columns:minmax(0,1fr)}.names .pg-work #list .row>:not(a){display:none}
  html:not(.names) .pg-work #list .yr{display:block}html:not(.names) .pg-work #list .row{grid-template-columns:minmax(0,1fr) 34px 32px 32px 32px 32px}
  .still .app #rail{opacity:1;transition:none}.still .pg-work #cont{animation:fi .3s}.sw #cont,.sw #secs{opacity:.25;transition:opacity .2s}@keyframes fi{from{opacity:.2}}
  
  .setw .fields,.setw .tr-forms form{max-width:760px}.setw #about .fields{max-width:1000px}.setw #passages .fields,.setw #site .fields{max-width:620px}
  #texts form.fields{display:grid;grid-template-columns:repeat(12,1fr);gap:0 18px;align-items:start}#texts .fld{grid-column:span 6;min-width:0}#texts .bar{grid-column:1/-1}
  #texts [data-h="TITLE"],#texts [data-h="CATEGORY"],#texts [data-h="PLACE"],#texts [data-h="TYPE"]{grid-column:span 4}#texts [data-h="DURATION"],#texts [data-h="FORMAT"],#texts [data-h="OLD URL"]{grid-column:span 3}#texts [data-h="YEAR"],#texts [data-h="PLAYER"]{grid-column:span 2}#texts [data-h="TEXT"],#texts [data-h="BUNNY ID"]{grid-column:span 7}#texts [data-h="CREDITS"]{grid-column:span 5}
  #names .tbl tbody{display:grid;grid-template-columns:1fr 1fr;gap:0 24px}#names .tbl tr{display:flex;align-items:center}#names .tbl td{flex:1}
  #ed video{height:calc(100dvh - 392px)!important;max-height:none!important;object-position:0 50%}
  #page iframe{display:block;width:100%;height:calc(100dvh - 112px);border:0;background:#000}.pg-work #cont:has(#page:not([hidden])){padding:0;overflow:hidden;scrollbar-gutter:auto}
  .pg-stats #cont{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:0 48px;align-content:start}.pg-stats #cont>*{grid-column:1/-1}.pg-stats #cont>.per-b:has(.nums){grid-column:1}.pg-stats #cont>#map{grid-column:2;grid-row:2/span 8;align-self:start}
  .pg-stats .nums{grid-template-columns:repeat(4,1fr)}.pg-stats #cont>.per-b:not([hidden]):not(:has(.nums)){display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px 40px;align-items:start;margin-top:20px}.pg-stats #cont>section:not(#map){max-width:620px;margin-top:20px}
  .app .bar{bottom:-40px}.setw .fields input[type=password]{max-width:none}.setw .fields .fld>label{display:block}.setw .fields label.chk,.setw .fields .chk{display:inline-block}
  #names .tbl:not(.nh) tr:first-child{grid-column:1/-1;width:calc(50% - 12px)}
  .pg-sub #cont textarea{min-height:calc(100dvh - 260px)}
}
@media (min-width:900px) and (max-width:1399px){.pg-work #rail{--lw:440px;grid-template-columns:var(--lw) 100%}.names .pg-work #rail{--lw:250px}.nolist .pg-work #rail{--lw:0px}}
@media (max-width:899px){
  #edp{margin:6px 0 22px}
  /* a phone: one button of three lines, at the top left: on a work it opens the column of the works over the page (the names, then everything, then away), elsewhere it is the link to the works */
  #side #lt{display:none}.app header #lt{all:unset;cursor:pointer;display:flex;align-items:center;width:44px;height:44px}
  .app header #sp{flex:1}.app header #undo{display:flex;align-items:center;justify-content:center;width:48px;height:44px}.app header #undo[hidden]{display:none}.app header #undo svg{width:24px;height:24px}.app header #state{margin:0 10px}.app header #state::before{inset:-17px}
  #more{all:unset;cursor:pointer;-webkit-tap-highlight-color:transparent;display:flex;align-items:center;justify-content:flex-end;width:48px;height:44px}#more svg{width:24px;height:24px;fill:#fff}.app header:has(#upd.new) #more::after{content:'';position:absolute;top:8px;right:calc(var(--m) - 4px);width:7px;height:7px;border-radius:50%;background:#f80}
  .app header #menu{position:absolute;top:100%;right:8px;min-width:230px;max-height:calc(100dvh - 70px);overflow-y:auto;display:flex;flex-direction:column;background:#000;border:1px solid #444;padding:6px 0;font-size:17px}.app header #menu[hidden]{display:none}
  .app header #menu>*{display:flex;align-items:center;gap:16px;box-sizing:border-box;min-height:50px;margin:0;padding:0 20px;width:100%;color:#fff;opacity:1;background:none;font-size:17px;line-height:1.3;text-align:left}.app header #menu>[hidden]{display:none}
  .app header #menu>a.hs.on{background:#1c1c1c}.app header #menu>a.hs svg{display:none}.app header #menu>a.hs svg+span{display:inline}.app header #menu .lang{gap:0;padding:0 8px}.app header #menu .lang a{display:flex;align-items:center;justify-content:center;min-width:56px;height:50px;font-size:17px;color:#fff}
  .app header #menu>#redo{padding:0 20px;line-height:1.3}.app header #menu>#upd::after{content:attr(aria-label);position:static;width:auto;height:auto;background:none;border:0;border-radius:0}.app header #menu>#upd.new::after{color:#f80}.app header #menu>#redo svg{display:none}.app header #menu>#redo svg+span{display:inline}.app header #menu>button.ic{all:unset;cursor:pointer;display:flex;align-items:center;gap:16px;box-sizing:border-box;width:100%;min-height:50px;padding:0 20px;order:9}.app header #menu>button.ic::after{content:attr(aria-label)}.app header #menu>button.ic svg{width:21px;height:21px}.app.pg-work header a.hs[href="cms.php"]{display:none}.app header a.hs[href="cms.php"]{order:-1}
  #lt svg{width:28px;height:14px;stroke:#fff;stroke-width:var(--px);fill:none;shape-rendering:crispEdges}#lt .d{stroke:none;fill:#fff;visibility:hidden}#lt[data-n="1"] .d1,#lt[data-n="2"] .d{visibility:visible}
  .app>#list{position:fixed;z-index:7;top:52px;bottom:0;left:0;box-sizing:border-box;width:100%;overflow-y:auto;background:#000;padding:10px 14px 110px}.nolist .app>#list{display:none}
  .names .app>#list{display:block;width:64%;border-right:var(--px) solid #444}.names .app>#list .row{grid-template-columns:minmax(0,1fr)}.names .app>#list .row>:not(a){display:none}
  html:not(.names):not(.nolist) .app>#list{display:block}
  .app{padding-bottom:110px}.app header{height:auto;min-height:56px;gap:.2em .85em;flex-wrap:wrap;padding-top:12px;font-size:15.5px}.app header .lang{margin-left:0;font-size:13px}.app header .lang a{padding:8px 3px}.app header{flex-wrap:nowrap;gap:0;justify-content:space-between;position:sticky;top:0;z-index:8;background:#000;box-sizing:border-box;height:52px;min-height:0;padding-top:0;align-items:center}.app header>*{flex:none}.app header #undo,.app header #redo{margin:0;line-height:0;padding:6px 0}.app header #autos{position:absolute;right:var(--m);bottom:-8px;margin:0;pointer-events:none}.app header #state{margin:0}#side,#cont{padding:6px var(--m) 30px}.pg-index #side{display:none}
  .app[data-in="0"] #cont,.app[data-in="1"] #side{display:none}#list{display:none}#secs button{font-size:22px;padding:9px 0}
  #pm{left:50%;right:auto;bottom:calc(40px + env(safe-area-inset-bottom));mix-blend-mode:difference}#pm svg{width:34px;height:34px}#pm .mi{left:0}#pm .pl{left:30px}
  .works .row>a{padding:9px 0}.works .stars button{padding:8px 0}
  /* a work: its title stays at the top, its parts as drawings beside it */
  .app.pg-work #side{display:block;position:sticky;top:52px;z-index:6;background:#000;padding:0 var(--m)}.app.pg-work #cont{display:block}
  .pg-work #secs{display:flex;align-items:center}.pg-work #secs h1{display:block;flex:1;min-width:0;margin:0;padding:0 8px 0 0;font-size:18px;line-height:44px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .pg-work #secs button{flex:none;display:flex;align-items:center;justify-content:center;width:48px;height:48px;padding:0;line-height:0;font-size:19px}.pg-work #secs svg+span{display:none}
  .pg-work #secs svg{width:24px;height:24px;fill:none;stroke:currentColor;stroke-width:var(--px);display:block}.pg-work #secs svg *{vector-effect:non-scaling-stroke}.pg-work #secs button.on svg{border-bottom:1px solid #fff;padding-bottom:4px;margin-bottom:-5px}
  .pg-work #secs button{position:relative}.pg-work #secs button.flag::after{position:absolute;right:6px;top:9px;margin:0}.app.pg-work #cont .sec>h2,.app.pg-work #cont .sec>form>h2{display:none}.pg-work #secs .see{flex:none;order:9;margin:0;font-size:0}.pg-work #secs .see a{color:#999;display:block;padding:8px 0 8px 9px;font-size:0;line-height:24px;text-decoration:none}.pg-work #secs .see a::after{content:'↗';font-size:17px}.app input[type=text],.app input[type=password],.app textarea,.app select{font-size:16px}.app .bar{padding-right:140px}
}
#state{position:relative;align-self:center;flex:none;display:inline-block;width:9px;height:9px;margin-left:-.3em;border-radius:50%;background:#f33;transition:background .6s}#state::before{content:'';position:absolute;inset:-9px}#state:hover::after{content:attr(data-t);position:absolute;left:-60px;top:18px;z-index:99;white-space:pre;text-align:left;background:#000;border:1px solid #333;color:#ddd;font:13px/1.3 system-ui,sans-serif;padding:4px 9px}
/* Fields: a fixed grid (JJ, 29/12). Six columns, short fields two each, long ones the whole width, one under the other; a rule above each */
#texts #cont,#texts{max-width:760px}
.app #texts form.fields{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:28px 24px;align-items:start;max-width:760px}
.app #texts .fields .fld{grid-column:span 2!important;margin:0!important;min-width:0;border-top:1px solid #333;padding-top:8px}
.app #texts .fields .fld:is([data-h=TEXT],[data-h=QUOTE],[data-h=CREDITS],[data-h=AWARDS],[data-h=SCREENINGS],[data-h=BROADCASTING],[data-h=LINKS],[data-h="BUNNY ID"],[data-h=SETUP],[data-h=PLAYER],[data-h="OLD URL"]){grid-column:1/-1!important}
.app #texts .fields .fld>label{display:block;margin:0 0 4px}.app #texts .fld input[type=text]{width:100%;max-width:none}
.app #texts .fld textarea{width:100%;field-sizing:content;min-height:4.5em;font-size:16px!important;line-height:1.6}
#texts .bar{grid-column:1/-1}
@media (max-width:899px){.app #texts .fields .fld{grid-column:span 3!important}}@media (max-width:520px){.app #texts .fields .fld{grid-column:1/-1!important}}
.ed{box-sizing:border-box;width:100%;min-height:4.5em;border:1px solid #333;background:#0b0b0b;color:#eee;padding:14px;font:16px/1.6 var(--se);white-space:pre-wrap;overflow-wrap:break-word;cursor:text}.ed:focus{outline:0;border-color:#888}.ed:empty::before{content:attr(data-ph);color:#777}.ed b{font-weight:700}.ed i{font-style:italic}.ed a{color:inherit;text-decoration:underline;text-underline-offset:.18em}
.tb{display:flex;gap:2px;margin:0 0 4px}.app .tb button{border:0;background:none;color:#999;margin:0;padding:3px 9px;font:15px/1.4 Georgia,serif;cursor:pointer}.app .tb button:hover{color:#fff}.tb button:first-child{font-weight:700;padding-left:0}.tb button:nth-child(2){font-style:italic}.tb svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:1.5;vertical-align:-3px}
</style><script>
/* the state of the server, at the bottom left of every page of the CMS; while something is left to do, the page also has it done */
/* the state is a dot after the last word of the header: red, orange, yellow while something is being done, green when all is ready; what is being done shows under the mouse */
let cmsAt=0;
function cmsBox(){ let e=document.getElementById('state'); if(!e){ e=document.createElement('span'); e.id='state'; e.setAttribute('role','status'); }
  const h=document.querySelector('header'), u=document.getElementById('autos')||document.getElementById('upd'); if(u){ if(e.nextSibling!==u) u.before(e); } else if(h){ if(h.lastElementChild!==e) h.appendChild(e); } else document.body.appendChild(e); return e; }
function cmsDot(t,p){ const e=cmsBox(); if(e.dataset.t!==t){ e.dataset.t=t; e.setAttribute('aria-label',t); } e.style.background='hsl('+Math.round(p>=1? 120 : 120*Math.min(p,.8))+',85%,50%)'; }   /* 0 red, a quarter orange, half yellow, three quarters yellow-green; full green says ready, and nothing else */
/* how far along (0 to 1): it only goes forward until all is ready */
function cmsStep(t,p){ cmsAt=Math.max(cmsAt,p===undefined? Math.min(.55,cmsAt+.1) : p); cmsDot(t+'…',cmsAt); }
/* what is being asked of the server, so that the dot can say it: every request in progress, with its picture and since when */
const cmsNow=new Set(); let cmsSlow=[]; try{ cmsSlow=JSON.parse(sessionStorage.getItem('cms:slow'))||[]; }catch(e){}
(()=>{ const o=window.fetch.bind(window); window.fetch=(u,x)=>{ const p=o(u,x); let k=null; const b=x&&x.body;
    if(x&&x.method==='POST'&&b&&b.get){ const a=String(b.get('a')||''), f=String(b.get('file')||''), n=(f.match(/--(\d+)/)||[])[1]||b.get('n')||'';
      k={a:a==='pic'? ['tag','sq','star','hide','del','crop','cut'].find(y=>b.get(y)!==null)||'pic' : a, n:n==='0'? '' : n, w:b.get('tag')||''}; }
    else { const q=String(u).match(/[?&](ed|edges|bname)=|prepare\.php|maj\.php/); if(q) k={a:q[1]||(/prepare/.test(q[0])? 'prep' : 'maj'), n:'', w:''}; }
    if(k){ k.at=Date.now(); cmsNow.add(k); const end=r=>{ cmsNow.delete(k); const s=Math.round((Date.now()-k.at)/1000); if(s<8||k.a==='prep') return;
        const h=r&&r.headers? String(r.headers.get('X-Cms-Time')||'').split(' ') : []; cmsSlow.unshift({a:k.a,n:k.n,s,srv:h[0]? Math.round(+h[0]) : null,gh:Math.round(+h[1]||0),code:r&&r.status? r.status : 0}); cmsSlow.length=Math.min(cmsSlow.length,5);
        try{ sessionStorage.setItem('cms:slow',JSON.stringify(cmsSlow)); }catch(e){} }; p.then(end,()=>end(null)); } return p; }; })();
/* the dot says everything that is going on, one thing a line */
function cmsState(T){ let running=false, j=null, lost=false, most=0, since=0, imgs=0;
  const seen=x=>{ const r=x.getBoundingClientRect(); return r.width>0&&r.bottom>0&&r.top<innerHeight&&r.right>0&&r.left<innerWidth; };
  const sec=at=>' · '+Math.round((Date.now()-at)/1000)+' s';
  const show=()=>{ const L=[], P=[];   /* P: how far each thing that can be measured has got (0 to 1); the dot shows the least advanced */
    if(document.readyState!=='complete') L.push(T.page);
    cmsNow.forEach(k=>{ L.push((T.req[k.a]||T.req.other+' ('+k.a+')')+(k.n? ' · '+T.pic+' '+k.n : '')+(k.w? ' → '+k.w : '')+sec(k.at)); });
    /* the CMS's own steps (taking pictures, sending them), in their own words */
    document.querySelectorAll('.ed-msg,#prep').forEach(x=>{ if(/…|\d %/.test(x.textContent)){ const s=x.textContent.trim(), a=s.match(/(\d+) %/), b=x.id==='prep'&&s.match(/(\d+)\D+(\d+)/); L.push(s); if(a) P.push(a[1]/100); else if(b) P.push((b[1]-1)/b[2]); } });
    if([...document.querySelectorAll('.jjed.wait video,#ed .edsk')].some(seen))L.push(T.film);
    const im=[...document.images].filter(i=>!i.complete&&seen(i)); if(!im.length) imgs=0; else { imgs=Math.max(imgs,im.length); P.push(1-im.length/imgs); const make=im.filter(i=>/pv=/.test(i.src)).length;
      const names=im.map(i=>(decodeURIComponent(i.src).match(/--(\d+[a-c]?)(?:--([a-z-]+))?\.\w+/i)||[]).slice(1).filter(Boolean).join(' ')).filter(Boolean);
      L.push(T.imgs+' : '+im.length+(names.length? ' ('+names.slice(0,8).join(', ')+(names.length>8? '…' : '')+')' : '')); if(make) L.push(T.make+' : '+make); }
    if(lost){ L.push(T.lost); P.push(0); }
    else if(!j) L.push(T.ask);
    else if(running||j.busy||j.pending>0||!j.fresh){ if(!since) since=Date.now(); most=Math.max(most,j.pending||0);
      L.push(T.server+(running||j.busy? '' : ' ('+T.wait+')')+sec(since));
      if(j.pending>0) L.push(T.left+' : '+j.pending+(most>j.pending? ' / '+most : '')+' ('+T.what+')'); else if(!j.fresh) L.push(T.stale); if(most) P.push(1-j.pending/most); }
    else { since=0; most=0; }
    const tr=j&&j.tr>0? T.tr+' : '+j.tr : '';
    const slow=cmsSlow.map(x=>(T.req[x.a]||x.a)+(x.n? ' · '+T.pic+' '+x.n : '')+' : '+x.s+' s'+(x.srv===null? ' ('+T.none+(x.code? ' '+x.code : '')+')' : ' ('+T.srv+' '+x.srv+' s, '+T.ghub+' '+x.gh+' s, '+T.queue+' '+Math.max(0,x.s-x.srv)+' s)'));
    const late=slow.length? '\n'+T.slow+' :\n'+slow.join('\n') : '';
    if(!L.length) return cmsDot(T.ready+(tr? '\n'+tr : '')+late,1);
    if(tr) L.push(tr); cmsDot(L.join('\n')+late,P.length? Math.min(...P) : 0); };
  async function look(){ let next=30000; try{ j=await (await fetch('cms.php?state',{cache:'no-store',credentials:'same-origin'})).json(); lost=false;
      if(running||j.busy||j.pending>0||!j.fresh){ next=4000; if(!running&&!j.busy){ running=true; fetch('prepare.php?json=1',{cache:'no-store'}).catch(function(){}).finally(function(){ running=false; }); } } }
    catch(x){ lost=true; }
    show(); setTimeout(look,next); }
  setInterval(show,500); show(); look(); }
</script><script>try{ if(sessionStorage.getItem('cms:still')){ sessionStorage.removeItem('cms:still'); document.documentElement.className='still'; } }catch(e){}</script></head><body<?= signed_in() && $READY && $TOKEN !== '' ? ' class="app pg-' . PG . '"' : '' ?>>
<header><?php $wq_h = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['w'] ?? '')); echo '<button type="button" class="ic" style="order:9" title="' . tr('Black, light, light grey, dark grey', 'Noir, clair, gris clair, gris sombre', '') . '" aria-label="' . tr('Theme', 'Thème', '테마') . '" onclick="const h=document.documentElement,t={dark:\'light\',light:\'grey\',grey:\'slate\',slate:\'dark\'}[h.dataset.th||\'dark\'];h.dataset.th=t;try{localStorage.setItem(\'cmsth\',t)}catch(e){}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/></svg></button>'; echo '<a class="hs site" href="/' . ($wq_h !== '' ? $wq_h . '/' : '') . '" target="_blank" rel="noopener">jjpo.us</a>';
if (signed_in() && $READY) { $hon = ['work' => 'index', 'sub' => $slug ? 'index' : 'settings'][PG] ?? PG;
  foreach (['index' => ['cms.php', tr('Works', 'Œuvres', '작품')], 'folio' => ['cms.php?folio', 'Portfolio'], 'stats' => ['cms.php?stats', tr('Statistics', 'Statistiques', '통계')], 'settings' => ['cms.php?settings', tr('Settings', 'Réglages', '설정')]] as $hk => [$hu, $ht]) { $hi = ['index' => ICON_INDEX, 'folio' => ICON_FOLIO, 'stats' => '<svg viewBox="0 0 24 24"><path d="M7 20v-8M12 20V4M17 20v-11"/></svg>', 'settings' => ICON_GEAR][$hk] ?? '';   /* on a phone, they are drawn instead of written, so that the header holds on one line */
    echo '<a class="hs' . ($hon === $hk ? ' on' : '') . '" href="' . $hu . '"' . ($hi ? ' aria-label="' . e($ht) . '">' . $hi . '<span>' . $ht . '</span></a>' : '>' . $ht . '</a>'); }
  echo '<script>addEventListener("DOMContentLoaded",function(){cmsState(' . json_encode(['slow' => tr('Slow requests', 'Demandes lentes', '느린 요청'), 'srv' => tr('server', 'serveur', '서버'), 'ghub' => tr('of which GitHub', 'dont GitHub', 'GitHub'), 'queue' => tr('waiting', 'attente', '대기'), 'none' => tr('no answer from the CMS', 'pas de réponse du CMS', '응답 없음'), 'page' => tr('The page is still arriving', 'La page arrive encore', '페이지를 불러오는 중'), 'film' => tr('The video is loading', 'La vidéo se charge', '영상을 불러오는 중'), 'imgs' => tr('Pictures loading', 'Images en train de se charger', '이미지를 불러오는 중'), 'make' => tr('of which reduced copies being made on the server', 'dont copies réduites en fabrication sur le serveur', '서버에서 축소본을 만드는 중'), 'lost' => tr('The server does not answer', 'Le serveur ne répond pas', '서버가 응답하지 않습니다'), 'ask' => tr('Asking the server where it stands', 'Demande au serveur où il en est', '서버 상태 확인 중'), 'server' => tr('The server is preparing the site', 'Le serveur prépare le site', '서버가 사이트를 준비하는 중'), 'wait' => tr('about to start', 'il va commencer', '곧 시작'), 'left' => tr('Still to do', 'Reste à faire', '남은 작업'), 'what' => tr('picture sizes, picture analysis, film stills', 'tailles d’images, analyse des images, vignettes des films', '이미지 크기, 분석, 영상 썸네일'), 'stale' => tr('Something changed: the list of the works is being read again', 'Quelque chose a changé : la liste des œuvres est relue', '변경 사항을 다시 읽는 중'), 'tr' => tr('Texts to translate', 'Textes à traduire', '번역할 글'), 'ready' => tr('Ready: nothing in progress', 'Prêt : rien en cours', '준비 완료'), 'pic' => tr('picture', 'image', '이미지'), 'req' => ['tag' => tr('Renaming', 'Renommage', '이름 바꾸는 중'), 'sq' => tr('Saving the square', 'Enregistrement du carré', '정사각형 저장 중'), 'star' => tr('Saving the star', 'Enregistrement de l’étoile', '별표 저장 중'), 'hide' => tr('Showing or hiding', 'Affichage ou masquage', '표시 변경 중'), 'del' => tr('Deleting', 'Suppression', '삭제 중'), 'crop' => tr('Cropping', 'Recadrage', '자르는 중'), 'cut' => tr('Removing the line', 'Suppression de la bande', '선 제거 중'), 'pic' => tr('Changing a picture', 'Modification d’une image', '이미지 변경 중'), 'still' => tr('Sending a picture taken from the film', 'Envoi d’une image prise dans le film', '영상 이미지를 보내는 중'), 'stills' => tr('Saving the moments of the pictures', 'Enregistrement des moments des images', '이미지 시점 저장 중'), 'passages' => tr('Saving the reel clips', 'Enregistrement des extraits de la reel', '릴 구간 저장 중'), 'fields' => tr('Saving the texts', 'Enregistrement des textes', '글 저장 중'), 'upload' => tr('Sending a file', 'Envoi d’un fichier', '파일 보내는 중'), 'undo' => tr('Undoing', 'Annulation', '되돌리는 중'), 'redo' => tr('Redoing', 'Rétablissement', '다시 실행 중'), 'ed' => tr('Reading the film and its pictures again', 'Relecture du film et de ses images', '영상과 이미지를 다시 읽는 중'), 'edges' => tr('Looking for lines along the edges', 'Recherche de bandes au bord des images', '가장자리 선 찾는 중'), 'bname' => tr('Reading a video name from Bunny', 'Lecture du nom d’une vidéo chez Bunny', 'Bunny 영상 이름 읽는 중'), 'prep' => tr('The server prepares the pictures (20 s rounds)', 'Le serveur prépare les images (par tranches de 20 s)', '서버가 이미지를 준비하는 중'), 'maj' => tr('Updating the site', 'Mise à jour du site', '사이트 업데이트 중'), 'other' => tr('Request', 'Demande au serveur', '요청')]], JSON_UNESCAPED_UNICODE) . ')});cmsStep(' . json_encode(tr('List', 'Liste', '목록'), JSON_UNESCAPED_UNICODE) . ')</script>';
  echo langbar(); $hs_ = hist_load(); echo '<button type="button" id="redo"' . ($hs_['redo'] ? '' : ' hidden') . ' title="' . tr('Redo what was undone', 'Rétablir ce qui a été annulé', '') . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l5 5-5 5M20 11H10a5 5 0 0 0 0 10h2"/></svg><span>' . tr('Redo', 'Rétablir', '') . '</span></button><button type="button" id="undo"' . ($hs_['done'] ? '' : ' hidden') . ' data-k="' . e(csrf()) . '" title="' . tr('Undo the last save', 'Annuler le dernier enregistrement', '') . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l-5 5 5 5M4 11h10a5 5 0 0 1 0 10h-2"/></svg><span>' . tr('Undo', 'Annuler', '') . '</span></button><small id="autos" aria-live="polite"></small>'; $mj_ = maj_state(); if ($mj_['old']) echo '<script>addEventListener("load",function(){fetch("cms.php?latest=1",{credentials:"same-origin"}).then(r=>r.json()).then(j=>{const b=document.querySelector("header .upd");if(b)b.classList.toggle("new",j.new)}).catch(()=>{})})</script>'; echo '<button type="button" class="ic upd' . ($mj_['latest'] && $mj_['have'] && strncmp($mj_['latest'], $mj_['have'], 40) !== 0 ? ' new' : '') . '" id="upd" data-v="' . e(installed_label()) . '" aria-label="' . tr('Update the site', 'Mettre à jour le site', '사이트 업데이트') . '" data-k="' . e(csrf()) . '">' . ICON_UPD . '</button>'; } ?></header><p class="msg" id="updmsg" hidden></p>
<?php
if ($SETUP && !$READY) { $first = true; ?>
  <form method="post" autocomplete="off"><h1><?php echo $first ? tr('Install the CMS', 'Installer le CMS', 'CMS 설치') : tr('Password and token', 'Mot de passe et jeton', '비밀번호와 토큰'); ?></h1><?php if (!empty($err)) echo '<p class="msg">' . e($err) . '</p>'; ?>
  <?php if ($first) { ?><p><?= tr('The installation code is in the file <b>code-installation.php</b>, next to cms.php on the server. Open it by FTP (in FileZilla: right click, View/Edit).', "Le code d'installation est dans le fichier <b>code-installation.php</b>, à côté de cms.php sur le serveur. Ouvre-le par FTP (dans FileZilla : clic droit, Afficher/Éditer).", '설치 코드는 서버에서 cms.php 옆에 있는 <b>code-installation.php</b> 파일에 있습니다. FTP로 열어 주세요 (FileZilla에서 오른쪽 클릭, 보기/편집).') ?></p>
  <p><input type="text" name="code" placeholder="XXXX-XXXX-XXXX" autocapitalize="characters" spellcheck="false"></p><?php } else { ?><input type="hidden" name="k" value="<?php echo e(csrf()); ?>"><?php } ?>
  <p><?= tr('Password (10 characters at least)', 'Mot de passe (10 caractères au moins)', '비밀번호 (10자 이상)') ?><br><input type="password" name="pw1" autocomplete="new-password"></p>
  <p><?= tr('Once again', 'Encore une fois', '한 번 더') ?><br><input type="password" name="pw2" autocomplete="new-password"></p>
  <p><?= tr('GitHub token', 'Jeton GitHub', 'GitHub 토큰') ?><?php if (!$first) echo ' <small>' . tr('(empty: unchanged)', '(vide : inchangé)', '(비우면 유지)') . '</small>'; ?><br><input type="password" name="token" autocomplete="off" spellcheck="false"><br>
  <small><a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener"><?= tr('Make a token on GitHub', 'Faire un jeton sur GitHub', 'GitHub에서 토큰 만들기') ?></a> · <?= tr('Only jayjayjayp/s · Contents: Read and write', 'jayjayjayp/s seulement · Contents : Read and write', 'jayjayjayp/s만 · Contents: Read and write') ?></small></p>
  <button><?= tr('Save', 'Enregistrer', '저장') ?></button></form>
    </body></html><?php exit; }
if (!signed_in()) { ?>
  <form method="post"><h1><?= tr('Sign in', 'Entrer', '로그인') ?></h1><?php if (!empty($err)) echo '<p class="msg">' . e($err) . '</p>'; ?>
  <?php if (!empty($SEC['pk'])) { ?><p><button type="button" id="pkgo"><?= tr('Enter with a passkey', 'Entrer avec une passkey', '패스키로 들어가기') ?></button> <small id="pkmsg"></small></p><p><small><?= tr('or with the password', 'ou avec le mot de passe', '또는 비밀번호로') ?></small></p><?php } ?>
  <input type="password" name="password" autocomplete="current-password"<?= empty($SEC['pk']) ? ' autofocus' : '' ?>><br><button><?= tr('Sign in', 'Entrer', '로그인') ?></button></form>
  <?php if (!empty($SEC['pk'])) { ?><script>/* passkeys: the same code adds a device (Settings, Access) and enters with it (the sign-in page) */
const PK=(()=>{ const enc=b=>btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,''), dec=s=>Uint8Array.from(atob(s.replace(/-/g,'+').replace(/_/g,'/')+'==='.slice((s.length+3)%4)),c=>c.charCodeAt(0));
  const post=(do_,o)=>fetch('cms.php?pk='+do_,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(o||{})}).then(r=>r.json());
  /* the secret kept in this browser when the device has no PRF: under a key the browser cannot export */
  const db=()=>new Promise((ok,ko)=>{ const r=indexedDB.open('jjpous-cms',1); r.onupgradeneeded=()=>r.result.createObjectStore('pk'); r.onsuccess=()=>ok(r.result); r.onerror=()=>ko(r.error); });
  const idb=(mode,f)=>db().then(d=>new Promise((ok,ko)=>{ const t=d.transaction('pk',mode), st=t.objectStore('pk'), r=f(st); t.oncomplete=()=>ok(r&&r.result); t.onerror=()=>ko(t.error); }));
  const keep=async(id,secret)=>{ const key=await crypto.subtle.generateKey({name:'AES-GCM',length:256},false,['encrypt','decrypt']), iv=crypto.getRandomValues(new Uint8Array(12)), c=await crypto.subtle.encrypt({name:'AES-GCM',iv},key,secret); await idb('readwrite',st=>st.put({key,iv,c},id)); };
  const back=async id=>{ const x=await idb('readonly',st=>st.get(id)); if(!x) return null; return new Uint8Array(await crypto.subtle.decrypt({name:'AES-GCM',iv:x.iv},x.key,x.c)); };
  const prfOf=r=>{ const x=r.getClientExtensionResults&&r.getClientExtensionResults(); return x&&x.prf&&x.prf.results&&x.prf.results.first? new Uint8Array(x.prf.results.first) : null; };
  return {
    async add(k,password,name){ const o=await post('add-options',{k,password}); if(!o.ok) return o.msg; const pk=o.publicKey;
      pk.challenge=dec(pk.challenge); pk.user.id=dec(pk.user.id); pk.excludeCredentials=(pk.excludeCredentials||[]).map(c=>({type:c.type,id:dec(c.id)})); pk.extensions.prf.eval.first=dec(pk.extensions.prf.eval.first);
      const c=await navigator.credentials.create({publicKey:pk}); const id=enc(c.rawId); let secret=prfOf(c), kind='prf';
      if(!secret&&c.getClientExtensionResults().prf&&c.getClientExtensionResults().prf.enabled){ try{ const o2=await post('login-options'); const g=await navigator.credentials.get({publicKey:{challenge:dec(o2.publicKey.challenge),rpId:o2.publicKey.rpId,userVerification:'required',allowCredentials:[{type:'public-key',id:c.rawId}],extensions:{prf:{eval:{first:dec(o.prfsalt)}}}}}); secret=prfOf(g); }catch(e){} }
      if(!secret){ secret=crypto.getRandomValues(new Uint8Array(32)); kind='device'; await keep(id,secret); }
      const r=await post('add',{k,id,clientDataJSON:enc(c.response.clientDataJSON),attestationObject:enc(c.response.attestationObject),secret:enc(secret),kind,name}); return r.ok? '' : r.msg; },
    async login(){ const o=await post('login-options'); if(!o.ok) return o.msg; const pk=o.publicKey; pk.challenge=dec(pk.challenge); pk.extensions.prf.eval.first=dec(pk.extensions.prf.eval.first);
      const g=await navigator.credentials.get({publicKey:pk}); const id=enc(g.rawId); let secret=prfOf(g); if(!secret){ try{ secret=await back(id); }catch(e){} }
      const r=await post('login',{id,clientDataJSON:enc(g.response.clientDataJSON),authenticatorData:enc(g.response.authenticatorData),signature:enc(g.response.signature),secret:secret?enc(secret):''}); return r.ok? '' : r.msg; },
    remove:(k,id)=>post('remove',{k,id}).then(()=>idb('readwrite',st=>st.delete(id)).catch(()=>{})) }; })();
</script><script>document.getElementById('pkgo').addEventListener('click',async()=>{ const m=document.getElementById('pkmsg'); m.textContent='…'; try{ const e=await PK.login(); if(e){ m.textContent=e; return; } location.reload(); }catch(x){ m.textContent=<?= json_encode(tr('Cancelled.', 'Annulé.', '취소됨.'), JSON_UNESCAPED_UNICODE) ?>; } });</script><?php } ?></body></html><?php exit; }
if ($TOKEN === '') { echo '<p class="msg">' . tr('The CMS needs a GitHub token to save: <a href="cms.php?settings#acces">add it here</a>.', 'Le CMS a besoin d\'un jeton GitHub pour enregistrer : <a href="cms.php?settings#acces">ajoute-le ici</a>.', 'CMS에서 저장하려면 GitHub 토큰이 필요합니다. <a href="cms.php?setup">여기에서 추가해 주세요</a>.') . '</p></body></html>'; exit; }
/* the rail: on the left the parts of what is open (their titles never move), on the right the part chosen. The - and the + slide along it, as on the site */
$BACKTO = PG === 'work' ? 'cms.php#s-' . $slug : (PG === 'sub' ? ($slug ? "cms.php?w=$slug" : (in_array($site, ['portfolio', 'cv'], true) ? 'cms.php?folio' : 'cms.php?settings#' . ($site === 'site' ? 'about' : $site))) : ''); /* none on the list of works: Settings is in the header (JJ, 29/12) */
echo '<div id="pm"><button type="button" class="mi" aria-label="' . tr('Back', 'Revenir', '뒤로') . '"' . ($BACKTO !== '' ? ' data-to="' . e($BACKTO) . '"' : '') . '><svg viewBox="-1 -1 2 2"><path d="M-1 0H1"/></svg></button><button type="button" class="pl" aria-label="' . tr('Open', 'Ouvrir', '열기') . '"><svg viewBox="-1 -1 2 2"><path d="M-1 0H1M0 -1V1"/></svg></button></div><i id="wait"></i><noscript><style>body.app #rail{opacity:1!important}</style></noscript><main id="rail">';
if (in_array(PG, ['work', 'settings'], true)) { echo '<nav id="side"><div id="secs">' . (PG === 'work' ? '<button type="button" id="lt" aria-label="' . tr('List of works', 'Liste des œuvres', '작품 목록') . '"><svg viewBox="0 0 28 14"><path d="M0 1h18M0 7h18M0 13h18"/><path class="d d1" d="M21 0h2v2h-2zM21 6h2v2h-2zM21 12h2v2h-2z"/><path class="d d2" d="M25.5 0h2v2h-2zM25.5 6h2v2h-2zM25.5 12h2v2h-2z"/></svg></button>' : '') . '</div>';
  if (PG === 'work') { echo '<div id="list">'; works_html($slug); echo '</div>'; }
  echo '</nav>'; }
echo '<div id="cont">';
/* the header and the list go to the screen now; the rest follows as it is made */
if (signed_in() && $READY) { echo '<script>document.body.classList.add("rdy");try{sessionStorage.removeItem("cms:dir")}catch(e){}</script>'; step_(tr('Work', 'Œuvre', '작품')); }
if (isset($_GET['saved'])) echo '<p class="msg ok">' . tr('Password and token saved.', 'Mot de passe et jeton enregistrés.', '비밀번호와 토큰을 저장했습니다.') . '</p>';
if ($msg) echo '<p class="msg">' . e($msg) . '</p>';
$k = e(csrf());

if (PG === 'folio') folio_page();
elseif ($slug || $site) {
  $path = $slug ? "content/$slug/work.txt" : "content/_site/$site.txt";
  [$txt, $sha] = read_file($path);
  if ($txt === null) { echo '<p class="msg">' . tr('I cannot find this file on GitHub.', 'Je ne trouve pas ce fichier sur GitHub.', 'GitHub에서 이 파일을 찾을 수 없습니다.') . '</p>'; }
  else {
    $label = $slug ? (title_of($txt) ?: $slug) : ['site' => tr('Site settings', 'Réglages du site', '사이트 설정'), 'names' => tr('Names in Korean', 'Noms en coréen', '한국어 이름'), 'subtitles' => tr('Translations of the reel lines', 'Traductions des lignes de la reel', '릴 문구 번역'), 'portfolio' => tr('Portfolio', 'Portfolio', '포트폴리오'), 'cv' => tr('CV', 'CV', '이력서'), 'passages' => tr('Passages of the reel', 'Passages de la reel', '릴 구간')][$site] ?? $site;
    echo '<h1' . ($slug ? ' class="wt"' : '') . '>' . e($label) . '</h1>';
    if (isset($_GET['err'])) echo '<p class="msg">' . e($_GET['err']) . '</p>';
    if (($_GET['ok'] ?? '') === '0') { echo '<p class="ok">' . tr('Nothing changed.', "Rien n'a changé.", '바뀐 것이 없습니다.') . '</p>'; unset($_GET['ok']); }
    if (isset($_GET['ok'])) { $nf = (int)$_GET['ok']; echo '<p class="ok">' . (isset($_GET['prep']) ? tr($nf . ' file' . ($nf > 1 ? 's' : '') . ' added.', $nf . ' fichier' . ($nf > 1 ? 's' : '') . ' ajouté' . ($nf > 1 ? 's' : '') . '.', '파일 ' . $nf . '개를 추가했습니다.') : tr('Saved', 'Enregistré', '저장됨')) . '</p>'; }
    if ($slug && !field($txt, 'OFFLINE')) echo '<p class="see"><a href="' . ((!function_exists('rt_now') || rt_now() === 'new') ? '/' . ($LANG === 'en' ? '' : "$LANG/") . e($slug) . '/' : './#/' . e($slug)) . '" target="_blank">' . tr('See the page', 'Voir la page', '페이지 보기') . '</a></p>';
    ?>
    <?php if ($slug && !isset($_GET['raw'])) { $name = preg_replace('/[^a-z0-9\-]/', '', field($txt, 'IMAGES')[0] ?? $slug);
      $hide = array_map('intval', preg_split('/[\s,]+/', implode(',', field($txt, 'HIDE'))));
      /* the page as visitors see it, with its pencils: the texts, the player and the pictures are corrected right there */
      $pn_ = (!function_exists('rt_now') || rt_now() === 'new') ? '/' . ($LANG === 'en' ? '' : "$LANG/") . $slug . '/' : './#/' . $slug;
      if (!field($txt, 'OFFLINE')) echo '<section class="sec" id="page"><h2>Page</h2><iframe title="' . e($slug) . '" data-src="' . e($pn_) . '" allow="fullscreen"></iframe></section>';
      step_(tr('Films', 'Films', '영상'));
      if (($EC = ed_config($slug, $txt))) { step_(tr('Player', 'Lecteur', '플레이어')); echo '<link rel="preload" as="script" href="https://cdn.jsdelivr.net/npm/hls.js@1/dist/hls.min.js"><section class="sec" id="film"><h2>Film</h2><div id="ed">' . ED_WAIT . '</div><script>window.ED=' . json_encode($EC, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';</script><script src="cms.php?js=editor&amp;v=' . substr(md5_file(__FILE__), 0, 8) . '"></script></section>'; }
      step_(tr('Pictures', 'Images', '이미지'));
      echo '<section class="sec" id="pictures"><h2>' . tr('Pictures', 'Images', '이미지') . '</h2>'; ?>
      <form method="post" enctype="multipart/form-data" id="up"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="upload">
      <input type="file" name="f[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4" onchange="this.form.requestSubmit()">
      <br><small><?= tr('JPG, PNG, WebP, MP4', 'JPG, PNG, WebP, MP4', 'JPG, PNG, WebP, MP4') ?></small></form>
      <p id="prep" class="ok" style="color:#ff3b30"></p>
      <?php if ($EC) { ?><div id="edp"></div><?php } ?>
      <script>
      /* the pictures leave one at a time, made lighter in the browser first (3840 pixels at most, JPG, or PNG when the picture has transparency):
         a phone sends ten photos without waiting, and no server limit is reached */
      const T=<?= json_encode(['send' => tr('Sending', 'Envoi', '보내는 중'), 'of' => tr('of', 'sur', '/'), 'prep' => tr('Preparing the sizes…', 'Préparation des tailles…', '크기별 이미지를 준비하는 중…'), 'ready' => tr('The pictures are ready.', 'Les images sont prêtes.', '이미지가 준비되었습니다.')], JSON_UNESCAPED_UNICODE) ?>;
      document.getElementById('up').addEventListener('submit',async e=>{ const fm=e.target, files=[...fm.querySelector('input[type=file]').files]; if(!files.length) return;
        e.preventDefault(); const p=document.getElementById('prep'); let n=0, last='';
        for(const f of files){ p.textContent=T.send+' '+(n+1)+' '+T.of+' '+files.length+'…'; let blob=f, name=f.name;
          if(/^image\//.test(f.type)&&window.createImageBitmap){ try{ const b=await createImageBitmap(f), k=Math.min(1,3840/b.width), c=document.createElement('canvas');
              c.width=Math.round(b.width*k); c.height=Math.round(b.height*k); c.getContext('2d').drawImage(b,0,0,c.width,c.height);
              const t=document.createElement('canvas'), q=Math.min(1,96/Math.max(b.width,b.height)); t.width=Math.max(1,Math.round(b.width*q)); t.height=Math.max(1,Math.round(b.height*q));
              const tc=t.getContext('2d'); tc.drawImage(b,0,0,t.width,t.height); const px=tc.getImageData(0,0,t.width,t.height).data; let alpha=false;
              for(let i=3;i<px.length;i+=4) if(px[i]<255){ alpha=true; break; }   /* a transparent picture stays transparent: PNG */
              blob=await new Promise(ok=>c.toBlob(ok,alpha?'image/png':'image/jpeg',.92)); name=name.replace(/\.\w+$/,'')+(alpha?'.png':'.jpg'); }catch(err){ blob=f; } }
          const d=new FormData(); d.append('k',fm.k.value); d.append('a','upload'); d.append('f[]',blob,name);
          const r=await fetch(location.href,{method:'POST',body:d}); const t=await r.text(); const m=t.match(/class="msg">([^<]*)/); if(m){ last=m[1]; } else n++; }
        CMS.leave=1; location.href=location.pathname+location.search.replace(/[?&](ok|prep)=[^&]*/g,'')+'&ok='+n+'&prep=1'+(last?'&err='+encodeURIComponent(last):''); });
      </script>
      <?php /* every picture, by kind, with the same star and eye as on the page; the size on the grid under it */
        $STAR_ = '<svg viewBox="0 0 24 24"><path d="M12 3.2l2.6 5.5 6 .8-4.4 4.2 1.1 6L12 16.8l-5.3 2.9 1.1-6-4.4-4.2 6-.8z"/></svg>'; $EYE_ = '<svg viewBox="0 0 24 24"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><line class="x" x1="4" y1="20" x2="20" y2="4"/></svg>';
        $BIN_ = '<svg viewBox="0 0 24 24"><path d="M4 7h16M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13M10 11v5.5M14 11v5.5"/></svg>';
        $CROP_ = '<svg viewBox="0 0 24 24"><path d="M6 2v16h16M2 6h16v16"/></svg>';
        $SQ_ = sq_all($slug); $hd_ = marks($txt, 'HIDE'); $st_ = stars($txt, $name); $by_ = ['grid' => [], 'space' => [], 'making' => []]; foreach (all_pics($name) as $x) $by_[$x['kind']][] = $x;
        /* the pictures of the film in the order of the film (the first film, then the next); those without a known moment stay first, as numbered */
        $at_ = []; foreach (($EC['stills'] ?? []) as $w_) $at_[$w_['n']] = [$w_['f'], $w_['t']];
        usort($by_['grid'], fn($a, $b) => (($a['clip'] ? null : ($at_[$a['n']] ?? null)) ?? [0, 0]) <=> (($b['clip'] ? null : ($at_[$b['n']] ?? null)) ?? [0, 0])); $rk_ = fn($x) => in_array(tag_of($x['file']), ['poster', 'affiche'], true) ? 0 : (is_photo($x['file']) ? 1 : 2); usort($by_['grid'], fn($a, $b) => $rk_($a) <=> $rk_($b)); ?>
      <div id="grid">
      <?php foreach (['grid' => '', 'space' => tr('Installation views', 'Vues de l’installation', ''), 'making' => 'Making of'] as $kd => $kt) if ($by_[$kd]) { if ($kt !== '') echo '<h3>' . $kt . '</h3>'; echo '<div class="pics">'; foreach ($by_[$kd] as $x) {
        $of_ = in_array($x['key'], $hd_, true); $o_ = "$IMG/$name/" . $x['file'];
        if ($x['clip']) $u_ = "img/$name/" . $x['file'] . '?v=' . (int)@filemtime($o_); else { $u_ = thumb($name, $x['file']); if (strpos($u_, '?') === false) $u_ .= '?v=' . (int)@filemtime($o_); }
        echo '<figure' . ($x['n'] && !$x['clip'] ? ' id="p' . $x['n'] . '"' : '') . ' class="' . ($of_ ? 'off' : '') . '" data-f="' . e($x['file']) . '"' . (!$x['clip'] && ($z_ = @getimagesize($o_)) ? ' data-px="' . $z_[0] . 'x' . $z_[1] . '"' : '') . (!$x['clip'] && ($kd === 'making' || ($kd === 'grid' && $x['n'])) ? ' data-sq="' . (isset($SQ_[$kd === 'making' ? $x['file'] : $x['n']]) ? implode(',', $SQ_[$kd === 'making' ? $x['file'] : $x['n']]) : '') . '"' : '') . '><div' . ($x['clip'] ? clip_room($name, $x) : '') . '>' . ($x['clip'] ? '<video src="' . e($u_) . '"' . (@filemtime(clip_still($name, $x['file'])) >= (int)@filemtime("$IMG/$name/" . $x['file']) ? '' : ' data-np="1"') . ' muted loop playsinline autoplay controls preload="auto"></video>' : '<img loading="lazy" src="' . e($u_) . '"' . pic_room($o_) . ' alt="">')
          . '<span><button type="button" data-w="star" aria-label="' . tr('Star', 'Étoile', '') . '"' . (($po_ = in_array(tag_of($x['file']), ['poster', 'affiche'], true)) ? ' disabled' : '') . ' class="' . ($po_ || in_array($x['key'], $st_, true) ? 'on' : '') . '">' . $STAR_ . '</button><button type="button" data-w="hide" aria-label="' . tr('Hide', 'Cacher', '') . '">' . $EYE_ . '</button>' . ($x['clip'] ? '' : '<button type="button" data-w="crop" aria-label="' . tr('Crop', 'Recadrer', '') . '" title="' . tr('Crop', 'Recadrer', '') . '">' . $CROP_ . '</button>') . '<button type="button" data-w="del" aria-label="' . tr('Remove', 'Supprimer', '삭제') . '" title="' . tr('Remove', 'Supprimer', '삭제') . '">' . $BIN_ . '</button></span></div>';
        if ($x['clip']) echo '<small>' . tr('Video clip', 'Clip vidéo', '') . ' · ' . e($x['file']) . e(clip_info("$IMG/$name/" . $x['file'])) . '</small>';
        if (!$x['clip']) echo '<input type="text" class="tg" value="' . e(tag_of($x['file'])) . '" placeholder="' . tr('tag: making, poster, in space…', 'tag : making, poster, in space…', '') . '" maxlength="30" spellcheck="false" autocapitalize="off" enterkeyhint="done">';
        echo '</figure>'; } echo '</div>'; } ?>
      <script>
      /* the clips play in a loop; one that cannot be played says why under its name */
      document.querySelectorAll('#grid video').forEach(v=>{
        let said=false, again=0;
        /* a clip that plays says nothing; one that fails is loaded once more before it is reported */
        v.addEventListener('playing',()=>{ said=false; v.closest('figure').querySelectorAll('.why').forEach(x=>x.remove()); });
        const why=()=>{ if(!again){ again=1; setTimeout(()=>{ v.load(); v.muted=true; v.play().catch(()=>{}); },800); return; } if(said) return; said=true; const p=document.createElement('small'); p.className='why'; p.style.cssText='display:block;color:#f66'; v.closest('figure').appendChild(p);
          const er=v.error? ' ('+v.error.code+(v.error.message? ' : '+v.error.message : '')+')' : ' ('+v.networkState+')';
          fetch(v.src,{method:'HEAD'}).then(r=>{ p.textContent=r.ok? <?= json_encode(tr('This browser cannot read this file.', 'Ce navigateur ne sait pas lire ce fichier.', '')) ?>+er : <?= json_encode(tr('The server refuses this file: error ', 'Le serveur refuse ce fichier : erreur ', '')) ?>+r.status; if(r.status===403) fetch('cms.php?why='+encodeURIComponent(new URL(v.src).pathname.replace(/^.*\/(img\/)/,'$1')),{cache:'no-store',credentials:'same-origin'}).then(a=>a.text()).then(t=>{ const d=document.createElement('pre'); d.className='why'; d.style.cssText='font-size:11px;white-space:pre-wrap;max-width:600px;color:#aaa;user-select:all'; d.textContent=t; p.after(d); }); },()=>{ p.textContent=<?= json_encode(tr('No answer from the server.', 'Pas de réponse du serveur.', '')) ?>; }); };
        v.addEventListener('error',why); if(v.error||v.networkState===3) why();
        v.muted=true; v.play().catch(()=>{});
      });
      /* a clip without its still: one is taken at its middle and sent, one clip after the other, without a word */
      (async()=>{ for(const v of document.querySelectorAll('#grid video[data-np]')){ try{
            const s=document.createElement('video'); s.muted=true; s.playsInline=true; s.preload='auto';
            const wait=ev=>new Promise((ok,no)=>{ const t=setTimeout(no,30000); s.addEventListener(ev,()=>{ clearTimeout(t); ok(); },{once:true}); s.addEventListener('error',()=>{ clearTimeout(t); no(); },{once:true}); });
            let p=wait('loadeddata'); s.src=v.src; await p; p=wait('seeked'); s.currentTime=s.duration/2; await p;
            const k=Math.min(1,1280/s.videoWidth), c=document.createElement('canvas'); c.width=Math.round(s.videoWidth*k); c.height=Math.round(s.videoHeight*k); c.getContext('2d').drawImage(s,0,0,c.width,c.height);
            const b=await new Promise(ok=>c.toBlob(ok,'image/jpeg',.86)), d=new FormData(); d.append('k',<?= json_encode($k) ?>); d.append('a','clipimg'); d.append('file',v.closest('figure').dataset.f); d.append('img',b,'still.jpg');
            await fetch(location.href.split('#')[0],{method:'POST',body:d,credentials:'same-origin'}); const d_=v.parentNode; if(!d_.classList.contains('ready')) d_.style.backgroundImage='url('+URL.createObjectURL(b)+')'; s.removeAttribute('src'); s.load();
          }catch(e){} } })();
      </script>
      </div>
      <script>
      (function(){ const box=document.getElementById('grid'), K=<?= json_encode($k) ?>, OK=<?= json_encode(tr('Saved', 'Enregistré', '')) ?>, NO=<?= json_encode(tr('Not saved', 'Non enregistré', '')) ?>, DEL=<?= json_encode(tr('Remove?', 'Supprimer ?', '삭제할까요?'), JSON_UNESCAPED_UNICODE) ?>;
        const say=(t,bad)=>{ let s=document.getElementById('saved'); if(!s){ s=document.createElement('div'); s.id='saved'; s.style.cssText='position:fixed;right:20px;bottom:16px;font-size:13px;opacity:0;transition:opacity .4s;z-index:9'; document.body.appendChild(s); } s.textContent=t; s.style.opacity=bad?1:.7; s.style.color=bad?'#ff6b60':''; s.style.fontSize=bad?'16px':'13px'; clearTimeout(s._t); s._t=setTimeout(()=>s.style.opacity=0,bad?12000:1800); };
        let q=Promise.resolve();   /* one at a time: each one is a new version of the same file */
        const send=(fg,k,v,back,done)=>{ q=q.then(async()=>{ const fd=new FormData(); fd.set('k',K); fd.set('a','pic'); fd.set('ajax','1'); fd.set('file',fg.dataset.f); fd.set(k,v);
          try{ const ask=async()=>{ const r=await fetch(location.href.split('#')[0],{method:'POST',body:fd,credentials:'same-origin'}), x=await r.text(); try{ return JSON.parse(x); }catch(z){ throw new Error('HTTP '+r.status+' : '+x.replace(/<(style|script)[\s\S]*?<\/\1>|<[^>]+>/g,' ').replace(/\s+/g,' ').trim().slice(0,200)); } };
          let a; try{ a=await ask(); }catch(z){ if(k!=='sq') throw z; await new Promise(r=>setTimeout(r,1500)); a=await ask(); }   /* placing the square again changes nothing twice */
          const u=document.getElementById('undo'); if(u&&a.ok) u.hidden=false; const rd=document.getElementById('redo'); if(rd&&a.ok) rd.hidden=true; if(a.gone) fg.remove(); if(!a.ok) throw new Error(a.msg||''); if(a.file) fg.dataset.f=a.file; if(done) done(a); say(OK); const f=document.querySelector('#page iframe'); if(f&&f.src){ f.dataset.src=f.getAttribute('src'); f.removeAttribute('src'); } }
          catch(e){ back(); say(NO+(e.message? ' : '+e.message : ''),1); } }); };
        /* the crop tool: the whole picture on black, a frame to draw with its edges and corners; what is outside is erased from the file */
        const cropper=fg=>{ const src='cms.php?w=1600&pv='+encodeURIComponent(<?= json_encode($name . '/') ?>+fg.dataset.f), px=(fg.dataset.px||'').split('x').map(Number), wide=()=>px[0]||im.naturalWidth, high=()=>px[1]||im.naturalHeight;
          const o=document.createElement('div'); o.style.cssText='position:fixed;inset:0;z-index:99;background:#000;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px';
          o.innerHTML='<div style="position:relative;line-height:0;overflow:hidden;margin:0 14px"><img alt="" draggable="false" style="max-width:calc(100vw - 28px);max-height:calc(100vh - 130px);height:auto;width:auto"><i style="position:absolute;inset:0;border:1px solid white;box-shadow:0 0 0 9999px rgba(0,0,0,.65);cursor:move;touch-action:none"></i></div><small style="color:#999"></small><div style="display:flex;gap:2em"><button type="button" data-ok disabled></button><button type="button" data-no></button></div>';
          const im=o.querySelector('img'), fr=o.querySelector('i'), size=o.querySelector('small'), ok=o.querySelector('[data-ok]'), no=o.querySelector('[data-no]'); ok.textContent=<?= json_encode(tr('Crop', 'Recadrer', ''), JSON_UNESCAPED_UNICODE) ?>; no.textContent=<?= json_encode(tr('Cancel', 'Annuler', '')) ?>;
          let v=[0,0,1,1];   /* left, top, right, bottom, as shares of the picture */
          const draw=()=>{ Object.assign(fr.style,{left:v[0]*100+'%',top:v[1]*100+'%',right:(1-v[2])*100+'%',bottom:(1-v[3])*100+'%'}); size.textContent=Math.round((v[2]-v[0])*wide())+' × '+Math.round((v[3]-v[1])*high())+' px'; ok.disabled=!(v[0]>0||v[1]>0||v[2]<1||v[3]<1); };
          [['0%','0%'],['50%','0%'],['100%','0%'],['0%','50%'],['100%','50%'],['0%','100%'],['50%','100%'],['100%','100%']].forEach(([x,y])=>{ const h=document.createElement('b'); h.dataset.s=(x==='0%'?'l':x==='100%'?'r':'')+(y==='0%'?'t':y==='100%'?'b':'');
            h.style.cssText='position:absolute;width:32px;height:32px;touch-action:none;left:'+x+';top:'+y+';transform:translate(-'+x+',-'+y+');cursor:'+({lt:'nwse',rb:'nwse',rt:'nesw',lb:'nesw',l:'ew',r:'ew',t:'ns',b:'ns'})[h.dataset.s]+'-resize';
            const m=document.createElement('s'); m.style.cssText='position:absolute;width:10px;height:10px;background:#fff;left:'+x+';top:'+y+';transform:translate(-'+x+',-'+y+')'; h.appendChild(m); fr.appendChild(h); });
          fr.addEventListener('pointerdown',e=>{ e.preventDefault(); const h=e.target.closest('b'), s=h? h.dataset.s : '', r=im.getBoundingClientRect(), x0=e.clientX, y0=e.clientY, w=v.slice(), mw=Math.min(1,40/wide()), mh=Math.min(1,40/high()), lim=(n,a,b)=>Math.max(a,Math.min(b,n)); fr.setPointerCapture(e.pointerId);
            const move=m=>{ const dx=(m.clientX-x0)/r.width, dy=(m.clientY-y0)/r.height;
              if(!s){ const a=lim(dx,-w[0],1-w[2]), b=lim(dy,-w[1],1-w[3]); v=[w[0]+a,w[1]+b,w[2]+a,w[3]+b]; }
              else { v=w.slice(); if(s.includes('l')) v[0]=lim(w[0]+dx,0,w[2]-mw); if(s.includes('r')) v[2]=lim(w[2]+dx,w[0]+mw,1); if(s.includes('t')) v[1]=lim(w[1]+dy,0,w[3]-mh); if(s.includes('b')) v[3]=lim(w[3]+dy,w[1]+mh,1); } draw(); };
            const up=()=>{ fr.removeEventListener('pointermove',move); fr.removeEventListener('pointerup',up); fr.removeEventListener('pointercancel',up); };
            fr.addEventListener('pointermove',move); fr.addEventListener('pointerup',up); fr.addEventListener('pointercancel',up); });
          const close=()=>{ o.remove(); removeEventListener('keydown',key,true); }, key=e=>{ if(e.key==='Escape'){ e.preventDefault(); e.stopPropagation(); close(); } }; addEventListener('keydown',key,true); no.onclick=close;
          ok.onclick=()=>{ const val=v.map(n=>n.toFixed(5)).join(','); close(); fg.style.opacity=.35;
            send(fg,'crop',val,()=>fg.style.opacity='',()=>{ fg.style.opacity=''; fg.dataset.sq=''; const t=fg.querySelector(':scope>div>img'); if(t){ t.removeAttribute('style'); t.src=src+'&v='+Date.now(); } delete fg.dataset.px; }); };
          im.onload=draw; im.src=src+'&v='+Date.now(); document.body.appendChild(o); };
        box.addEventListener('click',e=>{ const b=e.target.closest('button[data-w]'); if(!b) return; const fg=b.closest('figure'); if(b.dataset.w==='crop'){ cropper(fg); return; } if(b.dataset.w==='del'){ if(confirm(DEL)){ fg.style.opacity=.35; send(fg,'del','1',()=>fg.style.opacity='',a=>{ const n=+((fg.id||'').slice(1)); fg.remove(); if(a.film&&n&&box.unmark) box.unmark(n); }); } return; }
          const hide=b.dataset.w==='hide', t=()=>hide? fg.classList.toggle('off') : b.classList.toggle('on'); t(); send(fg,b.dataset.w,'1',t); });
        /* the word at the end of the name: saved on Enter or on leaving the field; the page then sorts the picture where it belongs */
        box.addEventListener('keydown',e=>{ if(e.key==='Enter'&&e.target.classList.contains('tg')){ e.preventDefault(); const all=[...box.querySelectorAll('.tg')], nx=all[all.indexOf(e.target)+1]; e.target.blur(); if(nx) nx.focus(); } });
        box.queue=f=>{ q=q.then(f); };
        box.addEventListener('change',e=>{ const i=e.target; if(!i.classList.contains('tg')) return; i.value=i.value.replace(/\d+/g,'').replace(/[\s_-]+$/,'').trim(); const fg=i.closest('figure'); fg.style.opacity=.35;
          send(fg,'tag',i.value,()=>{ fg.style.opacity=''; i.value=i.defaultValue; },a=>{ fg.style.opacity=''; if(a.same){ i.value=i.defaultValue; return; } i.defaultValue=i.value; if(/^photos?$/i.test(i.value)&&fg.id&&box.unmark) box.unmark(+fg.id.slice(1)); document.dispatchEvent(new Event('cms:pics')); }); });
        try{ const y=sessionStorage.getItem('cms:sc'); if(y!==null){ sessionStorage.removeItem('cms:sc'); addEventListener('load',()=>setTimeout(()=>CMS.sc().scrollTop=+y,300)); } }catch(x){}
        /* the square: as large as the picture allows, slid along its free side; sizes in %, so it follows the window */
        const squares=()=>box.querySelectorAll('figure[data-sq]>div>img').forEach(im=>{ if(im.parentNode.querySelector('.sq')) return; const fg=im.closest('figure'); const sq=document.createElement('i'); sq.className='sq'; im.after(sq);
          const ico=fg.querySelector(':scope>div>span'), mid=()=>{ if(!ico) return; ico.style.left=(parseFloat(sq.style.left)+parseFloat(sq.style.width)/2)+'%'; ico.style.top=(parseFloat(sq.style.top)+parseFloat(sq.style.height)/2)+'%'; };
          const set=()=>{ const W=im.naturalWidth, H=im.naturalHeight; if(!W) return; const w=Math.min(1,H/W)*100, h=Math.min(1,W/H)*100;
            const c=fg.dataset.sq? fg.dataset.sq.split(',').map(Number) : [.5,.5], at=(v,s)=>Math.max(0,Math.min(100-s,v*100-s/2));
            Object.assign(sq.style,{display:'block',width:w+'%',height:h+'%',left:at(c[0],w)+'%',top:at(c[1],h)+'%',touchAction:W>H?'pan-y':'none'}); mid(); };
          im.addEventListener('load',set); if(im.complete) set();
          sq.addEventListener('pointerdown',e=>{ e.preventDefault(); sq.setPointerCapture(e.pointerId); const r=im.getBoundingClientRect(), x=e.clientX, y=e.clientY, l=parseFloat(sq.style.left), t=parseFloat(sq.style.top), mx=100-parseFloat(sq.style.width), my=100-parseFloat(sq.style.height);
            const move=m=>{ sq.style.left=Math.max(0,Math.min(mx,l+(m.clientX-x)/r.width*100))+'%'; sq.style.top=Math.max(0,Math.min(my,t+(m.clientY-y)/r.height*100))+'%'; mid(); };
            const up=()=>{ sq.removeEventListener('pointermove',move); sq.removeEventListener('pointerup',up); sq.removeEventListener('pointercancel',up);
              const L=parseFloat(sq.style.left), T=parseFloat(sq.style.top); if(Math.abs(L-l)<.05&&Math.abs(T-t)<.05) return;
              const was=fg.dataset.sq, v=((L+parseFloat(sq.style.width)/2)/100).toFixed(4)+','+((T+parseFloat(sq.style.height)/2)/100).toFixed(4); fg.dataset.sq=v; send(fg,'sq',v,()=>{ fg.dataset.sq=was; set(); }); };
            sq.addEventListener('pointermove',move); sq.addEventListener('pointerup',up); sq.addEventListener('pointercancel',up); }); });
        /* a picture still coming: a white line under it, as on the site, drawn from left to right, complete when the picture is there */
        const see=new IntersectionObserver(es=>es.forEach(e=>{ if(e.isIntersecting){ see.unobserve(e.target); e.target.classList.add('going'); } }),{rootMargin:'300px 0px'});
        const lines=()=>box.querySelectorAll('figure>div').forEach(d=>{ const m=d.querySelector('video')||d.querySelector('img'); if(!m) return; const done=()=>d.classList.add('done'), video=m.tagName==='VIDEO';
          if(video){ const ready=()=>{ d.classList.add('ready'); done(); }; if(m.readyState>=2) ready(); else m.addEventListener('loadeddata',ready); }
          if(video? m.readyState>=2 : m.complete) return done(); see.observe(d); m.addEventListener(video? 'loadeddata' : 'load',done,{once:true}); m.addEventListener('error',done,{once:true}); });
        /* a line found along an edge: a button under the picture; nothing is cut without it */
        const edges=async()=>{ let j; try{ j=await (await fetch('cms.php?edges='+encodeURIComponent(<?= json_encode($slug) ?>),{cache:'no-store',credentials:'same-origin'})).json(); }catch(e){ return; }
          const S={t:<?= json_encode(tr('top', 'en haut', '')) ?>,b:<?= json_encode(tr('bottom', 'en bas', '')) ?>,l:<?= json_encode(tr('left', 'à gauche', '')) ?>,r:<?= json_encode(tr('right', 'à droite', '')) ?>};
          box.querySelectorAll('figure[data-f]').forEach(fg=>{ const s=j[fg.dataset.f]; if(!s||fg.querySelector('.cut')) return; const b=document.createElement('button'); b.type='button'; b.className='cut'; b.style.cssText='display:block;margin-top:4px;color:#f66';
            b.textContent=<?= json_encode(tr('Line', 'Bande', '')) ?>+' '+Object.keys(s).map(k=>S[k]+' ('+s[k]+' px)').join(', ')+' : '+<?= json_encode(tr('remove', 'supprimer', '')) ?>;
            b.onclick=()=>{ b.disabled=true; send(fg,'cut','1',()=>b.disabled=false,()=>again()); }; fg.appendChild(b); }); };
        squares(); lines(); edges();
        /* the film over the pictures: the same timeline as on the page. What it changes shows in the grid under it; it is read again at each visit of this part */
        const pl=document.getElementById('edp'); if(!pl) return; let ed=null, seen=false, turn=0;
        /* what the server now shows is laid over the grid: the pictures already there stay as they are (moved if their place changed), only the new are added */
        const morph=fresh=>{ const act=document.activeElement, at=act&&box.contains(act)? [act.selectionStart,act.selectionEnd] : null, end=box.querySelector(':scope>script'),
            title=p=>p.previousElementSibling&&p.previousElementSibling.tagName==='H3'? p.previousElementSibling.textContent : '',
            old=new Map([...box.querySelectorAll(':scope>.pics')].map(p=>[title(p),p])), have=new Map([...box.querySelectorAll('figure')].map(f=>[f.dataset.f,f])), keep=new Set();
          fresh.querySelectorAll(':scope>.pics').forEach(np=>{ const k=title(np); let p=old.get(k); if(!p){ p=document.createElement('div'); p.className='pics'; if(k){ const h=document.createElement('h3'); h.textContent=k; box.insertBefore(h,end); } box.insertBefore(p,end); } keep.add(p);
            [...np.children].forEach((nf,n)=>{ let f=have.get(nf.dataset.f); if(!f) f=document.importNode(nf,true); else { have.delete(nf.dataset.f);
                  if(f.id&&!nf.id&&box.unmark) box.unmark(+f.id.slice(1)); f.id=nf.id; f.classList.toggle('off',nf.classList.contains('off'));
                  const s=f.querySelector('[data-w=star]'), ns=nf.querySelector('[data-w=star]'); if(s&&ns){ s.disabled=ns.disabled; s.className=ns.className; }
                  const im=f.querySelector(':scope>div>img'), ni=nf.querySelector(':scope>div>img'); if(im&&ni&&im.getAttribute('src')!==ni.getAttribute('src')) im.setAttribute('src',ni.getAttribute('src'));
                  const i=f.querySelector('.tg'), v=nf.querySelector('.tg'); if(i&&v&&i!==act&&i.value===i.defaultValue) i.value=i.defaultValue=v.defaultValue; }
              if(p.children[n]!==f) p.insertBefore(f,p.children[n]||null); }); });
          have.forEach(f=>f.remove()); old.forEach(p=>{ if(!keep.has(p)&&!p.children.length){ const h=p.previousElementSibling; if(h&&h.tagName==='H3') h.remove(); p.remove(); } });
          if(at&&act.isConnected&&document.activeElement!==act){ act.focus({preventScroll:true}); try{ act.setSelectionRange(at[0],at[1]); }catch(x){} } };
        const redraw=async()=>{ try{ const h=await (await fetch(location.href.split('#')[0],{cache:'no-store',credentials:'same-origin'})).text(), g=new DOMParser().parseFromString(h,'text/html').getElementById('grid'); if(g){ morph(g); squares(); lines(); edges(); box.querySelectorAll('video').forEach(v=>{ v.muted=true; if(v.paused) v.play().catch(()=>{}); }); } }catch(e){} };
        let soon=0; document.addEventListener('cms:pics',()=>{ clearTimeout(soon); soon=setTimeout(()=>box.queue(async()=>{ await redraw(); const f=document.querySelector('#page iframe'); if(f&&f.getAttribute('src')){ f.dataset.src=f.getAttribute('src'); f.removeAttribute('src'); } }),400); });
        const again=async()=>{ await redraw(); const f=document.querySelector('#page iframe'); if(f&&f.getAttribute('src')){ f.dataset.src=f.getAttribute('src'); f.removeAttribute('src'); } };
        const mount=async()=>{ if(document.getElementById('ed')) return;   /* a narrow window has its own Film part */
          const n=++turn; let c=window.ED; if(ed){ await ed.close(); ed=null; } pl.innerHTML=<?= json_encode(ED_WAIT) ?>;
          if(n>1) try{ const j=await (await fetch('cms.php?ed='+encodeURIComponent(c.slug),{cache:'no-store',credentials:'same-origin'})).json(); if(j.ok) c=Object.assign(window.ED,j); }catch(e){}   /* the first time, what the page came with is fresh */
          if(n!==turn) return; pl.innerHTML=''; if(!window.JJED||!c.films.some(f=>f.g)) return; const d=document.createElement('div'); pl.appendChild(d); ed=JJED(d,Object.assign({},c,{quiet:true,changed:again})); };
        box.player=mount;
        /* a picture erased in the grid: only its red line leaves the timeline, the film stays where it is */
        box.unmark=n=>{ if(window.ED&&window.ED.stills) window.ED.stills=window.ED.stills.filter(p=>p.n!==n); if(ed) ed.drop(n); };
        document.addEventListener('cmspart',()=>{ const on=!!pl.offsetParent; if(on&&!seen){ if(turn) redraw(); mount(); } seen=on; });
      })();
      </script>
      <?php if (isset($_GET['prep'])) { ?><script>
        /* the new pictures are made in all sizes now, so that no visitor waits for them */
        (function go(){ const p=document.getElementById('prep'); p.textContent=T.prep;
          fetch('prepare.php?json=1',{cache:'no-store'}).then(r=>r.json()).then(j=>{ if(j.pending>0) go(); else { p.textContent=T.ready; p.style.color=''; } }).catch(()=>{ p.textContent=''; }); })();
      </script><?php } ?>
    </section><?php } ?>
    <?php if ($slug && !isset($_GET['raw'])) {   /* the fields, in the language of the CMS */
      $TL = strtoupper($LANG); $B = blocks($txt); $S = tr_state(); if (tr_seen($S, $slug, $txt)) tr_keep($S);
      $NAMES = ['TITLE' => tr('Title', 'Titre', '제목'), 'CATEGORY' => tr('Under the title: kind of work', 'Sous le titre : genre', '제목 아래: 작품 종류'), 'PLACE' => tr('Under the title: place or commissioner', 'Sous le titre : lieu ou commanditaire', '제목 아래: 장소 또는 의뢰처'), 'TYPE' => tr('Type', 'Type', '형식'), 'DURATION' => tr('Duration', 'Durée', '길이'), 'FORMAT' => tr('Format', 'Format', '포맷'),
        'YEAR' => tr('Year', 'Année', '연도'), 'SETUP' => tr('Setup', 'Dispositif', '설치 구성'), 'TEXT' => tr('Text', 'Texte', '글'), 'QUOTE' => tr('Quote', 'Citation', '인용'),
        'CREDITS' => tr('Credits', 'Crédits', '크레딧'), 'AWARDS' => tr('Awards', 'Prix', '수상'), 'SCREENINGS' => tr('Screenings', 'Projections', '상영'), 'BROADCASTING' => tr('Broadcasting', 'Diffusion', '방송'),
        'LINKS' => tr('Links', 'Liens', '링크'), 'BUNNY ID' => tr('Bunny video', 'Vidéo Bunny', 'Bunny 영상'), 'PLAYER' => tr('Player', 'Lecteur', '플레이어'), 'OLD URL' => tr('Old address', 'Ancienne adresse', '예전 주소')];
      $LN = ['FR' => 'FR', 'EN' => 'EN', 'KR' => 'KR'];
      echo '<section class="sec" id="texts"><h2>' . tr('Fields', 'Champs', '') . '</h2>';
      if (isset($_GET['tr'])) echo '<p class="ok">' . tr('Translated into ', 'Traduit en ', '번역: ') . e($_GET['tr']) . '.</p>';
      if (isset($_GET['todo'])) echo '<p class="msg">' . ($DEEPL === '' ? tr('The other languages will follow: ', 'Les autres langues suivront : ', '다른 언어는 곧 이어집니다: ') . e($_GET['todo']) . '.' : tr('DeepL did not answer: ', "DeepL n'a pas répondu : ", 'DeepL이 응답하지 않았습니다: ') . e($_GET['todo']) . tr(' marked to translate.', ' marqué à traduire.', ' 번역 대기로 표시했습니다.')) . '</p>'; ?>
    <form method="post" class="fields"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="fields"><input type="hidden" name="sha" value="<?= e($sha) ?>">
    <?php foreach (SHOWN as $h) { $b = $B[$h] ?? null; $langs = $b ? array_values(array_filter(array_keys($b['parts']), 'strlen')) : [];
        if (!$b && !in_array($h, ['TITLE', 'CATEGORY', 'PLACE', 'TYPE', 'TEXT', 'DURATION', 'YEAR', 'BUNNY ID'], true)) continue;
        $isl = $langs || in_array($h, LANGF, true); $one = in_array($h, ONELINE, true);
        echo '<div class="fld" id="f-' . e(str_replace(' ', '_', $h)) . '" data-h="' . e($h) . '"><label>' . e($NAMES[$h] ?? $h) . '</label>';
        if ($h === 'BUNNY ID') {   /* one field for each film: - before it takes it away, + after the last one adds one */
          $fl = field($txt, 'BUNNY ID') ?: ['']; $ph = tr('Bunny id | caption', 'identifiant Bunny | légende', 'Bunny ID | 설명'); $dl = tr('Remove this film', 'Retirer ce film', '이 영상 빼기');
          echo '<input type="hidden" name="fbx" value="1"><div class="films" id="films">';
          foreach ($fl as $i => $v) echo '<div class="film"><button type="button" class="fm" title="' . e($dl) . '" aria-label="' . e($dl) . '">−</button><input type="hidden" name="fbo[]" value="' . ($v === '' ? '' : $i + 1) . '"><input type="text" name="fb[]" value="' . e($v) . '" placeholder="' . e($ph) . '" spellcheck="false"></div>';
          $al = tr('Add a film', 'Ajouter un film', '영상 추가'); echo '<button type="button" class="fp" id="filmadd" title="' . e($al) . '" aria-label="' . e($al) . '">+</button></div></div>'; continue; }
        if ($isl) { foreach (['FR', 'EN', 'KR'] as $TL) { echo '<div' . lp($TL) . '>'; $mine = $b['parts'][$TL]['text'] ?? null; $ph = $mine === null ? ($b['parts']['EN']['text'] ?? (($b['parts'][$langs[0] ?? '']['text'] ?? ''))) : '';
          $st = $S["$slug|$h|$TL"] ?? []; $others = array_values(array_diff($langs, [$TL]));
          if (!empty($st['todo'])) echo ' <span class="todo">' . tr('to translate from ', 'à traduire depuis ', '번역 대기: ') . e($st['todo']) . '</span>';
          elseif (!empty($st['auto'])) echo ' <span class="auto">' . tr('translated by DeepL', 'traduit par DeepL', 'DeepL 번역') . '</span>';
          $name = 'f[' . e($h) . '][' . $TL . ']';
          echo $one ? '<input type="text" name="' . $name . '" value="' . e($mine ?? '') . '" placeholder="' . e($ph) . '">'
                    : '<textarea name="' . $name . '" rows="' . max(2, min(18, substr_count((string)$mine, "\n") * 2 + (int)(mb_strlen((string)$mine) / 70) + 2)) . '" placeholder="' . e($ph) . '">' . e($mine ?? '') . '</textarea>';
          if ($others && $mine !== null) {   /* where the change goes: ticked, the languages the CMS translated or that are empty; the ones written by hand stay as they are unless ticked */
            echo '<div class="also">' . tr('Also translate into', 'Traduire aussi en', '함께 번역') . ' ';
            foreach ($others as $o) { $so = $S["$slug|$h|$o"] ?? []; $txo = $b['parts'][$o]['text'];
              $on = ($txo === '' || !empty($so['auto']) || !empty($so['todo'])) && empty($st['auto']) && empty($st['hand']);
              echo '<label><input type="checkbox" name="t[' . e($h) . '][' . $TL . '][]" value="' . $o . '"' . ($on ? ' checked' : '') . '> ' . $o . (!$on && $txo !== '' ? ' <small>' . tr('(written by hand)', '(écrit à la main)', '(직접 작성)') . '</small>' : '') . '</label> '; }
            echo '</div>'; }
          echo '</div>'; } $TL = strtoupper($LANG);
          if (isset($b['parts']['']) && $b['parts']['']['text'] !== '') echo '<textarea name="f[' . e($h) . '][-]" rows="3">' . e($b['parts']['']['text']) . '</textarea><small>' . tr('in every language', 'dans toutes les langues', '모든 언어 공통') . '</small>';
        } else { $v = $b['parts']['']['text'] ?? ''; $name = 'f[' . e($h) . '][-]';
          echo $one ? '<input type="text" name="' . $name . '" value="' . e($v) . '">' : '<textarea name="' . $name . '" rows="' . max(2, min(14, substr_count($v, "\n") + 2)) . '">' . e($v) . '</textarea>'; }
        echo '</div>'; } ?>
    <div class="bar"><button><?= tr('Save', 'Enregistrer', '저장') ?></button><small><a href="cms.php?w=<?= e($slug) ?>&amp;raw=1"><?= tr('Raw text (advanced)', 'Texte brut (avancé)', '원본 텍스트 (고급)') ?></a></small></div></form>
    <script>/* the films: each is shown by its name on Bunny, a link to look at it there, and its caption on the site; its id stays out of sight. Any Bunny link pasted becomes the film.
      - takes one away, + adds one after the last; nothing is written before Save */
      (()=>{ const B=document.getElementById('films'), P=document.getElementById('filmadd'); if(!B) return; const T=<?= json_encode(['paste' => tr('Paste a Bunny link', 'Colle un lien Bunny', 'Bunny 링크 붙여넣기'), 'cap' => tr('Name on the site', 'Nom sur le site', '사이트에 표시할 이름'), 'hid' => tr('hidden', 'caché', '숨김'), 'shown' => tr('shown', 'visible', '보임'), 'no' => tr('No film in this link.', 'Pas de film dans ce lien.', '이 링크에 영상이 없습니다.'), 'wait' => '…'], JSON_UNESCAPED_UNICODE) ?>, N=<?= json_encode((object)bunny_names(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        const ID=/[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}/i, idOf=t=>{ const m=t.match(new RegExp('vid(?:eo)?(?:Id)?=('+ID.source+')','i')); if(m) return m[1].toLowerCase(); const a=t.match(new RegExp(ID.source,'gi')); return a? a[a.length-1].toLowerCase() : ''; };
        const ch=()=>B.dispatchEvent(new Event('input',{bubbles:true})), raw=r=>r.querySelector('[name="fb[]"]');
        const parse=v=>{ const h=/^\(hidden\)\s*/i.test(v), w=v.replace(/^\(hidden\)\s*/i,''), i=w.indexOf('|'); return {h,id:idOf(i<0?w:w.slice(0,i)),l:i<0?'':w.slice(i+1).trim()}; };
        const name=async(id,a)=>{ a.textContent=N[id]||T.wait; if(N[id]) return; try{ const j=await (await fetch('cms.php?bname='+id,{credentials:'same-origin'})).json(); N[id]=j.name||''; }catch(e){} a.textContent=N[id]||id.slice(0,8)+'…'; };
        function dress(r){ const f=raw(r), o=parse(f.value); r.querySelector('.fu')?.remove(); if(f.value.trim()&&!o.id){ f.type='text'; return; } f.type='hidden'; const u=document.createElement('span'); u.className='fu'; f.after(u);
          if(!o.id){ const i=document.createElement('input'); i.type='text'; i.placeholder=T.paste; i.spellcheck=false; const s=document.createElement('small'); u.append(i,s); const take=()=>{ const id=idOf(i.value); s.textContent=i.value.trim()&&!id? T.no : ''; if(id){ f.value=id; dress(r); ch(); r.querySelector('.cap').focus(); } }; i.addEventListener('input',take); return; }
          const a=document.createElement('a'); a.target='_blank'; a.rel='noopener noreferrer'; a.href='https://dash.bunny.net/stream/644842/library/videos?vid='+o.id; name(o.id,a); const c=document.createElement('input'); c.type='text'; c.className='cap'; c.placeholder=T.cap; c.value=o.l;
          const b=document.createElement('button'); b.type='button'; b.className='hv'; b.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><line class="x" x1="4" y1="20" x2="20" y2="4"/></svg>'; const put=()=>{ f.value=(o.h?'(hidden) ':'')+o.id+(c.value.trim()?' | '+c.value.trim():''); b.title=o.h? T.hid : T.shown; b.setAttribute('aria-label',b.title); b.classList.toggle('off',o.h); }; put();
          c.addEventListener('input',()=>{ const id=/https?:|^[0-9a-f-]{36}$/i.test(c.value.trim())&&idOf(c.value); if(id){ f.value=(o.h?'(hidden) ':'')+id+(o.l?' | '+o.l:''); dress(r); ch(); return; } put(); }); b.addEventListener('click',()=>{ o.h=!o.h; put(); ch(); }); u.append(a,c,b); }
        const place=()=>{ const r=B.querySelectorAll('.film'); r[r.length-1].append(P); };
        const blank=r=>{ r.querySelector('[name="fbo[]"]').value=''; raw(r).value=''; dress(r); return r; };
        P.addEventListener('click',()=>{ const l=B.querySelector('.film:last-child')||B.querySelector('.film'), n=l.cloneNode(true); n.querySelector('.fp')?.remove(); l.after(blank(n)); place(); n.querySelector('.fu input').focus(); ch(); });
        B.addEventListener('click',e=>{ const m=e.target.closest('.fm'); if(!m) return; const r=m.closest('.film'); if(B.querySelectorAll('.film').length>1){ if(r.contains(P)) B.append(P); r.remove(); place(); } else blank(r); ch(); });
        B.querySelectorAll('.film').forEach(dress); place(); })();
    </script>
    <script>/* the translation line shows once the field is changed */
      document.querySelectorAll('.fields .fld [data-lp], .fields .fld:not(:has([data-lp]))').forEach(f=>{ const a=f.querySelector('.also'), i=f.querySelector('input[type=text],textarea'); if(!a||!i) return; a.hidden=true; i.addEventListener('input',()=>{ a.hidden=false; },{once:true}); });</script>
    <?php /* the names of this work's credits, in Korean (names.txt, shared by all the works): next to the credits they are for */
      $nm = []; foreach (explode("\n", (string)(part_of($txt, 'CREDITS', 'EN') ?? '')) as $l) if (strpos($l, ' - ') !== false)
        foreach (preg_split('/\s*(?:,|&)\s*/u', trim(explode(' - ', $l)[0])) as $x) { $x = trim($x); if ($x !== '' && mb_strlen($x) < 60 && preg_match('/^\p{Lu}/u', $x)) $nm[$x] = 1; }
      if ($nm) { $have = []; foreach (preg_split('/\r\n|\n|\r/', (string)@file_get_contents("$CACHE/content/_site/names.txt")) as $l) if (strpos($l, '=') !== false) { [$a_, $b_] = array_map('trim', explode('=', $l, 2)); $have[$a_] = $b_; }
        echo '<form method="post" id="names"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="names"><h3>' . tr('Korean credits', 'Crédits coréens', '한국어 크레딧') . '</h3><table class="tbl tb2 nh">';
        foreach (array_keys($nm) as $x) echo '<tr><td>' . e($x) . '<input type="hidden" name="c0[]" value="' . e($x) . '"></td><td><input type="text" name="c1[]" value="' . e($have[$x] ?? '') . '" lang="ko"></td></tr>';
        echo '</table><button>' . tr('Save', 'Enregistrer', '저장') . '</button></form>'; } ?>
    </section><?php } else { ?>
    <form method="post"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="a" value="save"><input type="hidden" name="sha" value="<?= e($sha) ?>">
    <textarea name="text" spellcheck="true"><?= e($txt) ?></textarea>
    <div class="bar"><button><?= tr('Save', 'Enregistrer', '저장') ?></button><small><?= tr('CAPITALS: heading · FR, EN, KR: language', 'MAJUSCULES : rubrique · FR, EN, KR : langue', '대문자: 항목 · FR, EN, KR: 언어') ?></small></div></form><?php if ($slug) echo '<p><small><a href="cms.php?w=' . e($slug) . '">' . tr('Back to the fields', 'Revenir aux champs', '항목으로 돌아가기') . '</a></small></p>'; } ?>
    <?php
  }
} elseif (isset($_GET['settings'])) {
  /* ---------- the settings, one subject after the other, in plain fields ---------- */
  [$stxt] = read_file('content/_site/site.txt'); $stxt = (string)$stxt; $okv = $_GET['ok'] ?? null;
  echo '<h1>' . tr('Settings', 'Réglages', '설정') . '</h1>';
  if ($okv !== null) echo '<p class="' . (in_array($okv, ['notsent', 'nomail', 'siteerr', 'sitebusy'], true) ? 'msg' : 'ok') . '">' . ['0' => tr('Nothing changed.', "Rien n'a changé.", '바뀐 것이 없습니다.'), 'site' => (rt_now() === 'new' ? tr('jjpo.us now shows the new site.', 'jjpo.us montre maintenant le nouveau site.', 'jjpo.us에 이제 새 사이트가 보입니다.') : tr('jjpo.us now shows the old site (Indexhibit).', 'jjpo.us montre maintenant l’ancien site (Indexhibit).', 'jjpo.us에 이제 예전 사이트(Indexhibit)가 보입니다.')), 'siteerr' => tr('Nothing changed, the site stays as it was: ', 'Rien n’a changé, le site reste comme il était : ', '아무것도 바뀌지 않았습니다. 사이트는 그대로입니다: ') . e((string)(st_settings()['site_error'] ?? '')), 'sitebusy' => tr('Another change is under way: try again in a minute.', 'Un autre changement est en cours : réessaie dans une minute.', '다른 변경이 진행 중입니다. 1분 뒤에 다시 시도해 주세요.'), 'sent' => tr('A test report has left for your address.', 'Un rapport d’essai est parti vers ton adresse.', '시험 보고서를 주소로 보냈습니다.'), 'notsent' => tr('The server could not send the mail.', "Le serveur n'a pas pu envoyer le mail.", '서버가 메일을 보내지 못했습니다.'), 'nomail' => tr('Write the address first.', "Écris d'abord l'adresse.", '먼저 주소를 적어 주세요.')][$okv] ?? tr('Saved.', 'Enregistré.', '저장했습니다.') . '</p>';
  if (($bs = bunny_state()) !== '') echo '<p class="msg">' . $bs . '</p>';
  echo '<div class="setw">';
  $save = '<button>' . tr('Save', 'Enregistrer', '저장') . '</button>'; $hid = fn($a) => '<input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="' . $a . '">';

  /* which site jjpo.us shows */
  $NOW = rt_now(); $CS = st_settings(); $V_ = json_decode((string)@file_get_contents($HERE . '/maj-sauvegarde/version.json'), true) ?: []; $AU_ = json_decode((string)@file_get_contents($HERE . '/maj-sauvegarde/auto.json'), true) ?: [];
  echo '<section id="site"><h2>' . tr('New / Indexhibit', 'Nouveau / Indexhibit', '새 사이트 / Indexhibit') . '</h2><form method="post" class="fields" onsubmit="return confirm(this.site.value===\'old\' ? ' . e(json_encode(tr('Show the old site (Indexhibit) on jjpo.us now?', 'Montrer l’ancien site (Indexhibit) sur jjpo.us maintenant ?', '지금 jjpo.us에 예전 사이트(Indexhibit)를 보일까요?'))) . ' : ' . e(json_encode(tr('Show the new site on jjpo.us now?', 'Montrer le nouveau site sur jjpo.us maintenant ?', '지금 jjpo.us에 새 사이트를 보일까요?'))) . ')">' . $hid('site')
    . '<p><a class="big" href="/ndxzstudio/" target="_blank" rel="noopener">Indexhibit admin ↗</a>' . (empty(ndx_state()['ok']) ? ' <small class="miss">' . tr('still open to everyone', 'encore ouvert à tous', '아직 모두에게 열림') . '</small>' : '') . '</p>'
    . '<div class="fld"><label>' . tr('Visitors see', 'Les visiteurs voient', '방문자에게 보이는 사이트') . '</label><div>' . implode(' ', array_map(fn($v, $t) => '<label class="chk"><input type="radio" name="site" value="' . $v . '"' . ($NOW === $v ? ' checked' : '') . '> ' . $t . '</label>', ['new', 'old'], [tr('New', 'Nouveau', '새 사이트'), 'Indexhibit'])) . '</div></div>'
    . '<details><summary class="lnk">' . tr('Old links', 'Anciens liens', '예전 링크') . '</summary><label class="chk"><input type="checkbox" name="p301" value="1"' . (!empty($CS['site_301']) ? ' checked' : '') . '> ' . tr('Tell Google that the old addresses have moved for good', 'Dire à Google que les anciennes adresses ont déménagé pour de bon', '예전 주소가 영구히 옮겨졌다고 Google에 알리기') . '</label></details>'
    . '<div class="bar"><button>' . tr('Apply', 'Appliquer', '적용') . '</button></div>'
    . '<p>' . (!empty($AU_['paused']) ? tr('Updates paused', 'Mises à jour en pause', '업데이트 일시 정지') : tr('Up to date', 'À jour', '최신')) . (!empty($V_['sha']) ? ' <small>' . e(substr($V_['sha'], 0, 7)) . '</small>' : '') . ' · <a class="lnk" href="cms.php?maj&amp;k=' . $k . '">' . tr('versions', 'versions', '버전') . '</a></p></form></section>';

  /* the Video artist page */
  $mail = ''; $ig = ''; foreach (field($stxt, 'CONTACT') as $l) { if (strpos($l, 'mail:') === 0) $mail = strrev((string)base64_decode(substr($l, 5))); elseif (strpos($l, '@') !== false && strpos($l, 'http') !== 0) $mail = $l; elseif (stripos($l, 'instagram.com') !== false) $ig = $l; }
  echo '<section id="about"><h2>' . tr('Video artist', 'Artiste vidéo', '비디오 아티스트') . '</h2><form method="post" class="fields">' . $hid('about');
  $abe = array_values(array_filter(['FR', 'EN', 'KR'], fn($L) => trim((string)(part_of($stxt, 'ABOUT', $L) ?? '')) === ''));
  echo '<div class="fld"><label>' . tr('Text', 'Texte', '글') . '</label>' . ltabs($abe);
  foreach (['FR', 'EN', 'KR'] as $L) { $v = (string)(part_of($stxt, 'ABOUT', $L) ?? ''); echo '<div' . lp($L) . '><textarea name="ab[' . $L . ']" rows="' . max(4, min(16, substr_count($v, "\n") * 2 + 3)) . '" lang="' . ['FR' => 'fr', 'EN' => 'en', 'KR' => 'ko'][$L] . '">' . e($v) . '</textarea></div>'; }
  echo '</div>';
  $co = implode("\n", field($stxt, 'COLLABORATORS'));
  echo '<div class="fld"><label>' . tr('Regular collaborators', 'Collaborateurs réguliers', '함께 작업해 온 사람들') . '</label><textarea name="collab" rows="' . (substr_count($co, "\n") + 2) . '">' . e($co) . '</textarea><small>' . tr('Name | website', 'Nom | site', '이름 | 사이트') . '</small></div>'
    . '<div class="fld"><label>' . tr('Contact e-mail', 'E-mail de contact', '연락 이메일') . '</label><input type="text" name="mail" value="' . e($mail) . '" inputmode="email"></div>'
    . '<div class="fld"><label>Instagram</label><input type="text" name="ig" value="' . e($ig) . '"></div>' . $save . '</form></section>';

  /* the order of the selected works */
  $ix = field($stxt, 'INDEX');
  echo '<section id="order"><h2>' . tr('Selected works', 'Œuvres choisies', '선별 작품') . '</h2><div class="list">';
  foreach ($ix as $i => $w) echo '<div class="row" id="s-' . e($w) . '"><a href="cms.php?w=' . e($w) . '">' . e(st_title($w)) . '</a><form method="post" class="ord">' . $hid('order') . '<input type="hidden" name="w" value="' . e($w) . '">'
    . ($i ? '<button name="d" value="up" aria-label="' . tr('Up', 'Monter', '위로') . '">↑</button>' : '') . ($i < count($ix) - 1 ? '<button name="d" value="down" aria-label="' . tr('Down', 'Descendre', '아래로') . '">↓</button>' : '') . '</form></div>';
  echo '</div></section>';

  /* the names in Korean and the reel lines: tables */
  $table = function ($file, $a, $cols, $sep) use ($hid, $save) {
    [$t] = read_file("content/_site/$file.txt"); $rows = []; $in = false;
    foreach (preg_split('/\r\n|\n|\r/', (string)$t) as $l) { if (!$in) { if (trim($l) === '') $in = true; continue; } if (trim($l) !== '') $rows[] = array_map('trim', explode(trim($sep), $l)); }   /* after the first paragraph, which explains the file */
    $o = '<form method="post">' . $hid($a) . '<input type="hidden" name="all" value="1"><table class="tbl tb' . count($cols) . '"><tr>';
    foreach ($cols as $c) $o .= '<td><small>' . $c . '</small></td>'; $o .= '</tr>';
    foreach (array_merge($rows, array_fill(0, 3, [])) as $r) { $o .= '<tr>'; foreach ($cols as $i => $c) $o .= '<td><input type="text" name="c' . $i . '[]" value="' . e($r[$i] ?? '') . '"></td>'; $o .= '</tr>'; }
    return $o . '</table><div class="bar">' . $save . '</div></form>';
  };
  echo '<section id="names"><h2>' . tr('Korean credits', 'Crédits coréens', '한국어 크레딧') . '</h2>'
    . $table('names', 'names', [tr('Name in the credits', 'Nom dans les crédits', '크레딧의 이름'), '한글'], ' = ') . '</section>';
  echo '<section id="subtitles"><h2>' . tr('Lines under the titles', 'Lignes sous les titres', '제목 아래 문구') . '</h2>'
    . $table('subtitles', 'subs', ['EN', 'FR', 'KR'], ' | ') . '</section>'
    . (function () use ($stxt, $hid) { $n = (int)(field($stxt, 'REEL SECONDS')[0] ?? 10) ?: 10; $clips = trim(field($stxt, 'REEL PASSAGES')[0] ?? '') === 'clips';
        $o = fn($v, $l, $on) => '<label style="display:block;margin:.3em 0"><input type="radio" name="mode" value="' . $v . '"' . ($on ? ' checked' : '') . '> ' . $l . '</label>';
        return '<section id="passages"><h2>' . tr('Passages', 'Extraits', '구간') . '</h2><form method="post" class="fields">' . $hid('passlen')
          . $o('films', tr('Passages of the films', 'Extraits dans les films', '영상 속 구간'), !$clips) . $o('clips', tr('The old 5-second clips', 'Anciens clips de 5 s', '예전 5초 클립'), $clips)
          . '<label style="display:block;margin:.8em 0">' . tr('Seconds per passage', 'Secondes par extrait', '구간당 초') . ' <input type="number" name="n" min="3" max="30" step="1" style="width:5em" value="' . $n . '"></label>'
          . '<button>' . tr('Save', 'Enregistrer', '저장') . '</button></form></section>'; })();

  /* the statistics and their report by mail */
  $C = st_settings(); $R = json_decode((string)@file_get_contents("$CACHE/report.json"), true) ?: [];
  echo '<section id="report"><h2>' . tr('Report by mail', 'Rapport par mail', '메일 보고서') . '</h2><form method="post" class="fields">' . $hid('report')
    . '<div class="fld"><select name="f" aria-label="' . tr('Report by mail', 'Rapport par mail', '메일 보고서') . '">'
    . implode('', array_map(fn($v, $t) => '<option value="' . $v . '"' . (($C['report'] ?? '') === $v ? ' selected' : '') . '>' . $t . '</option>', ['', 'month', 'week'], [tr('Never', 'Jamais', '보내지 않음'), tr('Each month, on the 1st at 8 am', 'Chaque mois, le 1er à 8 h', '매달 1일 오전 8시'), tr('Each week, on Monday at 8 am', 'Chaque semaine, le lundi à 8 h', '매주 월요일 오전 8시')]))
    . '</select></div><div class="fld"><label>' . tr('To', 'À', '받는 주소') . '</label><input type="text" name="to" value="' . e($C['report_to'] ?? '') . '" inputmode="email" autocomplete="email"></div>'
    . $save . '<button name="test" value="1">' . tr('Send me a test', "M'envoyer un essai", '시험 보고서 받기') . '</button>'
    . '</form></section>';

  /* the search engines */
  echo '<section id="verif"><h2>' . tr('Google, Naver', 'Google, Naver', 'Google, Naver') . '</h2><form method="post" class="fields">' . $hid('verif')
    . '<p><small>' . tr('Open the link, paste the code.', 'Ouvre le lien, colle le code.', '링크를 열고 코드를 붙여넣기.') . '</small></p>'
    . '<div class="fld"><label><a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console ↗</a></label><input type="text" name="google" value="' . e($C['verify_google'] ?? '') . '" spellcheck="false"></div>'
    . '<div class="fld"><label><a href="https://searchadvisor.naver.com/" target="_blank" rel="noopener">Naver Search Advisor ↗</a></label><input type="text" name="naver" value="' . e($C['verify_naver'] ?? '') . '" spellcheck="false"></div>' . $save . '</form></section>';

  /* translation, version, account */
  $V = json_decode((string)@file_get_contents($HERE . '/maj-sauvegarde/version.json'), true); $AU = json_decode((string)@file_get_contents($HERE . '/maj-sauvegarde/auto.json'), true);
  echo '<div id="traduction" class="tr-forms">'; keys_forms(); echo '</div>'
    . '';
  /* Access, at the bottom: the password, the GitHub token, the Bunny key; each its own button */
  $acc = $_GET['acc'] ?? '';
  /* the three services the site runs on */
  echo '<section id="services"><h2>' . tr('Connected services', 'Services connectés', '연결된 서비스') . '</h2>';
  foreach (['OVH' => 'https://www.ovh.com/manager/', 'GitHub' => 'https://github.com/' . REPO, 'Bunny' => 'https://dash.bunny.net/stream/644842/library/videos'] as $n_ => $u_) echo '<p><a class="lnk" href="' . $u_ . '" target="_blank" rel="noopener noreferrer">' . $n_ . ' ↗</a></p>';
  echo '</section>';
  echo '<section id="acces"><h2>' . tr('Passwords and keys', 'Mots de passe et clés', '비밀번호와 키') . '</h2>'
    . ($acc === 'pw' ? '<p class="ok">' . tr('Password changed.', 'Mot de passe changé.', '비밀번호를 바꿨습니다.') . '</p>' : ($acc === 'token' ? '<p class="ok">' . tr('Token saved.', 'Jeton enregistré.', '토큰을 저장했습니다.') . '</p>' : ($acc === 'bunny' ? '<p class="ok">' . tr('Bunny key saved.', 'Clé Bunny enregistrée.', 'Bunny 키를 저장했습니다.') . '</p>' : '')))
    . (!empty($err) ? '<p class="msg">' . e($err) . '</p>' : '')
    . '<form method="post" autocomplete="off" class="fields"><input type="hidden" name="k" value="' . $k . '"><h3>' . tr('CMS password', 'Mot de passe du CMS', 'CMS 비밀번호') . '</h3>'
    . '<details' . (!empty($err) && isset($_POST['pw1']) ? ' open' : '') . '><summary class="lnk">' . tr('Change', 'Changer', '바꾸기') . '</summary>'
    . '<div class="fld"><label>' . tr('New password (10 characters at least)', 'Nouveau mot de passe (10 caractères au moins)', '새 비밀번호 (10자 이상)') . '</label><input type="password" name="pw1" autocomplete="new-password"></div>'
    . '<div class="fld"><label>' . tr('Once again', 'Encore une fois', '한 번 더') . '</label><input type="password" name="pw2" autocomplete="new-password"></div>' . $save . '</details></form>'
    . '<form method="post" autocomplete="off" class="fields"><input type="hidden" name="k" value="' . $k . '"><input type="hidden" name="a" value="token"><h3>' . tr('GitHub token', 'Jeton GitHub', 'GitHub 토큰') . '</h3>'
    . '<div class="fld"><label>' . ($TOKEN !== '' ? tr('Saved. Paste to replace.', 'Enregistré. Coller pour remplacer.', '저장됨. 바꾸려면 붙여넣기.') : tr('No token yet: the CMS cannot save.', 'Pas encore de jeton : le CMS ne peut pas enregistrer.', '토큰이 없어 CMS가 저장할 수 없습니다.')) . '</label><input type="password" name="token" autocomplete="off" spellcheck="false"></div>'
    . '<small><a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener">' . tr('Make a token on GitHub', 'Faire un jeton sur GitHub', 'GitHub에서 토큰 만들기') . '</a> · ' . tr('Only jayjayjayp/s · Contents: Read and write', 'jayjayjayp/s seulement · Contents : Read and write', 'jayjayjayp/s만 · Contents: Read and write') . '</small><br>' . $save . '</form>'
    . '<div class="fields" id="passkeys"><h3>' . tr('Passkeys', 'Passkeys', '패스키') . '</h3><div class="list">' . pk_list_html() . '</div>'
    . '<details><summary class="lnk">' . tr('Add this device', 'Ajouter cet appareil', '이 기기 추가') . '</summary><div class="fld"><label>' . tr('CMS password', 'Mot de passe du CMS', 'CMS 비밀번호') . '</label><input type="password" id="pkpw" autocomplete="current-password"></div>'
    . '<div class="fld"><label>' . tr('Name of this device', 'Nom de cet appareil', '이 기기 이름') . '</label><input type="text" id="pkname" placeholder="S23, PC…"></div><button type="button" id="pkadd" data-k="' . $k . '">' . tr('Add', 'Ajouter', '추가') . '</button> <small id="pkmsg"></small></details></div>'
    . (function_exists('bunny_form') ? bunny_form($k) : '')
    . '<p style="margin-top:24px"><a class="lnk" href="cms.php?out=1">' . tr('Sign out', 'Se déconnecter', '로그아웃') . '</a></p>'
    . '</section>';
  echo '</div>';
} elseif (isset($_GET['stats'])) {
  /* ---------- the statistics: the figures, one curve, the map and its countries, works and films, origins. Every period is made here at once,
     and the line of periods shows one or another without loading the page again ---------- */
  $first = st_first(); $today = st_day(); $tz = new DateTimeZone('Asia/Seoul'); $now = new DateTime('now', $tz);
  $dd = fn($d) => $LANG === 'kr' ? str_replace('-', '.', $d) : implode('/', array_reverse(explode('-', $d)));
  $nf_ = fn($n) => number_format((float)$n, 0, ',', ' ');
  $delta = function ($a, $b) { if (!$b) return ''; $d = (int)round(($a - $b) / $b * 100); return '<small>' . ($d >= 0 ? '+' : '') . $d . ' %</small>'; };
  $nfm = $CACHE . '/ndx-stats.json'; $N = is_file($nfm) ? (json_decode((string)file_get_contents($nfm), true) ?: []) : [];
  if (function_exists('ndx_import') && (isset($_GET['ndx']) || ($N && (!isset($N['refd']) || time() - filemtime($nfm) > 86400)))) { ndx_import(); clearstatcache(); $N = json_decode((string)@file_get_contents($nfm), true) ?: $N; }   /* the old site's figures, read again once a day */
  /* the periods: this week (from Monday), the month, three months, the last three years one by one, the older ones together, all */
  $mo = [tr('January', 'janvier', '1월'), tr('February', 'février', '2월'), tr('March', 'mars', '3월'), tr('April', 'avril', '4월'), tr('May', 'mai', '5월'), tr('June', 'juin', '6월'), tr('July', 'juillet', '7월'), tr('August', 'août', '8월'), tr('September', 'septembre', '9월'), tr('October', 'octobre', '10월'), tr('November', 'novembre', '11월'), tr('December', 'décembre', '12월')];
  $mon_ = (clone $now)->modify('monday this week')->format('Y-m-d'); $m1 = $now->format('Y-m-01'); $q3 = (clone $now)->modify('-3 months')->modify('+1 day')->format('Y-m-d');
  $y0 = min(array_filter([substr((string)array_key_first($N['months'] ?? []), 0, 4), substr($first, 0, 4), $now->format('Y')])); $yn = (int)$now->format('Y');
  $hasy = function ($y) use ($N, $first, $yn) { if ($y === $yn) return true; foreach (array_keys($N['months'] ?? []) as $m) if ((int)substr($m, 0, 4) === $y) return true; return $first !== '' && (int)substr($first, 0, 4) <= $y; };
  $PER = [['w', tr('This week', 'Cette semaine', '이번 주'), $mon_, $today, 'd'], ['m', ucfirst($mo[(int)$now->format('n') - 1]), $m1, $today, 'd'], ['3m', tr('3 months', '3 mois', '3개월'), $q3, $today, 'd']];
  for ($y = $yn; $y > $yn - 3; $y--) if ($hasy($y)) $PER[] = ['y' . $y, (string)$y, "$y-01-01", $y === $yn ? $today : "$y-12-31", 'm'];
  if ((int)$y0 <= $yn - 3) $PER[] = ['old', $y0 . '-' . substr((string)($yn - 3), 2), "$y0-01-01", ($yn - 3) . '-12-31', 'm'];
  $PER[] = ['all', tr('All', 'Tout', '전체'), "$y0-01-01", $today, 'm'];
  /* Bunny for each period it can tell (a year at most); its days kept here go further */
  $B = bunny_stats(isset($_GET['bunny'])) ?: []; $bd = $B['days'] ?? []; $bfirst = $bd ? array_key_first($bd) : '';
  if (!empty($GLOBALS['BUNNYKEY'])) { $bc = json_decode((string)@file_get_contents("$CACHE/bunny-countries.json"), true) ?: [];
    if (time() - (int)($bc['t'] ?? 0) > 6 * 3600) { $bc = ['t' => time(), 'p' => []]; $lim = st_day(time() - 364 * 86400);
      foreach ($PER as [$k, , $f, $t]) { if ($t < $lim) continue; [$c, $j] = bunny_get('statistics?dateFrom=' . max($f, $lim) . 'T00:00:00Z&dateTo=' . $t . 'T23:59:59Z'); if ($c !== 200) break;
        foreach ((array)($j['countryViewCounts'] ?? []) as $cc => $v) $bc['p'][$k][strtoupper((string)$cc)] = (int)$v; $bc['clip'][$k] = $f < $lim; }
      @file_put_contents("$CACHE/bunny-countries.json", json_encode($bc)); } } else $bc = json_decode((string)@file_get_contents("$CACHE/bunny-countries.json"), true) ?: [];
  $bsum = function ($f, $t) use ($bd) { $v = null; $w = 0; foreach ($bd as $d => $x) if ($d >= $f && $d <= $t) { $v = (int)$v + ($x[0] ?? 0); $w += $x[1] ?? 0; } return [$v, $w]; };
  $hrs = fn($sec) => $sec >= 3600 ? $nf_(round($sec / 3600)) . ' h' : $nf_(round($sec / 60)) . ' min';
  $lab = [tr('old site, visitors', 'ancien site, visiteurs', '이전 사이트, 방문자'), tr('site, visits', 'site, visites', '사이트, 방문'), tr('films, views', 'films, vues', '영상, 조회')];
  $vl = tr('visits', 'visites', '방문'); $fl = tr('film views', 'vues des films', '영상 조회');
  $kv = function ($title, $rows) { if (!$rows) return ''; $o = '<section><h2>' . $title . '</h2><table class="kv">'; foreach ($rows as $r) $o .= '<tr><td>' . $r[0] . '</td><td>' . $r[1] . '</td></tr>'; return $o . '</table></section>'; };
  $def = 'm'; $TOP = ''; $BOT = ''; $MAPD = [];
  foreach ($PER as [$k, $label, $f, $t, $gran]) {
    $fs = max($f, $first ?: $t); $S = $first && $first <= $t ? st_sum($fs, $t) : st_sum($t, $t);
    $len = (strtotime($t) - strtotime($f)) / 86400 + 1; $pf = st_day(strtotime($f) - $len * 86400); $pt = st_day(strtotime($f) - 86400);
    $P = in_array($k, ['w', 'm', '3m'], true) && $first && $first <= $pt ? st_sum(max($pf, $first), $pt) : null;
    $oldv = 0; foreach ($N['months'] ?? [] as $m => $x) if ($m >= substr($f, 0, 7) && $m <= substr($t, 0, 7) && $gran === 'm') $oldv += (int)($x[1] ?? 0);
    [$bv, $bw] = $bsum($f, $t); [$pbv] = $P ? $bsum($pf, $pt) : [null];
    $o = '<div class="per-b" data-p="' . $k . '"' . ($k === $def ? '' : ' hidden') . '><div class="nums">'
      . '<div><b>' . $nf_($S['vis'] + $oldv) . '</b>' . tr('visitors', 'visiteurs', '방문자') . ($P ? $delta($S['vis'], $P['vis']) : '') . ($oldv ? '<small>' . tr('of which the old site ', 'dont ancien site ', '이전 사이트 ') . $nf_($oldv) . '</small>' : '') . '</div>'
      . '<div><b>' . ($first && $first <= $t ? $nf_($S['v']) : '–') . '</b>' . tr('visits of the new site', 'visites du nouveau site', '새 사이트 방문') . ($P ? $delta($S['v'], $P['v']) : '') . '</div>'
      . '<div><b>' . ($bv === null ? '–' : $nf_($bv)) . '</b>' . $fl . ($P && $pbv ? $delta($bv, $pbv) : '') . '</div>'
      . '<div><b>' . ($bv === null ? '–' : $hrs($bw)) . '</b>' . tr('watched', 'regardées', '시청 시간') . '</div></div>';
    /* the curve: by day up to three months, by month beyond; a day or a month with no figure stays empty */
    $keys = []; if ($gran === 'd') { for ($tt = strtotime("$f 12:00"); st_day($tt) <= $t; $tt += 86400) $keys[] = st_day($tt); } else { for ($dt = new DateTime(substr($f, 0, 7) . '-01'); $dt->format('Y-m') <= substr($t, 0, 7); $dt->modify('+1 month')) $keys[] = $dt->format('Y-m'); }
    $val = array_fill_keys($keys, []);
    if ($gran === 'd') { foreach ($N['days'] ?? [] as $d => $x) if (isset($val[$d])) $val[$d][0] = (int)($x[1] ?? 0); foreach ($S['by'] ?? [] as $d => $x) if (isset($val[$d])) $val[$d][1] = (int)$x[0]; foreach ($bd as $d => $x) if (isset($val[$d])) $val[$d][2] = (int)($x[0] ?? 0); }
    else { foreach ($N['months'] ?? [] as $m => $x) if (isset($val[$m])) $val[$m][0] = (int)($x[1] ?? 0); foreach ($S['by'] ?? [] as $d => $x) { $m = substr($d, 0, 7); if (isset($val[$m])) $val[$m][1] = ($val[$m][1] ?? 0) + (int)$x[0]; } foreach ($bd as $d => $x) { $m = substr($d, 0, 7); if (isset($val[$m])) $val[$m][2] = ($val[$m][2] ?? 0) + (int)($x[0] ?? 0); } }
    $pd = $gran === 'd' ? 10 : 7; $span = [array_keys($N[$gran === 'd' ? 'days' : 'months'] ?? []), $first ? [$first, $today] : [], array_keys($bd)];   /* from a source's first figure to its last, a day or a month without one counts as zero */
    foreach ($span as $kk => $ds) if ($ds) { $a = substr((string)min($ds), 0, $pd); $z = substr((string)max($ds), 0, $pd); foreach ($keys as $kd) if ($kd >= $a && $kd <= $z) $val[$kd][$kk] = $val[$kd][$kk] ?? 0; }
    $mx = 1; foreach ($val as $x) foreach ($x as $v) $mx = max($mx, $v); $W = 900; $H = 150; $n = max(1, count($keys) - 1); $X = fn($i) => round($i / $n * $W, 1); $Y = fn($v) => round($H - sqrt($v / $mx) * ($H - 6) - 1, 1);
    $lines = ''; foreach ([0 => .35, 1 => 1, 2 => .6] as $kk => $op) { $seg = []; $path = ''; $flush = function () use (&$seg, &$path) { if (count($seg) > 1) $path .= 'M' . implode('L', $seg); elseif (count($seg) === 1) $path .= 'M' . $seg[0] . 'h2'; $seg = []; };
      foreach ($keys as $i => $kd) { if (isset($val[$kd][$kk])) $seg[] = $X($i) . ',' . $Y($val[$kd][$kk]); else $flush(); } $flush();
      if ($path) $lines .= '<path d="' . $path . '" fill="none" style="stroke:#fff" stroke-opacity="' . $op . '" stroke-width="1" vector-effect="non-scaling-stroke"/>'; }
    $ticks = ''; foreach ($keys as $i => $kd) if (($gran === 'm' && substr($kd, 5) === '01') || ($gran === 'd' && substr($kd, 8) === '01')) $ticks .= '<line x1="' . $X($i) . '" x2="' . $X($i) . '" y1="0" y2="' . $H . '" style="stroke:#222" stroke-width="1" vector-effect="non-scaling-stroke"/>';
    $o .= '<div class="curve" data-k=\'' . e(json_encode($keys)) . '\' data-v=\'' . e(json_encode(array_values(array_map(fn($x) => $x ?: null, $val)))) . '\'><svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" style="width:100%;height:150px;display:block">' . $ticks . $lines . '<line class="cvx" x1="-9" x2="-9" y1="0" y2="' . $H . '" style="stroke:#666" stroke-width="1" vector-effect="non-scaling-stroke"/></svg>'
      . '<p><small class="cvw">' . e($gran === 'd' ? $dd($f) . ' – ' . $dd($t) : substr($f, 0, 7) . ' – ' . substr($t, 0, 7)) . ' · <span style="opacity:.55">— ' . $lab[0] . '</span> · — ' . $lab[1] . ' · <span style="opacity:.75">— ' . $lab[2] . '</span></small></p></div></div>';
    $TOP .= $o;
    /* the countries of the period, for the map and the table under it */
    $cs = []; if ($first && $first <= $t) foreach (st_countries($S) as $c => $nn) if ($c[0] !== '~') $cs[$c] = $nn;
    $cf = (array)($bc['p'][$k] ?? []); $all_c = array_unique(array_merge(array_keys($cs), array_keys($cf))); usort($all_c, fn($a, $b) => (($cs[$b] ?? 0) + ($cf[$b] ?? 0)) <=> (($cs[$a] ?? 0) + ($cf[$a] ?? 0)));
    $ms_ = max(1, max($cs ?: [0])); $mf_ = max(1, max($cf ?: [0])); $md = [];
    foreach ($all_c as $c) $md[$c] = [st_cname($c, $LANG), $cs[$c] ?? null, isset($bc['p'][$k]) ? ($cf[$c] ?? 0) : null, (int)round(70 + 185 * max(isset($cs[$c]) ? log(1 + $cs[$c]) / log(1 + $ms_) : 0, isset($cf[$c]) ? log(1 + $cf[$c]) / log(1 + $mf_) : 0))];
    $MAPD[$k] = $md;
    $b2 = '<div class="per-b" data-p="' . $k . '"' . ($k === $def ? '' : ' hidden') . '>';
    if ($all_c) { $b2 .= '<table class="kv"><tr><td></td><td><small>' . $vl . '</small></td><td><small>' . $fl . '</small></td></tr>';
      foreach (array_slice($all_c, 0, 15) as $c) $b2 .= '<tr><td>' . e(st_cname($c, $LANG)) . '</td><td>' . ($cs[$c] ?? '') . '</td><td>' . (isset($bc['p'][$k]) ? ($cf[$c] ?? '') : '–') . '</td></tr>'; $b2 .= '</table>'; }
    $rows = []; foreach ($S['w'] as $s_ => $nn) { $q = $S['q'][$s_] ?? null; $fp = $S['p'][$s_] ?? 0;
      $rows[] = ['<span class="wt">' . e(st_title($s_)) . '</span>' . ($fp ? '<small>' . $fp . ' ' . tr('films started', 'films lancés', '영상 재생') . ($q && $q[1] ? ', ' . round($q[0] / $q[1] * 100) . ' % ' . tr('watched on average', 'regardé en moyenne', '평균 시청') : '') . '</small>' : ''), $nn]; }
    $b2 .= $kv(tr('Works most viewed on the site', 'Œuvres les plus vues sur le site', '사이트에서 가장 많이 본 작품'), $first && $first <= $t ? $rows : []);
    $grp = ['s' => [], 'o' => [], 'l' => [], 'd' => []]; foreach ($S['r'] as $kk => $nn) { [$g, $nm] = explode('|', $kk, 2); $grp[$g][$nm] = $nn; }
    $og = ['s' => [], 'o' => [], 'l' => []]; foreach ($N['refd'] ?? [] as $d => $x) if ($d >= $f && $d <= $t) foreach ($x as $kk => $nn) { [$g, $nm] = explode('|', $kk, 2); $og[$g][$nm] = ($og[$g][$nm] ?? 0) + $nn; }   /* the old site (Indexhibit) */
    $newr = $first && $first <= $t && array_filter($grp); if ($newr || array_filter($og)) { $b2 .= '<section><h2>' . tr('Where the visitors came from', 'D’où viennent les visiteurs', '방문자는 어디에서 왔나') . '</h2><table class="kv">';
      foreach (['s' => tr('Search engines', 'Moteurs de recherche', '검색 엔진'), 'o' => tr('Social networks', 'Réseaux', '소셜 네트워크'), 'l' => tr('Sites and links', 'Sites et liens', '사이트와 링크'), 'd' => tr('Direct', 'Accès direct', '직접 방문')] as $g => $tl) {
        if (!$newr || !$grp[$g]) continue; $b2 .= '<tr><td><b style="font-weight:normal;color:#fff">' . $tl . '</b></td><td>' . array_sum($grp[$g]) . '</td></tr>';
        if ($g !== 'd') { arsort($grp[$g]); foreach ($grp[$g] as $nm => $nn) $b2 .= '<tr><td>&nbsp;&nbsp;' . e($nm) . '</td><td>' . $nn . '</td></tr>'; } }
      if (array_filter($og)) { $b2 .= '<tr><td colspan="2" style="text-align:left;padding:18px 0 6px"><small>' . tr('Old site', 'Ancien site', '예전 사이트') . '</small></td></tr>'; $ol = []; foreach ($og as $g => $xs) foreach ($xs as $nm => $nn) if ($g !== 'l' || !preg_match('#casino|link|seo|serp|url|domain|slug|^[\d.:]+$#i', $nm) && !preg_match('#/redirect\.php#', (string)($N['refu'][$nm] ?? ''))) $ol[] = [$nm, $nn, $g];   /* without the advertising robots */ usort($ol, fn($a, $b) => $b[1] <=> $a[1]);
        foreach (array_slice($ol, 0, 25) as [$nm, $nn, $g]) { $u = $g === 'l' ? (string)($N['refu'][$nm] ?? '') : ''; $b2 .= '<tr><td style="overflow-wrap:anywhere">' . (preg_match('#^https?://#i', $u) ? '<a href="' . e($u) . '" target="_blank" rel="noopener noreferrer">' . e($nm) . '</a>' : e($nm)) . '</td><td>' . $nn . '</td></tr>'; } }
      $b2 .= '</table></section>'; }
    $b2 .= $kv(tr('Phone or computer', 'Téléphone ou ordinateur', '휴대폰 또는 컴퓨터'), array_map(fn($d, $nn) => [$d === 'm' ? tr('Phone, tablet', 'Téléphone, tablette', '휴대폰, 태블릿') : tr('Computer', 'Ordinateur', '컴퓨터'), $nn], array_keys($S['d'] ?? []), $S['d'] ?? []));
    $b2 .= $kv(tr('PDF downloaded', 'PDF téléchargés', 'PDF 다운로드'), array_map(fn($k_, $nn) => [(strpos($k_, 'cv') === 0 ? 'CV' : 'Portfolio') . ' ' . strtoupper(substr($k_, -2)), $nn], array_keys($S['dl']), $S['dl']));
    $BOT .= $b2 . '</div>';
  }
  echo '<h1>' . tr('Statistics', 'Statistiques', '통계') . '</h1><p class="per">';
  foreach ($PER as $i => [$k, $label]) echo ($i ? ' · ' : '') . '<a href="#p-' . $k . '" data-p="' . $k . '"' . ($k === $def ? ' class="on"' : '') . '>' . e($label) . '</a>';
  echo '</p>' . $TOP;
  $mapf = $CACHE . '/carte.svg'; if (!is_file($mapf) || filemtime($mapf) < time() - 7 * 86400) { [$mt] = read_file('serveur/s/carte.svg'); if ($mt) @file_put_contents($mapf, $mt); }
  $msvg = (string)@file_get_contents($mapf);
  if ($msvg !== '') echo '<section id="map"><style>#map svg{width:100%;height:auto;display:block}#map path,#map circle{fill:none;pointer-events:all;stroke:#333;stroke-width:1;vector-effect:non-scaling-stroke}#map path:hover,#map circle:hover,#map .on{stroke:#fff!important}#map p{min-height:1.4em;margin:.4em 0 0}</style>'
    . preg_replace('/^.*?(<svg)/s', '$1', $msvg) . '<p><small id="mapw">&nbsp;</small></p></section>';
  echo $BOT;
  if (!empty($B['films'])) { $fsb = $B['films']; usort($fsb, fn($a, $b) => $b[1] <=> $a[1]); echo $kv(tr('Films most viewed on Bunny, since they were put there', 'Films les plus vus sur Bunny, depuis leur mise en ligne', 'Bunny에서 가장 많이 본 영상 (업로드 이후)'), array_map(fn($x) => [e($x[0]), $nf_($x[1])], array_slice(array_filter($fsb, fn($x) => $x[1] > 0), 0, 15))); }
  echo '<script>{ const MD=' . json_encode($MAPD, JSON_UNESCAPED_UNICODE) . ', VL=' . json_encode($vl, JSON_UNESCAPED_UNICODE) . ', FL=' . json_encode($fl, JSON_UNESCAPED_UNICODE) . ', LB=' . json_encode($lab, JSON_UNESCAPED_UNICODE) . ';
  const w=document.getElementById("mapw"); let cur=' . json_encode($def) . ', on=null;
  const paint=()=>{ document.querySelectorAll("#map path,#map circle").forEach(el=>{ const x=(MD[cur]||{})[el.id.slice(2)]; el.style.stroke=x? "color-mix(in srgb,var(--g255) "+Math.round(x[3]/2.55)+"%,var(--g0))" : ""; }); };
  const pick=k=>{ cur=k; document.querySelectorAll(".per-b").forEach(b=>b.hidden=b.dataset.p!==k); document.querySelectorAll(".per a").forEach(a=>a.classList.toggle("on",a.dataset.p===k)); paint(); try{ localStorage.setItem("cmsper",k); }catch(e){} };
  document.querySelectorAll(".per a").forEach(a=>a.addEventListener("click",e=>{ e.preventDefault(); pick(a.dataset.p); history.replaceState(null,"","#p-"+a.dataset.p); }));
  document.querySelectorAll("#map path,#map circle").forEach(el=>{ const show=()=>{ if(on) on.classList.remove("on"); on=el; el.classList.add("on"); const x=(MD[cur]||{})[el.id.slice(2)]; w.textContent=(x?x[0]:el.dataset.n)+" : "+(x&&x[1]!=null?x[1]:0)+" "+VL+" · "+(x&&x[2]!=null?x[2]:"–")+" "+FL; };
    el.addEventListener("mouseenter",show); el.addEventListener("click",show); el.addEventListener("mouseleave",()=>{ el.classList.remove("on"); on=null; w.innerHTML="&nbsp;"; }); });
  document.querySelectorAll(".curve").forEach(cv=>{ const K=JSON.parse(cv.dataset.k), V=JSON.parse(cv.dataset.v), sv=cv.querySelector("svg"), x=cv.querySelector(".cvx"), t=cv.querySelector(".cvw"), t0=t.textContent;
    const at=e=>{ const r=sv.getBoundingClientRect(), i=Math.max(0,Math.min(K.length-1,Math.round((e.clientX-r.left)/r.width*(K.length-1)))), X=i/(K.length-1||1)*900; x.setAttribute("x1",X); x.setAttribute("x2",X);
      const v=V[i]||{}; t.textContent=K[i]+" · "+([0,1,2].filter(k=>v[k]!=null).map(k=>LB[k]+" "+v[k]).join(" · ")||"–"); };
    sv.addEventListener("pointermove",at); sv.addEventListener("pointerdown",at); sv.addEventListener("pointerleave",()=>{ x.setAttribute("x1",-9); x.setAttribute("x2",-9); t.textContent=t0; }); });
  const h=(location.hash.match(/^#p-(.+)$/)||[])[1]; pick(h&&MD[h]!==undefined? h : (()=>{ try{ const s=localStorage.getItem("cmsper"); return s&&MD[s]!==undefined? s : cur; }catch(e){ return cur; } })()); }</script>';
  /* one line of notes */
  echo '<p class="note"><small>' . tr('New site counted since ', 'Nouveau site compté depuis le ', '새 사이트 집계 시작: ') . ($first ? $dd($first) : '–') . (!empty($N['months']) ? tr('; old site by month since ', ' ; ancien site par mois depuis ', '; 이전 사이트 월별 집계 ') . e(array_key_first($N['months'])) . tr(', robots included', ', robots compris', ', 로봇 포함') : '') . ($B ? tr('; films: Bunny, a year at most', ' ; films : Bunny, un an au plus', '; 영상: Bunny, 최대 1년') . (!empty($B['error']) ? ' (' . tr('last reading failed: ', 'dernière lecture échouée : ', '마지막 읽기 실패: ') . (int)$B['error'] . ')' : '') : tr('; films: Bunny key not given yet (Settings)', ' ; films : clé Bunny pas encore donnée (Réglages)', '; 영상: Bunny 키 없음 (설정)')) . '.</small></p>';
} else works_html();
?>

</div></main>
<script>/* the navigation, as on the site: the + goes deeper (to the right), the - comes back (to the left).
   Settings - Works - a work. On a computer the parts of a work or of the settings are listed on the left, where they never move, and the one chosen opens on the right;
   on a phone they are one more level. Also: a sideways slide of the trackpad or the finger, the keys + and - and Escape, the up and down arrows in the list. */
const CMS={leave:0,flush:()=>Promise.resolve()};
/* a picture the CMS could not get is asked again twice; after that the server's reason is written in its place */
document.addEventListener('error',e=>{ const im=e.target; if(!im||im.tagName!=='IMG') return; const u=im.getAttribute('src')||''; if(u.indexOf('pv=')<0) return;
  const n=+((u.match(/&r=(\d)/)||[])[1]||0), base=u.replace(/&r=\d/,'');
  if(n<2) return void setTimeout(()=>{ if(im.getAttribute('src')===u) im.src=base+'&r='+(n+1); },n? 8000 : 2000);
  fetch(u,{credentials:'same-origin',cache:'no-store'}).then(r=>r.text().then(x=>{ im.alt=r.status+' : '+x.replace(/<[^>]+>/g,' ').trim().slice(0,160); })).catch(()=>{}); },true);
(()=>{ const B=document.body, PG=<?= json_encode(PG) ?>, W=<?= json_encode((string)$slug) ?>, $=(s,r)=>(r||document).querySelector(s), $$=(s,r)=>[...(r||document).querySelectorAll(s)];
  const wide=()=>matchMedia('(min-width:900px)').matches, cont=$('#cont'), mi=$('#pm .mi'), pl=$('#pm .pl');
  CMS.sc=()=>wide()? cont : document.scrollingElement;
  const get=k=>{ try{ return sessionStorage.getItem('cms:'+k); }catch(e){ return null; } }, put=(k,v)=>{ try{ v==null? sessionStorage.removeItem('cms:'+k) : sessionStorage.setItem('cms:'+k,v); }catch(e){} };
  /* what is typed and not saved is never lost without a word */
  /* a password box filled by the browser alone is not something typed: these forms count only once a key was pressed or something pasted in them */
  const typed=new WeakSet(); ['keydown','paste','drop'].forEach(n=>addEventListener(n,e=>{ const f=e.key!=='Tab'&&e.target.closest&&e.target.closest('form'); if(f) typed.add(f); },true));
  const dirty=()=>$$('form[data-dirty]').some(f=>!f.dataset.auto&&f.method.toLowerCase()==='post'&&f.enctype!=='multipart/form-data'&&(typed.has(f)||!f.querySelector('input[type=password]')));
  addEventListener('beforeunload',e=>{ if(!CMS.leave&&dirty()){ e.preventDefault(); e.returnValue=''; } });
  addEventListener('submit',e=>{ if(!e.defaultPrevented) CMS.leave=1; });
  /* to another page: the rail slides away at once, the next page slides in from the other side */
  const go=(url,d)=>{ if(dirty()&&!CMS.leave&&!confirm(ASK)) return; CMS.leave=1;
    put('dir',d); if(PG==='index') put('top',cont.scrollTop); B.classList.remove('fr-l','fr-r'); B.classList.add(d>0?'to-r':'to-l'); location.href=url; };
  const ASK=(<?= json_encode(tr('What you typed is not saved. Leave anyway?', 'Ce que tu as écrit n’est pas enregistré. Partir quand même ?', '입력한 내용이 저장되지 않았습니다. 그래도 나갈까요?'), JSON_UNESCAPED_UNICODE) ?>);
  addEventListener('pageshow',e=>{ if(e.persisted){ B.classList.remove('to-r','to-l','sw'); CMS.leave=0; } });
  /* the parts of the page */
  const secs=$$('#cont .sec, .setw>*').filter(x=>$('h2',x)).map((x,i)=>({x,o:+getComputedStyle(x).order||0,i})).sort((a,b)=>a.o-b.o||a.i-b.i).map(a=>a.x), side=$('#secs'); let cur=null;
  const frame=()=>{ const f=cur&&cur.querySelector('iframe[data-src]'); if(f&&(wide()||cur.offsetParent)){ f.src=f.dataset.src; f.removeAttribute('data-src'); } };   /* the page of the work loads once its part is seen */
  secs.forEach(x=>x.classList.add('sec'));
  if(wide()&&!/[?&]take=/.test(location.search)&&secs.some(x=>x.id==='page')){ const i=secs.findIndex(x=>x.id==='film'); if(i>=0) secs.splice(i,1)[0].remove(); }   /* the timelines are in the page, under each player */
  const lt=$('#lt'); if(lt){ const H=document.documentElement, narrow=()=>innerWidth<1400;   /* the three lines: folded, names, everything, and round again */
    let at=null; const step=n=>{ const l=$('#list'), was=H.classList.contains('nolist'); if(l&&!was) at=l.scrollTop; H.classList.toggle('nolist',n===0); H.classList.toggle('names',n===1); lt._n=n; lt.dataset.n=n; if(l&&n&&was&&at!=null) l.scrollTop=at; }, kept=get('list');   /* opened again, the column is where it was left */
    step(narrow()? 0 : kept==null? 2 : +kept); lt.onclick=()=>{ step((lt._n+1)%3); if(!narrow()) put('list',String(lt._n)); setTimeout(()=>dispatchEvent(new Event('resize')),300); };
    CMS.list=open=>{ if(open===undefined) open=H.classList.contains('nolist'); step(open?2:0); };   /* on a phone: the column of the works opens and closes in place */
    addEventListener('click',e=>{ if(narrow()&&e.target.closest('#list a')) step(0); });
    const L=$('#list'), phone=matchMedia('(max-width:899px)'), home=()=>{ if(phone.matches){ document.body.append(L); $('header').prepend(lt); } else { $('#side').append(L); $('#secs').prepend(lt); } };   /* on a phone the parts and the page are two screens: the button and the column stand outside them */
    if(L){ if(phone.matches) home(); phone.addEventListener('change',home); } }
  const signs=()=>{ const inn=B.dataset.in!=='0'; mi.classList.toggle('no',!mi.dataset.to&&(wide()||!side||!inn)); pl.classList.toggle('no',(PG==='work'||PG==='sub')&&(wide()||!side||inn)); };
  const level=n=>{ if(PG==='work'&&!wide()) n=1; B.dataset.in=n; put('in',n?location.search.replace(/[?&](ok|y|lang|tr|todo|prep|err)=[^&]*/g,''):null); signs(); frame(); document.dispatchEvent(new Event('cmspart')); dispatchEvent(new Event('resize')); };   /* said again once the part shows: on a phone, its player waits to be seen */
  const part=(x,anim)=>{ if(!x) return; const same=cur===x; cur=x; secs.forEach(s=>{ s.hidden=s!==x; s._b&&s._b.classList.toggle('on',s===x); }); put('sec:'+PG,x.id);
    x.classList.remove('si'); if(anim&&!same){ void x.offsetWidth; x.classList.add('si'); CMS.sc().scrollTop=0; } frame(); document.dispatchEvent(new Event('cmspart')); dispatchEvent(new Event('resize')); };
  const PI={page:'M3 5h18v14H3zM3 9h18',film:'M7 5l12 7-12 7z',pictures:'M3 5h18v14H3zM3 17l5-5 4 4 3-3 6 6',texts:'M4 20h4L20 8l-4-4L4 16zM13 7l4 4'};   /* drawn on a phone, beside the title */
  if(side&&secs.length){ const h=$('#cont>h1'), see=$('#cont>.see'); if(h) side.append(h); if(see) side.append(see);
    const GR=<?= json_encode([1 => tr('Content', 'Contenu', '내용'), 2 => tr('Reel', 'Reel', '릴'), 3 => tr('Technical', 'Technique', '기술')], JSON_UNESCAPED_UNICODE) ?>; let gr=0;
    secs.forEach(x=>{ const g=PG==='settings'? Math.floor((+getComputedStyle(x).order||0)/10) : 0; if(g&&g!==gr){ gr=g; const l=document.createElement('small'); l.className='gr'; l.textContent=GR[g]; side.append(l); }
      const b=document.createElement('button'), t=document.createElement('span'); b.type='button'; t.textContent=$('h2',x).textContent; b.append(t); b.setAttribute('aria-label',t.textContent); if(PG==='work'&&PI[x.id]) b.insertAdjacentHTML('afterbegin','<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'+PI[x.id]+'"/></svg>'); x._b=b; b.dataset.s=x.id; side.append(b); b.onclick=()=>{ part(x,1); level(1); }; });
    const flag=()=>secs.forEach(x=>x._b.classList.toggle('flag',!!x.querySelector('.miss,.msg,form[data-dirty]'))); document.addEventListener('input',()=>setTimeout(flag)); 
    const at=()=>{ const id=decodeURIComponent(location.hash.slice(1)), t=id&&document.getElementById(id); return t&&secs.find(x=>x===t||x.contains(t)); };
    const h0=at(), m0=secs.find(x=>x.querySelector('.msg,.ok:not(:empty)')), last=get('sec:'+PG);
    part(h0||m0||/[?&]take=/.test(location.search)&&secs.find(x=>x.id==='film')||secs.find(x=>x.id===last&&(last!=='film')&&(wide()||last!=='page'))||secs.find(x=>wide()||x.id!=='page'&&x.id!=='film')||secs[0]); const back=get('in')===location.search.replace(/[?&](ok|y|lang|tr|todo|prep|err)=[^&]*/g,'');
    level(h0||m0||back?1:0); flag(); const toH=()=>{ const x=at(); if(!x) return; part(x); level(1); const t=document.getElementById(location.hash.slice(1)); if(t!==x){ t.scrollIntoView({block:'center'}); if(t.matches('.fld')) [...t.querySelectorAll('.ed,input[type=text],textarea')].find(f=>f.offsetParent)?.focus({preventScroll:true}); } }; if(h0) addEventListener('load',toH); addEventListener('hashchange',toH); }
  else B.dataset.in=1;
  /* on a computer, the works stay on the left: a click changes only what is on the right */
  const list=$('#list'); if(list){ const t=get('ltop'); if(t!=null) list.scrollTop=+t; const a=$('.at',list); if(a) a.scrollIntoView({block:'nearest'}); addEventListener('pagehide',()=>put('ltop',list.scrollTop)); }
  const mode=()=>{ const dir=location.pathname.replace(/[^/]*$/,''), w=wide(); if(PG==='work'){ document.cookie='cw='+(w?W:'')+';path='+dir+';samesite=lax;max-age='+(w?31536000:0); mi.dataset.to=w? 'cms.php?settings' : 'cms.php#s-'+W; } else if(PG==='index'&&!w) document.cookie='cw=;path='+dir+';max-age=0'; };
  mode(); matchMedia('(min-width:900px)').addEventListener('change',mode);
  const swap=url=>{ if(dirty()&&!CMS.leave&&!confirm(ASK)) return; CMS.leave=1; put('still',1); B.classList.add('sw'); CMS.flush().then(()=>{ location.href=url; }); };
  /* the list of the works: one line is current; its picture on the right, which the + opens */
  let row=null; const prev=$('#prev'), rows=()=>$$('.works .row[data-i]');
  const show=(r,sc)=>{ if(!r||r===row&&r.isConnected) return; $$('.works .at').forEach(x=>x.classList.remove('at')); row=r; r.classList.add('at'); put('row',r.id); if(sc) r.scrollIntoView({block:'nearest'});
    if(!prev||!wide()) return; prev.href=$('a',r).href; const u=r.dataset.i, old=$$('img',prev); if(!u){ old.forEach(i=>i.remove()); return; }
    const i=new Image(); i.alt=''; i.onload=()=>{ if(row!==r&&row.id!==r.id) return; prev.append(i); void i.offsetWidth; i.classList.add('on'); old.forEach(o=>{ o.classList.remove('on'); setTimeout(()=>o.remove(),450); }); }; i.src=u; };
  if(PG==='work') row=$('.works .at');
  if(PG==='index'&&wide()&&rows().length){ location.replace($('a',rows()[0]).href); return; }
  if(PG==='index'){ const id=location.hash.slice(1)||get('row'); const top=get('top'); show((id&&document.getElementById(id))||rows()[0]); const keep=()=>{ if(top!=null) cont.scrollTop=+top; else cont.scrollTop=0; row&&row.scrollIntoView({block:'nearest'}); }; keep(); addEventListener('load',keep);
    cont.addEventListener('mouseover',e=>{ const r=e.target.closest('.row[data-i]'); if(r) show(r); }); cont.addEventListener('focusin',e=>{ const r=e.target.closest('.row[data-i]'); if(r) show(r); }); }
  /* stars, eye, order: sent in the background, the list alone changes */
  document.addEventListener('submit',e=>{ const f=e.target; if(!f.matches('.stars,.sw,.ord')) return; e.preventDefault(); const fd=new FormData(f), b=e.submitter; if(b&&b.name) fd.set(b.name,b.value); f.classList.add('wait');
    const sel=f.closest('.works')? '.works' : '#order .list';
    fetch(location.pathname+location.search,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>{ if(!r.ok) throw 0; return r.text(); }).then(t=>{ const d=new DOMParser().parseFromString(t,'text/html'), n=$(sel,d), m=$('#cont>.msg',d), o=$('#cont>.msg'); if(!n){ CMS.leave=1; location.reload(); return; }
      $(sel).innerHTML=n.innerHTML; if(o) o.remove(); if(m) cont.prepend(document.importNode(m,true)); if(row){ const r=document.getElementById(row.id); if(r){ row=r; r.classList.add('at'); } } })
    .catch(()=>f.classList.remove('wait')); });
  /* - and + */
  const column=()=>PG==='work'&&!wide()&&CMS.list;
  const back=()=>{ if(column()) CMS.list(); else if(side&&PG!=='work'&&!wide()&&B.dataset.in==='1'){ level(0); scrollTo(0,0); } else if(mi.dataset.to) go(mi.dataset.to,-1); };
  const deep=()=>{ if(PG==='index'){ row&&go($('a',row).href,1); } else if(side&&!wide()&&B.dataset.in==='0'){ part(cur,1); level(1); cur.classList.add('si'); } else if(PG==='settings'||PG==='stats'||PG==='folio') go('cms.php',1); };
  mi.onclick=back; pl.onclick=deep;
  document.addEventListener('click',e=>{ const a=e.target.closest('a'); if(!a||e.defaultPrevented||e.metaKey||e.ctrlKey||e.shiftKey||a.target||a.classList.contains('lsw')) return; const u=new URL(a.href,location.href); if(u.origin!==location.origin||!/\/cms\.php$/.test(u.pathname)||u.searchParams.has('out')||u.searchParams.has('maj')) return;
    if(u.search===location.search&&u.hash) return; e.preventDefault(); if(column()&&a.closest('#list')&&u.searchParams.get('w')===W) return;   /* the work already open: the column only closes */ if(PG==='work'&&wide()&&u.searchParams.has('w')&&!u.searchParams.has('raw')){ if(u.searchParams.get('w')!==W) swap(a.href); return; } const lv=q=>q.has('settings')||q.has('stats')||q.has('folio')?0 : q.has('site')||q.has('raw')?3 : q.has('w')?2 : 1; go(a.href,lv(u.searchParams)>=lv(new URLSearchParams(location.search))?1:-1); });
  document.addEventListener('keydown',e=>{ const t=e.target; if(e.metaKey||e.ctrlKey||e.altKey) return; if(t.matches('input:not([type=range]),textarea,select,[contenteditable]')){ if(e.key==='Escape') t.blur(); return; }
    if(e.key==='Escape'||e.key==='-') back(); else if(e.key==='+'||e.key==='=') deep();
    else if(PG==='index'&&(e.key==='ArrowDown'||e.key==='ArrowUp')){ const l=rows(), i=l.indexOf(row); e.preventDefault(); show(l[Math.max(0,Math.min(l.length-1,i+(e.key==='ArrowDown'?1:-1)))],1); }
    else if(PG==='index'&&(e.key==='ArrowRight'||e.key==='Enter'&&t===B)) deep(); });
  let ax=0, t0=0, hold=performance.now()+700; addEventListener('wheel',e=>{ const n=performance.now(); if(Math.abs(e.deltaX)<Math.abs(e.deltaY)*2||e.target.closest('input,textarea,[contenteditable]')) { ax=0; return; } if(n-t0>200) ax=0; t0=n; if(n<hold){ hold=Math.max(hold,n+150); return; } ax+=e.deltaX; if(Math.abs(ax)>180){ hold=n+900; ax>0? pl.classList.contains('no')||deep() : mi.classList.contains('no')||back(); ax=0; } },{passive:true});
  /* a slide of the finger: on a work, to the right the list of the works comes, to the left it goes; elsewhere, as - and + */
  const slides=(doc,skip)=>{ let p0=null; doc.addEventListener('touchstart',e=>{ const t=e.touches[0]; p0=e.touches.length===1&&t.clientX>24&&t.clientX<innerWidth-24&&!e.target.closest(skip)? [t.clientX,t.clientY] : null; },{passive:true});
    doc.addEventListener('touchend',e=>{ if(!p0) return; const t=e.changedTouches[0], x=t.clientX-p0[0], y=t.clientY-p0[1]; p0=null; if(Math.abs(x)<60||Math.abs(y)>Math.abs(x)*.6) return;
      if(column()) CMS.list(x>0); else x<0? pl.classList.contains('no')||deep() : mi.classList.contains('no')||back(); },{passive:true}); };
  const HOLD='input,textarea,select,[contenteditable],video,svg.map,.curve,.ed-tl';
  slides(document,HOLD);
  $$('#page iframe').forEach(f=>f.addEventListener('load',()=>{ try{ const d=f.contentDocument; if(d&&!d.slid){ d.slid=1; slides(d,HOLD+',.fbox,canvas,dialog'); } }catch(e){} }));   /* the page of the work, in its frame */
  matchMedia('(min-width:900px)').addEventListener('change',signs); signs();
  /* a phone: the bar keeps what is used all the time, large enough for a finger; the rest is under the three dots, and the menu closes on a choice */
  { const hd=$('header'), un=hd&&$('#undo',hd); if(un){ const narrow=matchMedia('(max-width:899px)'), el=(t,id)=>{ const x=document.createElement(t); x.id=id; return x; }, sp=el('i','sp'), more=el('button','more'), menu=el('div','menu');
    more.type='button'; more.setAttribute('aria-label',<?= json_encode(tr('More', 'Plus', '더보기'), JSON_UNESCAPED_UNICODE) ?>); more.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg>'; menu.hidden=true;
    hd.insertBefore(sp,un); hd.append(more,menu);
    const items=['header>a.hs.site','header>a.hs[href="cms.php?folio"]','header>a.hs[href="cms.php?stats"]','header>a.hs[href="cms.php?settings"]','.see a','header>.lang','#redo','#upd','header>button.ic:not(.upd)'].map(q=>$(q)).filter(Boolean).map(x=>{ const home=document.createComment(''); x.before(home); return {x,home}; });
    const place=()=>{ menu.hidden=true; items.forEach(o=>{ if(narrow.matches) menu.append(o.x); else o.home.after(o.x); }); }; place(); narrow.addEventListener('change',place);
    document.addEventListener('click',e=>{ menu.hidden=more.contains(e.target)? !menu.hidden : true; },true); } }
  const d=+get('dir'); put('dir',null); if(d) B.classList.add(d>0?'fr-r':'fr-l'); B.classList.add('rdy'); setTimeout(()=>B.classList.remove('fr-r','fr-l'),700);
})();</script>

<script>/* bold, italic, link, shown as such while writing. The hidden textarea keeps the plain text that is saved (**bold**, *italic*, [words](address)),
   and it is only rewritten when something is typed here. Ctrl+B, Ctrl+I, Ctrl+K; Ctrl+Z undoes */
(()=>{ const L=<?= json_encode(['b' => tr('Bold (Ctrl+B)', 'Gras (Ctrl+B)', ''), 'i' => tr('Italic (Ctrl+I)', 'Italique (Ctrl+I)', ''), 'k' => tr('Link (Ctrl+K)', 'Lien (Ctrl+K)', ''), 'ask' => tr('Address of the link (empty: no link)', 'Adresse du lien (vide : pas de lien)', ''), 'al' => tr('Align left', 'Aligner à gauche', ''), 'ac' => tr('Centre', 'Centrer', ''), 'ar' => tr('Align right', 'Aligner à droite', ''), 'aj' => tr('Justify', 'Justifier', '')], JSON_UNESCAPED_UNICODE) ?>;
  const RICH=/\*\*((?:[^*]|\*[^*]+\*)+)\*\*|\*([^*\n]+)\*|\[([^\]\n]+)\]\(((?:https?:\/\/|mailto:)[^\s)]+)\)/;
  const draw=(to,x)=>{ let m; while((m=x.match(RICH))){ to.append(x.slice(0,m.index)); const e=document.createElement(m[1]!==undefined?'b':m[2]!==undefined?'i':'a'); if(m[3]!==undefined) e.setAttribute('href',m[4]); draw(e,m[1]??m[2]??m[3]); to.append(e); x=x.slice(m.index+m[0].length); } to.append(x); };
  /* back to plain text: the box is read letter run by letter run, each with its bold, italic and address */
  const read=box=>{ const R=[], A=[]; let last='\n', line=0, closed=false;
    const add=(s,f)=>{ if(!s) return; if(closed){ closed=false; if(last!=='\n') add('\n',f); }
      s.split('\n').forEach((x,i)=>{ if(i) line++; if(x.trim()&&f.al) A[line]=f.al; }); R.push({s,...f}); last=s.slice(-1); };
    const walk=(n,f)=>n.childNodes.forEach(c=>{ if(c.nodeType===3) return add(c.data.replace(/\u00a0/g,' '),f); if(c.nodeType!==1) return; const g={...f}, t=c.tagName, st=c.style;
      if(t==='BR') return add('\n',f); const blk=t==='DIV'||t==='P'; if(blk){ closed=false; if(last!=='\n') add('\n',f); const a=st.textAlign||c.getAttribute('align'); if(a) g.al=a==='center'?'c' : a==='right'||a==='end'?'r' : a==='justify'?'j' : ''; }
      if(t==='B'||t==='STRONG'||+st.fontWeight>=600||st.fontWeight==='bold') g.b=true; if(st.fontWeight==='normal') g.b=false; if(t==='I'||t==='EM'||st.fontStyle==='italic') g.i=true; if(st.fontStyle==='normal') g.i=false; if(t==='A') g.a=c.getAttribute('href'); walk(c,g); if(blk) closed=true; });
    walk(box,{b:false,i:false,a:'',al:''});
    const P=[]; R.forEach(r=>r.s.split(/(\n)/).forEach(s=>{ if(!s) return; const p=P[P.length-1], f= s==='\n'? {b:false,i:false,a:''} : r; if(p&&s!=='\n'&&p.s!=='\n'&&p.b===f.b&&p.i===f.i&&p.a===f.a) p.s+=s; else P.push({s,b:f.b,i:f.i,a:f.a}); }));
    const mark=r=>{ const m=(r.b?'**':'')+(r.i?'*':''), x=r.s.match(/^(\s*)([\s\S]*?)(\s*)$/); return m&&x[2]? x[1]+m+x[2]+m+x[3] : r.s; };
    let out=''; for(let n=0;n<P.length;){ const a=P[n].a; let t=''; while(n<P.length&&P[n].a===a) t+=mark(P[n++]); const w=t.match(/^(\s*)([\s\S]*?)(\s*)$/); out+= a&&w[2]? w[1]+'['+w[2].replace(/[\[\]]/g,'')+']('+a+')'+w[3] : t; }
    return out.replace(/\n$/,'').split('\n').map((x,i)=>x.trim()&&A[i]? '{'+A[i]+'}'+x : x).join('\n'); };
  /* with an alignment somewhere, each line is its own block */
  const ALIGN={c:'center',r:'right',j:'justify'};
  const paint=(box,v)=>{ if(!/^\{[crj]\}/m.test(v)){ draw(box,v); if(v.endsWith('\n')) box.append(document.createElement('br')); return; }
    v.split('\n').forEach(x=>{ const d=document.createElement('div'), m=x.match(/^\{([crj])\}/); if(m){ d.style.textAlign=ALIGN[m[1]]; x=x.slice(3); } if(x) draw(d,x); else d.append(document.createElement('br')); box.append(d); }); };
  const native=Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value');
  window.cmsRich=t=>{
    const box=document.createElement('div'); box.className='ed'; box.contentEditable='true'; box.spellcheck=true; box.lang=t.lang; box.setAttribute('role','textbox'); box.setAttribute('aria-multiline','true'); box.dataset.ph=t.placeholder;
    const show=()=>{ box.textContent=''; const v=native.get.call(t).replace(/\r\n?/g,'\n'); paint(box,v); };
    Object.defineProperty(t,'value',{configurable:true,get:()=>native.get.call(t),set:v=>{ native.set.call(t,v); show(); }});
    let changed=false;
    box.addEventListener('input',e=>{ e.stopPropagation(); if(!box.textContent&&box.children.length<2) box.textContent=''; native.set.call(t,read(box)); changed=true; t.dispatchEvent(new Event('input',{bubbles:true})); });
    box.addEventListener('blur',()=>{ if(changed){ changed=false; t.dispatchEvent(new Event('change',{bubbles:true})); } });
    const run=(c,v)=>{ document.execCommand('styleWithCSS',false,false); document.execCommand(c,false,v); };
    const link=()=>{ box.focus(); const s=getSelection(); if(!s.rangeCount) return; const r=s.getRangeAt(0); let a=r.commonAncestorContainer; a=(a.nodeType===3? a.parentNode : a).closest('a'); if(a&&!box.contains(a)) a=null;
      const keep=r.cloneRange(); let u=prompt(L.ask,a? a.getAttribute('href') : 'https://'); if(u===null) return; u=u.trim(); box.focus(); s.removeAllRanges(); if(a){ const all=document.createRange(); all.selectNodeContents(a); s.addRange(all); } else s.addRange(keep);
      if(!u||u==='https://'){ if(a) run('unlink'); return; } if(/^[^\s@\/]+@[^\s@]+\.\w+$/.test(u)) u='mailto:'+u; else if(!/^(https?:\/\/|mailto:)/.test(u)) u='https://'+u; u=u.replace(/\)/g,'%29').replace(/ /g,'%20');
      if(s.isCollapsed){ const n=document.createElement('a'); n.href=u; n.setAttribute('href',u); n.textContent=u.replace(/^(mailto:|https?:\/\/(www\.)?)/,''); run('insertHTML',n.outerHTML); } else run('createLink',u); };
    const act=k=>{ if(k==='k') return link(); box.focus(); run(k==='b'? 'bold' : 'italic'); };
    box.addEventListener('keydown',e=>{ const k=e.key.toLowerCase(); if((e.ctrlKey||e.metaKey)&&!e.altKey&&(k==='b'||k==='i'||k==='k'||k==='u')){ e.preventDefault(); if(k!=='u') act(k); return; } if(e.key==='Enter'&&!e.isComposing){ e.preventDefault(); run('insertLineBreak'); } });
    box.addEventListener('paste',e=>{ e.preventDefault(); run('insertText',(e.clipboardData.getData('text/plain')||'').replace(/\r\n?/g,'\n')); });
    box.addEventListener('drop',e=>e.preventDefault());
    const bar=document.createElement('div'); bar.className='tb';
    [['b','B'],['i','I'],['k','<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/></svg>']].forEach(([k,h])=>{ const x=document.createElement('button'); x.type='button'; x.innerHTML=h; x.title=L[k]; x.setAttribute('aria-label',L[k]); x.onmousedown=e=>e.preventDefault(); x.onclick=()=>act(k); bar.appendChild(x); });
    if(t.closest('[data-h=TEXT],[data-h=QUOTE],#about')) [['justifyLeft',L.al,'M4 6h16M4 10h10M4 14h16M4 18h10'],['justifyCenter',L.ac,'M4 6h16M7 10h10M4 14h16M7 18h10'],['justifyRight',L.ar,'M4 6h16M10 10h10M4 14h16M10 18h10'],['justifyFull',L.aj,'M4 6h16M4 10h16M4 14h16M4 18h10']]
      .forEach(([c,title,d])=>{ const x=document.createElement('button'); x.type='button'; x.innerHTML='<svg viewBox="0 0 24 24"><path d="'+d+'"/></svg>'; x.title=title; x.setAttribute('aria-label',title); x.onmousedown=e=>e.preventDefault(); x.onclick=()=>{ box.focus(); run(c); native.set.call(t,read(box)); changed=true; t.dispatchEvent(new Event('input',{bubbles:true})); }; bar.appendChild(x); });
    show(); t.style.display='none'; t.before(bar,box); };
  document.querySelectorAll('#texts .fld:is([data-h=TEXT],[data-h=QUOTE],[data-h=CREDITS],[data-h=AWARDS],[data-h=SCREENINGS],[data-h=BROADCASTING]) textarea, #about textarea[name^="ab["]').forEach(cmsRich); })();</script>

<script>/* the fields of a work save by themselves: at once when a field is left, or after a pause in the typing. Undo, at the top, puts back what the last save replaced (every save of the CMS, not only the fields) */
(()=>{ const T=<?= json_encode(['ing' => tr('Saving…', 'Enregistrement…', ''), 'ok' => tr('Saved', 'Enregistré', ''), 'no' => tr('Not saved', 'Pas enregistré', '')], JSON_UNESCAPED_UNICODE) ?>, st=document.getElementById('autos'), un=document.getElementById('undo'); let tm=0, hide=0, q=Promise.resolve();
  const say=(t,keep)=>{ if(!st) return; st.textContent=t; st.style.color=t===T.ok? '' : '#ff3b30'; st.style.opacity=1; clearTimeout(hide); if(!keep) hide=setTimeout(()=>{ st.style.opacity=0; },2200); };
  const wrap=W=>{ const o=W.fetch.bind(W); W.fetch=(u,x)=>{ const p=o(u,x); if(un&&x&&x.method==='POST'&&!(x.body&&x.body.get&&/^(undo|redo|fire_go|clipimg)$/.test(x.body.get('a')||''))) p.then(r=>{ if(r.ok) un.hidden=false; }).catch(()=>{}); return p; }; }; wrap(window);
  document.querySelectorAll('#page iframe').forEach(f=>f.addEventListener('load',()=>{ try{ wrap(f.contentWindow); }catch(e){} }));
  const F=[...document.querySelectorAll('form.fields')].find(f=>f.querySelector('input[name=a][value=fields]')), G=[...document.querySelectorAll('#cont form')].filter(f=>f!==F&&/^(names|subs|about|passlen|report|verif|save)$/.test((f.querySelector('input[name=a]')||{}).value||'')), jobs=[], post=(fd)=>fetch(location.pathname+location.search,{method:'POST',body:fd,credentials:'same-origin',keepalive:true});
  if(F){ F.dataset.auto=1; F.addEventListener('submit',e=>{ e.preventDefault(); CMS.leave=0; run(0); }); F.querySelector('.bar button').hidden=true;
    const vals=()=>{ const m={}; new FormData(F).forEach((v,k)=>{ if(/^f\[/.test(k)) m[k]=String(v); }); return m; }, films=()=>[...F.querySelectorAll('#films .film')].map(r=>[r.querySelector('[name="fbo[]"]'),r.querySelector('[name="fb[]"]')]), fkey=()=>films().map(([a,b])=>a.value+'='+b.value.trim()).filter(x=>x!=='=').join('\n');
    let was=vals(), fk=fkey(), wb=films().map(x=>x[1].value).join(' '), force={};
    CMS.reseed=(k,v)=>{ was[k]=v; };
    F.addEventListener('change',e=>{ const m=e.target.type==='checkbox'&&e.target.checked&&e.target.name.match(/^t(\[[^\]]+\]\[[^\]]+\])/); if(m) force[m[1]]=1; });
    jobs.push(async()=>{ for(let n=0;n<4;n++){ const now=vals(), fc=force, fk1=fkey(), all=new FormData(F), fd=new FormData(); let c=0; fd.set('k',all.get('k')); fd.set('a','fields'); fd.set('ajax','1'); fd.set('auto','1');
        for(const k in now){ const p=k.slice(1); if(now[k]===was[k]&&!fc[p]) continue; c++; fd.set(k,now[k]); fd.set('w'+p,was[k]??''); if(fc[p]) fd.set('force'+p,'1'); all.getAll('t'+p+'[]').forEach(v=>fd.append('t'+p+'[]',v)); }
        const fl= fk1!==fk? films().filter(x=>x[1].value.trim()) : null; if(fl){ c++; fd.set('fbx','1'); fd.set('wb',wb); fl.forEach(([a,b],i)=>{ fd.set('fbo['+i+']',a.value); fd.set('fb['+i+']',b.value); }); }
        if(!c){ delete F.dataset.dirty; return ''; } say(T.ing,1); force={}; let j=null; try{ j=await (await post(fd)).json(); }catch(e){ j={ok:false}; }
        if(j.ok){ for(const k in now) was[k]=now[k]; if(fl){ fl.forEach(([a],i)=>{ a.value=i+1; }); wb=j.fb; fk=fkey()===fl.map((x,i)=>(i+1)+'='+x[1].value.trim()).join('\n')? fkey() : ''; } delete F.dataset.dirty; say(T.ok); return ''; }
        force=Object.assign({},fc,force); if(n===3) return j.msg||T.no; await new Promise(r=>setTimeout(r,1300)); } }); }
  G.forEach(N=>{ N.dataset.auto=1; [...N.querySelectorAll('button')].filter(b=>b.type==='submit'&&!b.name&&!b.hasAttribute('form')).forEach(b=>b.hidden=true); const key=()=>new URLSearchParams(new FormData(N)).toString(); let k0=key(); N.addEventListener('submit',e=>{ e.preventDefault(); CMS.leave=0; run(0); });
    jobs.push(async()=>{ const k=key(); if(k===k0) return ''; say(T.ing,1); try{ const fd=new FormData(N), mine=N.querySelector('input[name=sha]'); if(mine){ fd.set('ajax','1'); const a=await (await post(fd)).json(); if(!a.ok) return a.msg||T.no; mine.value=a.sha; const was=new URLSearchParams(k); was.set('sha',a.sha); k0=was.toString(); delete N.dataset.dirty; say(T.ok); return ''; } const r=await post(fd); const d=new DOMParser().parseFromString(await r.text(),'text/html'), m=r.redirected? null : d.querySelector('#cont>.msg'); if(!r.ok||m) return m? m.textContent : T.no; k0=k; delete N.dataset.dirty; say(T.ok); return ''; }catch(e){ return T.no; } }); });
  [...document.querySelectorAll('#cont form')].filter(f=>/^(bunnykey|deepl|fire_set|token)$/.test((f.querySelector(':scope>input[name=a]')||{}).value||'')&&f.querySelector('input[type=password]')).forEach(f=>{
    const boxes=()=>[...f.querySelectorAll('input:not([type=hidden])')], filled=()=>boxes().filter(x=>x.value.trim()), send=()=>{ if(f.dataset.sent||!filled().length) return; f.dataset.sent=1; f.requestSubmit(); };
    [...f.querySelectorAll('button')].filter(b=>b.type==='submit'&&!b.name&&!b.hasAttribute('form')&&!b.classList.contains('lnk')).forEach(b=>b.hidden=true);
    f.addEventListener('paste',()=>setTimeout(()=>{ if(filled().length===boxes().length) send(); },150));
    f.addEventListener('focusout',e=>{ if(!f.contains(e.relatedTarget)) setTimeout(()=>{ if(!f.contains(document.activeElement)) send(); },150); }); });
  const all=()=>{ clearTimeout(tm); q=q.then(async()=>{ for(const j of jobs){ const m=await j(); if(m) say(m,1); } }); return q; }, run=ms=>{ clearTimeout(tm); if(ms) tm=setTimeout(all,ms); else all(); };
  CMS.flush=all; [F,...G].forEach(f=>{ if(!f) return; f.addEventListener('input',()=>run(2500)); f.addEventListener('change',()=>run(80)); f.addEventListener('click',e=>{ if(e.target.closest('.fm,.hv')) run(300); }); }); addEventListener('pagehide',()=>all());
  const rd=document.getElementById('redo');
  const step=async(btn,what)=>{ if(btn.disabled) return; btn.disabled=true; await all(); const fd=new FormData(); fd.set('k',un.dataset.k); fd.set('a',what); say(T.ing,1); let j=null; try{ j=await (await fetch('cms.php',{method:'POST',body:fd,credentials:'same-origin'})).json(); }catch(e){} btn.disabled=false;
    if(j&&j.ok){ const u=new URL(location.href); u.searchParams.set('y',Math.round(CMS.sc().scrollTop)); ['ok','prep','tr','todo'].forEach(x=>u.searchParams.delete(x)); CMS.leave=1; location.replace(u.toString()); } else { say(j&&j.msg||T.no); if(j){ un.hidden=!j.left; if(rd) rd.hidden=!j.redo; } } };
  if(un) un.addEventListener('click',()=>step(un,'undo')); if(rd) rd.addEventListener('click',()=>step(rd,'redo')); })();</script>
<script>/* the update sign: what is being typed is saved first, maj.php installs the last version, the page comes back at the same place */
(()=>{ const b=document.getElementById('upd'); if(!b) return; const say=t=>{ const m=document.getElementById('updmsg'); m.textContent=t; m.hidden=!t; };
  const W=<?= json_encode(['title' => tr('Update the site', 'Mettre à jour le site', '사이트 업데이트'), 'on' => tr('Installed', 'Installée', '설치됨'), 'last' => tr('Last update', 'Dernière mise à jour', '마지막 업데이트'), 'total' => tr('Total', 'Total', '합계'),
    'save' => tr('Saving your last changes', 'Enregistrement des dernières modifications', '마지막 변경 저장'), 'look' => tr('Asking GitHub if there is a newer version', 'Demande à GitHub s’il y a une version plus récente', 'GitHub에 새 버전 확인'), 'tool' => tr('Updating the updater itself (maj.php)', 'Mise à jour de l’outil de mise à jour (maj.php)', '업데이트 도구 갱신 (maj.php)'),
    'inst' => tr('Installing on the server', 'Installation sur le serveur', '서버에 설치'), 'load' => tr('Reloading the CMS', 'Rechargement du CMS', 'CMS 다시 불러오기'), 'ask' => tr('reading the last version on GitHub', 'lecture de la dernière version sur GitHub', '최신 버전 읽기'), 'get' => tr('downloading', 'téléchargement de', '내려받기'),
    'keep' => tr('keeping a copy of the current files', 'copie de sauvegarde des fichiers actuels', '현재 파일 백업'), 'write' => tr('writing the new files', 'écriture des nouveaux fichiers', '새 파일 쓰기'), 'chk:content' => tr('checking the site data (content.php reads the texts again)', 'vérification des données du site (content.php relit les textes)', '사이트 데이터 확인 (content.php)'), 'chk:index' => tr('checking the home page', 'vérification de la page d’accueil', '첫 페이지 확인')], JSON_UNESCAPED_UNICODE) ?>;
  const box=document.createElement('div'); box.id='updtip'; document.body.appendChild(box);
  let log=[], srv=null, t0=0, done=0; const sec=ms=>Math.max(0,Math.round(ms/1000))+' s', KEY='cms:upd';
  const lines=()=>{ const L=[]; for(const x of log){ L.push((x.bad? '✗ ' : x.end? '✓ ' : '▶ ')+W[x.k]+' · '+sec((x.end||Date.now())-x.at));
      if(x.k==='inst'&&srv) srv.steps.forEach((s,i)=>{ const nx=srv.steps[i+1], k=s[0].startsWith('get:')? W.get+' '+s[0].slice(4) : W[s[0]]||s[0]; L.push('    '+(nx||x.end? '✓ ' : '▶ ')+k+' · '+sec(((nx? nx[1] : srv.now)-s[1])*1000)); }); }
    if(log.length) L.push(W.total+' · '+sec((done||Date.now())-t0)); return L; };
  const draw=()=>{ if(!box.classList.contains('on')) return; let L=[W.title]; if(b.dataset.v) L.push(W.on+' : '+b.dataset.v);
    if(log.length) L=L.concat('',lines()); else { let old=null; try{ old=sessionStorage.getItem(KEY); }catch(e){} if(old) L=L.concat('',W.last+' :',old); }
    const m=document.getElementById('updmsg'); if(!m.hidden) L.push('',m.textContent); box.textContent=L.join('\n'); };
  const show=on=>{ box.classList.toggle('on',on); draw(); }; b.addEventListener('mouseenter',()=>show(true)); b.addEventListener('mouseleave',()=>show(false)); b.addEventListener('focus',()=>show(true)); b.addEventListener('blur',()=>show(false));
  setInterval(draw,500);
  const step=k=>{ const n=Date.now(), p=log[log.length-1]; if(p&&!p.end) p.end=n; if(k) log.push({k,at:n}); else done=n; draw(); };
  b.addEventListener('click',async()=>{ if(b.classList.contains('busy')) return; b.classList.add('busy'); say(''); log=[]; srv=null; done=0; t0=Date.now(); show(true);
    /* nothing is waited for without an end: the site installs each version by itself, so after a while the page simply comes back */
    const within=ms=>window.AbortSignal&&AbortSignal.timeout? AbortSignal.timeout(ms) : undefined, back=()=>{ step('load'); try{ sessionStorage.setItem(KEY,lines().join('\n').replace(/▶/g,'✓')); }catch(e){} const u=new URL(location.href); u.searchParams.set('y',Math.round(CMS.sc().scrollTop)); CMS.leave=1; location.replace(u.toString()); };
    const fail=t=>{ const x=log[log.length-1]; step(''); if(x) x.bad=1; b.classList.remove('busy'); say(t); draw(); };
    try{ step('save'); await Promise.race([CMS.flush(),new Promise((ok,no)=>setTimeout(()=>no(new Error('save')),20000))]); for(const f of document.querySelectorAll('form[data-dirty]')){ if(f.dataset.auto||f.method.toLowerCase()!=='post') continue; const fd=new FormData(f); if(f.classList.contains('fields')) fd.set('ajax','1'); const r=await fetch(f.action||location.href,{method:'POST',body:fd,credentials:'same-origin'}); if(!r.ok) throw new Error('save'); }
      step('look'); let neu=true; try{ neu=(await (await fetch('cms.php?latest=1',{credentials:'same-origin',signal:within(15000)})).json()).new; }catch(e){}
      if(!neu) return back();
      let j=null; try{ step('tool'); await fetch('cms.php?maj=json&k='+encodeURIComponent(b.dataset.k),{credentials:'same-origin',signal:within(30000)});
        step('inst'); const run=String(Date.now()), fd=new FormData(); fd.set('k',b.dataset.k); fd.set('do','latest'); fd.set('run',run);
        const poll=setInterval(async()=>{ try{ const p=await (await fetch('maj.php?progress=1',{credentials:'same-origin',cache:'no-store'})).json(); if(p.run===run) srv=p; }catch(e){} },1500);
        try{ j=await (await fetch('maj.php?json=1',{method:'POST',body:fd,credentials:'same-origin',signal:within(45000)})).json(); }finally{ clearInterval(poll); } }catch(e){}
      if(j&&!j.ok) return fail(j.msg||'?');
      back();
    }catch(e){ fail(<?= json_encode(tr('The update did not go through; the site stays as it was.', 'La mise à jour n’est pas passée ; le site reste comme avant.', '업데이트가 되지 않았습니다. 사이트는 그대로입니다.'), JSON_UNESCAPED_UNICODE) ?>); } }); })();</script>
<script>/* passkeys: the same code adds a device (Settings, Access) and enters with it (the sign-in page) */
const PK=(()=>{ const enc=b=>btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,''), dec=s=>Uint8Array.from(atob(s.replace(/-/g,'+').replace(/_/g,'/')+'==='.slice((s.length+3)%4)),c=>c.charCodeAt(0));
  const post=(do_,o)=>fetch('cms.php?pk='+do_,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(o||{})}).then(r=>r.json());
  /* the secret kept in this browser when the device has no PRF: under a key the browser cannot export */
  const db=()=>new Promise((ok,ko)=>{ const r=indexedDB.open('jjpous-cms',1); r.onupgradeneeded=()=>r.result.createObjectStore('pk'); r.onsuccess=()=>ok(r.result); r.onerror=()=>ko(r.error); });
  const idb=(mode,f)=>db().then(d=>new Promise((ok,ko)=>{ const t=d.transaction('pk',mode), st=t.objectStore('pk'), r=f(st); t.oncomplete=()=>ok(r&&r.result); t.onerror=()=>ko(t.error); }));
  const keep=async(id,secret)=>{ const key=await crypto.subtle.generateKey({name:'AES-GCM',length:256},false,['encrypt','decrypt']), iv=crypto.getRandomValues(new Uint8Array(12)), c=await crypto.subtle.encrypt({name:'AES-GCM',iv},key,secret); await idb('readwrite',st=>st.put({key,iv,c},id)); };
  const back=async id=>{ const x=await idb('readonly',st=>st.get(id)); if(!x) return null; return new Uint8Array(await crypto.subtle.decrypt({name:'AES-GCM',iv:x.iv},x.key,x.c)); };
  const prfOf=r=>{ const x=r.getClientExtensionResults&&r.getClientExtensionResults(); return x&&x.prf&&x.prf.results&&x.prf.results.first? new Uint8Array(x.prf.results.first) : null; };
  return {
    async add(k,password,name){ const o=await post('add-options',{k,password}); if(!o.ok) return o.msg; const pk=o.publicKey;
      pk.challenge=dec(pk.challenge); pk.user.id=dec(pk.user.id); pk.excludeCredentials=(pk.excludeCredentials||[]).map(c=>({type:c.type,id:dec(c.id)})); pk.extensions.prf.eval.first=dec(pk.extensions.prf.eval.first);
      const c=await navigator.credentials.create({publicKey:pk}); const id=enc(c.rawId); let secret=prfOf(c), kind='prf';
      if(!secret&&c.getClientExtensionResults().prf&&c.getClientExtensionResults().prf.enabled){ try{ const o2=await post('login-options'); const g=await navigator.credentials.get({publicKey:{challenge:dec(o2.publicKey.challenge),rpId:o2.publicKey.rpId,userVerification:'required',allowCredentials:[{type:'public-key',id:c.rawId}],extensions:{prf:{eval:{first:dec(o.prfsalt)}}}}}); secret=prfOf(g); }catch(e){} }
      if(!secret){ secret=crypto.getRandomValues(new Uint8Array(32)); kind='device'; await keep(id,secret); }
      const r=await post('add',{k,id,clientDataJSON:enc(c.response.clientDataJSON),attestationObject:enc(c.response.attestationObject),secret:enc(secret),kind,name}); return r.ok? '' : r.msg; },
    async login(){ const o=await post('login-options'); if(!o.ok) return o.msg; const pk=o.publicKey; pk.challenge=dec(pk.challenge); pk.extensions.prf.eval.first=dec(pk.extensions.prf.eval.first);
      const g=await navigator.credentials.get({publicKey:pk}); const id=enc(g.rawId); let secret=prfOf(g); if(!secret){ try{ secret=await back(id); }catch(e){} }
      const r=await post('login',{id,clientDataJSON:enc(g.response.clientDataJSON),authenticatorData:enc(g.response.authenticatorData),signature:enc(g.response.signature),secret:secret?enc(secret):''}); return r.ok? '' : r.msg; },
    remove:(k,id)=>post('remove',{k,id}).then(()=>idb('readwrite',st=>st.delete(id)).catch(()=>{})) }; })();
{ const b=document.getElementById('pkadd'); if(b) b.addEventListener('click',async()=>{ const m=document.getElementById('pkmsg'); m.textContent='…';
    try{ const e=await PK.add(b.dataset.k,document.getElementById('pkpw').value,document.getElementById('pkname').value); if(e){ m.textContent=e; return; } location.replace('cms.php?settings#passkeys'); location.reload(); }catch(x){ m.textContent=<?= json_encode(tr('Cancelled or not possible on this device.', 'Annulé, ou impossible sur cet appareil.', '취소되었거나 이 기기에서는 할 수 없습니다.'), JSON_UNESCAPED_UNICODE) ?>; } });
  document.querySelectorAll('.pkdel').forEach(x=>x.addEventListener('click',async()=>{ if(!confirm(<?= json_encode(tr('Remove this passkey?', 'Retirer cette passkey ?', '이 패스키를 지울까요?'), JSON_UNESCAPED_UNICODE) ?>)) return; await PK.remove(document.getElementById('pkadd').dataset.k,x.dataset.id); location.reload(); })); }
</script>
<script>/* the language tabs: show one language, keep the others in the form */
document.querySelectorAll('.lt').forEach(t=>{ const box=t.closest('section,.fld')||document;
  t.addEventListener('click',e=>{ const b=e.target.closest('button[data-lt]'); if(!b) return; t.querySelectorAll('button').forEach(x=>x.classList.toggle('on',x===b));
    box.querySelectorAll('[data-lp]').forEach(x=>x.hidden=x.dataset.lp!==b.dataset.lt); }); });
/* changing the language never loses what is being typed: the forms changed are saved first, and the page comes back at the same place */
document.querySelectorAll('form').forEach(f=>f.addEventListener('input',()=>{ f.dataset.dirty=1; }));
/* FR / EN / 한 without a reload: the fields of the three languages are already in the page; the words of the CMS are read in the page as the server writes it in each
   language; the site's page inside changes with its own switch. Where this cannot be done (no answer), the page is loaded again as before */
let lbusy=false;
document.addEventListener('click',async e=>{ const a=e.target.closest&&e.target.closest('a.lsw'); if(!a) return; e.preventDefault(); if(lbusy) return; lbusy=true;
  const to=new URL(a.href,location.href), L=to.searchParams.get('lang');
  try{ await CMS.flush(); for(const f of document.querySelectorAll('form[data-dirty]')){ if(f.dataset.auto||f.method.toLowerCase()!=='post') continue; const fd=new FormData(f); if(f.classList.contains('fields')) fd.set('ajax','1'); try{ await fetch(f.action||'cms.php',{method:'POST',body:fd,credentials:'same-origin'}); delete f.dataset.dirty; }catch(x){} }
    const read=async u=>{ const r=await fetch(u,{credentials:'same-origin',cache:'no-store'}); if(!r.ok) throw 0; return new DOMParser().parseFromString(await r.text(),'text/html'); };
    const A=await read(location.href.split('#')[0]), B=await read(to.href), words=new Map(), ATT=['placeholder','title','aria-label'], SKIP=/^(SCRIPT|STYLE|TEXTAREA|IFRAME)$/;
    const pair=(x,y)=>{ if(x.nodeName!==y.nodeName) return; if(x.nodeType===3){ const p=x.nodeValue.trim(), q=y.nodeValue.trim(); if(p&&q&&p!==q) words.set(p,q); return; } if(x.nodeType!==1) return;
      ATT.forEach(n=>{ const p=x.getAttribute(n), q=y.getAttribute(n); if(p&&q&&p!==q) words.set(p,q); }); if(SKIP.test(x.nodeName)) return; const k=x.childNodes, m=y.childNodes; if(k.length===m.length) k.forEach((c,i)=>pair(c,m[i])); else [...x.children].forEach((c,i)=>y.children[i]&&pair(c,y.children[i])); };
    pair(A.body,B.body);
    const walk=n=>{ if(n.nodeType===3){ const t=n.nodeValue.trim(); if(words.has(t)) n.nodeValue=n.nodeValue.replace(t,()=>words.get(t)); return; } if(n.nodeType!==1) return; ATT.forEach(k=>{ const v=n.getAttribute(k); if(v&&words.has(v)) n.setAttribute(k,words.get(v)); }); if(!SKIP.test(n.nodeName)) n.childNodes.forEach(walk); };
    walk(document.body);
    document.querySelectorAll('[data-lp]').forEach(x=>x.hidden=x.dataset.lp!==L.toUpperCase());
    /* the words just translated by the server for the other languages */
    document.querySelectorAll('form.fields [name^="f["]').forEach(x=>{ if(x.type==='hidden'||x.closest('#films')) return; const y=B.querySelector('form.fields [name="'+x.name+'"]'); if(y&&y.value!==x.value){ x.value=y.value; CMS.reseed&&CMS.reseed(x.name,x.value); } });
    const nb=B.querySelector('header .lang'), ob=document.querySelector('header .lang'); if(nb&&ob) ob.innerHTML=nb.innerHTML;
    const see=document.querySelector('.see a'), ns=B.querySelector('.see a'); if(see&&ns) see.setAttribute('href',ns.getAttribute('href'));
    document.querySelectorAll('#page iframe').forEach(f=>{ const nf=B.querySelector('#page iframe'); let done=0; try{ if(f.getAttribute('src')&&f.contentWindow.switchLang){ f.contentWindow.switchLang(L); done=1; } }catch(x){} if(!done&&nf){ if(f.getAttribute('src')) f.src=nf.getAttribute('data-src'); else f.dataset.src=nf.getAttribute('data-src'); } });
    document.documentElement.lang=B.documentElement.lang; document.dispatchEvent(new CustomEvent('cmslang',{detail:L})); lbusy=false; }
  catch(x){ CMS.leave=1; location.href=to.href; } });
{ const y=+(new URLSearchParams(location.search).get('y')||0); if(y) addEventListener('load',()=>{ CMS.sc().scrollTop=y; }); }
<?php if (!empty($FIRE)) { $fd_ = fire_due(); ?>{ let tm=null; const go=()=>{ const fd=new FormData(); fd.set('a','fire_go'); fd.set('k',<?= json_encode(csrf()) ?>); fetch('cms.php',{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(j=>{ clearTimeout(tm); tm=setTimeout(go,j.wait>0?j.wait*1000+1000:60000); }).catch(()=>{ tm=setTimeout(go,60000); }); };
  tm=setTimeout(go,<?= $fd_ >= 0 ? (int)$fd_ * 1000 + 500 : 60000 ?>); }   /* the translation routine: one call, two minutes after the last change */<?php } ?></script>
<script>
/* the loading line, at the very top: from the click to the next screen, and while the Page part or this one is still coming */
(function(){ const l=document.createElement('i'); l.id='lb'; l.style.cssText='position:fixed;left:0;top:0;height:2px;width:0;background:#fff;opacity:0;z-index:99;pointer-events:none'; document.body.appendChild(l);
  const on=new Set(); let t=0, out=0;
  const start=k=>{ if(!on.size){ clearTimeout(t); l.style.transition='none'; l.style.width='0'; l.style.opacity=1; void l.offsetWidth; l.style.transition='width 9s cubic-bezier(.1,.7,.2,1)'; l.style.width='92%'; } on.add(k); clearTimeout(out); out=setTimeout(()=>{ on.clear(); end(); },30000); };
  const end=()=>{ l.style.transition='width .2s'; l.style.width='100%'; t=setTimeout(()=>{ l.style.transition='opacity .3s'; l.style.opacity=0; },220); };
  const done=k=>{ if(on.delete(k)&&!on.size) end(); };
  if(document.readyState!=='complete'){ start('doc'); addEventListener('load',()=>done('doc')); }
  addEventListener('click',e=>{ const a=e.target.closest&&e.target.closest('a[href]'); if(!a||a.target==='_blank'||a.closest('.lang')||e.button||e.metaKey||e.ctrlKey||e.shiftKey) return; const u=new URL(a.href,location.href); if(u.origin!==location.origin||!/cms\.php$/.test(u.pathname)||u.search===location.search) return; start('nav'); },true);
  addEventListener('beforeunload',()=>start('nav')); addEventListener('pageshow',e=>{ if(e.persisted){ on.clear(); end(); } });
  document.querySelectorAll('#page iframe').forEach(f=>{ const sec=f.closest('.sec'); let iv=0; const come=()=>{ clearInterval(iv); sec.classList.remove('wait'); };   /* a grey screen until the page inside shows its film or its pictures */
    const wait=()=>{ come(); sec.classList.add('wait'); let n=0; iv=setInterval(()=>{ let d=null; try{ d=f.contentDocument; }catch(e){} if(++n>200||d&&d.querySelector('.film .fbox img,.film .jjed,.cell.done')) come(); },150); };
    const see=()=>{ if(f.getAttribute('src')){ start('page'); wait(); } else { done('page'); come(); } }; new MutationObserver(see).observe(f,{attributes:true,attributeFilter:['src']}); f.addEventListener('load',()=>{ if(f.getAttribute('src')){ done('page'); come(); } }); see(); });
})();
</script>
</body></html>
