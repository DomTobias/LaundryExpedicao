# Farol da Expedição — decisões técnicas (1.1.0)

## Caminho dos dados
MySQL do LaundryControl → `ExpedicaoSync::pull()` → SQLite local → `Services/Expedicao/Farol.php` → `/api/farol/*` → tela.
A tela nunca fala com o MySQL, então o Farol funciona sem internet com os últimos dados recebidos.

- Hoje e ontem são relidos a cada recebimento; os 366 dias, na primeira vez, na virada do dia e de hora em hora.
- O dia atual vem de `rota_programada` + `situacao_dia` + lançamentos locais ainda não enviados; dias passados, da agenda congelada.
- O recebimento do Farol fica em transação separada: se falhar, rotas e lançamentos continuam.

## Banco
O central **não mudou**. No SQLite, a migração `0002_farol.php` (com backup automático antes) acrescenta:

| Item | Motivo |
|---|---|
| `planta.minutos_alerta`, `planta.fim_expediente` | Regras do amarelo e do fim do expediente |
| `rota_programada.contrato`, `janela_de`, `janela_ate` | Colunas da lista |
| `situacao_dia.id_operador`, `observacao` | Quem expediu |
| `farol_agenda` | Cópia de leitura do histórico; não existia agenda local |
| `farol_alerta` | Garante que cada aviso toque uma vez |

## Avisos
A tela consulta `/api/farol/avisos` a cada 10 s e só toca depois de reservar o aviso em `/api/farol/anunciar` (reserva atômica).
O alerta (toque de sino) é gerado por Web Audio e a voz por SpeechSynthesis, apenas com vozes locais pt-BR.
O WebView2 abre com `--autoplay-policy=no-user-gesture-required`; se ainda assim bloquear, a tela pede um toque.

## Duas telas (1.2.0)
O launcher (`main.rs`, `ajustar_telas`) confere as telas a cada 2 s e abre `/farol?tv=1` numa segunda janela, sem permissão para
comandos nativos. A escolha invertida fica no arquivo `telas-trocadas` da pasta de dados. As janelas se falam por BroadcastChannel,
e um Web Lock único impede duas vozes ao mesmo tempo. Sem recado da TV por 5 s, a pesagem volta a tocar os avisos.

## Identidade visual
Valores copiados do Laundry Production Desktop: `Views/pesagem/pesagem.css` (pesagem e configurações) e
`Views/dashboard/dashboard.php` (Farol). A pesagem mantém botões e letras maiores por causa do toque.
Comparação lado a lado, com o Laundry Production à esquerda: `docs/capturas/comparacao-laundry-production.png`.
