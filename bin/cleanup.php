<?php
// Remove expired links and files, orphan files, and old rate-limit rows.
// cron: */10 * * * * www-data php /var/www/short/bin/cleanup.php
declare(strict_types=1);
require __DIR__ . '/../src/Hop.php';
$hop = new Hop(require __DIR__ . '/../config.php');
$r = $hop->cleanup();
if ($r['rows'] || $r['orphans']) {
    fwrite(STDOUT, sprintf("hop cleanup: %d expired (%d files), %d orphans\n", $r['rows'], $r['files'], $r['orphans']));
}
