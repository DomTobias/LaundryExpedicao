# LaundryExpedição

Aplicativo Windows para registrar o **peso expedido por cliente e por rota** na expedição da lavanderia.
Os lançamentos vão para o **Farol da Expedição** do LaundryControl (tabelas `exp_*` do MySQL central).

O operador faz só isto:

1. digita o peso → **OK**
2. toca na **rota**
3. toca no **cliente** — o toque já salva
4. vê **Salvo!** e volta sozinho para o peso (ou toca em **Próximo peso**)

Não há login, menu, tabela nem filtro. O **Desfazer** vale por 60 segundos. Correções depois disso
são feitas pelo administrador na tela Expedição do LaundryControl.

O aplicativo funciona **sem internet**: tudo é salvo primeiro neste computador (SQLite) e enviado
ao MySQL central quando houver conexão. Ele pode ser instalado ao lado do LaundryProduction sem
interferir nele (pasta, registro, dados e identificador são diferentes).

---

## Instalação

1. Execute `LaundryExpedicao-Setup.exe` (pede permissão de administrador).
   Instala em `C:\Program Files\LaundryExpedicao` para todos os usuários do computador.
   O WebView2 Runtime é instalado só se faltar (Windows 10/11 atualizados já têm).
2. Abra **LaundryExpedição** pelo atalho. A tela abre em tela cheia, no passo do peso.
3. Enquanto não estiver configurado, a tela mostra **"Falta configurar. Chame o TI."** e não aceita lançamentos.

Conferência do instalador: `LaundryExpedicao-Setup.exe.sha256` (SHA-256).

Desinstalar: Painel de Controle → Programas → LaundryExpedição. Os dados em
`%LOCALAPPDATA%\LaundryExpedicao` **ficam** (pode haver lançamentos ainda não enviados);
apague a pasta manualmente se quiser.

## Configuração inicial (TI)

Na tela do operador, **segure a engrenagem** (canto inferior direito) **por 3 segundos**.

1. **Banco central (MySQL do LaundryControl):** servidor, porta, banco, usuário e senha.
   Marque *Enviar e receber dados do banco central*, use **Testar conexão** e **Salvar**.
   A senha é protegida com a criptografia do Windows (DPAPI) e nunca é exibida.
2. Espere alguns segundos: as listas de **planta** e **operador** chegam do banco central.
3. **Este computador:**
   - **Nome do computador** — ex.: `Expedição 1`. No LaundryControl aparece como `Desktop: Expedição 1`.
   - **Planta** — escolhida sozinha quando só existe uma ativa.
   - **Operador padrão** — vai em `exp_expedicao.id_operador` de todos os lançamentos deste computador.
   - **Peso máximo sem pergunta** — padrão 2.000 kg; acima disso a tela pergunta "Está certo?".
     Acima de 50.000 kg o peso é recusado (mesmo limite do LaundryControl).
4. **Voltar para a expedição.**

Antes, no LaundryControl: abra a tela **Expedição** uma vez (cria as tabelas `exp_*`) e importe a
planilha de rotas (define `planta.agenda_inicio`). Sem as tabelas, as configurações mostram
*"Abra a tela Expedição no LaundryControl uma vez para criar as tabelas"*. Este aplicativo
**nunca** cria nem altera tabelas `exp_*`.

A tela de configurações também mostra: última atualização das rotas, diferença do relógio para o
servidor (alerta acima de 5 minutos), planta em uso, itens de programação, rotas de hoje, a causa
e a solução quando a tela do operador está bloqueada, lançamentos aguardando envio, com erro e em
conflito, **Atualizar rotas agora**, **Tentar sincronizar novamente**, backups e o botão
**Sair do aplicativo**.

### Códigos na tela do operador

Quando não há rotas para mostrar, a tela diz uma frase curta e, embaixo, um código para o TI:

