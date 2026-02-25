<?php

declare(strict_types=1);

final class Database
{
    private static ?PDO $connection = null;

    public static function getConnection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $host = self::env('DB_HOST', '127.0.0.1');
        $port = self::env('DB_PORT', '3306');
        $name = self::env('DB_NAME', 'darcan_recruitment');
        $user = self::env('DB_USER', 'root');
        $password = self::env('DB_PASS', '');
        $charset = self::env('DB_CHARSET', 'utf8mb4');

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            self::$connection = new PDO($dsn, $user, $password, $options);
        } catch (PDOException $exception) {
            if ((int) $exception->getCode() !== 1049) {
                throw $exception;
            }

            $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', $host, $port, $charset);
            $serverConnection = new PDO($serverDsn, $user, $password, $options);
            $serverConnection->exec(
                'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $name) . '` CHARACTER SET ' . $charset
            );

            self::$connection = new PDO($dsn, $user, $password, $options);
        }

        return self::$connection;
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }

        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }

        return $default;
    }
}
