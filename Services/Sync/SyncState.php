<?php
/**
 * SyncState — estado da sincronização persistido no SQLite (tabela sync_state).
 * O worker escreve; a interface (/api/sync/status) apenas lê — nunca consulta o MySQL.
 */
final class SyncState
{
    public function __construct(private PDO $db) {}

    public function get(string $k, ?string $default = null): ?string
    {
        $st = $this->db->prepare('SELECT v FROM sync_state WHERE k = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? $default : $v;
    }

    public function all(): array
    {
        return $this->db->query('SELECT k, v FROM sync_state')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function set(string $k, ?string $v): void
    {
        $st = $this->db->prepare("INSERT INTO sync_state (k, v, updated_at) VALUES (?, ?, strftime('%Y-%m-%d %H:%M:%f','now'))
                                  ON CONFLICT(k) DO UPDATE SET v = excluded.v, updated_at = excluded.updated_at");
        $st->execute([$k, $v]);
    }

    public function setMany(array $kv): void
    {
        $own = !$this->db->inTransaction();
        if ($own) $this->db->exec('BEGIN IMMEDIATE');
        try {
            foreach ($kv as $k => $v) $this->set($k, $v === null ? null : (string) $v);
            if ($own) $this->db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($own) $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    public function delete(string $k): void
    {
        $this->db->prepare('DELETE FROM sync_state WHERE k = ?')->execute([$k]);
    }
}
