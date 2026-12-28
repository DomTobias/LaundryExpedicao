-- Tabelas de Referência (Cadastros)
CREATE TABLE cliente (
    id INTEGER PRIMARY KEY,
    data DATETIME,
    nome TEXT,
    synced INTEGER DEFAULT 1
);

CREATE TABLE item (
    id INTEGER PRIMARY KEY,
    data DATETIME,
    nome TEXT,
    synced INTEGER DEFAULT 1
);

CREATE TABLE tara (
    id INTEGER PRIMARY KEY,
    data DATETIME,
    valor REAL,
    synced INTEGER DEFAULT 1
);

CREATE TABLE operador (
    id INTEGER PRIMARY KEY,
    data DATETIME,
    nome TEXT,
    synced INTEGER DEFAULT 1
);

CREATE TABLE processo (
    id INTEGER PRIMARY KEY,
    data DATETIME,
    nome TEXT,
    synced INTEGER DEFAULT 1
);

-- Tabelas de Movimentação (Registros)
CREATE TABLE pesagem (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    data DATETIME,
    valor_bruto REAL,
    valor_liquido REAL,
    id_tara INTEGER,
    id_cliente INTEGER,
    id_item INTEGER,
    synced INTEGER DEFAULT 0,
    data_sync DATETIME,
    FOREIGN KEY (id_tara) REFERENCES tara(id),
    FOREIGN KEY (id_cliente) REFERENCES cliente(id),
    FOREIGN KEY (id_item) REFERENCES item(id)
);

CREATE TABLE secagem (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    data DATETIME,
    secadora TEXT,
    id_operador INTEGER,
    id_processo INTEGER,
    synced INTEGER DEFAULT 0,
    data_sync DATETIME,
    FOREIGN KEY (id_operador) REFERENCES operador(id),
    FOREIGN KEY (id_processo) REFERENCES processo(id)
);

-- Tabela de Log de Sincronização
CREATE TABLE sync_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tabela TEXT,
    id_registro INTEGER,
    operacao TEXT, -- INSERT / UPDATE
    payload TEXT,
    status INTEGER DEFAULT 0,
    tentativas INTEGER DEFAULT 0,
    data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP
);