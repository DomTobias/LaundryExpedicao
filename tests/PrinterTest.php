<?php
/**
 * Testes de impressão:
 *  1. O modelo padrão gera os MESMOS bytes ESC/POS do print-bridge original (tests/fixtures/server_original.py).
 *  2. Configurações são validadas (caracteres de controle removidos, limites aplicados).
 *  3. Prévia contém as linhas esperadas.
 *
 *   php tests/PrinterTest.php
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../Services/Printer/ReceiptBuilder.php';

$samples = [
    ['id' => 5781, 'data' => '05/06/2026', 'hora' => '07:33:42', 'cliente_nome' => 'Lar Doce Lar', 'item_nome' => 'Dobra',
     'tara_valor' => 47.8, 'valor_bruto' => 102, 'valor_liquido' => 54.2],
    ['id' => 12, 'data' => '08/11/2026', 'hora' => '23:59:59', 'cliente_nome' => 'Hospital São João', 'item_nome' => 'Lençol',
     'tara_valor' => 2.5, 'valor_bruto' => 1234.56, 'valor_liquido' => 1232.06],
];

$py = <<<'PY'
import json, sys, importlib.util
spec = importlib.util.spec_from_file_location('orig', sys.argv[1])
m = importlib.util.module_from_spec(spec); spec.loader.exec_module(m)
d = json.loads(sys.stdin.buffer.read().decode('utf-8'))
sys.stdout.write(' HEX:' + m.build_escpos(d).hex())
PY;
$pyFile = sys_get_temp_dir() . '/lp_orig_' . getmypid() . '.py';
file_put_contents($pyFile, $py);

foreach ($samples as $i => $d) {
    $php = (new ReceiptBuilder(PrinterSettings::DEFAULTS))->pesagem($d)->escpos();

    // O original recebia os valores como o MySQL os devolvia (DECIMAL → "54.20").
    $orig = $d;
    foreach (['tara_valor', 'valor_bruto', 'valor_liquido'] as $k) $orig[$k] = ReceiptBuilder::dec($d[$k]);
    $proc = proc_open(['python', '-I', $pyFile, __DIR__ . '/fixtures/server_original.py'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], json_encode($orig, JSON_UNESCAPED_UNICODE)); fclose($pipes[0]);
    $hex = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    proc_close($proc);
    check("amostra $i: python original executou", $hex !== '' , $err);
    check("amostra $i: bytes idênticos ao layout original (" . strlen($php) . " bytes)", bin2hex($php) === trim(substr($hex, strpos($hex, 'HEX:') + 4)),
        "php=" . bin2hex($php) . "\npy =" . trim($hex));
}
@unlink($pyFile);

// Validação de configurações
$s = PrinterSettings::sanitize(['printer_name' => "POS\x1b@80", 'columns' => 999, 'header_text' => "A\x1bB\nC",
    'cut' => 'explodir', 'template' => '../x', 'feed_lines' => -4, 'paper_width_mm' => 33]);
check('nome da impressora sem caracteres de controle', $s['printer_name'] === 'POS@80');
check('colunas limitadas a 64', $s['columns'] === 64);
check('cabeçalho sem ESC e sem quebra de linha', $s['header_text'] === 'AB C');
check('corte inválido → padrão', $s['cut'] === 'total');
check('modelo inválido → padrão', $s['template'] === 'pesagem_padrao');
check('linhas de avanço >= 0', $s['feed_lines'] === 0);
check('papel inválido → 80mm', $s['paper_width_mm'] === 80);

// Modelo compacto + opções
$c = PrinterSettings::sanitize(array_replace(PrinterSettings::DEFAULTS, ['template' => 'pesagem_compacto', 'cut' => 'parcial',
    'footer_text' => 'Obrigado', 'codepage' => 'cp858', 'margin_left' => 8, 'show_tara' => false]));
$b = (new ReceiptBuilder($c))->pesagem($samples[1]);
$bytes = $b->escpos();
check('compacto: corte parcial (GS V 66)', str_ends_with($bytes, "\x1dV\x42\x00"));
check('compacto: tabela de caracteres ESC t 19', str_contains($bytes, "\x1bt\x13"));
check('compacto: margem esquerda GS L', str_contains($bytes, "\x1dL\x08\x00"));
check('compacto: sem TARA', !str_contains($bytes, 'TARA'));
check('acentos convertidos para CP858 (Ã = 0xC7)', str_contains($bytes, "S\xC7O JO\xC7O"));
$prev = $b->preview();
$texts = array_column(array_filter($prev, fn($l) => isset($l['text'])), 'text');
check('prévia contém peso líquido destacado', (bool) array_filter($prev, fn($l) => ($l['text'] ?? '') === '1232.06 kg' && $l['dw'] && $l['dh']));
check('prévia contém rodapé', in_array('Obrigado', $texts, true));
check('prévia marca o corte', (bool) array_filter($prev, fn($l) => isset($l['cut'])));

$t = (new ReceiptBuilder(PrinterSettings::DEFAULTS))->teste('POS-80')->escpos();
check('página de teste gerada', str_contains($t, 'TESTE DE IMPRESSAO') && str_contains($t, 'POS-80'));

done();
