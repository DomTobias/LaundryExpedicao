<?php
/**
 * SyncTables — catálogo das tabelas sincronizadas (fonte única de verdade para
 * migrações, triggers da fila e motor de sincronização).
 *
 * A ordem do array é a ordem de dependência (pais antes dos filhos).
 *
 * kind:
 *   cadastro  → dados centrais (clientes, itens, taras, operadores, processos)
 *   movimento → lançamentos operacionais (pesagem, secagem, peso de entrada, limpeza)
 * date_col: coluna de data de negócio usada na janela de varredura.
 * cols:     colunas de negócio sincronizadas (as demais colunas do MySQL, como
 *           cliente.contrato_id, são preservadas e nunca sobrescritas).
 * fk:       coluna → tabela pai (sincronizadas via UUID, nunca via ID).
 */
final class SyncTables
{
    public const TABLES = [
        'cliente'  => ['kind' => 'cadastro', 'date_col' => 'data', 'cols' => ['data', 'nome'],  'fk' => []],
        'item'     => ['kind' => 'cadastro', 'date_col' => 'data', 'cols' => ['data', 'nome'],  'fk' => []],
        'tara'     => ['kind' => 'cadastro', 'date_col' => 'data', 'cols' => ['data', 'valor'], 'fk' => []],
        'operador' => ['kind' => 'cadastro', 'date_col' => 'data', 'cols' => ['data', 'nome'],  'fk' => []],
        'processo' => ['kind' => 'cadastro', 'date_col' => 'data', 'cols' => ['data', 'nome'],  'fk' => []],
        'pesagem'  => [
            'kind' => 'movimento', 'date_col' => 'data',
            'cols' => ['data', 'valor_bruto', 'valor_liquido', 'id_tara', 'id_cliente', 'id_item'],
            'fk'   => ['id_tara' => 'tara', 'id_cliente' => 'cliente', 'id_item' => 'item'],
        ],
        'secagem'  => [
            'kind' => 'movimento', 'date_col' => 'data',
            'cols' => ['data', 'secadora', 'id_operador', 'id_processo'],
            'fk'   => ['id_operador' => 'operador', 'id_processo' => 'processo'],
        ],
        'peso_entrada' => [
            'kind' => 'movimento', 'date_col' => 'data_hora',
            'cols' => ['data_hora', 'id_cliente', 'peso_kg', 'observacao'],
            'fk'   => ['id_cliente' => 'cliente'],
        ],
        'limpeza_felpas' => [
            'kind' => 'movimento', 'date_col' => 'data_hora',
            'cols' => ['data_hora', 'id_operador', 'secadora'],
            'fk'   => ['id_operador' => 'operador'],
        ],
    ];

    public static function names(): array { return array_keys(self::TABLES); }

    public static function def(string $table): array
    {
        if (!isset(self::TABLES[$table])) {
            throw new InvalidArgumentException("Tabela não sincronizada: $table");
        }
        return self::TABLES[$table];
    }

    /** Expressão SQLite que gera um UUID v4. */
    public const SQLITE_UUID = "(lower(hex(randomblob(4))) || '-' || lower(hex(randomblob(2))) || '-4' || substr(lower(hex(randomblob(2))),2) || '-' || substr('89ab', 1 + (abs(random()) % 4), 1) || substr(lower(hex(randomblob(2))),2) || '-' || lower(hex(randomblob(6))))";

    /** Timestamp UTC com milissegundos (fila/estado). */
    public const SQLITE_NOW_UTC = "strftime('%Y-%m-%d %H:%M:%f','now')";
}
