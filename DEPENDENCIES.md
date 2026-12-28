# Dependências — LaundryExpedição

Revisão: 2026-12-28 (versão 1.0.0). Nenhuma dependência nova em relação ao LaundryProduction
Desktop; várias foram retiradas. Tudo o que é distribuído vem de fonte oficial, é redistribuível e
funciona offline. Na máquina do usuário só o WebView2 Runtime pode ser baixado, e só se faltar.

## Distribuídas com o aplicativo

| Componente | Versão | Origem | Licença | Uso |
|---|---|---|---|---|
| PHP NTS x64 (VS17) | 8.5.12 | windows.php.net (SHA-256 de `releases.json`) | PHP License 3.01 | Servidor da interface, envio/recebimento, migrações |
| ↳ extensões | pdo_sqlite, pdo_mysql (mysqlnd), mbstring, openssl, ffi (OPcache já vem embutido no PHP 8.5) | pacote oficial do PHP | PHP / OpenSSL Apache 2.0 / SQLite domínio público | Só as extensões usadas |
| `vcruntime140.dll`, `vcruntime140_1.dll` | do Python embeddable 3.13.17 | Microsoft (extraídas do pacote oficial do Python; SHA-256 do pacote e assinatura Microsoft conferidos) | Redistribuível Microsoft | Necessárias ao PHP (VS17); ficam na pasta do PHP |
| WebView2 Runtime (bootstrapper) | Evergreen | Microsoft | Termos de distribuição do WebView2 | Janela; instalado só se ausente |
| DM Sans, JetBrains Mono | — | Google Fonts | SIL Open Font License 1.1 | Fontes locais (`Views/vendor/fonts/`) |

### Crates Rust (compiladas no executável)

| Crate | Versão | Licença |
|---|---|---|
| tauri | 2.12.5 | MIT / Apache-2.0 |
| tauri-plugin-single-instance | 2.5.5 | MIT / Apache-2.0 |
| serde / serde_json | 1.0.229 / 1.0.154 | MIT / Apache-2.0 |
| iana-time-zone | 0.1.65 | MIT / Apache-2.0 |
| getrandom | 0.2.17 | MIT / Apache-2.0 |
| windows-sys | 0.59.0 | MIT / Apache-2.0 |

Lista completa e fixada em `desktop/src-tauri/Cargo.lock`.

## Somente para desenvolvimento e build

| Ferramenta | Versão usada | Observação |
|---|---|---|
| Rust (MSVC) | 1.99.1 | CRT estático (`.cargo/config.toml`) |
| Visual Studio Build Tools 2022 (C++) | — | Linker MSVC |
| Node.js / npm | 22.20 | Tauri CLI; `tests/ui/fluxo.mjs` usa só o WebSocket nativo do Node 22 |
| @tauri-apps/cli | 2.12.4 | `desktop/package-lock.json` |
| NSIS | baixado pelo Tauri CLI | Gera o instalador |
| Python 3 + Pillow | 3.13 / 11.3 | Só para regerar o ícone e as imagens do instalador (`app-icon.py`, `installer-art.py`) |
| PHP 8.5 local | opcional | Rodar os testes |
| Edge ou Chrome | — | Capturas de tela e teste da tela em modo headless |
| MySQL 8 | — | Banco de teste para `ExpedicaoTest` (nunca o de produção) |

## Retiradas em relação ao LaundryProduction

| Dependência | Motivo |
|---|---|
| Python embeddable (pacote inteiro) | A ponte de impressão saiu; ficaram só as duas DLLs do VC++ que o PHP usa |
| Chart.js, chartjs-plugin-datalabels | O dashboard saiu |
| Syne, Material Icons / Material Symbols | Não usados pela tela da expedição |

## Como atualizar

- **PHP:** `desktop\scripts\fetch-runtimes.ps1` pega a versão mais recente do ramo (`-PhpBranch 8.5`)
  com o SHA-256 oficial. Rode o build e os testes.
- **VC++:** `fetch-runtimes.ps1 -PythonVersion <versão>` com o SHA-256 oficial em `$KnownPythonHashes`;
  o script confere a assinatura da Microsoft nas DLLs e não deixa o resto do Python no pacote.
- **Crates/npm:** `cargo update` / `npm update` em `desktop/`, depois `cargo audit` e `npm audit`.
