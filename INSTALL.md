# Installing hop

hop needs PHP 8.1+ with `pdo_sqlite` and `fileinfo`, and a web server that runs
PHP. These steps use lighttpd with php-fpm and serve hop under `/hop/`.

## 1. Get the code

```sh
git clone https://github.com/cstroie/hop /var/www/hop
cd /var/www/hop
sudo install -d -o www-data -g www-data -m 770 data
```

`data/` holds the database and the uploaded files. It sits outside the web root.

## 2. Configure

Create `config.local.php` (not tracked by git) with your overrides:

```php
<?php return [
    'upload_key'      => 'a-long-random-secret',   // '' leaves creating open
    'trusted_proxies' => ['127.0.0.1', '::1'],     // add your reverse proxy
    // 'base_path' => '/hop',                      // '' to serve from the site root
    // 'base_url'  => 'https://example.org',       // only if the request host is wrong
];
```

```sh
sudo chgrp www-data config.local.php && chmod 640 config.local.php
```

All other settings (code lengths, expiry times, rate limits, quota) and their
defaults are in `config.php`.

## 3. Web server

```sh
sudo cp lighttpd.conf /etc/lighttpd/conf-enabled/60-hop.conf
sudo lighttpd -tt -f /etc/lighttpd/lighttpd.conf
sudo systemctl reload lighttpd
```

`public/.user.ini` raises the PHP upload limits for hop only (500 MB). If you
raise `file_max`, raise those and `server.max-request-size` too.

Other servers: point `/hop/` at `public/`, send every path that is not a real
file to `public/index.php`, and keep `data/` unreachable. Without X-Sendfile
support, set `'sendfile' => false`.

## 4. Cleanup job

```sh
sudo cp hop.cron /etc/cron.d/hop
```

It runs `bin/cleanup.php` every 10 minutes to delete expired links and files.

## 5. HTTPS

Browsers install the app, and so offer the Android share menu, only over HTTPS.
Put hop behind a TLS proxy and list the proxy in `trusted_proxies`, so rate
limits see the real client IP. Raise the proxy's request size limit to match the
largest upload.

## Check

```sh
curl -d '' -H 'X-Hop-Key: <key>' https://example.org/hop/api/key        # {"ok":true}
curl -H 'X-Hop-Key: <key>' -H 'Content-Type: application/json' \
     -d '{"url":"https://example.com"}' https://example.org/hop/api/link
```

## Updating

```sh
cd /var/www/hop && git pull
```

Installed apps notice the new version and offer a Reload.
