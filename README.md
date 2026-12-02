# hop

Short links and quick file drops, each with a QR code. Share a link or a file to
hop from your phone, and get back a short code that is easy to type or scan on
another device. Nothing is listed and everything expires.

A small PHP 8.1 + SQLite app with an installable PWA front end. No accounts, no
build step, no dependencies besides `pdo_sqlite` and `fileinfo`.

## Features

- **Short links.** A 4-character code (configurable, 3–8) redirects to the URL.
  You choose how long it lives: 1 hour, 1 day, 7 days or 30 days.
- **File drop.** Upload, drag and drop, or share a file from Android. You get a
  6-character code that opens a small download page, and the file downloads
  under its original name.
- **Expiry by size.** Small files are kept longer than big ones: up to 1 MB for
  7 days, 10 MB for 2 days, 100 MB for 12 hours, 500 MB for 2 hours.
- **Optional password** per file.
- **QR code** for every result, with Copy and Share buttons.
- **Android share target.** Install the PWA and hop appears in the share menu,
  for both links and files.
- **Install offer and updates.** Where the browser allows it, the app offers to
  install itself (needed for the share menu). A new version is fetched in the
  background, and the app shows a Reload bar when it is ready.
- Codes use an alphabet without look-alike characters (`0/o`, `1/l/i`) and
  ignore case.

## Abuse protection

There are no accounts, so hop relies on limits:

- **Upload key.** An optional shared secret is required to create anything. The
  app asks for it once and keeps it on the device. Downloads stay open.
- **Per-IP rate limits** on new items per hour and bytes uploaded per day.
- **A total quota** for all cached files together.
- **Brute-force block.** Too many unknown codes or wrong passwords from one IP
  block that IP for a while.
- **Link checks.** Only `http(s)` links are accepted, and private or local
  addresses are refused.
- **Safe file serving.** Files are stored outside the web root under random
  names, never executed, and always sent as downloads with `nosniff`.

## API

| Request | Result |
| --- | --- |
| `POST /api/link` JSON `{url, ttl}` | `{code, url, expires}` |
| `POST /api/file` multipart `file`, optional `pass` | `{code, url, expires}` |
| `GET /{code}` | redirect (link) or download page (file) |
| `GET /{code}/dl` (`POST` with `pass` when set) | the file |
| `POST /share` | PWA share target; redirects back to the app with the result |

Send the key in the `X-Hop-Key` header.

```sh
curl -H 'X-Hop-Key: …' -H 'Content-Type: application/json' \
     -d '{"url":"https://example.com"}' https://example.org/hop/api/link
curl -H 'X-Hop-Key: …' -F file=@report.pdf https://example.org/hop/api/file
```

## Install (lighttpd + php-fpm)

hop runs under a path prefix, `/hop/` by default (`base_path` in `config.php`;
set it to `''` to serve from the site root). Short URLs look like `https://example.org/hop/k3m9`.

```sh
git clone https://github.com/cstroie/hop /var/www/hop
cd /var/www/hop
sudo install -d -o www-data -g www-data -m 770 data
cat > config.local.php <<'PHP'
<?php return [
    'upload_key' => 'a-long-random-secret',
    // add your reverse proxy here so the client IP comes from X-Forwarded-For
    'trusted_proxies' => ['127.0.0.1', '::1'],
];
PHP
sudo cp lighttpd.conf /etc/lighttpd/conf-enabled/60-hop.conf   
sudo cp hop.cron /etc/cron.d/hop
sudo systemctl reload lighttpd
```

`public/.user.ini` raises the PHP upload limits for this site only. Every other
setting (code lengths, expiry times, limits, quota) is in `config.php`. Override
it in `config.local.php`, which is not tracked by git.

For other servers: send every path that is not a real file to
`public/index.php`, keep `data/` out of the web root, and set `sendfile` to
`false` if the server has no X-Sendfile support.

## License

MIT
