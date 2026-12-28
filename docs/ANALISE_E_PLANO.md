# Laundry Production — Análise técnica inicial e plano de migração para desktop

Data da análise: 2026-11-08
Origem analisada: versão web original do Laundry Production (incluindo alterações não commitadas à época)
Backup do original: arquivo zip mantido localmente pelo responsável (fora do repositório)

---

## 1. Arquitetura original

| Camada | Implementação |
|---|---|
| Servidor | `php -S localhost:8080 -t . router.php` (ou Apache + `.htaccess`) |
| Roteador | `router.php` — front controller; serve estáticos, despacha `/api/*` para Controllers e `/<tela>` para Views. Remove o prefixo `/sistema`. |
| Controllers | 11 classes, respondem JSON (`success`, `data`, `message`). Sem SQL. |
| Models | 10 classes com PDO + SQL **específico do MySQL**. |
| Views | 17 telas PHP/HTML com CSS/JS próprios (sem layout compartilhado), `auto_home.js` (volta à home após 15 s sem interação). |
| Banco | MySQL `laundry` via `Config/database.php` (credencial fixa no código). |
| Impressão | `print-bridge/server.py` (HTTP 127.0.0.1:3131, ESC/POS, pywin32/escpos) iniciado sob demanda pelo PHP via `wscript iniciar.vbs`. `print/print.py` é uma versão antiga (ctypes + arquivo `print.txt`), não usada pelo roteador. |

### Funcionalidades encontradas (rotas reais)

| Tela | Rota | API usada |
|---|---|---|
| Home | `/home` | — (cards Secagem / Pesagem / Dashboard em nova aba) |
| Pesagem (hoje + stats) | `/pesagem` | `GET /api/pesagem`, `GET /api/pesagem/stats`, `DELETE /api/pesagem/{id}`, `POST /api/print/pesagem` |
| Cadastro/edição de pesagem | `/adicionarpesagem`, `/editarpesagem?id=` | `GET /api/pesagem/options`, `GET/POST/PUT /api/pesagem[/id]` |
| Histórico de pesagem | `/historicopesagem` | `GET /api/pesagem/historico`, `/stats` (filtro de período) |
| Peso de entrada | `/pesoentrada`, `/adicionarpesoentrada`, `/editarpesoentrada` | `GET/POST/PUT/DELETE /api/peso-entrada`, `/options` |
| Secagem | `/secagem`, `/adicionarsecagem`, `/editarsecagem`, `/historicosecagem` | `/api/secagem` (+ `stats`, `historico`, `options`) |
| Limpeza de felpas | `/limpezafelpas`, `/cadastrarlimpezafelpas` | `GET/POST/DELETE /api/limpeza-felpas`, `/options` |
| Cadastros | `/clientes`, `/item`, `/tara`, `/operadores`, `/processos` | CRUD `/api/cliente`, `/api/item`, `/api/tara`, `/api/operador`, `/api/processo` |
| Dashboard (6 slides, Chart.js) | `/dashboard`, `/dashboard/data` | JSON agregado (`DashboardController`) |
| Impressão | — | `GET /api/print/health`, `POST /api/print/pesagem` |

Observação: o README antigo cita `/print/secagem`, mas **não existe** impressão de secagem implementada — apenas pesagem.

## 2. Dependências externas (precisam ficar locais)

| Recurso | Onde |
|---|---|
| Google Fonts **DM Sans** (400–700) + **JetBrains Mono** (400/600) | 16 views + `@import` em `pesagem.css` e `secagem.css` |
| Google Fonts **Syne** (400–700) + **JetBrains Mono** (400/500) | `dashboard.php` |
| **Material Icons** e **Material Symbols Outlined** | `index.html` (ícones `scale`, `laundry`, `insert_chart`) |
| **Chart.js 4.4.1** (cdnjs) | `dashboard.php` |
| **chartjs-plugin-datalabels 2.2.0** (cdnjs) | `dashboard.php` |
| Python + `pywin32`/`python-escpos` instalados via `pip` em tempo de execução | `print-bridge/iniciar.bat` |
| SVGs locais `Views/img/*.svg`, `icon.ico` | já locais — preservar |