| Código | Frase na tela | Causa | O que fazer |
|---|---|---|---|
| `MYSQL` | Falta configurar. Chame o TI. | Banco central não configurado, ou *Enviar e receber dados do banco central* desmarcado | Preencher o quadro *Banco central*, marcar a caixa e salvar |
| `SEM-TABELAS` | Falta configurar. Chame o TI. | Faltam tabelas `exp_*`, ou o usuário não tem `CREATE` em `lp_sync_applied_ops` | Abrir a tela Expedição no LaundryControl; conferir as permissões abaixo |
| `ERRO-BANCO` | Falta configurar. Chame o TI. | O central não respondeu ou recusou, e as rotas nunca chegaram | Ver *Último erro*; **Testar conexão** |
| (sem código) | Carregando as rotas… | Primeiro recebimento em andamento | Aguardar |
| `SEM-PLANTA` | As rotas ainda não foram importadas. Chame o líder. | Nenhuma planta ativa no central | Importar a planilha em LaundryControl → Expedição → Rotas |
| `ESCOLHER-PLANTA` | Falta configurar. Chame o TI. | Duas ou mais plantas ativas sem escolha, ou a escolhida foi desativada | Escolher a planta em *Este computador* |
| `OPERADOR` | Falta configurar. Chame o TI. | Operador não escolhido ou removido | Escolher o operador em *Este computador* |
| `SEM-PROGRAMACAO` | As rotas ainda não foram importadas. Chame o líder. | A planta não tem programação ativa | Importar a planilha em LaundryControl → Expedição → Rotas |
| `SEM-ROTA-HOJE` | Nenhuma rota para hoje. Chame o líder. | Há programação, mas não para hoje nem para amanhã | Conferir a planilha |
| `ESTADO-FALHOU` | Não consegui abrir as rotas. Chame o TI. | O servidor local do aplicativo não respondeu | Fechar e abrir o aplicativo; ver `logs\php-server.log` |

## Permissões do usuário MySQL

O Farol não precisa de permissão nova.

Crie um usuário só para este aplicativo (troque `laundry`, o host e a senha):

```sql
CREATE USER 'laundry_exp'@'192.168.%' IDENTIFIED BY '<senha forte>';

-- leitura
GRANT SELECT ON laundry.planta               TO 'laundry_exp'@'192.168.%';
GRANT SELECT ON laundry.operador             TO 'laundry_exp'@'192.168.%';
GRANT SELECT ON laundry.cliente              TO 'laundry_exp'@'192.168.%';
GRANT SELECT ON laundry.exp_rota_programacao TO 'laundry_exp'@'192.168.%';
-- agenda do dia (gerada igual ao LaundryControl: inclui, atualiza e retira itens de hoje)
GRANT SELECT, INSERT, UPDATE, DELETE ON laundry.exp_agenda TO 'laundry_exp'@'192.168.%';
-- lançamentos e auditoria
GRANT SELECT, INSERT ON laundry.exp_expedicao TO 'laundry_exp'@'192.168.%';
GRANT INSERT         ON laundry.exp_auditoria TO 'laundry_exp'@'192.168.%';
-- idempotência dos envios: a tabela é criada na primeira execução, se ainda não existir
-- (é a mesma usada pelo LaundryProduction)
GRANT CREATE, SELECT, INSERT ON laundry.lp_sync_applied_ops TO 'laundry_exp'@'192.168.%';
```

Não é preciso `UPDATE`/`DELETE` em `exp_expedicao`: cancelar e corrigir é tarefa do administrador
no LaundryControl. `GET_LOCK` (usado na geração da agenda) não exige permissão.

## Como funciona no dia a dia

- **Peso:** o operador digita o **peso líquido**.
- **Rotas** vêm da programação do LaundryControl (`exp_rota_programacao`): as de hoje e, depois, as
  de amanhã (etiqueta *Saída de amanhã*), em ordem de horário de saída. O cartão mostra sempre o
  código e o nome, como no SCANOUT. Rota completa fica verde com **Tudo pronto**. A rota usada por
  último tem a borda mais grossa. As setas à direita rolam a lista.
- **Rota de amanhã:** o lançamento é salvo na hora, mas só é enviado a partir das 00:00 do dia da
  rota, com a data e a hora reais (o LaundryControl só tem agenda até hoje). O aplicativo precisa
  estar aberto nesse dia. Até lá conta em *Aguardando envio* e outro computador não o vê.
- **SCANOUT:** registrar o peso aqui não finaliza o documento no SCANOUT (a tela não avisa isso).
- **Clientes** em ordem de sequência; os já lançados vão para o fim, em verde, com peso e hora.
  Tocar num cliente pronto só mostra quando e quanto foi lançado.
- **Um lançamento por cliente, por rota, por dia** (o peso é o total). Se dois computadores lançarem
  o mesmo cliente, vale o primeiro que chegar ao banco central; o outro aparece em *Conflitos*.
