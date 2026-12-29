# Análise do SCANOUT

Base: 3 prints enviados pelo usuário em 28/12/2026 e as respostas dele. A pasta do SCANOUT só tem arquivos compilados: nada foi executado, aberto ou descompilado. Os prints mostram endereço de rede, identificador do equipamento e marca, por isso **não vão para o Git**.

- **P1**: tela de operação (194333)
- **P2**: Roteiro, abertos (194343)
- **P3**: Roteiro, finalizados (194353)

## 1. Passo a passo

O que os botões indicam. A ordem exata não foi vista em uso.

1. Tela de operação → **Buscar Roteiro** (P1).
2. Lista **Roteiro**: escolher a rota, com setas para rolar ou **Pesquisar** (P2).
3. Escolha do cliente: **não há print**.
4. De volta à operação, com cliente e rota no topo: pesagens por gaiola, uma linha cada (P1).
5. **Finalizar Documento** (P1). Confirmação e erro: **não há print**.

## 2. Rota e cliente

- Rota em **tabela**, uma linha por rota: data, roteiro (código), dia da semana, hora de saída, nome, documentos (ex.: 2/3) e status (P2, P3).
- Ordem: data e, dentro dela, hora de saída (P2, P3).
- Às 19:43 de segunda a lista já trazia **rotas de terça**, com documentos feitos (P2).
- O operador reconhece a rota pelo **código e pelo nome** (usuário).
- Cliente em letra grande no topo. Abaixo: `ROTA: código DIA hora - nome` (P1).
- Há busca por texto (P2, P3).

## 3. Termos

Roteiro, Rota, Nome da rota, Hora saída rota, Documento, Andamento, Finalizado, Pesquisar, Voltar, Buscar Roteiro, Peso Manual, Finalizar Documento, Excluir, Kg Bruto, Kg Líquido, Tara, Gaiolas, Kg Coletados, Kg Totais.

## 4. Cores

O usuário informou que não importam agora. Fica só o que se vê: Andamento aparece em vermelho e em verde; Finalizado em amarelo, azul e cinza (P2, P3). O significado **não foi confirmado**. Seta e botão sem uso ficam cinza; com uso, teal.

## 5. Posições

- Título no alto, à esquerda (P2, P3).
- **Voltar** no canto superior direito (P2, P3).
- **Sair** (X) no canto superior direito (P1).
- **Finalizar Documento** embaixo, à direita (P1).
- Setas de rolagem na lateral direita (P2, P3).

## 6. Entrada

**Toque** (usuário). A tela também mostra balança, antena e o botão Peso Manual (P1). Atalhos de teclado: não informados.

## 7. Comparação e proposta (aprovada em 28/12/2026)

| Elemento | SCANOUT | LaundryExpedição antes | Proposta | Por quê |
|---|---|---|---|---|
| Pergunta do peso | "Kg Líquido" | "Qual é o peso?" | "Qual é o peso líquido?" | Não digitar o bruto por engano |
| Rotas de amanhã | Na lista | Não aparecem | Depois das de hoje, com etiqueta | Ver item 8 |
| Rota no cartão | Código e nome sempre | Código só se o nome repetir | Código em destaque e nome, sempre | É como o operador reconhece |
| Saída | "Hora saída rota" | "Sai às 07:30" | "Saída 07:30" | Mesmo termo |
| Rota na tela do cliente | `ROTA: código DIA hora - nome` | Etiqueta só com o nome | A mesma linha, sob o título | Leitura já conhecida |
| Rota em "Salvo!" | (sem print) | Só o nome | `ROTA: código - nome` | Conferência |
| Ordem das rotas | Data e hora de saída | Hora de saída | Manter | Já é igual |
| Voltar | Direita | Esquerda | Direita; o peso vai para a esquerda | Mesma posição |
| Sair | Direita | Direita | Manter | Já é igual |
| Rolagem | Setas grandes à direita | Barra e aviso "Mais abaixo" | Setas grandes à direita, cinza no fim; barra mantida | Melhor para toque |
| Nome do cliente | Inteiro | Até 2 linhas, depois "…" | Inteiro | Evita trocar de cliente |
| Nome do aplicativo | Marca própria | Não aparece | "LaundryExpedição" discreto em todas as telas | Não confundir os sistemas |
| Aviso | Finalizar Documento | Não há | Peso: "Não finaliza no SCANOUT". Salvo: "Isto não finaliza o documento no SCANOUT." | Sem passo novo |
| Cores | Não confirmadas | Verde = pronto, com ✓ e palavra | Manter | Usuário: não importam agora |

**Alterado depois, a pedido do usuário (28/12/2026):** as telas mostram só o logo, sem o nome do aplicativo e sem os avisos do SCANOUT.

**Fica de fora:** tabela, busca, páginas, impressão, RFID, taras, gaiolas, item manual e finalizados. Não servem para registrar peso, rota e cliente.

## 8. Decisões do usuário (28/12/2026)

1. **Peso líquido.** O LaundryExpedição é só uma fonte alternativa de dados para análise. Título proposto: "Qual é o peso líquido?".
2. **O expedidor pode expedir todas as rotas.** Proposta: mostrar as de hoje e, depois, as de amanhã com a etiqueta "Saída de amanhã", como na lista do SCANOUT.

### Rotas de amanhã (regra de envio, aprovada pelo usuário)

- O LaundryControl aceita lançamento a partir da véspera do dia da rota. Rota de depois de amanhã seria recusada.
- Ele só cria a agenda do dia quando o dia chega. Enviado na véspera, o lançamento seria recusado e ficaria com erro.
- Solução: gravar na hora no computador e **enviar só quando virar o dia da rota**, com a data e a hora reais. Sem mudança no LaundryControl.
- Consequências: o peso só aparece no LaundryControl no dia da rota, com o aplicativo aberto; até lá, outro computador não vê que o cliente já foi lançado.

Aplicado na versão 1.0.2. Antes e depois em `docs/capturas/proposta-scanout/`.
