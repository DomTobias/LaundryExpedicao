<?php
/**
 * Teste ponta a ponta das APIs (servidor PHP real + SQLite local).
 *
 *   LP_TEST_URL=http://127.0.0.1:8765 php tests/ApiTest.php
 *
 * O servidor deve estar rodando com um LP_DATA_DIR de TESTE (banco vazio).
 * Também valida que cada escrita entrou na fila de sincronização.
 */
// "Hoje" precisa usar o mesmo fuso do aplicativo (LP_TZ ou o fuso do Windows),
// e não o date.timezone do php.ini de quem executa o teste.
require_once __DIR__ . '/../Config/AppConfig.php';
AppConfig::bootTimezone();

$base = rtrim(getenv('LP_TEST_URL') ?: 'http://127.0.0.1:8765', '/');
$dbFile = getenv('LP_TEST_DB');   // opcional: caminho do laundry.db usado pelo servidor
$pass = 0; $fail = 0;
function check(string $n, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? "  [OK]   " : "  [FALHA] ") . $n . ($ok || !$d ? '' : "\n         $d") . "\n"; }
function api(string $method, string $path, ?array $body = null, array $headers = []): array {
    global $base;
    $h = "Content-Type: application/json\r\n" . implode('', array_map(fn($x) => "$x\r\n", $headers));
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => $h, 'ignore_errors' => true, 'timeout' => 20,
        'content' => $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE)]]);
    $raw = @file_get_contents($base . $path, false, $ctx);
    preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m);
    return ['code' => (int) ($m[1] ?? 0), 'json' => json_decode((string) $raw, true), 'raw' => (string) $raw];
}
$today = date('Y-m-d');

echo "Saúde e segurança\n";
check('health', api('GET', '/api/app/health')['json']['success'] ?? false);
check('Host externo bloqueado (DNS rebinding)', api('GET', '/api/cliente', null, ['Host: evil.example'])['code'] === 403);
check('Origin externo bloqueado em POST', api('POST', '/api/cliente', ['nome' => 'x'], ['Origin: http://evil.example'])['code'] === 403);
check('arquivo .php fora de Views não é executado', api('GET', '/Services/Sync/worker.php')['code'] === 404);
check('config.json não é servido', api('GET', '/Config/config.json')['code'] === 404);
check('PHP dentro de Views não é executado diretamente', api('GET', '/Views/dashboard/dashboard_data.php')['code'] === 404);
check('estático permitido (CSS)', api('GET', '/Views/pesagem/pesagem.css')['code'] === 200);
check('fonte local servida', api('GET', '/Views/vendor/fonts/fonts.css')['code'] === 200);
check('Chart.js local servido', api('GET', '/Views/vendor/js/chart.umd.js')['code'] === 200);

