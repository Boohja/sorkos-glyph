<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public const LIFETIME = 7 * 24 * 60 * 60;

    private ?string $lockName = null;
    private string $payload = '';
    private int $expiresAt = 0;

    public function __construct(private array $dbConfig)
    {
    }

    public function open(string $path, string $name): bool
    {
        $this->connection();
        return true;
    }

    public function close(): bool
    {
        if ($this->lockName !== null) {
            $statement = $this->connection()->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$this->lockName]);
            $this->lockName = null;
        }
        $this->payload = '';

        return true;
    }

    public function validateId(string $id): bool
    {
        // Serialize requests for an existing ID, including logout and ID rotation.
        $lockName = hash('sha256', 'glyph_sessions:' . ($this->dbConfig['mysql']['database'] ?? '') . ':' . $id);
        $pdo = $this->connection();
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 30)');
        $statement->execute([$lockName]);
        if ((int)$statement->fetchColumn() !== 1) {
            throw new RuntimeException('Could not lock the Glyph session.');
        }
        $this->lockName = $lockName;

        $statement = $pdo->prepare('SELECT payload FROM glyph_sessions WHERE session_id = ? AND expires_at > ?');
        $statement->execute([$id, time()]);
        $payload = $statement->fetchColumn();
        if ($payload === false) {
            $this->close();
            return false;
        }

        $this->payload = $payload;
        return true;
    }

    public function read(string $id): string
    {
        $this->expiresAt = time() + self::LIFETIME;
        return $this->payload;
    }

    public function expiresAt(): int
    {
        return $this->expiresAt;
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO glyph_sessions (session_id, payload, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE payload = ?, expires_at = ?'
        );

        return $statement->execute([$id, $data, $this->expiresAt, $data, $this->expiresAt]);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    public function destroy(string $id): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM glyph_sessions WHERE session_id = ?');
        return $statement->execute([$id]);
    }

    public function gc(int $max_lifetime): int
    {
        $statement = $this->connection()->prepare('DELETE FROM glyph_sessions WHERE expires_at <= ?');
        $statement->execute([time()]);

        return $statement->rowCount();
    }

    private function connection(): PDO
    {
        return Database::connection($this->dbConfig);
    }
}