- **Cancelamento no LaundryControl** devolve o cliente para pendente em até 30 segundos.
- **Madrugada:** entre 00:00 e 05:59 aparecem primeiro as rotas de ontem com saída a partir das
  18:00 que ainda têm cliente pendente (etiqueta *Saída de ontem*); o lançamento conta no dia da rota.
- **Tela parada** nos passos de rota ou cliente: volta ao peso em 60 segundos, com contagem nos últimos 10.
- **Indicador de conexão:** só aparece quando há algo a dizer: *Enviando…*, *Sem internet. Pode continuar trabalhando.*
  ou *Chame o TI* (erro, serviço parado ou falta configurar).
- **Envio:** cada lançamento é enviado 60 segundos depois do toque (prazo do Desfazer), um por vez
  (o de rota de amanhã espera o dia da rota).
  A programação e a situação do dia são recebidas a cada 30 segundos.
- **Sem rotas na tela:** a frase e o código dizem o motivo (veja *Códigos na tela do operador*).
- **Sair:** botão no canto superior direito da tela do peso. Lançamentos ainda não enviados ficam
  salvos e são enviados quando o aplicativo abrir de novo.
- **Últimos lançamentos:** ✓ para aguardando e enviado; em âmbar, *Já lançado por outro. Não valeu.*
  (conflito) ou *Chame o TI.* (erro).

## Farol da Expedição

Abre pelo botão **Farol** da tela de peso (o número vermelho é a quantidade de clientes atrasados).

- **Hoje:** programados, expedidos, pendentes, atrasados e % concluído; lista do dia com situação, tempo até o limite,
  rota, janela, peso e operador; filtros, busca, outros dias, alertas e exportação que abre no Excel. Atualiza a cada 15 s.
- **Histórico:** período de até 366 dias, com filtros, gráficos por dia, pontualidade por cliente, rota e operador.
- **Modo TV:** letras maiores, tela cheia e sem filtros. O computador lembra a escolha.

| Farol | Situação |
|---|---|
| Verde | Expedido no prazo, ou pendente com tempo |
| Amarelo | Próximo do limite (`planta.minutos_alerta`, padrão 60 min), ou expedido com atraso |
| Vermelho | O limite passou sem expedição |

As regras são as do LaundryControl (`limite_em` da agenda). O Farol só lê: não grava nada no MySQL. Corrigir ou cancelar
expedição, importar rotas e configurar a planta continuam no LaundryControl.

### Televisão (duas telas)

Ligue a TV e, no Windows, aperte **Win + P → Estender**. O aplicativo abre sozinho a pesagem na tela principal e o Farol, em
Modo TV, na outra; a lista passa sozinha. Se a TV for desligada, o Farol volta quando ela ligar. Se abrirem ao contrário:
Configurações → *Televisão do Farol* → **Trocar as telas**. Com uma tela só, o botão **Farol** abre o painel nela.

Com a TV ligada, só a janela dela toca os avisos; **Parar som** na pesagem também a cala. O som sai no dispositivo de saída
padrão do Windows: para sair na TV, escolha a TV no ícone de volume da barra de tarefas.

Para ouvir sem mexer em dados reais: `desktop\dist\Teste-de-som\Testar som.cmd` (gerado pelo build) abre com uma rota de teste.

### Alerta e voz

Cada rota gera um aviso quando fica perto do limite, atrasa ou segue pendente no fim do expediente: um toque suave, a voz
("Atenção! Rota 05. Clientes: …") e só então o próximo da fila. Cada aviso toca **uma vez**, mesmo com duas telas ou depois de
reabrir; aviso com mais de 30 minutos aparece no painel, mas não toca. Cliente expedido enquanto o aviso esperava não é falado.

- **Parar:** botão **Parar som**, no Farol e na pesagem. **Silenciar:** botão *Som ligado* → 15, 30 ou 60 minutos.
- **Configurar:** Configurações → *Avisos sonoros do Farol* (alerta, voz, volume, velocidade, voz usada, testes).
- **Voz:** usa as vozes em português do Brasil instaladas no Windows (Maria, Daniel), sem internet. Sem nenhuma, só o alerta toca:
  instale em Configurações do Windows → Hora e idioma → Fala → Adicionar vozes. O volume do Windows também precisa estar ligado.

## Dados no computador