echo "Cadastros\n";
$c  = api('POST', '/api/cliente', ['nome' => 'Hospital São Lucas']);  check('cria cliente com acento', $c['code'] === 201, $c['raw']);
$cid = $c['json']['id'] ?? 0;
$i1 = api('POST', '/api/item', ['nome' => 'Dobra'])['json']['id'] ?? 0;
$i2 = api('POST', '/api/item', ['nome' => 'Lençol'])['json']['id'] ?? 0;
check('cria itens', $i1 > 0 && $i2 > 0);
$tid = api('POST', '/api/tara', ['valor' => '2,5'])['json']['id'] ?? 0;   check('cria tara com vírgula', $tid > 0);
$oid = api('POST', '/api/operador', ['nome' => 'Maria'])['json']['id'] ?? 0; check('cria operador', $oid > 0);
$pid = api('POST', '/api/processo', ['nome' => 'Algodão'])['json']['id'] ?? 0; check('cria processo', $pid > 0);
$lc = api('GET', '/api/cliente')['json']['data'] ?? [];
check('lista clientes com data dd/mm/aaaa hh:mm', isset($lc[0]) && preg_match('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $lc[0]['data']), json_encode($lc));
check('data do cadastro é a hora LOCAL (não UTC)', isset($lc[0]) && substr($lc[0]['data'], 11, 2) === date('H'), ($lc[0]['data'] ?? '') . ' vs ' . date('H:i'));
check('atualiza cliente', api('PUT', "/api/cliente/$cid", ['nome' => 'Hospital São Lucas II'])['json']['success'] ?? false);
check('valida nome vazio', api('POST', '/api/operador', ['nome' => ' '])['code'] === 422);
$tmpItem = api('POST', '/api/item', ['nome' => 'Temporário'])['json']['id'];
check('exclui item sem vínculo', api('DELETE', "/api/item/$tmpItem")['json']['success'] ?? false);

echo "Pesagem\n";
$p1 = api('POST', '/api/pesagem', ['valor_bruto' => 102, 'valor_liquido' => 99.5, 'id_tara' => $tid, 'id_cliente' => $cid, 'id_item' => $i1]);
check('cria pesagem', $p1['code'] === 201, $p1['raw']);
$p2 = api('POST', '/api/pesagem', ['valor_bruto' => 1500, 'valor_liquido' => 1497.5, 'id_tara' => $tid, 'id_cliente' => $cid, 'id_item' => $i2]);
$pid1 = $p1['json']['id']; $pid2 = $p2['json']['id'];
$list = api('GET', '/api/pesagem')['json']['data'] ?? [];
check('lista pesagens de hoje (2)', count($list) === 2, json_encode($list));
check('kg formatado pt-BR (1.497,50)', ($list[0]['kg'] ?? '') === '1.497,50', $list[0]['kg'] ?? '');
check('colunas originais preservadas', isset($list[0]) && array_keys($list[0]) === ['id', 'data', 'hora', 'item', 'cliente', 'kg'], json_encode(array_keys($list[0] ?? [])));
$st = api('GET', "/api/pesagem/stats?from=$today&to=$today")['json']['data'] ?? [];
check('stats do dia', ($st['total_registros'] ?? 0) === 2 && $st['total_kg'] === '1.597,00', json_encode($st));
check('edita pesagem', api('PUT', "/api/pesagem/$pid1", ['valor_bruto' => 110, 'valor_liquido' => 107.5, 'id_tara' => $tid, 'id_cliente' => $cid, 'id_item' => $i1])['json']['success'] ?? false);
$g = api('GET', "/api/pesagem/$pid1")['json']['data'] ?? [];
check('consulta para edição (nomes e tara)', ($g['cliente_nome'] ?? '') === 'Hospital São Lucas II' && (float) $g['tara_valor'] === 2.5 && (float) $g['valor_bruto'] === 110.0, json_encode($g));
check('opções do formulário', count(api('GET', '/api/pesagem/options')['json']['itens'] ?? []) === 2);
check('histórico por período', (api('GET', "/api/pesagem/historico?from=$today&to=$today")['json']['total'] ?? 0) === 2);
check('histórico sem resultados em outro período', (api('GET', '/api/pesagem/historico?from=2001-01-01&to=2001-01-02')['json']['total'] ?? -1) === 0);
check('validação: bruto zero', api('POST', '/api/pesagem', ['valor_bruto' => 0, 'valor_liquido' => 0, 'id_tara' => $tid, 'id_cliente' => $cid, 'id_item' => $i1])['code'] === 422);
$fk = api('POST', '/api/pesagem', ['valor_bruto' => 5, 'valor_liquido' => 2, 'id_tara' => 999, 'id_cliente' => $cid, 'id_item' => $i1]);
check('integridade referencial: tara inexistente → 409', $fk['code'] === 409, $fk['raw']);
$del = api('DELETE', "/api/cliente/$cid");
check('integridade referencial: cliente em uso não é excluído (409)', $del['code'] === 409, $del['raw']);
check('exclui pesagem', api('DELETE', "/api/pesagem/$pid2")['json']['success'] ?? false);

echo "Secagem / Peso de entrada / Limpeza de felpas\n";
$s = api('POST', '/api/secagem', ['secadora' => '3', 'id_operador' => $oid, 'id_processo' => $pid]);
check('cria secagem', $s['code'] === 201, $s['raw']);
check('lista secagem do dia', count(api('GET', '/api/secagem')['json']['data'] ?? []) === 1);
check('edita secagem', api('PUT', '/api/secagem/' . $s['json']['id'], ['secadora' => '4', 'id_operador' => $oid, 'id_processo' => $pid])['json']['success'] ?? false);
$ss = api('GET', "/api/secagem/stats?from=$today&to=$today")['json']['data'] ?? [];
check('stats secagem', ($ss['total_registros'] ?? 0) === 1 && $ss['total_secadoras'] === 1);
check('histórico secagem', (api('GET', "/api/secagem/historico?from=$today")['json']['total'] ?? 0) === 1);
$pe = api('POST', '/api/peso-entrada', ['id_cliente' => $cid, 'peso_kg' => 120.4, 'data_hora' => date('Y-m-d H:i') . ':00', 'observacao' => 'Entrada manhã']);
check('cria peso de entrada', $pe['code'] === 201, $pe['raw']);
$pel = api('GET', "/api/peso-entrada?from=$today&to=$today")['json']['data'] ?? [];
check('lista peso de entrada (hora hh:mm)', count($pel) === 1 && preg_match('/^\d{2}:\d{2}$/', $pel[0]['hora']), json_encode($pel));
check('edita peso de entrada', api('PUT', '/api/peso-entrada/' . $pe['json']['id'], ['id_cliente' => $cid, 'peso_kg' => 121, 'data_hora' => date('Y-m-d H:i') . ':00'])['json']['success'] ?? false);
$lf = api('POST', '/api/limpeza-felpas', ['id_operador' => $oid, 'secadora' => '2', 'data_hora' => date('Y-m-d H:i') . ':00']);
check('cria limpeza de felpas', $lf['code'] === 201, $lf['raw']);
check('lista limpezas de hoje', count(api('GET', '/api/limpeza-felpas')['json']['data'] ?? []) === 1);
check('exclui limpeza', api('DELETE', '/api/limpeza-felpas/' . $lf['json']['id'])['json']['success'] ?? false);

echo "Dashboard\n";
$d = api('GET', '/sistema/dashboard/data');
check('dashboard/data responde ok', ($d['json']['status'] ?? '') === 'ok', $d['raw']);
$g1 = $d['json']['data']['g1'] ?? [];
check('gráfico 1: 7 dias, hoje = 107,5 kg', count($g1['data'] ?? []) === 7 && end($g1['data']) == 107.5, json_encode($g1));
$g6 = $d['json']['data']['g6'] ?? [];
check('gráfico 6: entrada x pesado por cliente', ($g6['total_entrada'] ?? 0) == 121 && ($g6['total_pesado'] ?? 0) == 107.5, json_encode($g6));
check('dashboard HTML', str_contains(api('GET', '/dashboard')['raw'], '/Views/vendor/js/chart.umd.js'));

echo "Telas\n";
foreach (['/home', '/pesagem', '/adicionarpesagem', '/editarpesagem?id=1', '/historicopesagem', '/pesoentrada', '/adicionarpesoentrada',
          '/secagem', '/adicionarsecagem', '/historicosecagem', '/limpezafelpas', '/cadastrarlimpezafelpas', '/item', '/processos',
          '/clientes', '/operadores', '/tara', '/dashboard', '/configuracoes/impressao', '/configuracoes/sincronizacao'] as $page) {
    $r = api('GET', $page);
    check("tela $page", $r['code'] === 200 && str_contains($r['raw'], 'desktop/desktop.js') && !str_contains($r['raw'], 'googleapis') && !str_contains($r['raw'], 'cdnjs'));
}

echo "Sincronização (estado local)\n";
$ss = api('GET', '/api/sync/status')['json'] ?? [];
check('status de sincronização', ($ss['success'] ?? false) && isset($ss['pending']), json_encode($ss));
check('todas as escritas foram para a fila (pendentes > 0)', ($ss['pending'] ?? 0) >= 15, 'pendentes=' . ($ss['pending'] ?? '?'));
check('config não expõe senha', !array_key_exists('password', api('GET', '/api/sync/config')['json']['data'] ?? ['password' => 1]));

echo "Impressão\n";
$set = api('GET', '/api/printer/settings')['json'] ?? [];
check('configurações de impressão (padrão)', ($set['data']['template'] ?? '') === 'pesagem_padrao');
$pr = api('GET', '/api/printer/printers')['json'] ?? [];
check('lista impressoras do Windows', ($pr['success'] ?? false) && count($pr['printers'] ?? []) > 0, json_encode($pr));
$np = api('POST', '/api/print/pesagem', ['id' => $pid1]);
// Sem impressora configurada → 409; impressora migrada do config antigo que não existe aqui → not_found.
check('impressora ausente/não configurada → falha com mensagem clara',
    ($np['json']['success'] ?? true) === false && ($np['code'] === 409 || ($np['json']['status'] ?? '') === 'not_found'), $np['raw']);
$prev = api('POST', '/api/printer/preview', ['kind' => 'pesagem', 'settings' => []])['json'] ?? [];
check('prévia do comprovante usa última pesagem', in_array('107.50 kg', array_column(array_filter($prev['lines'] ?? [], fn($l) => isset($l['text'])), 'text'), true), json_encode($prev));
$names = array_column($pr['printers'] ?? [], 'name');
if (in_array('POS-80', $names, true)) {
    api('POST', '/api/printer/settings', ['printer_name' => 'POS-80']);
    $r = api('POST', '/api/print/pesagem', ['id' => $pid1]);
    check('impressora offline (POS-80) → falha informada, não "sucesso"', $r['code'] === 502 && ($r['json']['success'] ?? true) === false, $r['raw']);
}
if (in_array('__SIMULADO__', $names, true)) {
    check('salva impressora selecionada', (api('POST', '/api/printer/settings', ['printer_name' => '__SIMULADO__'])['json']['data']['printer_name'] ?? '') === '__SIMULADO__');
    check('configuração persistida', (api('GET', '/api/printer/settings')['json']['data']['printer_name'] ?? '') === '__SIMULADO__');
    $r = api('POST', '/api/print/pesagem', ['id' => $pid1]);
    check('impressão de pesagem confirmada pelo serviço', ($r['json']['success'] ?? false) && ($r['json']['status'] ?? '') === 'printed', $r['raw']);
    if (!empty($r['json']['file'])) check('bytes ESC/POS enviados contêm o peso líquido', str_contains((string) @file_get_contents($r['json']['file']), '107.50 kg'));
    check('impressão de teste', api('POST', '/api/printer/test', ['kind' => 'teste'])['json']['success'] ?? false);
}
check('pesagem inexistente → 404', api('POST', '/api/print/pesagem', ['id' => 99999])['code'] === 404);

echo "\n  $pass aprovado(s), $fail falha(s)\n";
exit($fail ? 1 : 0);
