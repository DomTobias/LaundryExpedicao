-- Execute uma vez no banco 'laundry'
CREATE TABLE IF NOT EXISTS peso_entrada (
    id          INT           AUTO_INCREMENT PRIMARY KEY,
    data_hora   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_cliente  INT           NOT NULL,
    peso_kg     DECIMAL(10,2) NOT NULL,
    observacao  VARCHAR(255)  NULL,
    FOREIGN KEY (id_cliente) REFERENCES cliente(id)
);

CREATE INDEX idx_pe_cliente_data ON peso_entrada (id_cliente, data_hora);
