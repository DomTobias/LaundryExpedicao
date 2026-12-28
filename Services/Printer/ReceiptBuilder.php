<?php
/**
 * ReceiptBuilder — monta o comprovante como uma lista de comandos e gera:
 *   - bytes ESC/POS (enviados em RAW à impressora térmica), e
 *   - a prévia (linhas com alinhamento/negrito/tamanho) exibida na tela de configuração.
 *
 * O modelo 'pesagem_padrao' com as configurações padrão gera exatamente os mesmos bytes
 * do print-bridge/server.py original (build_escpos) — verificado em tests/PrinterTest.php.
 */
require_once __DIR__ . '/PrinterSettings.php';

final class ReceiptBuilder
{
    private const ESC = "\x1b";
    private const GS  = "\x1d";

    /** @var array<int, array{0:string,1:mixed}> */
    private array $ops = [];

    public function __construct(private array $s) {}

    // ── Comandos ─────────────────────────────────────────────────────
    private function init(): void               { $this->ops[] = ['init', null]; }
    private function align(string $a): void     { $this->ops[] = ['align', $a]; }
    private function style(int $flags): void    { $this->ops[] = ['style', $flags]; }
    private function text(string $t): void      { $this->ops[] = ['text', $t]; }
    private function raw(string $b): void       { $this->ops[] = ['raw', $b]; }

    private function line(string $ch): string   { return str_repeat($ch, $this->s['columns']); }

    private function bodyStyle(): int           { return $this->s['text_size'] === 'grande' ? 0x10 : 0x00; }

    private function liquidoStyle(): int
    {
        return match ($this->s['liquido_size']) { 'normal' => 0x08, 'alto' => 0x18, default => 0x38 };
    }

    /** Valores no mesmo formato que o MySQL devolvia (DECIMAL com 2 casas). */
    public static function dec(mixed $v): string
    {
        return number_format((float) str_replace(',', '.', (string) $v), 2, '.', '');
    }

    // ── Modelos ──────────────────────────────────────────────────────
    public function pesagem(array $d): self
    {
        $s = $this->s;
        $id      = $d['id'] ?? '?';
        $data    = $d['data'] ?? '?';
        $hora    = $d['hora'] ?? '?';
        $cliente = mb_strtoupper((string) ($d['cliente_nome'] ?? $d['cliente'] ?? '?'));
        $item    = mb_strtoupper((string) ($d['item_nome'] ?? $d['item'] ?? '?'));
        $tara    = self::dec($d['tara_valor'] ?? 0);
        $bruto   = self::dec($d['valor_bruto'] ?? 0);
        $liquido = self::dec($d['valor_liquido'] ?? 0);
        $bodyAlign = $s['body_align'];

        $this->init();
        if ($s['codepage'] === 'cp858') $this->raw(self::ESC . "t\x13");
        if ($s['margin_left'] > 0)      $this->raw(self::GS . 'L' . chr($s['margin_left'] & 0xFF) . chr($s['margin_left'] >> 8));
        if ($s['line_spacing'] > 0)     $this->raw(self::ESC . '3' . chr($s['line_spacing']));

        if ($s['template'] === 'pesagem_compacto') {
            $this->align('center');
            $this->style($s['header_bold'] ? 0x08 : 0x00);
            $this->text($s['header_text'] . "\n");
            $this->style($this->bodyStyle());
            $this->text($this->line('-') . "\n");
            $this->align($bodyAlign);
            $info = [];
            if ($s['show_id'])   $info[] = "#$id";
            if ($s['show_data']) $info[] = $data;
            if ($s['show_hora']) $info[] = $hora;
            if ($info) $this->text(implode('  ', $info) . "\n");
            if ($s['show_cliente']) $this->text("CLIENTE: $cliente\n");
            if ($s['show_item'])    $this->text("ITEM: $item\n");
            $this->align('center');
            $this->style($this->liquidoStyle());
            $this->text("$liquido kg\n");
            $this->style($this->bodyStyle());
            $this->align($bodyAlign);
            $extra = [];
            if ($s['show_bruto']) $extra[] = "BRUTO: $bruto";
            if ($s['show_tara'])  $extra[] = "TARA: $tara";
            if ($extra) $this->text(implode('  ', $extra) . "\n");
            $this->text($this->line('-') . "\n");
        } else {
            // ── Layout original (print-bridge/server.py) ─────────────
            $this->align('center');
            $this->text($this->line('=') . "\n");
            $this->style($s['header_bold'] ? 0x08 : 0x00);
            $this->text($s['header_text'] . "\n");
            $this->style($this->bodyStyle());
            $this->text($this->line('=') . "\n\n");

            $this->align($bodyAlign);
            $any = false;
            if ($s['show_id'])   { $this->text("ID: $id\n");     $any = true; }
            if ($s['show_data']) { $this->text("DATA: $data\n"); $any = true; }
            if ($s['show_hora']) { $this->text("HORA: $hora\n"); $any = true; }
            if ($any) $this->text("\n");

            if ($s['show_cliente']) { $this->text("CLIENTE:\n"); $this->text("$cliente\n\n"); }
            if ($s['show_item'])    { $this->text("ITEM:\n");    $this->text("$item\n\n"); }

            $this->text($this->line('-') . "\n");
            $this->text("PESO LIQUIDO:\n\n");
            $this->style($this->liquidoStyle());
            $this->text("$liquido kg\n");
            $this->style($this->bodyStyle());
            $this->text("\n" . $this->line('-') . "\n");

            if ($s['show_bruto']) $this->text("PESO BRUTO: $bruto\n");
            if ($s['show_tara'])  $this->text("TARA: $tara\n");
            if ($s['show_bruto'] || $s['show_tara']) $this->text($this->line('-') . "\n");
        }

        $this->footerAndCut();
        return $this;
    }

