<?php

declare(strict_types=1);

/**
 * The database settings of the reference application. Where the server runs and its credentials are environment
 * values (`PLATFORM_DB_DEFAULT_*`, `.env.dist`).
 */
return [
    'scopes' => [
        'DEFAULT' => ['driver' => 'pdo_mysql', 'charset' => 'utf8mb4'],
    ],
];
