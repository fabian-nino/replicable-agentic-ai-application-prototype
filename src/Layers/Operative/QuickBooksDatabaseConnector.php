<?php declare(strict_types=1);

namespace App\Layers\Operative;

use PDO;
use PDOException;

final class QuickBooksDatabaseConnector
{
    /**
     * @return PDO
     */
    public static function connect(): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $databaseUrl = $_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: null;

            if (is_string($databaseUrl) && $databaseUrl !== '') {
                if (str_starts_with($databaseUrl, 'sqlite:///')) {
                    $sqlitePath = substr($databaseUrl, strlen('sqlite:///'));
                    return new PDO('sqlite:' . $sqlitePath, null, null, $options);
                }

                if (str_starts_with($databaseUrl, 'mysql://')) {
                    $parts = parse_url($databaseUrl);
                    if ($parts === false) {
                        throw new PDOException('Unable to parse DATABASE_URL.');
                    }

                    $host = (string) ($parts['host'] ?? '127.0.0.1');
                    $port = (int) ($parts['port'] ?? 3306);
                    $databaseName = isset($parts['path']) ? ltrim((string) $parts['path'], '/') : '';
                    $user = (string) ($parts['user'] ?? '');
                    $pass = (string) ($parts['pass'] ?? '');

                    if ($databaseName === '') {
                        throw new PDOException('DATABASE_URL is missing the database name.');
                    }

                    $dsn = "mysql:host=$host;port=$port;dbname=$databaseName;charset=utf8mb4";
                    return new PDO($dsn, $user !== '' ? $user : null, $pass !== '' ? $pass : null, $options);
                }
            }

            $host = (string) ($_ENV['DATABASE_HOST'] ?? $_SERVER['DATABASE_HOST'] ?? getenv('DATABASE_HOST') ?: '127.0.0.1');
            $user = (string) ($_ENV['DATABASE_USERNAME'] ?? $_SERVER['DATABASE_USERNAME'] ?? getenv('DATABASE_USERNAME') ?: '');
            $pass = (string) ($_ENV['DATABASE_PASSWORD'] ?? $_SERVER['DATABASE_PASSWORD'] ?? getenv('DATABASE_PASSWORD') ?: '');
            $db = (string) ($_ENV['DATABASE_NAME'] ?? $_SERVER['DATABASE_NAME'] ?? getenv('DATABASE_NAME') ?: '');

            if ($db === '') {
                throw new PDOException('DATABASE_NAME is not configured.');
            }

            $port = 3306;
            if (str_contains($host, ':')) {
                [$host, $portValue] = explode(':', $host, 2);
                $port = (int) $portValue;
            }

            $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
            return new PDO($dsn, $user !== '' ? $user : null, $pass !== '' ? $pass : null, $options);
        } catch (PDOException $e) {
            throw new \RuntimeException('QuickBooks database connection failed: ' . $e->getMessage(), 0, $e);
        }
    }
}
