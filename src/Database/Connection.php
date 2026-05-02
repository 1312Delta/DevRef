<?php

namespace App\Database;

use PDO;
use PDOStatement;
use RuntimeException;

class Connection
{
    private ?PDO $pdo = null;

    public function __construct(
        private readonly string $databaseUrl
    ) {}

    public function query(string $sql): PDOStatement
    {
        return $this->getPdo()->query($sql);
    }

    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->prepare($sql, $params);
        $statement->execute();

        return $statement->rowCount();
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $statement = $this->prepare($sql, $params);
        $statement->execute();

        return $statement->fetchAll();
    }

    private function prepare(string $sql, array $params): PDOStatement
    {
        $statement = $this->getPdo()->prepare($sql);

        foreach ($params as $name => $value) {
            $parameter = is_string($name) && str_starts_with($name, ':') ? $name : ':' . $name;
            $statement->bindValue($parameter, $value, $this->getParameterType($value));
        }

        return $statement;
    }

    private function getPdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $parts = parse_url($this->databaseUrl);

        if ($parts === false || !isset($parts['scheme'])) {
            throw new RuntimeException('Invalid DATABASE_URL.');
        }

        $scheme = $parts['scheme'];

        if ($scheme === 'mysql') {
            parse_str($parts['query'] ?? '', $query);

            $database = isset($parts['path']) ? ltrim($parts['path'], '/') : '';
            $host = $parts['host'] ?? '127.0.0.1';
            $port = isset($parts['port']) ? ';port=' . $parts['port'] : '';
            $charset = $query['charset'] ?? 'utf8mb4';
            $dsn = sprintf('mysql:host=%s%s;dbname=%s;charset=%s', $host, $port, $database, $charset);

            return $this->pdo = $this->createPdo(
                $dsn,
                rawurldecode($parts['user'] ?? ''),
                rawurldecode($parts['pass'] ?? '')
            );
        }

        if ($scheme === 'sqlite') {
            $path = $parts['path'] ?? '';

            return $this->pdo = $this->createPdo('sqlite:' . $path);
        }

        throw new RuntimeException(sprintf('Unsupported database scheme "%s".', $scheme));
    }

    private function createPdo(string $dsn, ?string $user = null, ?string $password = null): PDO
    {
        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private function getParameterType(mixed $value): int
    {
        return match (true) {
            is_int($value) => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            $value === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }
}
