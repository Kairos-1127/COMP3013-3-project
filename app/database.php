<?php
declare(strict_types=1);

final class Database
{
    public readonly PDO $pdo;
    public float $queryMs = 0;

    public function __construct(string $role = 'guest')
    {
        $configFile = getenv('G8_CONFIG') ?: __DIR__ . '/../local.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Run the Campus GPU launcher or php setup.php to configure this installation.');
        }
        $config = require $configFile;
        if (!isset($config['accounts'][$role])) {
            throw new RuntimeException('Unknown database role.');
        }
        [$user, $password] = $config['accounts'][$role];

        if (!$user || !$password) {
            throw new RuntimeException('The Campus GPU application account is missing its credentials.');
        }
        $dsn = $config['dsn'];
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
