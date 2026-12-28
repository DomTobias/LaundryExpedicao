# LaundryExpedição: entendimento e plano

Data: 2026-12-28. Base: `LaundryProduction_desktop` (commit `12ae292`). Regras: `LaundryControl` (commit `2ca33f4`).
Os dois repositórios são só leitura e continuam sem alteração.

## 1. O que muda em relação ao LaundryProduction

| Fica | Sai | Entra |
|---|---|---|
| Launcher Tauri 2 (instância única, Job Object, supervisão, logs), PHP local, token de sessão, checagem de Host e Origin, estáticos só de `/Views`, DPAPI, migrações versionadas, backups, `worker.php`, `SyncState`, `CentralDb::connect` e tratamento de erros, `lp_sync_applied_ops` | Pesagem, secagem, felpas, peso de entrada, cadastros, dashboard, impressão (PHP, Python e ponte), `SyncEngine`, `SyncTables`, triggers de fila, criação de tabelas de negócio, `open_window`, `auto_home.js`, Chart.js, fontes Syne e Material | Tela única `/home` em 4 passos, `ExpedicaoController`/`ExpedicaoModel` locais, `Services/Sync/ExpedicaoSync.php`, porte de `FarolStatus` e de `garantirAgenda`/`validarDados`, migração 0001 própria, configurações do TI |

## 2. Fluxo dos dados

```
MySQL (LaundryControl)                         SQLite (este computador)
planta, operador, cliente,      a cada 30 s    planta, operador, rota_programada (todos os dias),
exp_rota_programacao, exp_agenda ───────────►  situacao_dia (hoje e ontem, válidas)
exp_expedicao (hoje e ontem)

                                 um por vez     expedicao + sync_queue (mesma transação,
exp_agenda (garantirAgenda) ◄─────────────────  next_attempt_at = +60 s, prazo do Desfazer)
exp_expedicao, exp_auditoria,
lp_sync_applied_ops (mesma transação)
```

## 3. Divergências e pontos que o prompt não cobre

Nenhum ponto do prompt contradiz o código. Encontrei estas diferenças e lacunas, com a decisão que vou seguir:

1. **Nomes das pastas.** Nesta máquina elas se chamam `LaundryProduction_desktop`, `LaundryControl` e `LaundryExpedicao` (onde está o prompt), e não `LaundryProduction_Desktop`, `Laundry-Control-` e `LaundryExpedicao_Desktop`. Vou usar as pastas que existem.
2. **`garantirAgenda` só gera agenda para planta ativa com `agenda_inicio` preenchido e `data >= agenda_inicio`.** Se a planta foi desativada, ou se o lançamento é de um dia anterior ao `agenda_inicio`, o porte não gera agenda. Nesse caso, criar só a linha do cliente iria contra a regra do item 7.1 do prompt. O lançamento fica em `erro` com uma mensagem para o TI, e ninguém cria a linha.
3. **"Hoje" em `garantirAgenda`.** No LaundryControl, "hoje" é o relógio do servidor web. No porte, vale o relógio deste computador (fuso do Windows). A diferença entre os relógios aparece nas configurações, com alerta acima de 5 minutos.
4. **Efeito colateral do porte.** Para o dia de hoje, `garantirAgenda` também atualiza horários e apaga da agenda os clientes que saíram da programação e não têm expedição. O LaundryControl já faz isso toda vez que alguém abre o painel, então o porte mantém o mesmo comportamento.
5. **Cliente que saiu da programação.** O passo 3 do envio insere só esse item na agenda existente. Para isso, os dados vêm da linha de `exp_rota_programacao`, que nunca é apagada, só fica com `ativo = 0`.
6. **"Enviando".** Para o Desfazer valer só enquanto o envio não começou, a fila ganha o estado `enviando`. Se o worker cair nesse estado, o item volta para `pendente` ao reiniciar. Isso é seguro porque o `op_uuid` impede duplicar.
7. **Conflito no indicador.** O prompt lista "Chame o TI" só para erro, serviço parado e falta de configuração. Conflito aparece nas configurações e não muda o indicador, porque nesse caso o dado do central já está certo.
8. **Variáveis e cookie internos.** O prefixo `LP_`/`lp_` passa a ser `LE_`/`le_` (variáveis de ambiente, cabeçalho do token, cookie). A exceção é `lp_sync_applied_ops`: a tabela é do central e o prompt pede para reaproveitá-la.
9. **Runtime VC++.** Sem Python no pacote, `fetch-runtimes.ps1` continua baixando o Python embeddable oficial (SHA-256 fixado), mas só para extrair `vcruntime140.dll` e `vcruntime140_1.dll`. As duas DLLs têm a assinatura da Microsoft conferida e são copiadas para a pasta do PHP. Nada de Python vai para o pacote.
10. **Teste com MySQL.** Existe um serviço MySQL80 nesta máquina, mas sem credenciais de teste. Na etapa 4 o teste usou **outra instância** MySQL 8.0, descartável, criada só para isso (pasta de dados temporária, porta 3407, só 127.0.0.1), com o banco `laundry_test` montado por `sql/expedicao.sql` e um usuário com exatamente as permissões do README. O serviço MySQL80 e os dados dele não foram tocados.
11. **`cliente` e `operador`** não estão em `sql/` do LaundryControl (são tabelas antigas). No banco de teste foram criadas só com as colunas usadas pela expedição.
12. **Bug encontrado nos testes e corrigido:** o PDO envia os parâmetros como texto, e no SQLite `número <= '60'` é sempre verdadeiro. O Desfazer valeria para sempre. A comparação passou a usar `CAST(? AS INTEGER)`.

## 4. Etapas

1. Entendimento (este documento).
2. Base: limpeza, identidade própria (nome, identificador, pasta de dados, ícone com caminhão, instalador sem `NSIS_HOOK_PREINSTALL`), tela inicial vazia.
3. Telas com dados de exemplo (`?demo=` no navegador de desenvolvimento): rota completa, cliente já lançado, nome longo, rota com 20 clientes, sem conexão. Capturas em 1024×680 e 1366×768. **Parada para aprovação.**
4. Banco local, envio e recebimento.
5. Testes, instalador e documentação.

## 5. Situação (2026-12-28)

Etapas 1 a 5 concluídas, com commits locais e sem push. O resultado de cada teste está no relatório final da conversa. Resumo:

- `tests/SecurityTest.php`: passou.
- `tests/ExpedicaoTest.php`, contra o MySQL de teste: passou, cobrindo os casos obrigatórios do prompt.
- `tests/ui/fluxo.mjs`, a tela num navegador headless: passou.
- O fluxo também foi exercitado ao vivo, com servidor e worker reais, queda e volta do MySQL de teste, e o executável de release com o PHP do pacote (DPAPI).
- **Não testado:** instalar e desinstalar ao lado do LaundryProduction. Exige administrador (UAC), e o roteiro está pronto em `desktop/scripts/teste-instalacao.ps1`.
