<?php
declare(strict_types=1);

/** Storage, tokens, guard: the whole backend in one small class. */
final class Hop
{
    public const ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    public PDO $db;
    public array $cfg;
    public string $ip;

    public function __construct(array $cfg)
    {
        $this->cfg = $cfg;
        $dir = $cfg['data_dir'];
        if (!is_dir("$dir/files")) mkdir("$dir/files", 0770, true);
        $this->db = new PDO("sqlite:$dir/hop.sqlite", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
        $this->db->exec('CREATE TABLE IF NOT EXISTS items(
            code TEXT PRIMARY KEY, kind TEXT NOT NULL, target TEXT NOT NULL,
            name TEXT, size INTEGER DEFAULT 0, mime TEXT, pass TEXT,
            created INTEGER NOT NULL, expires INTEGER NOT NULL, ip TEXT);
          CREATE INDEX IF NOT EXISTS items_exp ON items(expires);
          CREATE TABLE IF NOT EXISTS hits(ip TEXT, what TEXT, ts INTEGER, amount INTEGER);
          CREATE INDEX IF NOT EXISTS hits_ip ON hits(ip, what, ts);
          CREATE TABLE IF NOT EXISTS blocks(ip TEXT PRIMARY KEY, until INTEGER);');
        $this->ip = $this->clientIp();
    }

    private function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (in_array($ip, $this->cfg['trusted_proxies'], true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
            $cand = end($parts);
            if (filter_var($cand, FILTER_VALIDATE_IP)) $ip = $cand;
        }
        return $ip;
    }

    // ---------- guard ----------

    public function keyOk(): bool
    {
        $key = (string)$this->cfg['upload_key'];
        if ($key === '') return true;
        $given = $_SERVER['HTTP_X_HOP_KEY'] ?? $_POST['key'] ?? $_COOKIE['hop_key'] ?? '';
        return is_string($given) && hash_equals($key, $given);
    }

    private function sum(string $what, int $since): int
    {
        $st = $this->db->prepare('SELECT COALESCE(SUM(amount),0) FROM hits WHERE ip=? AND what=? AND ts>?');
        $st->execute([$this->ip, $what, $since]);
        return (int)$st->fetchColumn();
    }

    public function hit(string $what, int $amount = 1): void
    {
        $this->db->prepare('INSERT INTO hits VALUES(?,?,?,?)')->execute([$this->ip, $what, time(), $amount]);
    }

    /** Returns an error message, or null when the create is allowed. */
    public function canCreate(int $bytes = 0): ?string
    {
        $now = time();
        if ($this->sum('create', $now - 3600) >= $this->cfg['rate_creates_hour']) return 'Too many items this hour';
        if ($bytes > 0) {
            if ($this->sum('bytes', $now - 86400) + $bytes > $this->cfg['rate_bytes_day']) return 'Daily upload volume reached';
            $total = (int)$this->db->query("SELECT COALESCE(SUM(size),0) FROM items WHERE kind='file'")->fetchColumn();
            if ($total + $bytes > $this->cfg['quota_total']) return 'Storage is full, try later';
        }
        return null;
    }

    public function blocked(): bool
    {
        $st = $this->db->prepare('SELECT until FROM blocks WHERE ip=?');
        $st->execute([$this->ip]);
        return (int)$st->fetchColumn() > time();
    }

    public function miss(): void
    {
        $this->hit('miss');
        if ($this->sum('miss', time() - $this->cfg['miss_window']) >= $this->cfg['miss_limit']) {
            $this->db->prepare('INSERT OR REPLACE INTO blocks VALUES(?,?)')
                ->execute([$this->ip, time() + $this->cfg['miss_block']]);
        }
    }

    // ---------- tokens ----------

    private function newCode(int $len): string
    {
        $len = max(3, min(8, $len));
        $n = strlen(self::ALPHABET) - 1;
        for ($try = 0; ; $try++) {
            if ($try && $try % 5 === 0 && $len < 8) $len++;
            $c = '';
            for ($i = 0; $i < $len; $i++) $c .= self::ALPHABET[random_int(0, $n)];
            $st = $this->db->prepare('SELECT 1 FROM items WHERE code=?');
            $st->execute([$c]);
            if (!$st->fetchColumn()) return $c;
            if ($try > 40) throw new RuntimeException('code space exhausted');
        }
    }

    public static function normCode(string $c): ?string
    {
        $c = strtolower($c);
        return preg_match('/^[' . self::ALPHABET . ']{3,8}$/', $c) ? $c : null;
    }

    // ---------- items ----------

    public function get(string $code): ?array
    {
        $st = $this->db->prepare('SELECT * FROM items WHERE code=? AND expires>?');
        $st->execute([$code, time()]);
        return $st->fetch() ?: null;
    }

    public function validUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > $this->cfg['url_max']) return null;
        $p = parse_url($url);
        if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) return null;
        if (!filter_var($url, FILTER_VALIDATE_URL)) return null;
        if ($this->cfg['block_private_targets']) {
            $host = trim($p['host'], '[]');
            if (strtolower($host) === 'localhost') return null;
            if (filter_var($host, FILTER_VALIDATE_IP)
                && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        }
        return $url;
    }

    public function addLink(string $url, int $ttl): array
    {
        $ttls = $this->cfg['link_ttls'];
        if (!in_array($ttl, $ttls, true)) $ttl = $this->cfg['link_ttl_default'];
        $code = $this->newCode($this->cfg['link_code_len']);
        $exp = time() + $ttl;
        $this->db->prepare("INSERT INTO items(code,kind,target,created,expires,ip) VALUES(?,'link',?,?,?,?)")
            ->execute([$code, $url, time(), $exp, $this->ip]);
        $this->hit('create');
        return ['code' => $code, 'expires' => $exp];
    }

    public function fileTtl(int $size): int
    {
        foreach ($this->cfg['file_ttls'] as $max => $ttl) if ($size <= $max) return $ttl;
        return (int)end($this->cfg['file_ttls']);
    }

    public static function cleanName(string $n): string
    {
        $n = basename(str_replace('\\', '/', $n));
        $n = preg_replace('/[\x00-\x1f\x7f"]/u', '', $n) ?? '';
        $n = trim($n, " .");
        if ($n === '') $n = 'file';
        return mb_substr($n, 0, 200);
    }

    /** @param array $f one entry of $_FILES */
    public function addFile(array $f, string $pass = ''): array
    {
        if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            throw new UserError('Upload failed', 400);
        }
        $size = (int)filesize($f['tmp_name']);
        if ($size <= 0) throw new UserError('Empty file', 400);
        if ($size > $this->cfg['file_max']) throw new UserError('File too large', 413);
        if ($err = $this->canCreate($size)) throw new UserError($err, 429);

        $id = bin2hex(random_bytes(16));
        $dest = $this->cfg['data_dir'] . "/files/$id";
        if (!move_uploaded_file($f['tmp_name'], $dest)) throw new UserError('Could not store file', 500);
        chmod($dest, 0640);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($dest) ?: 'application/octet-stream';

        $code = $this->newCode($this->cfg['file_code_len']);
        $exp = time() + $this->fileTtl($size);
        $this->db->prepare("INSERT INTO items(code,kind,target,name,size,mime,pass,created,expires,ip)
            VALUES(?,'file',?,?,?,?,?,?,?,?)")
            ->execute([$code, $id, self::cleanName((string)$f['name']), $size, $mime,
                $pass !== '' ? password_hash($pass, PASSWORD_DEFAULT) : null, time(), $exp, $this->ip]);
        $this->hit('create');
        $this->hit('bytes', $size);
        return ['code' => $code, 'expires' => $exp];
    }

    public function filePath(array $item): string
    {
        return $this->cfg['data_dir'] . '/files/' . $item['target'];
    }

    public function cleanup(): array
    {
        $now = time();
        $gone = 0;
        foreach ($this->db->query("SELECT code,target FROM items WHERE kind='file' AND expires<=$now") as $r) {
            @unlink($this->cfg['data_dir'] . '/files/' . $r['target']);
            $gone++;
        }
        $rows = $this->db->exec("DELETE FROM items WHERE expires<=$now");
        // orphans: files with no row (older than an hour, so in-flight uploads are safe)
        $known = array_flip($this->db->query("SELECT target FROM items WHERE kind='file'")->fetchAll(PDO::FETCH_COLUMN));
        $orph = 0;
        foreach (glob($this->cfg['data_dir'] . '/files/*') ?: [] as $p) {
            if (!isset($known[basename($p)]) && filemtime($p) < $now - 3600) { unlink($p); $orph++; }
        }
        $this->db->exec('DELETE FROM hits WHERE ts<' . ($now - 86400));
        $this->db->exec("DELETE FROM blocks WHERE until<$now");
        return ['rows' => $rows, 'files' => $gone, 'orphans' => $orph];
    }
}

final class UserError extends RuntimeException {}
