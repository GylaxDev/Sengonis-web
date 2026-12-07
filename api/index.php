<?php

/*
 * Vercel serverless entry point.
 *
 * Vercel mounts the deployment read-only. Laravel needs writable paths, so
 * its temporary files go to /tmp and each instance gets a copy of the seeded
 * SQLite database.
 */

$temp = rtrim(sys_get_temp_dir(), '/\\');

foreach (['views', 'sessions', 'cache'] as $directory) {
    $path = $temp . DIRECTORY_SEPARATOR . $directory;

    if (! is_dir($path)) {
        @mkdir($path, 0755, true);
    }
}

$database = $temp . DIRECTORY_SEPARATOR . 'database.sqlite';
$seed = __DIR__ . '/../database/database.sqlite';

if (! is_file($database) && is_file($seed)) {
    @copy($seed, $database);
}

require __DIR__ . '/../public/index.php';
