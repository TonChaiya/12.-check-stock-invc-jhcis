<?php

declare(strict_types=1);

final class Database
{
    private array $config;
    private ?PDO $pdo = null;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function connect(bool $withDatabase = true): PDO
    {
        if ($withDatabase && $this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;%scharset=utf8mb4',
            $this->config['db_host'],
            $this->config['db_port'],
            $withDatabase ? 'dbname=' . $this->config['db_name'] . ';' : ''
        );
        $pdo = new PDO($dsn, $this->config['db_user'], $this->config['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

        if ($withDatabase) {
            $this->pdo = $pdo;
        }

        return $pdo;
    }

    public function ensureSchema(): PDO
    {
        $server = $this->connect(false);
        $dbName = str_replace('`', '``', $this->config['db_name']);
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo = $this->connect(true);
        $schema = file_get_contents(__DIR__ . '/../database/schema.sql');
        foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', (string) $schema))) as $statement) {
            $pdo->exec($statement);
        }

        return $pdo;
    }
}
