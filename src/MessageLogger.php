<?php

/**
 * Optional MySQL message / probe logger for the notifier socket.
 */
class MessageLogger
{
    private ?PDO $pdo = null;
    private bool $ignoreErrors;
    private string $table = '';
    private ?string $probeTable = null;
    private bool $ready = false;

    public function __construct(bool $ignoreErrors = true)
    {
        $this->ignoreErrors = $ignoreErrors;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        $logger = new self((bool) ($config['log_ignore_errors'] ?? true));

        if (empty($config['log_enabled'])) {
            return $logger;
        }

        $host = $config['log_host'] ?? null;
        if (!is_array($host)) {
            $logger->fail('log_enabled is true but log_host is missing or invalid');
            return $logger;
        }

        $driver = (string) ($host['driver'] ?? 'mysql');
        if ($driver !== 'mysql') {
            $logger->fail('unsupported log_host.driver "' . $driver . '" (only mysql)');
            return $logger;
        }

        $table = self::ident((string) ($host['table'] ?? ''));
        if ($table === '') {
            $logger->fail('log_host.table is required when log_enabled');
            return $logger;
        }

        $probe = $host['probe_table'] ?? null;
        $probeTable = null;
        if ($probe !== null && $probe !== '') {
            $probeTable = self::ident((string) $probe);
            if ($probeTable === '') {
                $logger->fail('log_host.probe_table is invalid');
                return $logger;
            }
        }

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string) ($host['host'] ?? '127.0.0.1'),
                (int) ($host['port'] ?? 3306),
                (string) ($host['database'] ?? '')
            );
            $pdo = new PDO(
                $dsn,
                (string) ($host['user'] ?? ''),
                (string) ($host['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
            $logger->pdo = $pdo;
            $logger->table = $table;
            $logger->probeTable = $probeTable;
            $logger->ensureTables();
            $logger->ready = true;
        } catch (Throwable $e) {
            $logger->fail($e->getMessage());
        }

        return $logger;
    }

    public function isReady(): bool
    {
        return $this->ready;
    }

    /**
     * @param array{
     *   body: string,
     *   recipients: list<string|int>,
     *   source?: string|null,
     *   groups?: list<string>|null,
     *   silent?: bool
     * } $entry
     */
    public function logMessage(array $entry): void
    {
        if (!$this->ready || $this->pdo === null) {
            return;
        }

        try {
            $sql = sprintf(
                'INSERT INTO `%s` (`source`, `body`, `recipients`, `groups`, `silent`) VALUES (?, ?, ?, ?, ?)',
                $this->table
            );
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                $entry['source'] ?? null,
                trim((string) ($entry['body'] ?? '')),
                json_encode(array_values($entry['recipients'] ?? []), JSON_UNESCAPED_UNICODE),
                isset($entry['groups']) ? json_encode(array_values($entry['groups']), JSON_UNESCAPED_UNICODE) : null,
                !empty($entry['silent']) ? 1 : 0,
            ]);
        } catch (Throwable $e) {
            $this->fail($e->getMessage());
        }
    }

    public function logProbe(string $sourceIp): void
    {
        if (!$this->ready || $this->pdo === null || $this->probeTable === null) {
            return;
        }

        try {
            $sql = sprintf(
                'INSERT INTO `%s` (`source_ip`, `req_count`, `last_probe_dttm`)
                 VALUES (?, 1, NOW())
                 ON DUPLICATE KEY UPDATE `req_count` = `req_count` + 1, `last_probe_dttm` = NOW()',
                $this->probeTable
            );
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$sourceIp]);
        } catch (Throwable $e) {
            $this->fail($e->getMessage());
        }
    }

    private function ensureTables(): void
    {
        if ($this->pdo === null) {
            return;
        }

        $this->pdo->exec(sprintf(
            'CREATE TABLE IF NOT EXISTS `%s` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `source` VARCHAR(255) NULL,
                `body` MEDIUMTEXT NOT NULL,
                `recipients` JSON NOT NULL,
                `groups` JSON NULL,
                `silent` TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            $this->table
        ));

        if ($this->probeTable !== null) {
            $this->pdo->exec(sprintf(
                'CREATE TABLE IF NOT EXISTS `%s` (
                    `source_ip` VARCHAR(64) NOT NULL,
                    `req_count` INT UNSIGNED NOT NULL DEFAULT 1,
                    `last_probe_dttm` DATETIME NOT NULL,
                    PRIMARY KEY (`source_ip`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
                $this->probeTable
            ));
        }
    }

    private function fail(string $message): void
    {
        $this->ready = false;
        $this->pdo = null;
        if ($this->ignoreErrors) {
            echo 'MessageLogger: ' . $message . "\n";
            return;
        }
        throw new RuntimeException('MessageLogger: ' . $message);
    }

    private static function ident(string $name): string
    {
        $name = trim($name);
        if ($name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            return '';
        }
        return $name;
    }
}
