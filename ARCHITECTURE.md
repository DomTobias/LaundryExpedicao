# Arquitetura — LaundryProduction Desktop

O aplicativo é um **invólucro nativo (Tauri 2 / Rust)** que inicia três serviços locais e mostra a
interface web original numa janela WebView2. Não há servidor na rede: tudo roda no próprio computador,
em `127.0.0.1`, com portas aleatórias.

## Componentes

```mermaid
flowchart LR
    subgraph EXE["LaundryProduction.exe (Tauri 2 / Rust)"]
        L[Launcher<br/>instância única, Job Object,<br/>supervisão e logs]
        W[Janela WebView2]
    end
    subgraph PF["C:\Program Files\LaundryProduction"]
        PHP[php.exe -S 127.0.0.1:porta<br/>router.php → Controllers → Models]
        WK[php.exe worker.php<br/>serviço de sincronização]
        PY[pythonw.exe server.py<br/>ponte de impressão]
    end
    subgraph DATA["%LOCALAPPDATA%\LaundryProduction"]
        DB[(laundry.db<br/>SQLite WAL)]
        CFG[config.json / printer.json]
        LOG[logs\ · backups\]
    end
    MY[(MySQL central<br/>porta 3306)]
    SP[[Spooler do Windows<br/>impressora ESC/POS]]

    L -- inicia e supervisiona --> PHP & WK & PY
    W -- HTTP + cookie de sessão --> PHP
    PHP --> DB
    PHP -- HTTP + X-LP-Token --> PY
    WK --> DB
    WK -- TCP 3306 --> MY
    PY -- winspool.drv --> SP
    PHP & WK --> CFG
    L & PHP & WK & PY --> LOG
```

| Camada | Onde | Responsabilidade |
|---|---|---|
| Launcher | `desktop/src-tauri/src/main.rs` | Pasta de dados, migração do banco, inicia/supervisiona serviços, janelas, encerramento |
| Interface | `Views/` | Telas originais; fontes, ícones e Chart.js locais em `Views/vendor/`; indicador de conexão em `Views/desktop/` |
| Roteador | `router.php` | Controle de acesso (token, Host, Origin), estáticos só de `/Views`, rotas de API e telas |
| Controllers / Models | `Controllers/`, `Models/` | API JSON; SQL portável (helpers em `Services/Database/Sql.php`) |
| Banco local | `Config/database.php`, `Services/Database/` | SQLite (PDO, WAL, chaves estrangeiras), migrações versionadas, backups |
| Sincronização | `Services/Sync/` | Fila persistente, UUID, idempotência, conflitos, varredura de alterações legadas |
| Impressão | `Services/Printer/`, `print-bridge/server.py` | Comprovante montado em PHP; o serviço Python só conversa com o spooler |
| Instalador | `desktop/src-tauri/tauri.conf.json`, `desktop/src-tauri/windows/hooks.nsh` | NSIS x64 por máquina, migração da instalação 1.0.x por usuário |

## Inicialização e encerramento

```mermaid
sequenceDiagram
    autonumber
    participant U as Usuário
    participant L as Launcher (Rust)
    participant M as php.exe cli.php migrate
    participant P as php.exe -S (web)
    participant S as worker / ponte de impressão
    participant W as WebView2

    U->>L: abre LaundryProduction.exe
    L->>L: instância única (foca a janela existente)
    L->>W: janela com splash (tauri://)
    L->>L: cria %LOCALAPPDATA%\LaundryProduction, gera tokens aleatórios
    L->>M: migração (backup pre-migration antes de alterar o esquema)
    M-->>L: código 0 (ou erro → mensagem na splash + logs)
    L->>P: inicia em porta livre de 127.0.0.1 (LP_UI_TOKEN)
    loop até 20 s (3 portas)
        L->>P: GET /api/app/health (X-LP-Token)
    end
    L->>S: inicia worker de sincronização e ponte de impressão
    L->>W: navega para /home?lp_token=…
    W->>P: troca o token por cookie HttpOnly e é redirecionada para /home
    loop a cada 2 s
        L->>L: reinicia serviço que caiu (máx. 5 por minuto)
    end
    U->>W: fecha a janela ou botão Sair
    L->>P: encerra todos os filhos (Job Object garante, mesmo em falha)
```

Pontos importantes:
- Os processos filhos são criados com `CREATE_NO_WINDOW` (sem console) e associados a um
  **Job Object** com `KILL_ON_JOB_CLOSE`: se o aplicativo terminar por qualquer motivo, o Windows
  encerra os filhos — nada fica órfão.
- A WebView só navega para a própria aplicação (`127.0.0.1:<porta>`); links externos são bloqueados.
- Só `/dashboard` pode abrir em janela própria (comando `open_window`, com lista de permissões).

