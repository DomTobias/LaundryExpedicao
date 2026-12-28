# Arquitetura — LaundryExpedição

Mesma base do LaundryProduction Desktop (Tauri 2 + PHP local + SQLite + serviço de envio),
reduzida a uma única tela. Sem framework na interface e sem dependência nova.

```
LaundryExpedicao.exe (Tauri 2, Rust)  ── janela WebView2 em tela cheia
 │  Job Object: filhos morrem junto; reinício automático (máx. 5/min); instância única
 ├─ php.exe cli.php migrate          migração do SQLite (termina em seguida)
 ├─ php.exe -S 127.0.0.1:<porta>     router.php → telas e API local (só SQLite)
 └─ php.exe worker.php               envio e recebimento com o MySQL central
                                          │
                       MySQL do LaundryControl (planta, operador, cliente, exp_*)
```

A interface **nunca espera a rede**: lê e grava só no SQLite. Quem fala com o MySQL é o worker.

## Pastas

| Pasta | Conteúdo |
|---|---|
| `router.php` | Segurança (Host, token, Origin, estáticos) e roteamento |
| `Config/` | `AppConfig` (dados, config.json, fuso), `Secret` (DPAPI), `database.php` (SQLite) |
| `Controllers/` | `ExpedicaoController` (tela e configurações), `SyncController` (estado, MySQL, backups) |
| `Services/Expedicao/` | `Lancamentos` (regras locais), `Regras` (validações = `validarDados`), `AgendaCentral` (porte do `garantirAgenda`), `FarolStatus` (cópia fiel) |
| `Services/Sync/` | `worker.php`, `ExpedicaoSync` (push/pull), `CentralDb` (conexão), `SyncState` |
| `Services/Database/` | `Migrator`, `Backup`, `cli.php` |
| `database/migrations/` | `0001_expedicao.php` |
| `Views/expedicao/` | A tela do operador (`index.php`, `expedicao.js`, `expedicao.css`; `demo.js` só no desenvolvimento) |
| `Views/configuracoes/` | Tela do TI |
| `desktop/` | Launcher Tauri, scripts de build, instalador NSIS, PHP empacotado |
| `tests/` | `SecurityTest`, `ExpedicaoTest` (MySQL de teste), `ui/fluxo.mjs` (navegador headless) |

## Tela do operador

Uma página (`/home`) com quatro passos trocados por JavaScript: peso → rota → cliente → salvo.
O estado vem de `GET /api/expedicao/estado` (a cada 5 s) e o indicador de conexão de
`GET /api/sync/status`. Tocar no cliente chama `POST /api/expedicao/lancar`; **"Salvo!" só aparece
depois da resposta de sucesso do SQLite**. Falha → "Não salvou. Toque de novo." com peso, rota e
cliente mantidos. Toque duplo: o cliente fica bloqueado enquanto grava, e o índice único local
recusa o segundo de qualquer forma.

Sem rotas: `estado` devolve `motivo_sem_rotas` (`Lancamentos::motivoSemRotas`, uma causa só, na
ordem mysql → sem_tabelas → erro_banco → aguardando_primeira_carga → sem_planta → escolher_planta →
operador → sem_programacao → sem_rota_hoje). Antes do primeiro recebimento o motivo vem do
`mysql_status` do worker; depois, da cópia local. A tela traduz em frase curta + código (README).
Enquanto não houver uma resposta válida de `estado`, o OK fica desligado; se uma atualização falhar
depois, as rotas já mostradas ficam. `POST /api/expedicao/atualizar` liga `force_sync` (botão
*Atualizar rotas agora*). Sair: `exit_app` do launcher, com confirmação (Enter e Esc = Não).

Peso: exibido com vírgula, enviado ao PHP como texto e convertido por `Regras::peso`
("1.234,5" = 1234.5), no máximo 2 casas, maior que zero e até 50.000 kg. Datas e horas vêm
sempre do PHP local (`date()`, fuso do Windows) — nunca de `toISOString()` (UTC).

## Banco local (SQLite, `0001_expedicao.php`)

| Tabela | Origem | Conteúdo |
|---|---|---|
| `planta`, `operador` | cópia do central | listas das configurações |
| `rota_programada` | cópia de `exp_rota_programacao` ativa | todos os dias da semana (funciona offline por dias); nome do cliente = `COALESCE(cliente.nome, cliente_nome)` |
| `situacao_dia` | cópia do central | expedições válidas (não canceladas) de hoje e de ontem, de qualquer origem |
| `expedicao` | este computador | lançamentos: uuid, programação, `data_agenda`, `data_hora` (toque), peso, operador, nomes da rota/cliente no momento, `status_envio` aguardando/enviado/conflito/erro |
| `sync_queue` | este computador | fila de envio (`pending`/`sending`/`done`/`error`/`conflict`) |
| `sync_state`, `sync_conflict` | este computador | estado do worker; conflitos para o TI |

**Cliente pronto** = está em `situacao_dia` **ou** tem lançamento local `aguardando`/`erro`.
O índice único parcial `uq_expedicao_pronto (data_agenda, programacao_id) WHERE status_envio IN
('aguardando','erro')` garante um lançamento por cliente/rota/dia. `enviado` fica de fora de
propósito: se o admin cancelar no LaundryControl, o cliente some de `situacao_dia` e volta a pendente.

