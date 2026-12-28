# Segurança — LaundryExpedição

Modelo de segurança, comportamento observável no sistema (para homologação em Cortex XDR, Rapid7 e
similares) e limitações conhecidas. O aplicativo **não** usa ocultação, injeção, ofuscação nem
desativa mecanismos de segurança; todos os processos e arquivos estão listados abaixo.

## Modelo de segurança

Controles herdados do LaundryProduction Desktop e mantidos sem alteração:

| Ameaça | Controle |
|---|---|
| Outro processo ou usuário do mesmo computador usando a API local | Token de sessão aleatório (192 bits) por execução, gerado pelo launcher. A WebView recebe o token uma vez (`?le_token=`) e passa a usar o cookie `le_session` `HttpOnly; SameSite=Strict`; o launcher usa `X-LE-Token`. Sem token → 403. |
| Sites externos acessando o servidor local (CSRF / DNS rebinding) | Servidor só em `127.0.0.1`, porta aleatória; `Host` precisa ser loopback; escrita com `Origin` de outro host é recusada; sem CORS. |
| Exposição de arquivos internos (`.php`, `.db`, `config.json`) | Só estáticos dentro de `Views/` com extensões permitidas, depois de `realpath` (impede `..`). |
| Vazamento da senha do MySQL | DPAPI (usuário Windows) no `config.json`; nunca volta para a interface nem vai para log (mensagens filtradas). A senha salva só é reutilizada para o **mesmo** servidor/porta/usuário. |
| Injeção de SQL | Prepared statements em todas as consultas (SQLite e MySQL); nomes de tabela vêm de listas fixas. |
| Injeção de HTML | Nomes de rota e cliente são escapados antes de ir para a tela. |
| Navegação da WebView | Só a própria aplicação local. Único comando nativo exposto: `exit_app` (botão Sair). |
| Adulteração dos binários | Instalação em `C:\Program Files\LaundryExpedicao` (gravável só por administradores). Runtimes de fontes oficiais com SHA-256 conferido no build; as DLLs do VC++ têm a assinatura da Microsoft conferida. |
| Dados sensíveis no repositório | `.gitignore` exclui bancos, dados, logs, segredos e o arquivo do prompt; o build recusa empacotar `Config/config.json` com credenciais e remove `demo*.js`. |

Mudanças em relação ao LaundryProduction:
- Sem ponte de impressão e sem Python (menos um processo e um interpretador).
- Sem `open_window`: a WebView tem uma janela só.
- O instalador não executa nada antes de instalar (`NSIS_HOOK_PREINSTALL` vazio) e não toca na
  instalação nem nos dados do LaundryProduction.
- O usuário MySQL precisa de bem menos permissões (ver README): leitura do cadastro e da
  programação, gravação só em `exp_agenda`, inserção em `exp_expedicao`/`exp_auditoria`/`lp_sync_applied_ops`.

## Processos

Todos são filhos de `LaundryExpedicao.exe`, sem console (`CREATE_NO_WINDOW`), no mesmo Job Object
(encerrados junto com o aplicativo). Nenhum serviço do Windows, tarefa agendada, driver ou
inicialização automática é criado. Nada roda como administrador depois da instalação.

| Processo | Linha de comando (resumo) | Função |
|---|---|---|
| `C:\Program Files\LaundryExpedicao\LaundryExpedicao.exe` | — | Launcher e janela (WebView2) |
| `...\php\php.exe` | `-c php.ini -d extension_dir=… app\Services\Database\cli.php migrate` | Migração do banco na abertura (termina em seguida) |
| `...\php\php.exe` | `-c php.ini … -S 127.0.0.1:<porta> -t app app\router.php` | Servidor da interface |
| `...\php\php.exe` | `-c php.ini … app\Services\Sync\worker.php` | Envio e recebimento com o MySQL |
| `msedgewebview2.exe` | (Microsoft) | WebView2 Runtime |

Comportamentos que podem chamar a atenção de um EDR:
- **PHP iniciado por um executável, sem janela** — arquitetura do aplicativo; caminhos fixos em
  `Program Files`, argumentos fixos.
- **PHP com FFI chamando `crypt32.dll`** (`CryptProtectData`/`CryptUnprotectData`) — só para a
  senha do MySQL (`Config/Secret.php`).
- **Reinício automático** de um serviço que caiu (no máximo 5 vezes por minuto).

## Conexões de rede

| Origem | Destino | Motivo |
|---|---|---|
| WebView2 → `php.exe` | `127.0.0.1:<porta aleatória>` (só loopback) | Interface |
| `php.exe` (worker) | Servidor MySQL configurado (3306 por padrão) | Envio e recebimento |
| Instalador | `go.microsoft.com` (só se faltar o WebView2 Runtime) | Instala o WebView2 |

Sem telemetria, sem atualização automática, sem outro acesso à internet.

## Arquivos e registro

| Local | Conteúdo | Criado por |
|---|---|---|
| `C:\Program Files\LaundryExpedicao\` | Executável, `php\` (com `vcruntime140*.dll`), `app\`, `runtimes.json`, `uninstall.exe` | Instalador |
| Menu Iniciar / Área de Trabalho | Atalho `LaundryExpedicao.lnk` | Instalador |
| `HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\LaundryExpedicao` | Registro de desinstalação | Instalador |
| `HKLM\Software\LaundryExpedicao\LaundryExpedicao` | Pasta de instalação (atualizações) | Instalador |
| `%LOCALAPPDATA%\LaundryExpedicao\` | Banco, configuração, backups, logs | Aplicativo |
| `%LOCALAPPDATA%\br.com.laundryexpedicao.desktop\` | Dados do WebView2 | WebView2 |

Nada disso coincide com os caminhos do LaundryProduction (`LaundryProduction`, `br.com.laundryproduction.desktop`).

## Assinatura digital (Authenticode)

**Os binários desta versão não estão assinados** (não há certificado de assinatura de código).
Executáveis sem assinatura geram o aviso "Editor desconhecido" do SmartScreen e têm reputação menor
em EDRs. O build já assina se houver certificado: defina `LE_SIGN_THUMBPRINT` (impressão digital
SHA-1 de um certificado OV/EV instalado) e, opcionalmente, `LE_SIGN_TIMESTAMP_URL`. Esse caminho
**não foi testado** por falta de certificado. `php.exe`, `php8.dll` e extensões vêm sem assinatura
do projeto PHP; `vcruntime140*.dll` são assinadas pela Microsoft.

## Limitações e pontos para homologação

1. Instalador e executável sem assinatura Authenticode.
2. O token protege contra outros processos e usuários, mas **não** contra código rodando como o
   mesmo usuário com acesso à memória dos processos, nem como administrador.
3. Sem FFI (só em ambientes de desenvolvimento com outro PHP), a senha do MySQL fica em texto no
   `config.json` do perfil do usuário. O PHP do pacote tem FFI e usa DPAPI.
4. A conexão com o MySQL não exige TLS. Em redes não confiáveis, configure TLS no servidor ou
   restrinja a porta 3306 à rede interna.
5. "Hoje" é o relógio deste computador. Um relógio errado lança no dia errado; as configurações
   alertam diferença maior que 5 minutos em relação ao servidor.
6. O operador da expedição é fixo por computador (escolhido pelo TI): o lançamento não identifica
   a pessoa que tocou na tela, só o computador (`registrado_por`).

## Relatar um problema de segurança

Não abra issue pública com detalhes exploráveis. Fale diretamente com o mantenedor do repositório.