## Banco local

- SQLite em modo WAL, `foreign_keys=ON`, `busy_timeout=10 s`.
- Migrações em `database/migrations/` controladas por `PRAGMA user_version` + `schema_migrations`;
  backup automático antes de migrar. O banco legado da versão web é convertido preservando IDs.
- Datas gravadas no horário local do Windows (o launcher passa o fuso do sistema em `LP_TZ`).

## Sincronização

```mermaid
flowchart TB
    A[Tela grava no SQLite] -->|mesma transação| T[Trigger insere em sync_queue<br/>op_uuid, UUID do registro, payload]
    T --> Q{Worker: fila a cada 1 s}
    Q -->|MySQL acessível| P[Envia operação]
    P --> C{Já aplicada?<br/>lp_sync_applied_ops}
    C -->|sim| D[Marca done]
    C -->|não| X{Registro mudou no central<br/>depois da última versão conhecida?}
    X -->|não| AP[Aplica + registra op_uuid<br/>COMMIT no MySQL] --> D
    X -->|sim| CF[Central prevalece<br/>versão local salva em sync_conflict] --> D
    Q -->|sem conexão| R[Fica pendente<br/>reconexão 5 s → 60 s]
    P -->|erro de dados| E[Nova tentativa com espera exponencial<br/>após 10: status erro]
    PU[Pull incremental a cada 30 s<br/>varredura de alterações legadas a cada 2 min] --> L2[Aplica no SQLite<br/>sem reenfileirar]
```

- **Identidade:** cada registro tem um UUID. O central guarda o vínculo UUID ↔ ID em `lp_sync_map`;
  chaves estrangeiras trafegam como UUID. IDs locais e centrais podem diferir.
- **Idempotência:** `op_uuid` registrado em `lp_sync_applied_ops` na mesma transação da escrita —
  reenvios nunca duplicam.
- **Dois sentidos** para todas as tabelas (cadastros e movimentações).
- **Banco central compartilhado:** nenhuma tabela existente é alterada; são criadas apenas
  `lp_sync_map`, `lp_sync_tombstone`, `lp_sync_applied_ops` (e as tabelas de negócio só se não
  existirem). Colunas exclusivas do central (ex.: `cliente.contrato_id`) nunca são sobrescritas.
- **Alterações de outros sistemas** no MySQL são detectadas por hash a cada 2 minutos
  (movimentações: últimos 45 dias, `scan_window_days`).
- Conexão com timeouts curtos: 3 s para conectar, 10 s para leitura; heartbeat a cada 15 s.

Parâmetros em `config.json` → `sync`: `heartbeat_seconds`, `pull_seconds`, `scan_seconds`,
`scan_window_days`, `batch_size`, `pull_page`, `max_attempts`.

## Impressão

```mermaid
sequenceDiagram
    participant W as Tela (WebView)
    participant P as PHP (PrintController)
    participant B as Ponte Python (127.0.0.1, token)
    participant S as Spooler do Windows
    W->>P: POST /api/print/pesagem {id}
    P->>P: ReceiptBuilder monta ESC/POS (printer.json)
    P->>B: POST /print {printer, data_b64} + X-LP-Token
    B->>S: verifica impressora (existe, não offline/pausada/erro)
    B->>S: OpenPrinter/StartDoc/WritePrinter (RAW)
    loop até 8 s
        B->>S: GetJob (acompanha o trabalho)
    end
    B-->>P: impresso | erro (trabalho removido) | sem confirmação
    P-->>W: mensagem ao usuário
```

## Empacotamento

| Item | Escolha | Motivo |
|---|---|---|
| Casca nativa | Tauri 2 (Rust) + WebView2 | Executável pequeno, usa o WebView2 do Windows, sem Chromium próprio |
| Instalador | NSIS gerado pelo Tauri | Nativo da stack; suporta por máquina, hooks, atualização por cima e desinstalação pelo Windows. MSI/WiX também é suportado pelo Tauri, mas sem os hooks já usados aqui; MSIX exige assinatura para instalar e virtualiza escritas em AppData, o que esconderia a pasta de dados |
| Runtimes | PHP NTS x64 (windows.php.net) e Python embeddable (python.org) | Oficiais, redistribuíveis, verificados por SHA-256; sem `pip` em tempo de execução |
| VC++ runtime | `vcruntime140*.dll` do Python embeddable copiadas para o PHP; Rust com CRT estático | Não exige o VC++ Redistributable instalado |
| WebView2 | `embedBootstrapper` | Já presente no Windows 11/10 atualizado; instala só se faltar (exige internet nesse caso). Para ambiente 100% offline, trocar para `offlineInstaller` em `tauri.conf.json` (o instalador cresce mais de 100 MB) |