Lançar = `expedicao` + `sync_queue` na **mesma transação**, com `next_attempt_at = agora + 60 s`.
Desfazer = apaga os dois numa transação, só se o item ainda está `pending` (o envio não começou) e
dentro de 60 s. "Tentar sincronizar novamente" (`ExpedicaoSync::reativar`) nunca adianta um item
para antes de `created_at + 60 s`.

**Virada da meia-noite:** entre 00:00 e 05:59 (`Regras::MADRUGADA_ATE`) a tela mostra primeiro as
rotas de ontem com saída a partir das 18:00 (`Regras::ONTEM_SAIDA_DESDE`) que ainda têm pendente,
com a etiqueta *Saída de ontem*; o lançamento grava `data_agenda` = dia da rota.

**Rotas de amanhã:** aparecem depois das de hoje (*Saída de amanhã*). O lançamento é gravado na hora
com `data_agenda` = amanhã e `next_attempt_at` = 00:00 local do dia da rota (`Regras::inicioDoDiaUtc`).
`pushUm` nunca pega item com `data_agenda` futura e `reativar` não o adianta: o LaundryControl só
gera agenda até hoje, e o envio na véspera viraria `erro`. O limite de um dia vem de
`validarDados` do LaundryControl (data/hora a partir da véspera da agenda).

## Envio e recebimento (`ExpedicaoSync`)

O genérico `SyncEngine` da base foi removido: as tabelas `exp_*` têm regras próprias.

**Receber** (a cada 30 s e logo ao conectar): `planta`, `operador`, programação ativa (com o nome
do cadastro de cliente) e situação de hoje e ontem; troca as cópias numa única transação local.
Se a programação vier vazia e já houver cópia, a cópia é mantida e o fato vai para o log. Também
guarda `SELECT NOW()` do servidor para mostrar a diferença de relógio.

**Enviar** (um por vez, itens vencidos):

1. Marca o item como `sending` (condicional: a partir daí o Desfazer não apaga mais).
2. Valida de novo (`Regras::validar` = `validarDados`) e confere que o operador existe no central.
3. `AgendaCentral::garantirAgenda(data, planta)` — gera a agenda do **dia inteiro**, igual ao
   LaundryControl: mesmo lock `GET_LOCK('laundry_exp_agenda', 5)`, mesmo cálculo de `saida_em` e
   `limite_em` (`FarolStatus` copiado sem alteração), dia passado já gerado fica congelado, nada
   antes de `planta.agenda_inicio` nem para planta inativa.
4. Transação no MySQL:
   - `op_uuid` já em `lp_sync_applied_ops` → já foi enviado: só confirma localmente;
   - acha `exp_agenda (data, programacao_id)`; se o dia tem agenda mas falta este item, inclui
     **só ele** (com a linha da programação, mesmo inativa); se o dia não tem agenda nenhuma →
     erro para o TI (nunca cria só a linha do cliente);
   - `INSERT exp_expedicao` (`data_hora` = hora do toque, `registrado_por_id` NULL,
     `registrado_por` = `Desktop: <computador>`; `agenda_ativa` é gerada pelo MySQL);
   - `INSERT exp_auditoria` (`expedicao`, `registrar`, `depois_json` com as chaves de
     `ExpedicaoModel::registrar`: data_hora, id_operador, peso_kg, observacao, agenda_id, cliente);
   - `INSERT lp_sync_applied_ops` e `COMMIT`.
5. Transação local: `enviado` + `remote_id` + `situacao_dia`.

**Conflito** (`uk_exp_expedicao_ativa`): vale o central. O lançamento local vira `conflito`, vai
para `sync_conflict` com quem lançou antes, e não é reenviado. O indicador continua *Tudo certo*.

**Falhas:** erro de rede → o item volta para `pending` sem contar tentativa e o worker reconecta
(5 → 60 s). Dado recusado → `erro` na hora (aparece nas configurações e o indicador mostra
*Chame o TI*). Outro erro → nova tentativa com espera crescente; vira `erro` após 10.
Queda entre o `COMMIT` no MySQL e a confirmação local → o item fica `sending`; ao reiniciar,
o worker o devolve para `pending` e o passo 4 reconhece o `op_uuid`: **não duplica**.

O aplicativo só cria `lp_sync_applied_ops` (mesma estrutura do LaundryProduction). Se faltar alguma
tabela do LaundryControl, não cria nada e mostra "Abra a tela Expedição no LaundryControl uma vez
para criar as tabelas".

## O que foi tirado da base

Telas e código de pesagem, secagem, felpas, peso de entrada, cadastros, dashboard e impressão;
ponte de impressão e Python (ficaram só `vcruntime140*.dll` na pasta do PHP); `SyncEngine`,
`SyncTables` e a criação de tabelas de negócio no MySQL; comando `open_window` e janela do dashboard;
`NSIS_HOOK_PREINSTALL` (que mexia em outra instalação).

Mantido sem alteração de comportamento: token de sessão, checagem de Host e Origin, senha com DPAPI,
estáticos só de `/Views`, consultas parametrizadas, logs sem senha, backups e migrações.