## 3. SQL específico do MySQL

| Construção | Arquivos |
|---|---|
| `DATE_FORMAT(col, '%d/%m/%Y …')` | Cliente, Item, Tara, Operador, Processo, Pesagem, Secagem, PesoEntrada, LimpezaFelpas, Dashboard |
| `CURDATE()`, `CURDATE() - INTERVAL 6 DAY` | Pesagem, Secagem, LimpezaFelpas, Dashboard |
| `REPLACE(FORMAT(x, 2), '.', ',')` | Pesagem (`kg`) — produz `1,234,56` para valores ≥ 1000 (bug latente) |
| `DAYNAME()`, `MINUTE()`, `TIME()`, `LPAD()`, `CONCAT()` | Dashboard |
| Defaults `CURRENT_TIMESTAMP` no servidor (data das pesagens/secagens/cadastros) | Inserts não enviam `data` |

## 4. Dependências de internet, caminhos absolutos e serviços externos

- Fontes, ícones e Chart.js via CDN → a tela fica sem ícones e o dashboard **não funciona** offline.
- `Config/config.json` com `python_path` absoluto de outra máquina (`C:\Users\<usuário>\...`).
- `print-bridge/config.json` com impressora `"USB"` + VID/PID fixos; fallback para impressora padrão do Windows.
- `iniciar.bat` faz `pip install` (exige internet) e abre console.
- `PrintController` inicia o bridge via `popen("wscript …")` a cada falha de health → processo órfão, sem controle de ciclo de vida.
- `dashboard.php` usa `DATA_URL = '/sistema/dashboard/data'` (funciona porque o roteador remove `/sistema`).
- Link do Dashboard usa `target="_blank"` (precisa de tratamento numa WebView).
- Banco MySQL é obrigatório: qualquer queda gera `die()` com mensagem contendo detalhes do erro.

## 5. Inconsistências entre Models e bancos

| Item | Situação |
|---|---|
| `peso_entrada` | Usada por Model/Controller/Dashboard; existe só em `database/peso_entrada.sql` (MySQL). **Ausente** em `modulagem_sqlite3.sql` e no `.db`. |
| `limpeza_felpas` | Usada por Model/Controller; **não existe em nenhum arquivo SQL** do repositório. Colunas inferidas do código: `id, data_hora, id_operador, secadora`. |
| `.db` SQLite existente | Estrutura com `synced`/`data_sync` e `sync_log`, porém **0 registros em todas as tabelas**; sem `NOT NULL`, sem defaults de data, `PRAGMA user_version = 0`. |
| `sync_log` legado | Sem tabela de destino central, sem UUID, sem tratamento de exclusão → insuficiente para sincronização idempotente. |
| Cadastros SQLite | `id INTEGER PRIMARY KEY` sem AUTOINCREMENT e com `synced DEFAULT 1` — pensado como cópia dos IDs do MySQL. |
| `Config/database.php` vs `require 'Config/Database.php'` / `config/database.php` | Diferença de maiúsculas (funciona só em Windows). |
| `CURRENT_TIMESTAMP` no SQLite | É **UTC** — usar sem ajuste deslocaria todas as datas operacionais em −4/−3 h. |
| Exclusão de cadastro com movimentações | No MySQL falha por FK com erro 500 genérico. |
| Formato `kg` (FORMAT+REPLACE) | Separador de milhar vira vírgula. |

## 6. Ambiente de build encontrado

- PHP 8.5 (C:\php) com pdo_sqlite/pdo_mysql/mbstring; Python 3.13; Node 22; WebView2 157.
- **Rust e MSVC Build Tools ausentes** (necessários para Tauri 2) — instalação via winget.
- MySQL em 127.0.0.1:3306 **aceita TCP mas não responde ao handshake** no momento da análise → o timeout de conexão precisa cobrir leitura (`default_socket_timeout`, `mysqlnd.net_read_timeout`), não só `PDO::ATTR_TIMEOUT`.
- Impressora `POS-80` instalada (USB001), atualmente **offline** — útil para validar o tratamento de impressora indisponível.

