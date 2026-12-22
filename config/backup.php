<?php

return [
    // Full path to mysqldump (or mariadb-dump) when it is not on the PATH.
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

    // Number of daily backups to keep in storage/app/backups.
    'keep' => (int) env('BACKUP_KEEP', 14),
];
