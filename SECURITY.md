# Segurança — LaundryProduction Desktop

Este documento descreve o modelo de segurança do aplicativo, o comportamento observável no sistema
(útil para homologação em Cortex XDR, Rapid7 e similares) e as limitações conhecidas.
O aplicativo **não** usa técnicas de ocultação, injeção, ofuscação ou desativação de mecanismos
de segurança; todos os processos e arquivos são legítimos e documentados abaixo.

## Modelo de segurança

| Ameaça | Controle |
|---|---|
| Outro processo ou outro usuário do mesmo computador usando a API local | Token de sessão aleatório (192 bits) por execução, gerado pelo launcher. A WebView recebe o token uma vez e passa a usar cookie `HttpOnly; SameSite=Strict`; requisições sem token recebem 403. |
| Sites externos acessando o servidor local (CSRF / DNS rebinding) | Servidor só em `127.0.0.1`, porta aleatória; `Host` precisa ser loopback; escrita com `Origin` externo é recusada; sem cabeçalhos CORS. |
| Exposição de arquivos internos (`.php`, `.db`, `config.json`) | Só são servidos arquivos estáticos dentro de `Views/` com extensões permitidas, após `realpath` (impede `..`/traversal). |
| Vazamento da senha do MySQL | Senha protegida por DPAPI (usuário Windows) em `config.json`; nunca enviada à interface nem gravada em log (mensagens são filtradas). A senha salva só é reutilizada para o **mesmo** servidor/porta/usuário — trocar o destino exige redigitar a senha. |
| Injeção de SQL | Todas as consultas usam prepared statements; nomes de tabela vêm de listas fixas no código. |
| Abuso da ponte de impressão | Escuta só em `127.0.0.1`, exige token `X-LP-Token` (comparação em tempo constante), valida impressora (precisa existir no Windows), tamanho (≤128 KB) e formato; não executa comandos nem lê arquivos. Textos do comprovante têm caracteres de controle removidos. |
| Navegação da WebView para conteúdo externo | A WebView só navega para a própria aplicação; só `/dashboard` pode abrir em nova janela. Comandos nativos expostos: `open_window` (lista fixa) e `exit_app`. |
| Adulteração dos binários | Instalação em `C:\Program Files\LaundryProduction` (gravável só por administradores). Runtimes baixados de fontes oficiais com verificação SHA-256 no build. |
| Dados sensíveis no repositório | `.gitignore` exclui bancos, `config.json` de dados, logs, tokens, certificados e `.env`; o build recusa empacotar `Config/config.json` com credenciais. |

### Correções de segurança desta versão (1.1.0)
- **Autenticação da API local** por token de sessão (antes qualquer processo local podia chamar a API).
- **A senha salva do MySQL não é mais reutilizada para outro servidor** em `/api/sync/test` e
  `/api/sync/config` (antes uma requisição podia enviar a credencial a um host arbitrário).
- Removidos detalhes internos (`_debug`) da resposta 404 da rota de impressão.
- Instalação movida para `Program Files` (por máquina), protegida contra escrita por usuários comuns.

A credencial MySQL que existia em `Config/database.php` na versão web foi removida do código antes
da criação deste repositório, mas **continua no histórico dos repositórios antigos** da versão web.
Recomenda-se trocar a senha desse usuário no MySQL.

## Compatibilidade com Cortex XDR e Rapid7

Nenhuma ausência de alerta é garantida: o comportamento abaixo deve ser homologado pela equipe de
segurança. Recomenda-se criar exceções **por caminho e por hash/assinatura**, nunca por nome de processo.

### Processos

Todos são filhos de `LaundryProduction.exe`, sem console (`CREATE_NO_WINDOW`), no mesmo Job Object
(encerrados junto com o aplicativo). Nenhum serviço do Windows, tarefa agendada, driver ou
inicialização automática é criado. Nada roda como administrador após a instalação.

| Processo | Linha de comando (resumo) | Função |
|---|---|---|
| `C:\Program Files\LaundryProduction\LaundryProduction.exe` | — | Launcher e janela (WebView2) |
| `...\php\php.exe` | `-c php.ini -d extension_dir=… app\Services\Database\cli.php migrate` | Migração do banco na abertura (termina em seguida) |
| `...\php\php.exe` | `-c php.ini … -S 127.0.0.1:<porta> -t app app\router.php` | Servidor da interface |
| `...\php\php.exe` | `-c php.ini … app\Services\Sync\worker.php` | Sincronização com o MySQL |
| `...\python\pythonw.exe` | `-I app\print-bridge\server.py --port <porta> --data-dir <dados>` | Ponte de impressão |
| `msedgewebview2.exe` | (Microsoft) | Processos do WebView2 Runtime |

