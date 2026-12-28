<?php
/**
 * 0001 — Esquema local-first.
 *
 * - Cria todas as tabelas usadas pelos Models (incluindo peso_entrada e limpeza_felpas,
 *   ausentes no .db legado), com NOT NULL, chaves estrangeiras, índices e datas
 *   padrão no horário LOCAL (o CURRENT_TIMESTAMP do SQLite é UTC).
 * - Cada registro recebe um UUID (identidade global entre SQLite e MySQL) e as colunas
 *   remote_id / remote_updated_at (mapeamento com o banco central).
 * - Fila persistente de sincronização (sync_queue) alimentada por TRIGGERS, na mesma
 *   transação da escrita: nenhuma alteração local fica fora da fila.
 * - Se existir o esquema legado (modulagem_sqlite3.sql), as tabelas são reconstruídas
 *   preservando todos os registros; o sync_log legado é mantido como legacy_sync_log.
 */

require_once __DIR__ . '/../../Services/Sync/SyncTables.php';

return [
    'version' => 1,
    'name'    => 'local_first_schema',
    'up'      => function (PDO $db): void {
        $UUID  = SyncTables::SQLITE_UUID;
        $LOCAL = "(strftime('%Y-%m-%d %H:%M:%S','now','localtime'))";
        $NOW   = SyncTables::SQLITE_NOW_UTC;

        $exists = fn(string $t) => (bool) $db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=" . $db->quote($t))->fetchColumn();
        $cols   = fn(string $t) => array_column($db->query("PRAGMA table_info(\"$t\")")->fetchAll(), 'name');

        // ── 1. Renomeia tabelas legadas (se houver) ───────────────────────────
        $legacy = [];
        foreach (array_merge(SyncTables::names(), ['sync_log']) as $t) {
            if ($exists($t) && !in_array('uuid', $cols($t), true)) {
                $db->exec("ALTER TABLE \"$t\" RENAME TO \"legacy_$t\"");
                $legacy[$t] = $cols("legacy_$t");
            }
        }

        // ── 2. Tabelas de negócio ─────────────────────────────────────────────
        $meta = "uuid TEXT NOT NULL UNIQUE DEFAULT $UUID,
                 remote_id INTEGER UNIQUE,
                 remote_updated_at TEXT";

        foreach (['cliente', 'item', 'operador', 'processo'] as $t) {
            $db->exec("CREATE TABLE $t (
                id   INTEGER PRIMARY KEY AUTOINCREMENT,
                data TEXT NOT NULL DEFAULT $LOCAL,
                nome TEXT NOT NULL,
                $meta)");
        }
        $db->exec("CREATE TABLE tara (
            id    INTEGER PRIMARY KEY AUTOINCREMENT,
            data  TEXT NOT NULL DEFAULT $LOCAL,
            valor REAL NOT NULL,
            $meta)");

        $db->exec("CREATE TABLE pesagem (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            data          TEXT NOT NULL DEFAULT $LOCAL,
            valor_bruto   REAL NOT NULL,
            valor_liquido REAL NOT NULL,
            id_tara       INTEGER NOT NULL REFERENCES tara(id),
            id_cliente    INTEGER NOT NULL REFERENCES cliente(id),
            id_item       INTEGER NOT NULL REFERENCES item(id),
            $meta)");

        $db->exec("CREATE TABLE secagem (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            data        TEXT NOT NULL DEFAULT $LOCAL,
            secadora    TEXT,
            id_operador INTEGER NOT NULL REFERENCES operador(id),
            id_processo INTEGER NOT NULL REFERENCES processo(id),
            $meta)");

        $db->exec("CREATE TABLE peso_entrada (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            data_hora  TEXT NOT NULL DEFAULT $LOCAL,
            id_cliente INTEGER NOT NULL REFERENCES cliente(id),
            peso_kg    REAL NOT NULL,
            observacao TEXT,
            $meta)");

        $db->exec("CREATE TABLE limpeza_felpas (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            data_hora   TEXT NOT NULL DEFAULT $LOCAL,
            id_operador INTEGER NOT NULL REFERENCES operador(id),
            secadora    TEXT NOT NULL,
            $meta)");

        foreach ([
            'CREATE INDEX idx_pesagem_data        ON pesagem(data)',
            'CREATE INDEX idx_pesagem_cliente     ON pesagem(id_cliente)',
            'CREATE INDEX idx_pesagem_item        ON pesagem(id_item)',
            'CREATE INDEX idx_pesagem_tara        ON pesagem(id_tara)',
            'CREATE INDEX idx_secagem_data        ON secagem(data)',
            'CREATE INDEX idx_secagem_operador    ON secagem(id_operador)',
            'CREATE INDEX idx_secagem_processo    ON secagem(id_processo)',
            'CREATE INDEX idx_pe_data             ON peso_entrada(data_hora)',
            'CREATE INDEX idx_pe_cliente_data     ON peso_entrada(id_cliente, data_hora)',
            'CREATE INDEX idx_lf_data             ON limpeza_felpas(data_hora)',
            'CREATE INDEX idx_lf_operador         ON limpeza_felpas(id_operador)',
        ] as $sql) $db->exec($sql);

        // ── 3. Infraestrutura de sincronização ────────────────────────────────
        $db->exec("CREATE TABLE sync_queue (
            id                     INTEGER PRIMARY KEY AUTOINCREMENT,
            op_uuid                TEXT NOT NULL UNIQUE DEFAULT $UUID,
            tabela                 TEXT NOT NULL,
            record_uuid            TEXT NOT NULL,
            local_id               INTEGER,
            remote_id              INTEGER,
            operacao               TEXT NOT NULL CHECK (operacao IN ('INSERT','UPDATE','DELETE')),
            payload                TEXT,
            base_remote_updated_at TEXT,
            created_at             TEXT NOT NULL DEFAULT ($NOW),
            attempts               INTEGER NOT NULL DEFAULT 0,
            status                 TEXT NOT NULL DEFAULT 'pending'
                                   CHECK (status IN ('pending','done','error','conflict')),
            last_error             TEXT,
            next_attempt_at        TEXT NOT NULL DEFAULT ($NOW),
            confirmed_at           TEXT)");
        $db->exec('CREATE INDEX idx_sq_status ON sync_queue(status, next_attempt_at)');
        $db->exec('CREATE INDEX idx_sq_record ON sync_queue(record_uuid, id)');

        $db->exec("CREATE TABLE sync_state (k TEXT PRIMARY KEY, v TEXT, updated_at TEXT NOT NULL DEFAULT ($NOW))");
        // Linha 'suppress' existe apenas dentro das transações do sincronizador ao aplicar
        // dados vindos do MySQL — impede que essas escritas voltem para a fila.
        $db->exec("CREATE TABLE sync_runtime (k TEXT PRIMARY KEY)");
        $db->exec("CREATE TABLE sync_conflict (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            tabela         TEXT NOT NULL,
            record_uuid    TEXT NOT NULL,
            operacao       TEXT,
            local_payload  TEXT,
            remote_payload TEXT,
            resolution     TEXT NOT NULL,
            message        TEXT,
            created_at     TEXT NOT NULL DEFAULT ($NOW),
            acknowledged   INTEGER NOT NULL DEFAULT 0)");

        // ── 4. Triggers que alimentam a fila ──────────────────────────────────
        $guard = "WHEN NOT EXISTS (SELECT 1 FROM sync_runtime WHERE k = 'suppress')";
        foreach (SyncTables::TABLES as $t => $def) {
            $payload = function (string $row) use ($def): string {
                $parts = [];
                foreach ($def['cols'] as $c) {
                    $val = isset($def['fk'][$c])
                        ? "(SELECT uuid FROM {$def['fk'][$c]} WHERE id = $row.$c)"
                        : "$row.$c";
                    $parts[] = "'$c', $val";
                }
                return 'json_object(' . implode(', ', $parts) . ')';
            };
            $colsList = implode(', ', $def['cols']);

            $db->exec("CREATE TRIGGER trg_{$t}_sync_ins AFTER INSERT ON $t $guard BEGIN
                INSERT INTO sync_queue (tabela, record_uuid, local_id, remote_id, operacao, payload, base_remote_updated_at)
                VALUES ('$t', NEW.uuid, NEW.id, NEW.remote_id, 'INSERT', {$payload('NEW')}, NEW.remote_updated_at);
            END");
            $db->exec("CREATE TRIGGER trg_{$t}_sync_upd AFTER UPDATE OF $colsList ON $t $guard BEGIN
                INSERT INTO sync_queue (tabela, record_uuid, local_id, remote_id, operacao, payload, base_remote_updated_at)
                VALUES ('$t', NEW.uuid, NEW.id, NEW.remote_id, 'UPDATE', {$payload('NEW')}, OLD.remote_updated_at);
            END");
            $db->exec("CREATE TRIGGER trg_{$t}_sync_del AFTER DELETE ON $t $guard BEGIN
                INSERT INTO sync_queue (tabela, record_uuid, local_id, remote_id, operacao, payload, base_remote_updated_at)
                VALUES ('$t', OLD.uuid, OLD.id, OLD.remote_id, 'DELETE', {$payload('OLD')}, OLD.remote_updated_at);
            END");
            // UUID e vínculo remoto são imutáveis depois de criados (exceto pelo sincronizador).
            $db->exec("CREATE TRIGGER trg_{$t}_uuid_ro BEFORE UPDATE OF uuid ON $t
                WHEN NEW.uuid IS NOT OLD.uuid
                 AND NOT EXISTS (SELECT 1 FROM sync_runtime WHERE k = 'suppress')
                BEGIN SELECT RAISE(ABORT, 'uuid é imutável'); END");
        }

        // ── 5. Importa dados do esquema legado ────────────────────────────────
        if ($legacy) {
            $db->exec("INSERT INTO sync_runtime (k) VALUES ('suppress')");
            foreach (SyncTables::TABLES as $t => $def) {
                if (!isset($legacy[$t])) continue;
                $old = $legacy[$t];
                $copy = array_values(array_intersect(array_merge(['id'], $def['cols']), $old));
                $sel  = array_map(function ($c) use ($def) {
                    // Datas nulas no legado recebem a data da importação.
                    return in_array($c, ['data', 'data_hora'], true)
                        ? "COALESCE($c, strftime('%Y-%m-%d %H:%M:%S','now','localtime'))" : $c;
                }, $copy);
                $list = implode(', ', $copy);
                // Cadastros legados com synced=1 eram cópias do MySQL com o mesmo ID.
                $remote = ($def['kind'] === 'cadastro' && in_array('synced', $old, true))
                    ? ', remote_id' : '';
                $remoteSel = $remote ? ', CASE WHEN synced = 1 THEN id END' : '';
                $db->exec("INSERT INTO $t ($list$remote) SELECT " . implode(', ', $sel) . "$remoteSel FROM legacy_$t");

                // Registros ainda não sincronizados entram na fila.
                $pending = in_array('synced', $old, true) ? "id IN (SELECT id FROM legacy_$t WHERE COALESCE(synced,0) = 0)" : '1=1';
                if ($def['kind'] === 'cadastro' && in_array('synced', $old, true)) {
                    $pending = "id IN (SELECT id FROM legacy_$t WHERE COALESCE(synced,1) = 0)";
                }
                $parts = [];
                foreach ($def['cols'] as $c) {
                    $parts[] = isset($def['fk'][$c])
                        ? "'$c', (SELECT uuid FROM {$def['fk'][$c]} p WHERE p.id = r.$c)" : "'$c', r.$c";
                }
                $db->exec("INSERT INTO sync_queue (tabela, record_uuid, local_id, operacao, payload)
                           SELECT '$t', r.uuid, r.id, 'INSERT', json_object(" . implode(', ', $parts) . ")
                           FROM $t r WHERE $pending ORDER BY r.id");
            }
            $db->exec("DELETE FROM sync_runtime WHERE k = 'suppress'");

            foreach (array_keys($legacy) as $t) {
                if ($t === 'sync_log') continue;           // preservado como legacy_sync_log
                $db->exec("DROP TABLE legacy_$t");
            }
        }
    },
];
