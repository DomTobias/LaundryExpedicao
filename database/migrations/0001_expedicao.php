<?php
/**
 * 0001 — Esquema local do LaundryExpedição (banco nasce vazio).
 *
 * Cópias somente leitura do MySQL central (trocadas inteiras pelo serviço de sincronização):
 *   planta, operador     → listas das configurações do TI
 *   rota_programada      → exp_rota_programacao ativa, de TODOS os dias da semana (funciona offline por dias)
 *   situacao_dia         → expedições válidas (não canceladas) de hoje e de ontem, de qualquer origem
 *
 * Dados deste computador:
 *   expedicao            → lançamentos feitos aqui (status_envio: aguardando | enviado | conflito | erro)
 *   sync_queue           → fila de envio (o item entra na MESMA transação do lançamento)
 *   sync_state, sync_conflict
 *
 * Regra "um lançamento por cliente, por rota, por dia": o índice único parcial
 * uq_expedicao_pronto cobre só 'aguardando' e 'erro'. 'enviado' fica de fora de propósito:
 * se o admin cancelar no LaundryControl, o cliente some de situacao_dia e volta a ficar pendente.
 *
 * Datas de negócio (data_agenda, data_hora, criado_em) ficam no horário LOCAL, gravadas pelo PHP.
 * O CURRENT_TIMESTAMP do SQLite é UTC: só é usado nos controles da fila (created_at, next_attempt_at).
 */

return [
    'version' => 1,
    'name'    => 'expedicao_local',
    'up'      => function (PDO $db): void {
        $UUID = "(lower(hex(randomblob(4))) || '-' || lower(hex(randomblob(2))) || '-4' || substr(lower(hex(randomblob(2))),2) || '-' || substr('89ab', 1 + (abs(random()) % 4), 1) || substr(lower(hex(randomblob(2))),2) || '-' || lower(hex(randomblob(6))))";
        $NOW  = "strftime('%Y-%m-%d %H:%M:%f','now')";

        // ── Cópias do central ────────────────────────────────────────────
        $db->exec("CREATE TABLE planta (
            id             INTEGER PRIMARY KEY,          -- planta.id do central
            codigo         TEXT NOT NULL,
            nome           TEXT NOT NULL,
            ativo          INTEGER NOT NULL DEFAULT 1,
            agenda_inicio  TEXT NULL)");

        $db->exec("CREATE TABLE operador (
            id    INTEGER PRIMARY KEY,                   -- operador.id do central
            nome  TEXT NOT NULL)");

        $db->exec("CREATE TABLE rota_programada (
            id            INTEGER PRIMARY KEY,           -- exp_rota_programacao.id
            planta_id     INTEGER NOT NULL,
            rota_codigo   TEXT NOT NULL,
            rota_nome     TEXT NOT NULL DEFAULT '',
            id_cliente    INTEGER NULL,
            cliente_nome  TEXT NOT NULL,                 -- COALESCE(cliente.nome, cliente_nome)
            dia_semana    INTEGER NOT NULL CHECK (dia_semana BETWEEN 1 AND 7),   -- 1 = segunda … 7 = domingo
            horario_rota  TEXT NULL,                     -- 'HH:MM:SS' (saída da rota)
            sequencia     INTEGER NULL)");
        $db->exec('CREATE INDEX idx_rota_programada_dia ON rota_programada(planta_id, dia_semana)');

        $db->exec("CREATE TABLE situacao_dia (
            data_agenda     TEXT NOT NULL,               -- exp_agenda.data
            programacao_id  INTEGER NOT NULL,
            expedicao_id    INTEGER NULL,                -- exp_expedicao.id
            data_hora       TEXT NULL,
            peso_kg         REAL NULL,
            registrado_por  TEXT NULL,
            PRIMARY KEY (data_agenda, programacao_id))");

        // ── Lançamentos deste computador ─────────────────────────────────
        $db->exec("CREATE TABLE expedicao (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid             TEXT NOT NULL UNIQUE DEFAULT $UUID,
            programacao_id   INTEGER NOT NULL,
            planta_id        INTEGER NOT NULL,
            data_agenda      TEXT NOT NULL,              -- dia da rota (pode ser ontem, na virada da meia-noite)
            data_hora        TEXT NOT NULL,              -- quando o operador tocou no cliente
            peso_kg          REAL NOT NULL CHECK (peso_kg > 0 AND peso_kg <= 50000),
            id_operador      INTEGER NOT NULL,
            rota_codigo      TEXT NOT NULL,
            rota_nome        TEXT NOT NULL DEFAULT '',
            cliente_nome     TEXT NOT NULL,
            computador_nome  TEXT NOT NULL DEFAULT '',
            status_envio     TEXT NOT NULL DEFAULT 'aguardando'
                             CHECK (status_envio IN ('aguardando','enviado','conflito','erro')),
            remote_id        INTEGER NULL,               -- exp_expedicao.id depois do envio
            enviado_em       TEXT NULL,
            mensagem         TEXT NULL,                  -- motivo do erro ou do conflito (para o TI)
            criado_em        TEXT NOT NULL)");
        $db->exec("CREATE UNIQUE INDEX uq_expedicao_pronto ON expedicao(data_agenda, programacao_id)
                   WHERE status_envio IN ('aguardando','erro')");
        $db->exec('CREATE INDEX idx_expedicao_recentes ON expedicao(id DESC)');

        // ── Fila de envio e estado ───────────────────────────────────────
        $db->exec("CREATE TABLE sync_queue (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            op_uuid          TEXT NOT NULL UNIQUE DEFAULT $UUID,
            tabela           TEXT NOT NULL,
            record_uuid      TEXT NOT NULL,
            local_id         INTEGER,
            operacao         TEXT NOT NULL CHECK (operacao IN ('INSERT')),
            payload          TEXT,
            created_at       TEXT NOT NULL DEFAULT ($NOW),
            attempts         INTEGER NOT NULL DEFAULT 0,
            status           TEXT NOT NULL DEFAULT 'pending'
                             CHECK (status IN ('pending','sending','done','error','conflict')),
            last_error       TEXT,
            next_attempt_at  TEXT NOT NULL DEFAULT ($NOW),
            confirmed_at     TEXT)");
        $db->exec('CREATE INDEX idx_sq_status ON sync_queue(status, next_attempt_at)');
        $db->exec('CREATE INDEX idx_sq_record ON sync_queue(record_uuid)');

        $db->exec("CREATE TABLE sync_state (k TEXT PRIMARY KEY, v TEXT, updated_at TEXT NOT NULL DEFAULT ($NOW))");
        $db->exec("CREATE TABLE sync_conflict (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            tabela          TEXT NOT NULL,
            record_uuid     TEXT NOT NULL,
            operacao        TEXT,
            local_payload   TEXT,
            remote_payload  TEXT,
            resolution      TEXT NOT NULL,
            message         TEXT,
            created_at      TEXT NOT NULL DEFAULT ($NOW),
            acknowledged    INTEGER NOT NULL DEFAULT 0)");
    },
];
