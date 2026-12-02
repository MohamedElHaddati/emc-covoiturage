<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/vendor/autoload.php';

function mysqlTestConnection(): \Doctrine\DBAL\Connection
{
    $password = getenv('MYSQL_PASSWORD');
    $connection = \Doctrine\DBAL\DriverManager::getConnection([
        'driver' => 'pdo_mysql',
        'host' => getenv('EMC_TEST_DB_HOST') ?: 'db',
        'dbname' => 'covoiturage_test',
        'user' => 'emc',
        'password' => $password === false ? '' : $password,
        'charset' => 'utf8mb4',
    ]);
    $version = (string) $connection->fetchOne('SELECT VERSION()');
    if (!str_starts_with($version, '8.') || stripos($version, 'mariadb') !== false) {
        throw new RuntimeException('Les tests exigent un serveur MySQL 8. Version détectée : '.$version);
    }

    return $connection;
}