    /** Página de teste: mostra largura, alinhamentos e tamanhos. */
    public function teste(string $printerName): self
    {
        $s = $this->s;
        $this->init();
        if ($s['codepage'] === 'cp858') $this->raw(self::ESC . "t\x13");
        if ($s['margin_left'] > 0)      $this->raw(self::GS . 'L' . chr($s['margin_left'] & 0xFF) . chr($s['margin_left'] >> 8));
        if ($s['line_spacing'] > 0)     $this->raw(self::ESC . '3' . chr($s['line_spacing']));
        $this->align('center');
        $this->text($this->line('=') . "\n");
        $this->style(0x08);
        $this->text("LAUNDRY PRODUCTION\nTESTE DE IMPRESSAO\n");
        $this->style(0x00);
        $this->text($this->line('=') . "\n");
        $this->align('left');
        $this->text('Impressora: ' . mb_substr($printerName, 0, 40) . "\n");
        $this->text('Papel: ' . $s['paper_width_mm'] . "mm  Colunas: {$s['columns']}\n");
        $this->text('Data: ' . date('d/m/Y H:i:s') . "\n");
        $ruler = '';
        for ($i = 1; $i <= $s['columns']; $i++) $ruler .= $i % 10 === 0 ? (string) intdiv($i, 10) % 10 : ($i % 5 === 0 ? '+' : '.');
        $this->text($ruler . "\n");
        $this->text("Esquerda\n");
        $this->align('center'); $this->text("Centro\n");
        $this->align('left');
        $this->style($this->liquidoStyle());
        $this->text("123.45 kg\n");
        $this->style(0x00);
        $this->text("Acentuacao: ÁÉÍÓÚ ÇÃÕ áéíóú çãõ\n");
        $this->text($this->line('-') . "\n");
        $this->footerAndCut();
        return $this;
    }

    private function footerAndCut(): void
    {
        $s = $this->s;
        if (trim($s['footer_text']) !== '') {
            $this->align('center');
            $this->style(0x00);
            $this->text(rtrim($s['footer_text']) . "\n");
        }
        $this->text(str_repeat("\n", $s['feed_lines']));
        match ($s['cut']) {
            'total'   => $this->raw(self::GS . "V\x41\x00"),
            'parcial' => $this->raw(self::GS . "V\x42\x00"),
            default   => null,
        };
    }

    // ── Saídas ───────────────────────────────────────────────────────
    public function escpos(): string
    {
        $out = '';
        foreach ($this->ops as [$op, $v]) {
            $out .= match ($op) {
                'init'  => self::ESC . '@',
                'align' => self::ESC . 'a' . ['left' => "\x00", 'center' => "\x01", 'right' => "\x02"][$v],
                'style' => self::ESC . '!' . chr($v),
                'text'  => self::encode($v),
                'raw'   => $v,
            };
        }
        return $out;
    }

    /** Linhas para a prévia: [{text, align, bold, dh, dw}] */
    public function preview(): array
    {
        $lines = [];
        $align = 'left'; $flags = 0; $buf = ''; $lineAlign = null; $lineFlags = 0;
        $flush = function () use (&$lines, &$buf, &$lineAlign, &$lineFlags, &$align, &$flags) {
            $f = $lineAlign === null ? $flags : $lineFlags;
            $lines[] = ['text' => $buf, 'align' => $lineAlign ?? $align,
                        'bold' => (bool) ($f & 0x08), 'dh' => (bool) ($f & 0x10), 'dw' => (bool) ($f & 0x20)];
            $buf = ''; $lineAlign = null;
        };
        foreach ($this->ops as [$op, $v]) {
            if ($op === 'init')  { $align = 'left'; $flags = 0; }
            if ($op === 'align') { $align = $v; }
            if ($op === 'style') { $flags = $v; }
            if ($op === 'text') {
                foreach (preg_split('/(\n)/', $v, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
                    if ($part === "\n") { $flush(); continue; }
                    if ($part === '') continue;
                    if ($lineAlign === null) { $lineAlign = $align; $lineFlags = $flags; }
                    $buf .= $part;
                }
            }
            if ($op === 'raw' && str_starts_with($v, self::GS . 'V')) {
                $lines[] = ['cut' => true];
            }
        }
        if ($buf !== '') $flush();
        return $lines;
    }

    /** UTF-8 → CP858 (como o Python com errors='replace'). */
    public static function encode(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $ch) {
            if (strlen($ch) === 1) { $out .= $ch; continue; }
            $c = @iconv('UTF-8', 'CP858', $ch);
            if ($c === false || $c === '') $c = @iconv('UTF-8', 'CP850', $ch);
            $out .= ($c === false || $c === '') ? '?' : $c;
        }
        return $out;
    }
}
