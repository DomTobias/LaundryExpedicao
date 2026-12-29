<?php
/**
 * FarolController — API local do Farol da Expedição. Só SQLite: nenhuma destas rotas espera pela rede.
 *
 *   GET  /api/farol/painel?data=&planta=      indicadores, linhas e alertas do dia (planta vazia = a deste computador; 0 = todas)
 *   GET  /api/farol/historico?de=&ate=&planta=&cliente=&rota=&status=
 *   GET  /api/farol/filtros                   plantas, rotas e clientes
 *   GET  /api/farol/avisos                    avisos à espera de sirene/voz + configuração de áudio
 *   POST /api/farol/anunciar   {ids}          reserva os avisos (atômico: nunca anuncia duas vezes)
 *   POST /api/farol/silenciar  {minutos}      0 = voltar a tocar
 *   GET  /api/farol/audio                     configuração + frase de teste com uma rota real
 *   POST /api/farol/audio
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Services/Expedicao/Lancamentos.php';
require_once __DIR__ . '/../Services/Expedicao/Farol.php';
require_once __DIR__ . '/../Services/Sync/SyncState.php';

class FarolController
{
    private PDO $db;
    private Farol $farol;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->farol = new Farol($this->db);
    }

    private function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function erro(string $msg): void { $this->json(['success' => false, 'message' => $msg], 422); }

    private function body(): array
    {
        $b = json_decode((string) file_get_contents('php://input'), true);
        return is_array($b) ? $b : [];
    }

    private function data(string $campo, string $padrao): string
    {
        $v = (string) ($_GET[$campo] ?? '');
        if ($v === '') return $padrao;
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) $this->erro('Data inválida.');
        return $v;
    }

    /** null = todas as plantas. */
    private function planta(): ?int
    {
        $v = (string) ($_GET['planta'] ?? '');
        if ($v === '') return (new Lancamentos($this->db))->plantaId();
        return ctype_digit($v) && (int) $v > 0 ? (int) $v : null;
    }

    public function notFound(): void { $this->json(['success' => false, 'message' => 'Rota não encontrada.'], 404); }

    public function painel(): void
    {
        $planta = $this->planta();
        $s = (new SyncState($this->db))->all();
        $this->json(['success' => true, 'planta' => $planta, 'recebido_em' => $s['last_pull_at'] ?? null]
            + $this->farol->painel($this->data('data', $this->farol->hoje()), $planta));
    }

    public function historico(): void
    {
        $hoje = $this->farol->hoje();
        $de = $this->data('de', substr($hoje, 0, 8) . '01');
        $ate = $this->data('ate', $hoje);
        if ($de > $ate) $this->erro('A data inicial precisa ser antes da final.');
        if ((strtotime($ate) - strtotime($de)) / 86400 > 366) $this->erro('Escolha um período de até 366 dias.');
        $f = array_map('strval', array_intersect_key($_GET, array_flip(['cliente', 'rota', 'status'])));
        $s = (new SyncState($this->db))->all();
        $this->json(['success' => true, 'historico_em' => $s['farol_historico_em'] ?? null, 'farol_erro' => $s['farol_erro'] ?? '']
            + $this->farol->historico($de, $ate, $f + ['planta' => $this->planta()]));
    }

    public function filtros(): void
    {
        $this->json(['success' => true, 'planta' => (new Lancamentos($this->db))->plantaId()] + $this->farol->filtros());
    }

    public function avisos(): void
    {
        $planta = (new Lancamentos($this->db))->plantaId();
        $this->json(['success' => true, 'audio' => $this->audio()]
            + ($planta ? $this->farol->avisos($planta) : ['avisos' => [], 'atrasados' => 0]));
    }

    public function anunciar(): void
    {
        $ids = $this->body()['ids'] ?? null;
        if (!is_array($ids) || count($ids) > 500) $this->erro('Dados inválidos.');
        $avisos = $this->farol->anunciar($ids);
        foreach ($avisos as $a) AppConfig::log('farol.log', "Aviso {$a['tipo']}: {$a['texto']}");
        $this->json(['success' => true, 'avisos' => $avisos]);
    }

    public function silenciar(): void
    {
        $min = filter_var($this->body()['minutos'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 720]]);
        if ($min === false) $this->erro('Tempo inválido.');
        AppConfig::update(['farol' => ['silenciado_ate' => $min ? date('Y-m-d H:i:s', time() + $min * 60) : '']]);
        AppConfig::log('farol.log', $min ? "Avisos silenciados por $min min." : 'Avisos sonoros ligados de novo.');
        $this->json(['success' => true, 'audio' => $this->audio()]);
    }

    private function audio(): array
    {
        $a = AppConfig::get()['farol'];
        $ate = strtotime((string) $a['silenciado_ate']) ?: 0;
        return [
            'som' => (bool) $a['som'], 'voz' => (bool) $a['voz'], 'na_pesagem' => (bool) $a['na_pesagem'],
            'volume' => (int) $a['volume'], 'velocidade' => (float) $a['velocidade'], 'voz_nome' => (string) $a['voz_nome'],
            'silenciado_seg' => max(0, $ate - time()), 'silenciado_ate' => $ate > time() ? date('H:i', $ate) : null,
        ];
    }

    public function getAudio(): void
    {
        // A frase de teste usa a primeira rota real de hoje; sem rota, diz isso.
        $planta = (new Lancamentos($this->db))->plantaId();
        $fala = ['Teste de voz do Farol da Expedição.', 'Nenhuma rota programada para hoje.'];
        $l = $planta ? $this->farol->linhas($this->farol->hoje(), $planta) : [];
        if ($l) {
            $rota = array_values(array_filter($l, fn($x) => $x['rota_codigo'] === $l[0]['rota_codigo']));
            $fala = ['Teste de voz.', ...array_slice(Farol::fala(['tipo' => 'pendente_fim', 'rota_codigo' => $rota[0]['rota_codigo'],
                     'rota_nome' => $rota[0]['rota_nome'], 'clientes' => array_column($rota, 'cliente')]), 1, 2)];
        }
        $this->json(['success' => true, 'data' => $this->audio(), 'teste' => $fala]);
    }

    public function saveAudio(): void
    {
        $b = $this->body();
        $vol = filter_var($b['volume'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        $vel = filter_var($b['velocidade'] ?? null, FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0.7, 'max_range' => 1.4]]);
        if ($vol === false) $this->erro('O volume deve ficar entre 0 e 100.');
        if ($vel === false) $this->erro('A velocidade deve ficar entre 0,7 e 1,4.');
        AppConfig::update(['farol' => [
            'som' => !empty($b['som']), 'voz' => !empty($b['voz']), 'na_pesagem' => !empty($b['na_pesagem']),
            'volume' => $vol, 'velocidade' => round($vel, 2), 'voz_nome' => Regras::corta(trim((string) ($b['voz_nome'] ?? '')), 120),
        ]]);
        AppConfig::log('app.log', 'Configuração dos avisos sonoros salva.');
        $this->json(['success' => true, 'message' => 'Avisos sonoros salvos.', 'data' => $this->audio()]);
    }
}