---

## 7. Plano de migração

1. **Cópia de trabalho** em `LaundryProduction_desktop` (original intocado + zip de backup).
2. **Recursos locais**: baixar fontes (woff2) e ícones para `Views/vendor/fonts`, Chart.js e datalabels para `Views/vendor/js`; trocar os `<link>`/`@import`/`<script>` CDN por arquivos locais. Nenhum CSS de layout alterado.
3. **Camada de dados** (`Services/Database`):
   - `Database::getConnection()` mantém a assinatura e passa a abrir o **SQLite local** (PDO, `foreign_keys=ON`, WAL, `busy_timeout`).
   - `Sql` (dialeto): `dateFormat`, `date`, `today`, `daysAgo`, `slot20` com implementação SQLite e MySQL; formatação numérica no PHP.
   - `Migrator` versionado (`PRAGMA user_version` + `schema_migrations`), backup automático antes de migrar, migração do `.db` legado preservando registros.
4. **Sincronização** (`Services/Sync`):
   - UUID em todas as tabelas; `remote_id`/`remote_updated_at` locais; colunas `uuid`, `updated_at`, `origin_device` adicionadas (somente aditivas) no MySQL + `sync_tombstone` e `sync_applied_ops`.
   - Fila persistente `sync_queue` alimentada por **triggers SQLite** na mesma transação da escrita (Models e Controllers não precisam conhecer a sincronização).
   - Worker PHP em processo separado: push imediato (verifica fila a cada 1 s, local), pull incremental por cursor (`updated_at`), heartbeat de conectividade com timeout curto, backoff exponencial.
   - Idempotência por `op_uuid` (tabela `sync_applied_ops` no MySQL) e por `uuid` do registro.
   - Conflitos: detecção por `updated_at` remoto vs. último conhecido; política **central vence**, versão local preservada em `sync_conflict` e exibida no painel.
5. **Indicador de conexão**: `Views/desktop/desktop.js` + CSS, pílula discreta (verde / vermelho / sincronizando / pendências) consultando `/api/sync/status` (lê só o SQLite) e painel com detalhes e botão de nova tentativa.
6. **Impressão**:
   - Montagem ESC/POS portada para PHP (`Services/Printer/ReceiptBuilder`) com o layout atual como modelo padrão — validado byte a byte contra o `server.py` original.
   - `print-bridge` reescrito só com biblioteca padrão + `ctypes` (sem pip): lista impressoras (`EnumPrintersW`), verifica status, envia RAW e acompanha o job (`GetJob`), token de acesso, validação de parâmetros.
   - Tela `/configuracoes/impressao`: impressoras do Windows, papel, colunas, margens, alinhamento, espaçamento, modelo, cabeçalho, rodapé, destaque do líquido, corte, prévia e teste.
7. **Desktop (Tauri 2)**: executável sem console; inicia PHP (`php -S` em porta livre de 127.0.0.1), worker e bridge com `CREATE_NO_WINDOW` dentro de um *Job Object* (morrem com o app), health-check, splash, instância única, supervisão/reinício, logs em `%LOCALAPPDATA%\LaundryProduction\logs`.
8. **Runtimes empacotados**: PHP NTS x64 oficial e Python embeddable oficial baixados por script com verificação SHA-256; VC++ runtime incluso.
9. **Instalador** NSIS (Tauri bundler) + versão portátil (zip); dados em `%LOCALAPPDATA%\LaundryProduction` (não são apagados na desinstalação/atualização).
10. **Testes** automatizados (PHP CLI) para banco, migração, sincronização (contra um schema MySQL de teste, nunca o `laundry` real) e impressão; testes manuais da interface.