Comportamentos que podem chamar a atenção de um EDR e sua justificativa:
- **Interpretadores (PHP/Python) iniciados por um executável e sem janela** — arquitetura do
  aplicativo; caminhos fixos dentro de `Program Files`, argumentos fixos.
- **PHP com extensão FFI chamando `crypt32.dll` (`CryptProtectData`/`CryptUnprotectData`)** — usado
  apenas para proteger a senha do MySQL com DPAPI (`Config/Secret.php`).
- **Python chamando `winspool.drv`** (`EnumPrinters`, `OpenPrinter`, `WritePrinter`, `GetJob`) —
  impressão RAW na impressora térmica.
- **Reinício automático** de um serviço que caiu (no máximo 5 vezes por minuto).

### Conexões de rede

| Origem | Destino | Motivo |
|---|---|---|
| WebView2 → `php.exe` | `127.0.0.1:<porta aleatória>` (TCP, só loopback) | Interface |
| `php.exe` → `pythonw.exe` | `127.0.0.1:<porta aleatória>` (TCP, só loopback) | Impressão |
| `php.exe` (worker) | Servidor MySQL configurado, porta 3306 (padrão) | Sincronização |
| Instalador | `go.microsoft.com` (somente se o WebView2 Runtime não existir) | Instala o WebView2 |

Não há telemetria, atualização automática ou qualquer outro acesso à internet. O próprio WebView2
Runtime (Microsoft) pode fazer suas comunicações padrão de atualização.

### Arquivos e registro

| Local | Conteúdo | Criado por |
|---|---|---|
| `C:\Program Files\LaundryProduction\` | Executável, `php\`, `python\`, `app\`, `runtimes.json`, `uninstall.exe` | Instalador |
| Menu Iniciar / Área de Trabalho | Atalho `LaundryProduction.lnk` | Instalador |
| `HKLM\Software\Microsoft\Windows\CurrentVersion\Uninstall\LaundryProduction` | Registro de desinstalação | Instalador |
| `HKLM\Software\Laundry Production\LaundryProduction` | Pasta de instalação (usado em atualizações) | Instalador |
| `%LOCALAPPDATA%\LaundryProduction\` | Banco, configuração, backups, logs | Aplicativo |
| `%LOCALAPPDATA%\br.com.laundryproduction.desktop\` | Dados do WebView2 (cache/cookies) | WebView2 |

Os dados do aplicativo ficam no perfil do usuário (ACL padrão: só o próprio usuário, SYSTEM e
administradores).

## Assinatura digital (Authenticode)

**Os binários desta versão não estão assinados**: não há certificado de assinatura de código
disponível. Executáveis sem assinatura tendem a gerar alertas do SmartScreen ("Editor desconhecido")
e têm reputação menor em EDRs. O build já suporta assinatura (variável `LP_SIGN_THUMBPRINT`, ver
README) com um certificado legítimo da organização (OV/EV). O caminho de assinatura **ainda não foi
testado** por falta de certificado.

`php.exe`, `php8.dll` e as extensões são distribuídos sem assinatura pelo projeto PHP. Os binários do
Python embeddable são assinados pela Python Software Foundation.

## Limitações e pontos para homologação

1. Instalador e executável sem assinatura Authenticode (ver acima).
2. O token da interface protege contra outros processos e usuários, mas **não** contra código
   rodando como o mesmo usuário com acesso à memória dos processos ou como administrador.
3. Sem DPAPI (FFI indisponível), a senha do MySQL é gravada em texto no `config.json` do perfil do
   usuário; o pacote oficial inclui FFI, então isso só ocorre em ambientes de desenvolvimento.
4. A conexão com o MySQL não exige TLS por padrão. Em redes não confiáveis, configure TLS no servidor
   MySQL ou restrinja o acesso à porta 3306 à rede interna.
5. Os testes de sincronização (`tests/SyncTest.php`) exigem um MySQL de teste e devem ser executados
   antes da implantação em produção.

## Relatar um problema de segurança

Não abra issue pública com detalhes explorável. Entre em contato diretamente com o mantenedor do
repositório.