`%LOCALAPPDATA%\LaundryExpedicao\` (por usuário do Windows):

| Arquivo | Conteúdo |
|---|---|
| `expedicao.db` | Banco SQLite (lançamentos, fila de envio, cópia da programação) |
| `config.json` | Configuração (senha do MySQL protegida por DPAPI) |
| `backups\` | Cópia diária do banco (30 mantidas) e antes de cada migração |
| `logs\` | `launcher.log`, `sync.log`, `expedicao.log`, `app.log` (sem senhas) |

Restaurar um backup: feche o aplicativo e, no PowerShell do mesmo usuário Windows:

```powershell
$env:LE_DATA_DIR = "$env:LOCALAPPDATA\LaundryExpedicao"
$i = 'C:\Program Files\LaundryExpedicao'
& "$i\php\php.exe" -c "$i\php\php.ini" -d extension_dir="$i\php\ext" "$i\app\Services\Database\cli.php" restore "$env:LE_DATA_DIR\backups\<arquivo>.db"
```

O estado anterior fica salvo como backup `pre-restore`.

---

## Desenvolvimento

Pré-requisitos: Rust (MSVC), Visual Studio Build Tools (C++), Node.js. PHP 8.5 local para os testes.

```powershell
powershell -ExecutionPolicy Bypass -File desktop\scripts\dev.ps1            # janela desktop com o código do projeto
powershell -ExecutionPolicy Bypass -File desktop\scripts\dev.ps1 -Browser   # só os serviços: http://127.0.0.1:8080/home
```

Telas com **dados de exemplo** (sem banco): `http://127.0.0.1:8080/home?demo=1`
(também `demo=offline`, `ti`, `config`, `semrota`, `madrugada`, `amanha`, `falha`). `demo.js` não vai para o pacote.
Capturas: `desktop\scripts\capturas.ps1` (gera `docs\capturas\1024x680`, `1366x768` e `1920x1080`).

### Testes

```powershell
php tests\SecurityTest.php          # token, Host/Origin, estáticos, senha (sem rede)
php tests\FarolTest.php             # painel, alertas, avisos, histórico e migração (sem rede)
node tests\ui\farol.mjs             # Farol, sirene, voz e fila num navegador mudo, com dados temporários

# Envio e recebimento: SOMENTE contra um MySQL de teste ("test" no nome do banco),
# criado com sql/expedicao.sql do LaundryControl + tabelas cliente(id, nome, contrato_id) e operador(id, nome).
$env:LE_TEST_MYSQL = '127.0.0.1:3407/laundry_test'
$env:LE_TEST_MYSQL_USER = 'le_test'; $env:LE_TEST_MYSQL_PASS = '...'   # usuário com as permissões acima
$env:LE_TEST_MYSQL_ADMIN = 'root';   $env:LE_TEST_MYSQL_ADMIN_PASS = '' # só para preparar os dados de teste
php tests\ExpedicaoTest.php

node tests\ui\fluxo.mjs http://127.0.0.1:8080   # tela num navegador headless (servidor rodando e configurado)
```

`ExpedicaoTest` recusa qualquer banco sem "test" no nome e **apaga os dados** das tabelas `exp_*`,
`planta`, `operador` e `cliente` desse banco de teste.

Instalação ao lado do LaundryProduction: `desktop\scripts\teste-instalacao.ps1` (PowerShell como
administrador) instala e desinstala em silêncio e compara um retrato do LaundryProduction antes e depois.

### Build

```powershell
powershell -ExecutionPolicy Bypass -File desktop\scripts\build.ps1 [-SkipRuntimes]
```

Saída em `desktop\dist\`: `LaundryExpedicao-Setup.exe`, `.sha256` e a versão portátil
(`LaundryExpedicao-<versão>-portable.zip`, dados em `.\data`).
`fetch-runtimes.ps1` baixa o PHP oficial (SHA-256 conferido) e extrai do Python embeddable oficial
**só** `vcruntime140.dll` e `vcruntime140_1.dll` (assinatura da Microsoft conferida), que ficam na pasta do PHP.
Assinatura Authenticode: defina `LE_SIGN_THUMBPRINT` (ver `SECURITY.md`).

Mais detalhes: [ARCHITECTURE.md](ARCHITECTURE.md) · [SECURITY.md](SECURITY.md) · [DEPENDENCIES.md](DEPENDENCIES.md) · [docs/PLANO.md](docs/PLANO.md)
