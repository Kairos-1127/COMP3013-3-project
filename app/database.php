<?php
declare(strict_types=1);

final class Database
{
    public readonly PDO $pdo;
    public float $queryMs = 0;

    public function __construct()
    {
        $user = getenv('GPU_DB_USER');
        $password = getenv('GPU_DB_PASSWORD');
        if (!$user || $password === false || $password === '') {
            throw new RuntimeException('Set GPU_DB_USER and GPU_DB_PASSWORD before starting the web app.');
        }
        $dsn = getenv('GPU_DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=campus_gpu;charset=utf8mb4';
        $this->pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public function query(string $sql, array $parameters = []): PDOStatement
    {
        $start = hrtime(true);
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);
            return $statement;
        } finally {
            $this->queryMs += (hrtime(true) - $start) / 1_000_000;
        }
    }
}
