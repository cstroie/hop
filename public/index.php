<?php
declare(strict_types=1);

require __DIR__ . '/../src/Hop.php';
$cfg = require __DIR__ . '/../config.php';
$hop = new Hop($cfg);

$method = $_SERVER['REQUEST_METHOD'];
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$P = rtrim((string)$cfg['base_path'], '/');          // e.g. '/hop'
if ($P !== '') {
    if ($path === $P) { header('Location: ' . $P . '/', true, 301); exit; }
    if (str_starts_with($path, $P . '/')) $path = substr($path, strlen($P));
}

function base(array $cfg): string
{
    $P = rtrim((string)$cfg['base_path'], '/');
    if ($cfg['base_url'] !== '') return rtrim($cfg['base_url'], '/') . $P;
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . explode(',', $host)[0] . $P;
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

function json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function human(int $b): string
{
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $v = (float)$b;
    while ($v >= 1024 && $i < 3) { $v /= 1024; $i++; }
    return ($i ? number_format($v, 1) : (string)$b) . ' ' . $u[$i];
}

function page(string $title, string $body, int $status = 200): never
{
    global $P;
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");
    header('Referrer-Policy: no-referrer');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . ' · hop</title>'
        . '<link rel="stylesheet" href="' . $P . '/app.css"><link rel="icon" href="' . $P . '/icons/icon.svg"></head>'
        . '<body><main class="page"><p class="mark"><a href="' . $P . '/">hop</a></p>' . $body . '</main></body></html>';
    exit;
}

/** Create from a request (API or share target). Returns result array or throws UserError. */
function create(Hop $hop, array $cfg): array
{
    if (!$hop->keyOk()) throw new UserError('Wrong or missing key', 403);
    if (!empty($_FILES['file']) || !empty($_FILES['files'])) {
        $f = $_FILES['file'] ?? $_FILES['files'];
        if (is_array($f['name'])) {               // share target sends files[]; take the first
            $f = array_map(fn($v) => $v[0], $f);
        }
        if (($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
            throw new UserError('File too large', 413);
        }
        if (($f['error'] ?? 0) !== UPLOAD_ERR_NO_FILE) {
            $r = $hop->addFile($f, (string)($_POST['pass'] ?? ''));
            return $r + ['kind' => 'file', 'url' => base($cfg) . '/' . $r['code']];
        }
    }
    if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') && empty($_POST) && empty($_FILES)
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        throw new UserError('File too large', 413);  // post_max_size exceeded: PHP drops everything
    }
    $in = $_POST;
    if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
    }
    // shared text often carries the URL inside "text"
    $cand = (string)($in['url'] ?? '');
    if ($cand === '' && preg_match('~https?://\S+~i', (string)($in['text'] ?? ''), $m)) $cand = $m[0];
    $url = $hop->validUrl($cand);
    if (!$url) throw new UserError('Not a valid http(s) link', 400);
    if ($err = $hop->canCreate()) throw new UserError($err, 429);
    $r = $hop->addLink($url, (int)($in['ttl'] ?? 0));
    return $r + ['kind' => 'link', 'url' => base($cfg) . '/' . $r['code']];
}

function sendFile(Hop $hop, array $cfg, array $it): never
{
    $safe = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf', 'text/plain'];
    $type = in_array($it['mime'], $safe, true) ? $it['mime'] : 'application/octet-stream';
    $name = $it['name'];
    $ascii = preg_replace('/[^\x20-\x7e]|[\\\\"%;]/', '_', $name);
    header('Content-Type: ' . $type);
    header("Content-Disposition: attachment; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'");
    header('Cache-Control: private, no-store');
    header('Content-Length: ' . $it['size']);
    $p = $hop->filePath($it);
    if ($cfg['sendfile']) {
        header('X-Sendfile: ' . $p);
    } else {
        readfile($p);
    }
    exit;
}

