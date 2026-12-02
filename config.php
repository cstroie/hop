<?php
// hop configuration. Copy to config.local.php to override without touching git.
$cfg = [
    'base_url'      => '',          // e.g. https://hop.example.org (no trailing slash); '' = derive from request
    'base_path'     => '/hop',      // URL prefix the app lives under ('' = site root)
    'sendfile'      => true,        // lighttpd X-Sendfile; false = PHP streams the file
    'upload_key'    => '',          // shared secret for creating; '' = open (limits still apply)
    'trusted_proxies' => ['127.0.0.1', '::1'],

    'link_code_len' => 4,           // 3..8
    'file_code_len' => 6,           // 3..8
    'link_ttls'     => [3600, 86400, 7 * 86400, 30 * 86400],
    'link_ttl_default' => 86400,

    // file TTL by size: [max bytes => seconds], ascending
    'file_ttls' => [
        1 << 20         => 7 * 86400,
        10 << 20        => 2 * 86400,
        100 << 20       => 12 * 3600,
        500 << 20       => 2 * 3600,
    ],
    'file_max'      => 500 << 20,
    'quota_total'   => 5 << 30,     // all cached files together

    'rate_creates_hour' => 60,      // per IP
    'rate_bytes_day'    => 2 << 30, // per IP
    'miss_limit'        => 20,      // unknown codes per window
    'miss_window'       => 600,
    'miss_block'        => 3600,

    'block_private_targets' => true,
    'url_max'       => 4096,

    'data_dir'      => __DIR__ . '/data',
];
if (is_file(__DIR__ . '/config.local.php')) {
    $cfg = array_replace($cfg, require __DIR__ . '/config.local.php');
}
return $cfg;
