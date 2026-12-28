<?php
/**
 * SyncEngine — sincronização local-first SQLite ⇄ MySQL.
 *
 * PUSH (SQLite → MySQL)
 *   Processa sync_queue em ordem (FIFO), uma operação por transação MySQL.
 *   - Identidade global por UUID (lp_sync_map); FKs enviadas como UUID e resolvidas no central.
 *   - Idempotente: cada operação tem op_uuid registrado em lp_sync_applied_ops na mesma
 *     transação. Reenvio após falha/queda nunca duplica.
 *   - Conflito: o central mudou desde a última versão conhecida por esta estação
 *     (lp_sync_map.updated_at ≠ remote_updated_at local, ou hash ≠ alteração feita por
 *     sistema legado). Política: O CENTRAL PREVALECE; a versão local é preservada em
 *     sync_conflict e exibida no painel de sincronização.
 *   - Só marca 'done' depois do COMMIT no MySQL.
 *
 * PULL (MySQL → SQLite)
 *   Incremental por cursor (lp_sync_map.updated_at, remote_id) com sobreposição de 5 s.
 *   Registros com operações locais pendentes não são sobrescritos (o push resolve o conflito).
 *   Exclusões chegam por lp_sync_tombstone.
 *
 * SCAN (alterações feitas diretamente no MySQL por outros sistemas)
 *   Mapeia registros novos (gera UUID), detecta edições por hash e exclusões
 *   (registro mapeado que sumiu) — transformando-as em eventos que o pull entende.
 */
require_once __DIR__ . '/../../Config/AppConfig.php';
require_once __DIR__ . '/SyncTables.php';
require_once __DIR__ . '/SyncState.php';
require_once __DIR__ . '/CentralDb.php';

final class DependencyPendingException extends RuntimeException {}

final class SyncEngine
{
    private string $device;
    private array $cfg;

    public function __construct(private PDO $local, private PDO $my, ?array $cfg = null)
    {
        $this->cfg    = $cfg ?? AppConfig::get();
        $this->device = substr((string) $this->cfg['device_id'], 0, 64);
    }

    // ═════════════════════════════════════════════════════════════════════
    //  PUSH
    // ═════════════════════════════════════════════════════════════════════

