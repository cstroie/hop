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

## Install

See [INSTALL.md](INSTALL.md). In short: clone into `/var/www/hop`, make `data/`
writable by the web server, set an upload key in `config.local.php`, enable
`lighttpd.conf`, add `hop.cron`, and serve it over HTTPS so the app can be
installed. Short URLs look like `https://example.org/hop/k3m9`.

## Layout

| Path | What it is |
| --- | --- |
| `public/` | web root: `index.php` (all routes), the app page, styles, script, fonts, icons |
| `public/sw.src.js` | service worker template; `index.php` serves it as `sw.js` with a version |
| `src/Hop.php` | storage, codes, limits and cleanup |
| `config.php` | defaults; override in `config.local.php` |
| `bin/cleanup.php` | expiry job, run from `hop.cron` |
| `data/` | SQLite database and uploaded files (created on first use) |

## License

MIT
