<?php
/**
 * 0002 — Farol da Expedição (só o banco local; o MySQL central não muda).
 *
 * Só acrescenta colunas e tabelas: os lançamentos, a fila de envio e as cópias existentes ficam como estão.
 * As colunas novas das cópias vêm vazias e são preenchidas no recebimento seguinte.
 *
 *   planta, rota_programada, situacao_dia → campos do central que a tela de pesagem não usava
 *   farol_agenda → cópia somente leitura de exp_agenda + expedição válida (até 366 dias): dias passados
 *                  são congelados no LaundryControl e não podem ser refeitos a partir da programação atual
 *   farol_alerta → alertas gerados NESTE computador, um por cliente/dia/tipo (mesma regra do exp_alerta).
 *                  Guarda o que já foi anunciado: reabrir o aplicativo não repete a sirene.
 */
return [
    'version' => 2,
    'name'    => 'farol',
    'up'      => function (PDO $db): void {
        $db->exec('ALTER TABLE planta ADD COLUMN minutos_alerta INTEGER NOT NULL DEFAULT 60');
        $db->exec("ALTER TABLE planta ADD COLUMN fim_expediente TEXT NOT NULL DEFAULT '18:00:00'");
        $db->exec("ALTER TABLE rota_programada ADD COLUMN contrato TEXT NOT NULL DEFAULT ''");
        $db->exec('ALTER TABLE rota_programada ADD COLUMN janela_de TEXT NULL');
        $db->exec('ALTER TABLE rota_programada ADD COLUMN janela_ate TEXT NULL');
        $db->exec('ALTER TABLE situacao_dia ADD COLUMN id_operador INTEGER NULL');
        $db->exec('ALTER TABLE situacao_dia ADD COLUMN observacao TEXT NULL');

        $db->exec("CREATE TABLE farol_agenda (
            data            TEXT NOT NULL,
            programacao_id  INTEGER NOT NULL,
            planta_id       INTEGER NOT NULL,
            id_cliente      INTEGER NULL,
            contrato        TEXT NOT NULL DEFAULT '',
            cliente_nome    TEXT NOT NULL,
            rota_codigo     TEXT NOT NULL,
            rota_nome       TEXT NOT NULL DEFAULT '',
            sequencia       INTEGER NULL,
            horario_rota    TEXT NULL,
            janela_de       TEXT NULL,
            janela_ate      TEXT NULL,
            saida_em        TEXT NULL,
            limite_em       TEXT NULL,
            expedicao_id    INTEGER NULL,
            data_hora       TEXT NULL,
            peso_kg         REAL NULL,
            id_operador     INTEGER NULL,
            observacao      TEXT NULL,
            PRIMARY KEY (data, programacao_id)) WITHOUT ROWID");

        $db->exec("CREATE TABLE farol_alerta (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            data_agenda     TEXT NOT NULL,
            programacao_id  INTEGER NOT NULL,
            planta_id       INTEGER NOT NULL,
            tipo            TEXT NOT NULL CHECK (tipo IN ('proximo','atrasado','pendente_fim')),
            mensagem        TEXT NOT NULL,
            momento         TEXT NOT NULL,              -- quando a situação começou
            criado_em       TEXT NOT NULL,
            anunciado_em    TEXT NULL,                  -- sirene/voz já tocadas (ou dispensadas)
            UNIQUE (data_agenda, programacao_id, tipo))");
        // Recebimento completo já no primeiro ciclo depois da atualização.
        $db->exec("DELETE FROM sync_state WHERE k = 'farol_historico_em'");
    },
];