    /** Envia um lote de operações prontas. Retorna [enviadas, falhas, conflitos]. */
    public function push(?int $limit = null): array
    {
        $limit ??= (int) $this->cfg['sync']['batch_size'];
        $ops = $this->local->query("
            SELECT q.* FROM sync_queue q
            WHERE q.status = 'pending'
              AND q.next_attempt_at <= strftime('%Y-%m-%d %H:%M:%f','now')
              AND NOT EXISTS (SELECT 1 FROM sync_queue q2
                              WHERE q2.record_uuid = q.record_uuid AND q2.id < q.id
                                AND q2.status IN ('pending','error'))
            ORDER BY q.id
            LIMIT " . (int) $limit)->fetchAll();

        $sent = $failed = $conflicts = 0;
        foreach ($ops as $op) {
            try {
                $r = $this->pushOne($op);
                $r === 'conflict' ? $conflicts++ : $sent++;
            } catch (Throwable $e) {
                if ($this->my->inTransaction()) { try { $this->my->rollBack(); } catch (Throwable) {} }
                if (CentralDb::isConnectionError($e)) throw $e;      // para o lote; operação intacta
                $failed++;
                $this->markFailure($op, $e);
            }
        }
        return [$sent, $failed, $conflicts];
    }

    /** @return string 'done' | 'conflict' */
    private function pushOne(array $op): string
    {
        $t   = $op['tabela'];
        $def = SyncTables::def($t);
        $payload = $op['payload'] !== null ? json_decode($op['payload'], true) : null;

        $this->my->beginTransaction();

        $already = $this->my->prepare('SELECT 1 FROM lp_sync_applied_ops WHERE op_uuid = ?');
        $already->execute([$op['op_uuid']]);
        if ($already->fetchColumn()) {
            $this->my->commit();
            $m = $this->mapByUuid($op['record_uuid']);
            $this->finalize($op, $m['remote_id'] ?? null, $m['updated_at'] ?? null, $op['operacao'] === 'DELETE');
            return 'done';
        }

        $map = $this->mapByUuid($op['record_uuid'], true);
        $result = 'done';
        $remoteId = null; $remoteUpd = null; $deleted = false;

        switch ($op['operacao']) {
            case 'INSERT':
                if ($map) {                     // já existe no central (ex.: reenvio sem registro da op)
                    [$remoteId, $remoteUpd] = [(int) $map['remote_id'], $map['updated_at']];
                    break;
                }
                $vals = $this->remoteValues($def, $payload);
                $cols = array_keys($vals);
                $sql  = "INSERT INTO `$t` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
                $this->my->prepare($sql)->execute(array_values($vals));
                $remoteId = (int) $this->my->lastInsertId();
                $hash = $this->remoteHash($t, $remoteId);
                $this->my->prepare("INSERT INTO lp_sync_map (tabela, remote_id, uuid, row_hash, updated_at, origin_device)
                                    VALUES (?, ?, ?, ?, NOW(3), ?)")
                    ->execute([$t, $remoteId, $op['record_uuid'], $hash, $this->device]);
                $remoteUpd = $this->mapByUuid($op['record_uuid'])['updated_at'];
                break;

            case 'UPDATE':
            case 'DELETE':
                $isDelete = $op['operacao'] === 'DELETE';
                if (!$map) {
                    if ($isDelete) { $deleted = true; break; }           // já excluído no central
                    $this->my->rollBack();
                    return $this->conflict($op, $payload, null, 'remote_deleted',
                        'O registro foi excluído no banco central; a alteração local foi descartada.');
                }
                $remoteId = (int) $map['remote_id'];
                $hash = $this->remoteHash($t, $remoteId, true);
                if ($hash === null) {                                    // excluído por sistema legado
                    $this->tombstone($t, $op['record_uuid'], $remoteId);
                    if ($isDelete) { $deleted = true; break; }
                    $this->my->commit();
                    return $this->conflict($op, $payload, null, 'remote_deleted',
                        'O registro foi excluído no banco central; a alteração local foi descartada.');
                }

                $base = $isDelete ? $op['base_remote_updated_at'] : $this->localRemoteUpdatedAt($t, $op['record_uuid']);
                if ($base !== $map['updated_at'] || $hash !== $map['row_hash']) {
                    $remoteRow = $this->fetchRemoteRow($t, $remoteId);
                    if ($hash !== $map['row_hash']) {
                        // Alteração legada ainda não registrada: registra para as demais estações.
                        $this->my->prepare("UPDATE lp_sync_map SET row_hash = ?, updated_at = NOW(3), origin_device = 'central'
                                            WHERE tabela = ? AND remote_id = ?")->execute([$hash, $t, $remoteId]);
                    }
                    $this->my->commit();
                    return $this->conflict($op, $payload, $remoteRow, 'central_wins',
                        'O registro foi alterado em outro computador/sistema depois da última sincronização; a versão do banco central foi mantida.');
                }

                if ($isDelete) {
                    try {
                        $this->my->prepare("DELETE FROM `$t` WHERE id = ?")->execute([$remoteId]);
                    } catch (PDOException $e) {
                        if ((int) ($e->errorInfo[1] ?? 0) === 1451) {     // FK: em uso no central
                            $remoteRow = $this->fetchRemoteRow($t, $remoteId);
                            $this->my->rollBack();
                            return $this->conflict($op, $payload, $remoteRow, 'central_wins',
                                'O registro está em uso por lançamentos de outras estações no banco central e não pode ser excluído; ele foi restaurado localmente.');
                        }
                        throw $e;
                    }
                    $this->tombstone($t, $op['record_uuid'], $remoteId);
                    $deleted = true;
                } else {
                    $vals = $this->remoteValues($def, $payload);
                    $set  = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($vals)));
                    $this->my->prepare("UPDATE `$t` SET $set WHERE id = ?")->execute([...array_values($vals), $remoteId]);
                    $newHash = $this->remoteHash($t, $remoteId);
                    $this->my->prepare("UPDATE lp_sync_map SET row_hash = ?, updated_at = NOW(3), origin_device = ?
                                        WHERE tabela = ? AND remote_id = ?")->execute([$newHash, $this->device, $t, $remoteId]);
                    $remoteUpd = $this->mapByUuid($op['record_uuid'])['updated_at'];
                }
                break;
        }

        $this->my->prepare("INSERT INTO lp_sync_applied_ops (op_uuid, tabela, record_uuid, operacao, applied_at, origin_device)
                            VALUES (?, ?, ?, ?, NOW(3), ?)")
            ->execute([$op['op_uuid'], $t, $op['record_uuid'], $op['operacao'], $this->device]);
        $this->my->commit();                       // ← confirmação do MySQL

        $this->finalize($op, $remoteId, $remoteUpd, $deleted);
        return $result;
    }

    /** Valores para o MySQL: FKs (UUID) → IDs centrais. */
    private function remoteValues(array $def, array $payload): array
    {
        $vals = [];
        foreach ($def['cols'] as $c) {
            $v = $payload[$c] ?? null;
            if (isset($def['fk'][$c])) {
                $parent = $def['fk'][$c];
                $m = $v ? $this->mapByUuid($v) : null;
                if (!$m || $m['tabela'] !== $parent) {
                    throw new DependencyPendingException("Aguardando sincronização do registro relacionado ($parent).");
                }
                $v = (int) $m['remote_id'];
            }
            $vals[$c] = $v;
        }
        return $vals;
    }

    private function mapByUuid(string $uuid, bool $lock = false): ?array
    {
        $st = $this->my->prepare('SELECT tabela, remote_id, uuid, row_hash, updated_at FROM lp_sync_map WHERE uuid = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$uuid]);
        return $st->fetch() ?: null;
    }

    private function remoteHash(string $t, int $id, bool $lock = false): ?string
    {
        $st = $this->my->prepare('SELECT ' . CentralDb::hashExpr($t) . " FROM `$t` t WHERE t.id = ?" . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$id]);
        $h = $st->fetchColumn();
        return $h === false ? null : $h;
    }

    private function tombstone(string $t, string $uuid, ?int $remoteId): void
    {
        $this->my->prepare('INSERT INTO lp_sync_tombstone (tabela, uuid, remote_id, deleted_at, origin_device) VALUES (?, ?, ?, NOW(3), ?)')
            ->execute([$t, $uuid, $remoteId, $this->device]);
        $this->my->prepare('DELETE FROM lp_sync_map WHERE uuid = ?')->execute([$uuid]);
    }

    private function localRemoteUpdatedAt(string $t, string $uuid): ?string
    {
        $st = $this->local->prepare("SELECT remote_updated_at FROM $t WHERE uuid = ?");
        $st->execute([$uuid]);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Marca a operação como confirmada e grava o vínculo remoto no registro local. */
    private function finalize(array $op, ?int $remoteId, ?string $remoteUpd, bool $deleted): void
    {
        $this->withSuppressed(function () use ($op, $remoteId, $remoteUpd, $deleted) {
            if (!$deleted && $remoteId !== null) {
                $t = $op['tabela'];
                // Só avança remote_updated_at se não houver outra operação local mais nova pendente
                $this->local->prepare("UPDATE $t SET remote_id = ?, remote_updated_at = ? WHERE uuid = ?")
                    ->execute([$remoteId, $remoteUpd, $op['record_uuid']]);
                // Operações seguintes do mesmo registro (ex.: excluído antes do envio) passam a
                // ter como base a versão que acabou de ser confirmada — evita conflito falso.
                $this->local->prepare("UPDATE sync_queue SET base_remote_updated_at = ?, remote_id = ?
                                       WHERE record_uuid = ? AND id > ? AND status = 'pending'")
                    ->execute([$remoteUpd, $remoteId, $op['record_uuid'], $op['id']]);
            }
            $this->local->prepare("UPDATE sync_queue SET status = 'done', remote_id = ?, last_error = NULL,
                                   confirmed_at = strftime('%Y-%m-%d %H:%M:%f','now') WHERE id = ?")
                ->execute([$remoteId, $op['id']]);
        });
    }

    private function markFailure(array $op, Throwable $e): void
    {
        $attempts = (int) $op['attempts'] + 1;
        $max      = (int) $this->cfg['sync']['max_attempts'];
        $delay    = min(600, 5 * (2 ** min(7, $attempts - 1)));
        $status   = $attempts >= $max ? 'error' : 'pending';
        $msg      = mb_substr(AppConfig::redact($e->getMessage()), 0, 500);
        $this->local->prepare("UPDATE sync_queue SET attempts = ?, status = ?, last_error = ?,
                               next_attempt_at = strftime('%Y-%m-%d %H:%M:%f','now', ?) WHERE id = ?")
            ->execute([$attempts, $status, $msg, "+$delay seconds", $op['id']]);
        AppConfig::log('sync.log', "Falha {$op['operacao']} {$op['tabela']} {$op['record_uuid']} (tentativa $attempts): $msg");
    }

    /** Registra o conflito, aplica a versão central localmente e encerra a operação. */
    private function conflict(array $op, ?array $localPayload, ?array $remoteRow, string $resolution, string $msg): string
    {
        $t = $op['tabela'];
        $this->withSuppressed(function () use ($op, $localPayload, $remoteRow, $resolution, $msg, $t) {
            $this->local->prepare('INSERT INTO sync_conflict (tabela, record_uuid, operacao, local_payload, remote_payload, resolution, message)
                                   VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$t, $op['record_uuid'], $op['operacao'],
                           $localPayload ? json_encode($localPayload, JSON_UNESCAPED_UNICODE) : null,
                           $remoteRow ? json_encode($remoteRow, JSON_UNESCAPED_UNICODE) : null,
                           $resolution, $msg]);

            // Operações locais posteriores sobre o mesmo registro ficam obsoletas.
            $this->local->prepare("UPDATE sync_queue SET status = 'conflict', last_error = ?,
                                   confirmed_at = strftime('%Y-%m-%d %H:%M:%f','now')
                                   WHERE record_uuid = ? AND status IN ('pending','error') AND id >= ?")
                ->execute([$msg, $op['record_uuid'], $op['id']]);

            if ($remoteRow) {
                $this->applyRemoteRow($t, $remoteRow);
            } else {
                $this->deleteLocal($t, $op['record_uuid']);
            }
        });
        AppConfig::log('sync.log', "CONFLITO {$op['operacao']} $t {$op['record_uuid']}: $resolution");
        return 'conflict';
    }

    // ═════════════════════════════════════════════════════════════════════
    //  PULL
    // ═════════════════════════════════════════════════════════════════════

    /** Busca alterações do central. Retorna quantidade de registros aplicados. */
    public function pull(): int
    {
        $state = new SyncState($this->local);
        $page  = (int) $this->cfg['sync']['pull_page'];
        $applied = 0;

        foreach (SyncTables::names() as $t) {
            $cursorTs = $state->get("pull_cursor_$t", '1970-01-01 00:00:00.000');
            // Sobreposição de 5 s cobre transações que confirmaram fora de ordem.
            $startTs  = date('Y-m-d H:i:s', strtotime(substr($cursorTs, 0, 19)) - 5) . '.000';
            $lastTs = $startTs; $lastId = 0; $maxTs = $cursorTs;

            while (true) {
                $rows = $this->fetchRemoteRows($t,
                    "m.tabela = ? AND (m.updated_at > ? OR (m.updated_at = ? AND m.remote_id > ?))
                     ORDER BY m.updated_at, m.remote_id LIMIT $page",
                    [$t, $lastTs, $lastTs, $lastId]);
                if (!$rows) break;
                $this->withSuppressed(function () use ($t, $rows, &$applied) {
                    foreach ($rows as $r) {
                        if ($this->applyRemoteRow($t, $r, true)) $applied++;
                    }
                });
                $last = end($rows);
                $lastTs = $last['_updated_at']; $lastId = (int) $last['_remote_id'];
                if (strcmp($lastTs, $maxTs) > 0) $maxTs = $lastTs;
                if (count($rows) < $page) break;
            }
            if ($maxTs !== $cursorTs) $state->set("pull_cursor_$t", $maxTs);
        }

        // Exclusões
        $tombCursor = (int) $state->get('pull_cursor_tombstone', '0');
        while (true) {
            $st = $this->my->prepare('SELECT id, tabela, uuid FROM lp_sync_tombstone WHERE id > ? ORDER BY id LIMIT 500');
            $st->execute([$tombCursor]);
            $tombs = $st->fetchAll();
            if (!$tombs) break;
            $this->withSuppressed(function () use ($tombs, &$applied) {
                foreach ($tombs as $tb) {
                    if (!isset(SyncTables::TABLES[$tb['tabela']])) continue;
                    if ($this->applyRemoteDelete($tb['tabela'], $tb['uuid'])) $applied++;
                }
            });
            $tombCursor = (int) end($tombs)['id'];
            $state->set('pull_cursor_tombstone', (string) $tombCursor);
        }
        return $applied;
    }

    /** SELECT padronizado de linhas centrais já mapeadas (com FKs como UUID). */
    private function fetchRemoteRows(string $t, string $where, array $params): array
    {
        $def = SyncTables::def($t);
        $sel = ['m.uuid AS _uuid', 'm.updated_at AS _updated_at', 'm.remote_id AS _remote_id'];
        foreach ($def['cols'] as $c) {
            if (isset($def['fk'][$c])) {
                $p = $def['fk'][$c];
                $sel[] = "(SELECT pm.uuid FROM lp_sync_map pm WHERE pm.tabela = '$p' AND pm.remote_id = t.`$c`) AS `$c`";
                $sel[] = "t.`$c` AS `_fkid_$c`";
            } else {
                $sel[] = "t.`$c`";
            }
        }
        $st = $this->my->prepare('SELECT ' . implode(', ', $sel) . " FROM lp_sync_map m JOIN `$t` t ON t.id = m.remote_id WHERE $where");
        $st->execute($params);
        return $st->fetchAll();
    }

    private function fetchRemoteRow(string $t, int $remoteId): ?array
    {
        $rows = $this->fetchRemoteRows($t, 'm.tabela = ? AND m.remote_id = ?', [$t, $remoteId]);
        return $rows[0] ?? null;
    }

    /**
     * Aplica uma linha central no SQLite (dentro de withSuppressed).
     * $respectPending: não sobrescreve registros com operações locais pendentes.
     */
    private function applyRemoteRow(string $t, array $r, bool $respectPending = false): bool
    {
        $def  = SyncTables::def($t);
        $uuid = $r['_uuid'];

        if ($respectPending && $this->hasPendingOps($uuid)) return false;

        $st = $this->local->prepare("SELECT id, remote_updated_at FROM $t WHERE uuid = ?");
        $st->execute([$uuid]);
        $local = $st->fetch();

        if (!$local) {
            // Registro local legado vinculado pelo ID central → adota o UUID central.
            $st = $this->local->prepare("SELECT id, uuid, remote_updated_at FROM $t WHERE remote_id = ?");
            $st->execute([(int) $r['_remote_id']]);
            $legacy = $st->fetch();
            if ($legacy && !$this->hasPendingOps($legacy['uuid'])) {
                $this->local->prepare("UPDATE $t SET uuid = ? WHERE id = ?")->execute([$uuid, $legacy['id']]);
                $local = ['id' => $legacy['id'], 'remote_updated_at' => $legacy['remote_updated_at']];
            }
        }
        if ($local && $local['remote_updated_at'] === $r['_updated_at']) return false;

        $vals = [];
        foreach ($def['cols'] as $c) {
            $v = $r[$c];
            if (isset($def['fk'][$c])) {
                $v = $this->localIdForParent($def['fk'][$c], $v, $r["_fkid_$c"] ?? null);
                if ($v === null) {
                    AppConfig::log('sync.log', "Pull: $t $uuid ignorado (registro pai {$def['fk'][$c]} indisponível)");
                    return false;
                }
            }
            $vals[$c] = $v;
        }

        if ($local) {
            $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($vals)));
            $this->local->prepare("UPDATE $t SET $set, remote_id = ?, remote_updated_at = ? WHERE id = ?")
                ->execute([...array_values($vals), (int) $r['_remote_id'], $r['_updated_at'], $local['id']]);
        } else {
            // Evita colisão de remote_id (UNIQUE) com linha local antiga desvinculada.
            $this->local->prepare("UPDATE $t SET remote_id = NULL WHERE remote_id = ?")->execute([(int) $r['_remote_id']]);
            $cols = array_keys($vals);
            $this->local->prepare("INSERT INTO $t (uuid, " . implode(', ', $cols) . ", remote_id, remote_updated_at) VALUES (?" . str_repeat(', ?', count($cols)) . ", ?, ?)")
                ->execute([$uuid, ...array_values($vals), (int) $r['_remote_id'], $r['_updated_at']]);
        }
        return true;
    }

    /** UUID do pai → id local (busca o pai no central se ainda não existir localmente). */
    private function localIdForParent(string $parent, ?string $uuid, $remoteFkId): ?int
    {
        if (!$uuid && $remoteFkId) {
            // Pai ainda não mapeado no central (inserido por sistema legado): mapeia agora.
            $this->scanUnmapped($parent, (int) $remoteFkId);
            $st = $this->my->prepare('SELECT uuid FROM lp_sync_map WHERE tabela = ? AND remote_id = ?');
            $st->execute([$parent, (int) $remoteFkId]);
            $uuid = $st->fetchColumn() ?: null;
        }
        if (!$uuid) return null;
        $st = $this->local->prepare("SELECT id FROM $parent WHERE uuid = ?");
        $st->execute([$uuid]);
        $id = $st->fetchColumn();
        if ($id !== false) return (int) $id;

        $m = $this->mapByUuid($uuid);
        if ($m && ($row = $this->fetchRemoteRow($parent, (int) $m['remote_id']))) {
            $this->applyRemoteRow($parent, $row);
            $st->execute([$uuid]);
            $id = $st->fetchColumn();
            return $id === false ? null : (int) $id;
        }
        return null;
    }

    private function applyRemoteDelete(string $t, string $uuid): bool
    {
        $st = $this->local->prepare("SELECT id FROM $t WHERE uuid = ?");
        $st->execute([$uuid]);
        if ($st->fetchColumn() === false) return false;

        if ($this->hasPendingOps($uuid)) {
            $this->local->prepare('INSERT INTO sync_conflict (tabela, record_uuid, operacao, resolution, message) VALUES (?, ?, ?, ?, ?)')
                ->execute([$t, $uuid, 'DELETE', 'remote_deleted', 'Registro excluído no banco central; alterações locais pendentes foram descartadas.']);
            $this->local->prepare("UPDATE sync_queue SET status = 'conflict', last_error = 'Excluído no banco central'
                                   WHERE record_uuid = ? AND status IN ('pending','error')")->execute([$uuid]);
        }
        return $this->deleteLocal($t, $uuid);
    }

    private function deleteLocal(string $t, string $uuid): bool
    {
        try {
            $this->local->exec('SAVEPOINT del_local');
            $this->local->prepare("DELETE FROM $t WHERE uuid = ?")->execute([$uuid]);
            $this->local->exec('RELEASE del_local');
            return true;
        } catch (PDOException $e) {
            $this->local->exec('ROLLBACK TO del_local');
            $this->local->exec('RELEASE del_local');
            $this->local->prepare('INSERT INTO sync_conflict (tabela, record_uuid, operacao, resolution, message) VALUES (?, ?, ?, ?, ?)')
                ->execute([$t, $uuid, 'DELETE', 'kept_local',
                    'Registro excluído no banco central, mas mantido localmente porque há lançamentos locais vinculados.']);
            return false;
        }
    }

    private function hasPendingOps(string $uuid): bool
    {
        $st = $this->local->prepare("SELECT 1 FROM sync_queue WHERE record_uuid = ? AND status IN ('pending','error') LIMIT 1");
        $st->execute([$uuid]);
        return (bool) $st->fetchColumn();
    }

    // ═════════════════════════════════════════════════════════════════════
    //  SCAN — alterações feitas diretamente no MySQL por outros sistemas
    // ═════════════════════════════════════════════════════════════════════

    public function scan(): array
    {
        $stats = ['mapped' => 0, 'changed' => 0, 'deleted' => 0];
        $days  = (int) $this->cfg['sync']['scan_window_days'];

        foreach (SyncTables::names() as $t) {
            $def = SyncTables::def($t);
            $stats['mapped'] += $this->scanUnmapped($t);

            $hash = CentralDb::hashExpr($t);
            $window = $def['kind'] === 'movimento' ? " AND t.`{$def['date_col']}` >= (NOW() - INTERVAL $days DAY)" : '';
            $st = $this->my->prepare("UPDATE lp_sync_map m JOIN `$t` t ON t.id = m.remote_id
                                      SET m.row_hash = $hash, m.updated_at = NOW(3), m.origin_device = 'central'
                                      WHERE m.tabela = ? AND m.row_hash <> $hash $window");
            $st->execute([$t]);
            $stats['changed'] += $st->rowCount();

            $st = $this->my->prepare("SELECT m.remote_id, m.uuid FROM lp_sync_map m LEFT JOIN `$t` t ON t.id = m.remote_id
                                      WHERE m.tabela = ? AND t.id IS NULL LIMIT 1000");
            $st->execute([$t]);
            foreach ($st->fetchAll() as $gone) {
                $this->my->beginTransaction();
                $this->tombstone($t, $gone['uuid'], (int) $gone['remote_id']);
                $this->my->commit();
                $stats['deleted']++;
            }
        }
        return $stats;
    }

    /** Gera UUID para linhas do central ainda sem mapeamento. */
    private function scanUnmapped(string $t, ?int $onlyId = null): int
    {
        $hash  = CentralDb::hashExpr($t);
        $total = 0;
        do {
            $sql = "INSERT IGNORE INTO lp_sync_map (tabela, remote_id, uuid, row_hash, updated_at, origin_device)
                    SELECT ?, t.id, UUID(), $hash, NOW(3), 'central'
                    FROM `$t` t LEFT JOIN lp_sync_map m ON m.tabela = ? AND m.remote_id = t.id
                    WHERE m.remote_id IS NULL" . ($onlyId !== null ? ' AND t.id = ?' : '') . "
                    ORDER BY t.id LIMIT 1000";
            $st = $this->my->prepare($sql);
            $st->execute($onlyId !== null ? [$t, $t, $onlyId] : [$t, $t]);
            $n = $st->rowCount();
            $total += $n;
        } while ($n === 1000);
        return $total;
    }

    // ═════════════════════════════════════════════════════════════════════

    /** Executa $fn numa transação local em que as triggers da fila ficam desligadas. */
    private function withSuppressed(callable $fn): void
    {
        $this->local->exec('BEGIN IMMEDIATE');
        try {
            $this->local->exec("INSERT OR IGNORE INTO sync_runtime (k) VALUES ('suppress')");
            $fn();
            $this->local->exec("DELETE FROM sync_runtime WHERE k = 'suppress'");
            $this->local->exec('COMMIT');
        } catch (Throwable $e) {
            $this->local->exec('ROLLBACK');
            throw $e;
        }
    }
}
