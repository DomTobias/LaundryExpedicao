<?php
/**
 * PrinterSettings — configuração de impressão salva localmente em <dados>/printer.json.
 * Os valores padrão reproduzem exatamente o comprovante de pesagem original.
 */
require_once __DIR__ . '/../../Config/AppConfig.php';

final class PrinterSettings
{
    public const TEMPLATES = [
        'pesagem_padrao'   => 'Pesagem — padrão (layout original)',
        'pesagem_compacto' => 'Pesagem — compacto (economiza papel)',
    ];

    public const DEFAULTS = [
        'printer_name'     => '',
        'paper_width_mm'   => 80,
        'columns'          => 32,          // caracteres por linha (layout original: 32)
        'template'         => 'pesagem_padrao',
        'header_text'      => 'REGISTRO DE PESAGEM',
        'header_bold'      => true,
        'body_align'       => 'left',      // left | center
        'text_size'        => 'normal',    // normal | grande
        'liquido_size'     => 'duplo',     // normal | alto | duplo (altura+largura)
        'show_id'          => true,
        'show_data'        => true,
        'show_hora'        => true,
        'show_cliente'     => true,
        'show_item'        => true,
        'show_bruto'       => true,
        'show_tara'        => true,
        'footer_text'      => '',
        'margin_left'      => 0,           // pontos (GS L); 0 = padrão da impressora
        'line_spacing'     => 0,           // pontos (ESC 3); 0 = padrão da impressora
        'feed_lines'       => 3,           // linhas em branco antes do corte
        'cut'              => 'total',     // total | parcial | nenhum
        'codepage'         => 'none',      // none | cp858 (envia ESC t 19)
    ];

    public static function file(): string { return AppConfig::path('printer.json'); }

    public static function load(): array
    {
        $data = [];
        if (is_file(self::file())) {
            $data = json_decode((string) file_get_contents(self::file()), true) ?: [];
        } else {
            // Migra a configuração antiga (Config/config.json do projeto web), se existir.
            $old = AppConfig::projectDir() . '/Config/config.json';
            if (is_file($old)) {
                $o = json_decode((string) file_get_contents($old), true) ?: [];
                if (!empty($o['printer_name'])) $data['printer_name'] = $o['printer_name'];
            }
        }
        return self::sanitize(array_replace(self::DEFAULTS, $data));
    }

    public static function save(array $input): array
    {
        $s = self::sanitize(array_replace(self::load(), $input));
        AppConfig::writeJson(self::file(), $s);
        return $s;
    }

    /** Validação/normalização de todos os campos (nada chega cru ao serviço de impressão). */
    public static function sanitize(array $in): array
    {
        $d = self::DEFAULTS;
        $s = [];
        $name = trim((string) ($in['printer_name'] ?? ''));
        $s['printer_name']   = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $name), 0, 200);
        $s['paper_width_mm'] = in_array((int) ($in['paper_width_mm'] ?? 80), [58, 80], true) ? (int) $in['paper_width_mm'] : 80;
        $s['columns']        = max(20, min(64, (int) ($in['columns'] ?? $d['columns'])));
        $s['template']       = array_key_exists($in['template'] ?? '', self::TEMPLATES) ? $in['template'] : $d['template'];
        $s['header_text']    = mb_substr(self::clean($in['header_text'] ?? $d['header_text']), 0, 64);
        $s['body_align']     = in_array($in['body_align'] ?? '', ['left', 'center'], true) ? $in['body_align'] : 'left';
        $s['text_size']      = in_array($in['text_size'] ?? '', ['normal', 'grande'], true) ? $in['text_size'] : 'normal';
        $s['liquido_size']   = in_array($in['liquido_size'] ?? '', ['normal', 'alto', 'duplo'], true) ? $in['liquido_size'] : 'duplo';
        foreach (['header_bold', 'show_id', 'show_data', 'show_hora', 'show_cliente', 'show_item', 'show_bruto', 'show_tara'] as $k) {
            $s[$k] = filter_var($in[$k] ?? $d[$k], FILTER_VALIDATE_BOOLEAN);
        }
        $s['footer_text']    = mb_substr(self::clean($in['footer_text'] ?? '', true), 0, 300);
        $s['margin_left']    = max(0, min(200, (int) ($in['margin_left'] ?? 0)));
        $s['line_spacing']   = max(0, min(120, (int) ($in['line_spacing'] ?? 0)));
        $s['feed_lines']     = max(0, min(10, (int) ($in['feed_lines'] ?? 3)));
        $s['cut']            = in_array($in['cut'] ?? '', ['total', 'parcial', 'nenhum'], true) ? $in['cut'] : 'total';
        $s['codepage']       = in_array($in['codepage'] ?? '', ['none', 'cp858'], true) ? $in['codepage'] : 'none';
        return $s;
    }

    private static function clean(mixed $v, bool $multiline = false): string
    {
        $v = (string) $v;
        $v = $multiline ? str_replace("\r", '', $v) : str_replace(["\r", "\n"], ' ', $v);
        // remove caracteres de controle (impede injeção de comandos ESC/POS)
        return preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $v);
    }
}
