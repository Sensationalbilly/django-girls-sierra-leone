<?php
declare(strict_types=1);
/**
 * Stores PHP sessions in the php_sessions table instead of files.
 * Files only exist on one server; the live site runs several instances that come and go,
 * so a file-based session would sign people out at random.
 * If the database cannot be reached the visitor simply carries on as a guest.
 */
final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private bool $ok = true;

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false {
        try {
            $stmt = db()->prepare('SELECT data FROM php_sessions WHERE id = :id AND updated_at > :min');
            $stmt->execute(['id' => $id, 'min' => time() - (int)ini_get('session.gc_maxlifetime')]);
            $data = $stmt->fetchColumn();
            return $data === false ? '' : (string)$data;
        } catch (Throwable $ex) {
            $this->ok = false;
            error_log('Session read: ' . $ex->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool {
        if (!$this->ok) return true;
        try {
            db()->prepare('INSERT INTO php_sessions (id, data, updated_at) VALUES (:id, :d, :t)
                ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)')
                ->execute(['id' => $id, 'd' => $data, 't' => time()]);
        } catch (Throwable $ex) { error_log('Session write: ' . $ex->getMessage()); }
        return true;
    }

    public function destroy(string $id): bool {
        try { db()->prepare('DELETE FROM php_sessions WHERE id = :id')->execute(['id' => $id]); }
        catch (Throwable $ex) { /* nothing to clean up */ }
        return true;
    }

    public function gc(int $max_lifetime): int|false {
        try {
            $stmt = db()->prepare('DELETE FROM php_sessions WHERE updated_at < :t');
            $stmt->execute(['t' => time() - $max_lifetime]);
            return $stmt->rowCount();
        } catch (Throwable $ex) { return 0; }
    }

    // With use_strict_mode, PHP only accepts session ids that already exist here.
    public function validateId(string $id): bool {
        try {
            $stmt = db()->prepare('SELECT 1 FROM php_sessions WHERE id = :id');
            $stmt->execute(['id' => $id]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $ex) { $this->ok = false; return false; }
    }

    // Only the timestamp changes when the data has not: keeps writes small.
    public function updateTimestamp(string $id, string $data): bool {
        if (!$this->ok) return true;
        try { db()->prepare('UPDATE php_sessions SET updated_at = :t WHERE id = :id')->execute(['t' => time(), 'id' => $id]); }
        catch (Throwable $ex) { /* not important */ }
        return true;
    }
}