try {
    // ---------- API / share ----------
    if ($method === 'POST' && ($path === '/api/link' || $path === '/api/file')) {
        json(create($hop, $cfg));
    }
    if ($method === 'POST' && $path === '/share') {
        try {
            $r = create($hop, $cfg);
            $q = 'r=' . rawurlencode(json_encode($r));
        } catch (UserError $e) {
            $q = 'e=' . rawurlencode($e->getMessage());
        }
        header('Location: ' . $P . '/#' . $q, true, 303);
        exit;
    }
    if ($method === 'GET' && $path === '/api/config') {
        json([
            'needKey' => $cfg['upload_key'] !== '',
            'linkTtls' => $cfg['link_ttls'],
            'linkTtlDefault' => $cfg['link_ttl_default'],
            'fileMax' => $cfg['file_max'],
            'fileTtls' => $cfg['file_ttls'],
        ]);
    }
    if ($method === 'POST' && $path === '/api/key') {   // lets the PWA check the key and set the cookie
        if (!$hop->keyOk()) { $hop->miss(); json(['ok' => false], 403); }
        $key = (string)($_SERVER['HTTP_X_HOP_KEY'] ?? '');
        if ($key !== '') {   // the Android share target can't send headers, so it rides on this cookie
            setcookie('hop_key', $key, ['expires' => time() + 365 * 86400, 'path' => $P . '/',
                'secure' => base($cfg)[4] === 's', 'httponly' => true, 'samesite' => 'Lax']);
        }
        json(['ok' => true]);
    }

    // ---------- service worker, versioned by the shell files ----------
    if ($path === '/sw.js') {
        $files = ['app.html', 'app.css', 'app.js', 'qrcode.min.js', 'manifest.webmanifest', 'sw.src.js', 'icons/icon.svg'];
        $sig = '';
        foreach ($files as $f) $sig .= $f . @filemtime(__DIR__ . '/' . $f) . @filesize(__DIR__ . '/' . $f);
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        echo str_replace('__VERSION__', substr(hash('sha256', $sig), 0, 12), file_get_contents(__DIR__ . '/sw.src.js'));
        exit;
    }

    // ---------- app shell ----------
    if ($path === '/' || $path === '/index.html') {
        header('Content-Type: text/html; charset=utf-8');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; frame-ancestors 'none'");
        readfile(__DIR__ . '/app.html');
        exit;
    }

    // ---------- short codes ----------
    if (preg_match('~^/([^/]+)(/dl)?/?$~', $path, $m)) {
        if ($hop->blocked()) page('Slow down', '<p class="gone">Too many tries</p><p>This device looked up too many unknown codes. Wait an hour, then try again.</p>', 429);
        $code = Hop::normCode($m[1]);
        $it = $code ? $hop->get($code) : null;
        if (!$it) {
            $hop->miss();
            page('Not found', '<p class="gone">Nothing here</p><p>This code has expired, or it never existed. Check the code, or ask for a new one.</p>', 404);
        }
        if ($it['kind'] === 'link') {
            header('Cache-Control: no-store');
            header('Referrer-Policy: no-referrer');
            header('Location: ' . $it['target'], true, 302);
            exit;
        }
        $isDl = !empty($m[2]);
        if ($isDl) {
            if ($it['pass']) {
                if ($method !== 'POST' || !password_verify((string)($_POST['pass'] ?? ''), $it['pass'])) {
                    $isDl = false;
                    $bad = $method === 'POST';
                    if ($bad) $hop->miss();   // wrong passwords count toward the brute-force block
                }
            }
            if ($isDl) sendFile($hop, $cfg, $it);
        }
        $left = $it['expires'] - time();
        $leftTxt = $left > 86400 ? round($left / 86400) . ' days' : ($left > 3600 ? round($left / 3600) . ' h' : max(1, intdiv($left, 60)) . ' min');
        $body = '<section class="ticket"><div class="ticket-top"><h1 class="fname">' . h($it['name']) . '</h1></div>'
            . '<div class="ticket-stub"><p class="facts">' . h(human((int)$it['size'])) . '</p>'
            . '<p class="void">Void in ' . h($leftTxt) . '</p></div></section>';
        if ($it['pass']) {
            $body .= (!empty($bad) ? '<p class="err">That password is wrong. Try again.</p>' : '')
                . '<form method="post" action="' . $P . '/' . h($code) . '/dl" class="dl">'
                . '<label class="field"><span>Password</span><input type="password" name="pass" required autofocus></label>'
                . '<button class="press">Download file</button></form>';
        } else {
            $body .= '<a class="press" href="' . $P . '/' . h($code) . '/dl">Download file</a>';
        }
        page($it['name'], $body, !empty($bad) ? 403 : 200);
    }

    page('Not found', '<p class="gone">Nothing here</p>', 404);
} catch (UserError $e) {
    $code = $e->getCode() ?: 400;
    if (str_starts_with($path, '/api/')) json(['error' => $e->getMessage()], $code);
    page('Error', '<p class="gone">' . h($e->getMessage()) . '</p>', $code);
} catch (Throwable $e) {
    error_log('hop: ' . $e);
    if (str_starts_with($path, '/api/')) json(['error' => 'Server error'], 500);
    page('Error', '<p class="gone">Server error</p><p>Something broke on the server. Try again in a minute.</p>', 500);
}
