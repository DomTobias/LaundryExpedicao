# Dependências — LaundryProduction Desktop

Revisão: 2026-11-14 (versão 1.1.0). Todas as dependências distribuídas vêm de fontes oficiais,
são redistribuíveis e funcionam offline. Nada é baixado na máquina do usuário, exceto o WebView2
Runtime quando ele não existir (instalador oficial da Microsoft).

## Distribuídas com o aplicativo

| Componente | Versão | Origem | Licença | Uso |
|---|---|---|---|---|
| PHP NTS x64 (VS17) | 8.5.12 | windows.php.net (SHA-256 de `releases.json`) | PHP License 3.01 | Servidor da interface, sincronização, migrações |
| ↳ extensões | pdo_sqlite (SQLite 3.53.4), pdo_mysql (mysqlnd 8.5.12), mbstring, openssl (OpenSSL 3.5.9), ffi, opcache | pacote oficial do PHP | PHP / OpenSSL Apache 2.0 / SQLite domínio público | Somente as extensões usadas são copiadas |
| Python embeddable x64 | 3.13.17 | python.org (SHA-256 fixado + assinatura Authenticode da PSF verificada) | PSF License | Ponte de impressão — **somente biblioteca padrão** (`ctypes`, `http.server`) |
| Microsoft Visual C++ runtime (`vcruntime140.dll`, `vcruntime140_1.dll`) | do Python 3.13.17 | Microsoft (via pacote Python) | Redistribuível Microsoft | Necessário ao PHP (VS17) |
| WebView2 Runtime (bootstrapper) | Evergreen | Microsoft | Termos de distribuição do WebView2 | Janela do aplicativo; instalado só se ausente |
| Chart.js | 4.4.1 | Projeto Chart.js | MIT | Gráficos do dashboard (`Views/vendor/js/`) |
| chartjs-plugin-datalabels | 2.2.0 | Projeto chartjs | MIT | Rótulos dos gráficos |
| DM Sans, JetBrains Mono, Syne | — | Google Fonts | SIL Open Font License 1.1 | Fontes locais (`Views/vendor/fonts/`) |
| Material Icons / Material Symbols | — | Google | Apache 2.0 | Ícones locais |

### Crates Rust (compiladas no executável)

| Crate | Versão | Licença |
|---|---|---|
| tauri | 2.12.5 | MIT / Apache-2.0 |
| tauri-plugin-single-instance | 2.5.5 | MIT / Apache-2.0 |
| serde / serde_json | 1.0.229 / 1.0.154 | MIT / Apache-2.0 |
| iana-time-zone | 0.1.65 | MIT / Apache-2.0 |
| getrandom | 0.2.17 | MIT / Apache-2.0 |
| windows-sys | 0.59.0 | MIT / Apache-2.0 |

Lista completa e fixada em `desktop/src-tauri/Cargo.lock` (453 crates, incluindo dependências de
outras plataformas que não são compiladas no Windows).

## Somente para desenvolvimento e build

| Ferramenta | Versão usada | Observação |
|---|---|---|
| Rust (MSVC) | 1.99.1 | CRT estático (`.cargo/config.toml`) |
| Visual Studio Build Tools 2022 (C++) | — | Linker MSVC |
| Node.js / npm | 22.20 / 10.9 | Só para executar o Tauri CLI |
| @tauri-apps/cli | 2.12.4 | `desktop/package-lock.json` |
| tauri-build | 2.7.4 | Build script Rust |
| NSIS | baixado pelo Tauri CLI | Gera o instalador |
| PHP 8.5 local | opcional | Rodar os testes |

## Auditoria (2026-11-14)

| Verificação | Resultado |
|---|---|
| `npm audit` | 0 vulnerabilidades |
| `cargo audit` (RustSec, 1509 avisos) | **0 vulnerabilidades**. 5 avisos informativos, todos em crates que **não são compiladas no Windows**: `glib 0.18.5` (unsound, RUSTSEC-2024-0429), `zbus_names`, `zvariant`, `zvariant_derive` (sem manutenção, RUSTSEC-2026-0370/0371/0372) — dependências Linux do Tauri; `proc-macro-error` (sem manutenção, RUSTSEC-2024-0370) — só em tempo de compilação. Sem correção disponível no Tauri 2.12. |
| PHP | 8.5.12 é a versão mais recente do ramo 8.5 publicada em `releases.json` na data do build. |
| Python | Atualizado de 3.13.14 para **3.13.17**, a última 3.13 com pacote embeddable. O ramo 3.13 entrou em fase só de correções de segurança, sem binários para Windows (3.13.18+). **Próxima atualização deve migrar para 3.14.x** (a ponte usa só biblioteca padrão; rodar `PrinterTest` e `ApiTest` após a troca). |
| Chart.js 4.4.1 / datalabels 2.2.0 | Sem CVEs conhecidos; executados apenas localmente com dados do próprio aplicativo. |

## Removidas em relação à versão web

| Dependência | Motivo |
|---|---|
| `flask`, `python-escpos`, `pywin32` (instaladas por `pip` em tempo de execução) | Ponte reescrita com biblioteca padrão + `ctypes`; nada é instalado na máquina do usuário |
| Google Fonts, Material Icons e cdnjs via CDN | Copiados para `Views/vendor/` (funciona offline, sem requisições externas) |
| MySQL obrigatório para operar | Substituído por SQLite local + sincronização |

Os arquivos de `print-bridge/legacy/` e `print/print.py` são da versão web e **não** são empacotados.

## Como atualizar

- **PHP:** `desktop\scripts\fetch-runtimes.ps1` pega sempre a versão mais recente do ramo
  (`-PhpBranch 8.5`) com o SHA-256 oficial. Rodar o build e os testes.
- **Python:** adicionar a versão e o SHA-256 oficial em `$KnownPythonHashes` e passar
  `-PythonVersion`; o script também confere a assinatura da PSF.
- **Crates/npm:** `cargo update` / `npm update` em `desktop/`, depois `cargo audit` e `npm audit`.
