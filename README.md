# hop

Short links and quick file drops, with a QR code. PHP 8.1 + SQLite, installable PWA
with an Android share target.

- `POST /api/link` `{url, ttl}` → `{code, url, expires}`; `GET /{code}` redirects.
- `POST /api/file` (multipart `file`, optional `pass`) → `{code, url, expires}`;
  `GET /{code}` shows a download page, `/{code}/dl` sends the file under its real name.
- `POST /share` is the PWA share target; it redirects back to the app with the result.

Files live in `data/files/` under random names, are never listed, and expire sooner the
bigger they are (see `file_ttls` in `config.php`).

## Abuse limits
Optional upload key (`upload_key`; sent as `X-Hop-Key`, or the cookie the app sets),
per-IP creates/hour and bytes/day, a total cache quota, URL checks (http/https only, no
private hosts), and an IP block after too many unknown codes (brute force).

## Setup
1. `config.local.php` returning overrides, e.g. `['upload_key' => '…', 'base_url' => 'https://…']`.
2. `data/` writable by the PHP user (www-data).
3. lighttpd: see `lighttpd.conf`.
4. cron: `*/10 * * * * www-data php /var/www/short/bin/cleanup.php`
