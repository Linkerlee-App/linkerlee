<?php

use Pdo\Mysql;

/**
 * The Laravel 13 skeleton filters the MySQL PDO options with a strict null
 * check, which lets an empty `MYSQL_ATTR_SSL_CA=` line through as an empty CA
 * path, and MySQL then refuses the connection. Laravel 12's bare array_filter
 * dropped it. These pin the behaviour that keeps such an .env working.
 */

/**
 * Loads config/database.php the way the framework does, with the given
 * environment values set, and returns the MySQL connection's PDO options.
 *
 * @param  array<string, string>  $environment
 * @return array<int, mixed>
 */
function mysqlOptionsWith(array $environment): array
{
    foreach ($environment as $key => $value) {
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    try {
        return (require __DIR__.'/../../config/database.php')['connections']['mysql']['options'];
    } finally {
        foreach (array_keys($environment) as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
        }
    }
}

beforeEach(function () {
    if (! extension_loaded('pdo_mysql')) {
        $this->markTestSkipped('pdo_mysql is not loaded.');
    }
});

test('a blank mysql ssl value in the environment is not passed to pdo', function () {
    expect(mysqlOptionsWith(['MYSQL_ATTR_SSL_CA' => '']))->toBe([]);
});

test('a configured mysql ssl ca is passed to pdo', function () {
    expect(mysqlOptionsWith(['MYSQL_ATTR_SSL_CA' => '/etc/ssl/ca.pem']))
        ->toBe([Mysql::ATTR_SSL_CA => '/etc/ssl/ca.pem']);
});

test('turning server certificate verification off still reaches pdo', function () {
    expect(mysqlOptionsWith(['MYSQL_ATTR_SSL_VERIFY_SERVER_CERT' => 'false']))
        ->toBe([Mysql::ATTR_SSL_VERIFY_SERVER_CERT => false]);
});
