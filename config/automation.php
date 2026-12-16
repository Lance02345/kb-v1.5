<?php

return [
    // Comma-separated. Leave empty to email every superadmin.
    'summary_email' => env('ADMIN_SUMMARY_EMAIL'),

    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
    'backup_path' => storage_path('app/backups'),
    'backup_keep' => (int) env('BACKUP_KEEP', 14),

    // New cars outside this range (Ksh) wait for an admin.
    'review_min_price' => (int) env('REVIEW_MIN_PRICE', 30000),
    'review_max_price' => (int) env('REVIEW_MAX_PRICE', 200000000),
];
