<?php

declare(strict_types=1);

use DDD\Tests\Agents\Support\PackageTestEnvironment;

/**
 * The database settings of the package test kernel (application tier). The scope `DEFAULT` takes the driver of the
 * throwaway database the run selects (`DDD_AGENTS_TEST_DRIVER`, {@see PackageTestEnvironment::getDatabaseTestDriver()});
 * a run without a database keeps `pdo_mysql` and opens no connection. Where the server runs and its credentials are
 * environment values ({@see PackageTestEnvironment::DEFAULT_VALUES}).
 */
$databaseTestDriver = PackageTestEnvironment::getDatabaseTestDriver() ?? PackageTestEnvironment::DRIVER_MARIADB;

return [
    // the package's tables carry no prefix
    'tablePrefix' => '',
    'scopes' => [
        'DEFAULT' => [
            'driver' => $databaseTestDriver,
            // a MariaDB-only setting: the framework refuses a PostgreSQL connection that carries it
            'charset' => $databaseTestDriver === PackageTestEnvironment::DRIVER_MARIADB ? 'utf8mb4' : null,
            'doctrineProxyGenerationMode' => 'AUTOGENERATE_EVAL',
        ],
    ],
];
