# LaundryProduction — Desktop (local-first)

Aplicativo desktop para Windows do Laundry Production: pesagem, secagem, peso de entrada,
limpeza de felpas, cadastros e dashboard. A interface e o MVC em PHP do sistema web foram
preservados; o aplicativo funciona **sem servidor web, sem internet e sem depender do MySQL**.
Tudo é gravado num banco SQLite local e sincronizado automaticamente com o MySQL central.

## ⬇️ Download

**[Baixar o instalador — LaundryProduction-Setup.exe](https://github.com/DomTobias/LaundryProduction_Desktop/releases/latest/download/LaundryProduction-Setup.exe)**
(Windows 10/11, 64 bits) · [hash SHA-256](https://github.com/DomTobias/LaundryProduction_Desktop/releases/latest/download/LaundryProduction-Setup.exe.sha256)
· [todas as versões](https://github.com/DomTobias/LaundryProduction_Desktop/releases)

| Documento | Conteúdo |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Componentes, inicialização, sincronização, impressão (diagramas Mermaid) |
| [SECURITY.md](SECURITY.md) | Modelo de segurança, processos/conexões/arquivos criados (Cortex/Rapid7), pendências de homologação |
| [DEPENDENCIES.md](DEPENDENCIES.md) | Dependências, versões, origem, licenças e resultado das auditorias |
| [docs/ANALISE_E_PLANO.md](docs/ANALISE_E_PLANO.md) | Análise do sistema web original e plano de migração (histórico) |

---

## 1. Instalação (usuário final)

**Requisitos:** Windows 10 (1809+) ou Windows 11, 64 bits. PHP, Python e as bibliotecas vêm no
pacote; nenhuma ferramenta de desenvolvimento é necessária. O Microsoft Edge WebView2 Runtime já
vem no Windows 11 e no Windows 10 atualizado; se faltar, o instalador o instala (só nesse caso é
preciso internet).

1. Execute `LaundryProduction-Setup.exe` (pede permissão de administrador).
2. Pasta padrão: `C:\Program Files\LaundryProduction`.
3. São criados atalhos no **Menu Iniciar** e na **Área de Trabalho**.
4. Abra **LaundryProduction**. Na primeira abertura o banco local é criado automaticamente.

Instalação silenciosa (implantação corporativa): `LaundryProduction-Setup.exe /S`
(sem atalho na Área de Trabalho: `/NS`; pasta alternativa: `/D=C:\Caminho\LaundryProduction`,
sempre como último parâmetro).

Confira a integridade do instalador com o arquivo `LaundryProduction-Setup.exe.sha256`:
```powershell
Get-FileHash .\LaundryProduction-Setup.exe -Algorithm SHA256
```

### Atualização
Execute o instalador da versão nova por cima. O aplicativo aberto é detectado e fechado pelo
instalador. Os dados não são tocados (ficam fora da pasta de instalação) e as migrações do banco
rodam automaticamente na abertura seguinte, sempre com backup `pre-migration` antes.

A versão **1.0.x** era instalada por usuário em `%LOCALAPPDATA%\Programs\Laundry Production`.
O instalador 1.1.0+ remove essa instalação antiga do usuário que está instalando (atalhos incluídos)
e mantém os dados. Em computadores com vários usuários que tinham a 1.0.x, cada um deve
desinstalar a cópia antiga em *Configurações → Aplicativos* (os dados são preservados).

### Desinstalação
*Configurações → Aplicativos → LaundryProduction → Desinstalar* (ou *Painel de Controle →
Programas*). Silenciosa: `"C:\Program Files\LaundryProduction\uninstall.exe" /S`.

O desinstalador remove o programa e os atalhos. **Os dados do usuário são mantidos** em
`%LOCALAPPDATA%\LaundryProduction` (banco, configurações, backups, logs) para não perder registros
ainda não sincronizados. Para removê-los definitivamente, depois de confirmar que a fila de
sincronização está vazia, apague essa pasta manualmente. A opção "excluir dados do aplicativo" do
desinstalador apaga apenas os dados da WebView (`%LOCALAPPDATA%\br.com.laundryproduction.desktop` e
`%APPDATA%\br.com.laundryproduction.desktop`).

---

## 2. Onde ficam os dados

`%LOCALAPPDATA%\LaundryProduction\` (ex.: `C:\Users\<usuário>\AppData\Local\LaundryProduction`),
uma pasta por usuário do Windows, fora de `Program Files`.

| Item | Caminho |
|---|---|
| Banco SQLite | `laundry.db` (+ `laundry.db-wal`, `laundry.db-shm`) |
| Configuração (MySQL, sincronização) | `config.json` (senha protegida por DPAPI) |
| Configuração de impressão | `printer.json` |
| Backups | `backups\` (diário + antes de migrações e restaurações; mantém os 30 mais recentes) |
| Logs | `logs\` (`launcher.log`, `migrate.log`, `php-server.log`, `php-error.log`, `sync.log`, `sync-worker.out.log`, `print.log`, `print-bridge.log`, `print-bridge.out.log`, `backup.log`, `app.log`) |

Na versão portátil (`LaundryProduction-<versão>-portable.zip`) tudo fica em `data\` ao lado do executável.

Se existir o banco legado (`database/laundry_db_sqlite3.db` copiado como `laundry.db`), ele é
convertido na primeira abertura preservando os registros.

---

## 3. Uso

### MySQL central e sincronização
Tela inicial → engrenagem → **Conexão e sincronização** (ou clique no indicador de conexão).
Informe servidor, porta, banco, usuário e senha → **Testar conexão** → **Salvar**.

- A senha é protegida pela DPAPI do Windows (só o mesmo usuário Windows consegue lê-la), nunca é
  exibida nem enviada à interface. Não há credencial fixa no código.
- Para manter a senha salva, deixe o campo em branco. Ao **alterar servidor, porta ou usuário** é
  obrigatório informar a senha novamente (a senha salva nunca é enviada a outro servidor).
- Permissões necessárias do usuário MySQL: `SELECT, INSERT, UPDATE, DELETE, CREATE` no banco.

**Indicador de conexão** (canto inferior esquerdo): verde = conectado; vermelho = trabalhando
localmente; anel girando = sincronizando; número = registros aguardando (vermelho se houver erro).
Clique para ver detalhes, conflitos e o botão **Tentar sincronizar novamente**.
Funcionamento detalhado: [ARCHITECTURE.md § Sincronização](ARCHITECTURE.md#sincronização).

### Impressora
Tela inicial → engrenagem → **Configurações de impressão**: escolha uma impressora instalada no
Windows, papel (80/58 mm), colunas, alinhamento, margens, corte, página de código, modelo
(`Pesagem — padrão`, idêntico byte a byte ao comprovante original, ou `Pesagem — compacto`),
cabeçalho, campos e rodapé. Há prévia ao vivo, impressão de teste e de exemplo.

A impressão é RAW (ESC/POS) pelo spooler do Windows. O aplicativo só informa sucesso quando o
trabalho sai da fila; impressora offline/pausada/com erro gera mensagem clara.

### Backup e restauração
- Automático: um por dia (primeira abertura) e antes de qualquer migração de esquema.
- Manual: *Conexão e sincronização* → **Criar backup agora**.
- Restaurar (com o aplicativo fechado), usando o PHP instalado:

```powershell
$app = "C:\Program Files\LaundryProduction"
& "$app\php\php.exe" -c "$app\php\php.ini" -d "extension_dir=$app\php\ext" "$app\app\Services\Database\cli.php" list-backups
& "$app\php\php.exe" -c "$app\php\php.ini" -d "extension_dir=$app\php\ext" "$app\app\Services\Database\cli.php" restore laundry_20261108_101923_daily.db
```
O estado atual é salvo como `pre-restore` antes de substituir. Outros comandos: `backup`, `check`
(integridade, chaves estrangeiras, fila, contagens), `migrate`.

---

## 4. Diagnóstico

| Sintoma | Verificar |
|---|---|
| "Não foi possível iniciar o aplicativo" | `logs\launcher.log`, `logs\migrate.log`, `logs\php-server.log`. Antivírus/EDR bloqueando `php.exe`/`pythonw.exe` em `C:\Program Files\LaundryProduction` (ver [SECURITY.md](SECURITY.md#compatibilidade-com-cortex-xdr-e-rapid7)). |
| Indicador vermelho | `logs\sync.log`, rede/firewall até a porta 3306, credenciais. O trabalho continua localmente. |
| "Sincronização parada" | O serviço caiu repetidamente: `sync-worker.out.log` e `php-error.log`; reabra o aplicativo. |
| Registros "com erro" | O painel do indicador mostra tabela e mensagem; corrija e clique em *Tentar sincronizar novamente*. |
| Impressora não aparece | Instale o driver no Windows e clique em *Atualizar impressoras*. |
| "Impressora indisponível: offline" | Cabo/energia; no Windows, desmarque *Usar impressora offline*. |
| Acentos errados no papel | Configurações de impressão → Acentuação → *Forçar página de código 858*. |

Os logs não contêm senhas.

---

## 5. Desenvolvimento

**Ferramentas (somente na máquina de desenvolvimento):** Rust (toolchain MSVC), Visual Studio
Build Tools 2022 com "Desenvolvimento para desktop com C++", Node.js 18+, PowerShell 5.1+.
PHP 8.5 local é útil para rodar os testes.

```powershell
winget install Rustlang.Rustup
winget install Microsoft.VisualStudio.2022.BuildTools --override "--quiet --wait --add Microsoft.VisualStudio.Workload.VCTools --includeRecommended"
winget install OpenJS.NodeJS.LTS
```

```powershell
# Janela desktop usando o código do projeto (dados em .\data, fora do Git)
powershell -ExecutionPolicy Bypass -File desktop\scripts\dev.ps1
# Só os serviços, no navegador: http://127.0.0.1:8080/home
powershell -ExecutionPolicy Bypass -File desktop\scripts\dev.ps1 -Browser
```

### Testes
Nenhum teste usa o banco real do usuário nem o MySQL de produção.

```powershell
php tests\LocalDbTest.php     # migração do banco legado, fila, integridade, persistência, backup
php tests\PrinterTest.php     # layout ESC/POS idêntico ao original, validações, prévia
php tests\SecurityTest.php    # token de sessão, Host/Origin, arquivos internos, proteção da senha do MySQL
# Ponta a ponta (com dev.ps1 -Browser rodando sobre um LP_DATA_DIR de teste):
$env:LP_TEST_URL="http://127.0.0.1:8080"; php tests\ApiTest.php
# Sincronização: requer um MySQL/MariaDB DE TESTE (o nome do banco precisa conter "test")
$env:LP_TEST_MYSQL_DB="laundry_sync_test"; $env:LP_TEST_MYSQL_USER="..."; $env:LP_TEST_MYSQL_PASS="..."; php tests\SyncTest.php
```

### Gerar executável e instalador

```powershell
powershell -ExecutionPolicy Bypass -File desktop\scripts\build.ps1
```

O script baixa os runtimes oficiais (PHP de windows.php.net e Python embeddable de python.org,
com verificação SHA-256), copia somente os arquivos da aplicação para `desktop\build\app` (sem
testes, dados ou credenciais), valida a sintaxe PHP, executa `tauri build` e monta a versão portátil.

| Saída em `desktop\dist\` | Uso |
|---|---|
| `LaundryProduction-Setup.exe` | Instalador NSIS x64, por máquina, `C:\Program Files\LaundryProduction` |
| `LaundryProduction-Setup.exe.sha256` | Hash SHA-256 do instalador |
| `LaundryProduction-<versão>-portable.zip` | Versão portátil (dados em `.\data`) |

**Assinatura Authenticode (opcional):** com um certificado de assinatura de código instalado no
repositório do Windows e o `signtool` (Windows SDK) disponível, defina antes do build:
```powershell
$env:LP_SIGN_THUMBPRINT = "<impressão digital SHA-1 do certificado>"
$env:LP_SIGN_TIMESTAMP_URL = "http://timestamp.digicert.com"   # opcional
```

**Visual do instalador:** cores definidas em `desktop/src-tauri/windows/hooks.nsh` e imagens
(`sidebar.bmp`, `header.bmp`) geradas a partir do ícone e das cores do aplicativo com
`python desktop\scripts\installer-art.py` (requer Pillow).

**Publicar uma versão:** crie um Release no GitHub com a tag `v<versão>` e anexe
`LaundryProduction-Setup.exe` e `LaundryProduction-Setup.exe.sha256` — o link de download acima
aponta sempre para o Release mais recente.

**Versão:** `desktop/src-tauri/tauri.conf.json` (`version`), `desktop/src-tauri/Cargo.toml` e
`desktop/package.json` — mantenha as três iguais.

### Estrutura

```
Config/          AppConfig.php (caminhos, config, fuso), database.php (SQLite), Secret.php (DPAPI)
Controllers/     API JSON (CRUD, dashboard, sincronização, impressão)
Models/          acesso a dados (SQL portável SQLite/MySQL)
Views/           telas; desktop/ (indicador), configuracoes/, vendor/ (fontes e Chart.js locais)
Services/
  Database/      Sql.php (dialeto), Migrator.php, Backup.php, cli.php
  Sync/          SyncTables.php, SyncEngine.php, CentralDb.php, SyncState.php, worker.php
  Printer/       PrinterSettings.php, ReceiptBuilder.php, BridgeClient.php
database/        migrations/ + esquemas SQL originais e banco legado vazio (fixture de teste)
print-bridge/    server.py (serviço de impressão) + legacy/ (scripts da versão web)
print/           print.py (script legado da versão web, não usado pelo desktop)
desktop/         src-tauri/ (Rust + hooks do instalador), php/php.ini, splash/, scripts/
tests/           LocalDbTest, PrinterTest, SecurityTest, ApiTest, SyncTest
router.php       front controller (rotas, controle de acesso, estáticos)
```
