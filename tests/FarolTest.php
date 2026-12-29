<?php
/**
 * FarolTest — painel, alertas, avisos sonoros e histórico do Farol, só com SQLite temporário.
 *   php tests\FarolTest.php
 */
putenv('LE_TZ=America/Cuiaba');
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../Services/Expedicao/Lancamentos.php';
require_once __DIR__ . '/../Services/Expedicao/Farol.php';

$D = '2026-03-10'; $O = '2026-03-09'; $A = '2026-03-11';   // terça, segunda, quarta
$t = fn(string $s) => strtotime($s);
$db = freshDb('farol');
$db->exec("INSERT INTO planta (id, codigo, nome, ativo, agenda_inicio, minutos_alerta, fim_expediente) VALUES (1,'CBA','Cuiabá',1,'2026-03-01',60,'18:00:00'), (2,'VG','Várzea',0,'2026-03-01',60,'18:00:00')");
$db->exec("INSERT INTO operador VALUES (1,'JOÃO')");
$ins = $db->prepare('INSERT INTO rota_programada (id, planta_id, contrato, id_cliente, cliente_nome, rota_codigo, rota_nome, dia_semana, horario_rota, janela_de, janela_ate, sequencia) VALUES (?,1,?,?,?,?,?,?,?,?,?,?)');
foreach ([1, 2, 3] as $d) foreach ([[1, 'HMC', '05', '', '07:30:00', '08:00:00', '10:00:00', 1], [2, 'SÃO BENEDITO', '05', '', '07:30:00', '08:00:00', '10:00:00', 2],
          [3, 'HOSPITAL REGIONAL', '05', '', '07:30:00', '08:00:00', '10:00:00', 3], [4, 'HP. FEMINA', '1961011', 'HP CENTRO T1', '09:00:00', '09:00:00', '12:00:00', 1],
          [5, 'CL. NOTURNA', '1961055', 'HP VGM N1', '23:00:00', '23:00:00', '01:00:00', 1], [6, 'SEM LIMITE', '1961066', '', null, null, null, null]] as [$c, $n, $rc, $rn, $hr, $de, $ate, $seq])
    $ins->execute([$d * 10 + $c, "K$c", $c, $n, $rc, $rn, $d, $hr, $de, $ate, $seq]);
$lin = function (array $p, string $cli): array { foreach ($p['linhas'] as $l) if ($l['cliente'] === $cli) return $l; return []; };

echo "\nPainel do dia\n";
$p = (new Farol($db, $t("$D 08:30:00")))->painel($D, 1);
check('6 programados, 0 expedidos, 0%', $p['kpis']['programados'] === 6 && $p['kpis']['expedidos'] === 0 && $p['kpis']['percentual'] === 0.0, json_encode($p['kpis']));
check('08:30: limite 10:00 ainda "No prazo" (faltam 90 min)', $lin($p, 'HMC')['status'] === 'pendente' && $lin($p, 'HMC')['minutos'] === 90);
check('sem limite na planilha: neutro', $lin($p, 'SEM LIMITE')['farol'] === 'neutro');
check('rota noturna vence no dia seguinte', $lin($p, 'CL. NOTURNA')['limite_em'] === "$A 01:00:00");
check('sem alertas ainda', $p['alertas'] === []);
$p = (new Farol($db, $t("$D 09:00:00")))->painel($D, 1);
check('09:00 (60 min): próximo, amarelo', $lin($p, 'HMC')['status'] === 'proximo' && $p['kpis']['proximos'] === 3);
check('3 alertas "próximo", um por cliente', count($p['alertas']) === 3 && str_contains($p['alertas'][0]['mensagem'], 'faltam 60 min para o limite das 10:00'), json_encode($p['alertas'], JSON_UNESCAPED_UNICODE));
$f = new Farol($db, $t("$D 10:05:00"));
$p = $f->painel($D, 1);
check('10:05: atrasado 5 min, primeiro da lista', $p['linhas'][0]['status'] === 'atrasado' && $p['linhas'][0]['minutos'] === -5);
check('painel repetido não duplica alertas', count($f->painel($D, 1)['alertas']) === count($p['alertas']) && count($p['alertas']) === 6);

echo "\nExpedição lançada neste computador\n";
AppConfig::update(['mysql' => ['enabled' => true, 'host' => 'x', 'user' => 'x', 'database' => 'x'], 'expedicao' => ['operador_id' => 1]]);
$r = (new Lancamentos($db, $t("$D 10:06:00")))->lancar(21, $D, '35,5');
check('lançamento pela tela de pesagem', $r['success'] === true, json_encode($r, JSON_UNESCAPED_UNICODE));
$p = (new Farol($db, $t("$D 10:07:00")))->painel($D, 1);
$l = $lin($p, 'HMC');
check('aparece na hora: expedido com atraso, aguardando envio', $l['status'] === 'expedido_atraso' && $l['minutos'] === -6 && $l['envio'] === 'aguardando' && $l['peso_kg'] === 35.5 && $l['operador'] === 'JOÃO', json_encode($l, JSON_UNESCAPED_UNICODE));
check('alertas dele ficam resolvidos', count(array_filter($p['alertas'], fn($a) => $a['resolvido'])) === 2);
$db->exec("INSERT INTO situacao_dia (data_agenda, programacao_id, expedicao_id, data_hora, peso_kg, id_operador) VALUES ('$D', 24, 9, '$D 10:00:00', 80, 1)");
$p = (new Farol($db, $t("$D 10:07:00")))->painel($D, 1);
check('expedição de outro computador conta no prazo', $lin($p, 'HP. FEMINA')['status'] === 'expedido' && $lin($p, 'HP. FEMINA')['envio'] === null && $p['kpis']['kg_expedido'] === 115.5);
check('concluído = 2 de 6', $p['kpis']['percentual'] === 33.3);

echo "\nAvisos sonoros\n";
$f = new Farol($db, $t("$D 10:08:00"));
$av = $f->avisos(1);
check('um aviso por rota, só com os pendentes', count($av['avisos']) === 1 && $av['avisos'][0]['clientes'] === ['SÃO BENEDITO', 'HOSPITAL REGIONAL'] && $av['atrasados'] === 2, json_encode($av, JSON_UNESCAPED_UNICODE));
check('"próximo" que virou atrasado não é anunciado', $av['avisos'][0]['tipo'] === 'atrasado');
check('texto na tela', $av['avisos'][0]['texto'] === 'ATENÇÃO! ROTA 05. CLIENTES: SÃO BENEDITO E HOSPITAL REGIONAL.', $av['avisos'][0]['texto']);
check('fala: atenção, rota, clientes, situação', $av['avisos'][0]['fala'] === ['Atenção!', 'Rota 05.', 'Clientes: São Benedito e Hospital Regional.', 'Limite das 10 horas ultrapassado.'], json_encode($av['avisos'][0]['fala'], JSON_UNESCAPED_UNICODE));
$ids = $av['avisos'][0]['ids'];
check('consultar não gasta o aviso', count($f->avisos(1)['avisos']) === 1);
$db->exec("INSERT INTO situacao_dia (data_agenda, programacao_id, expedicao_id, data_hora, peso_kg, id_operador) VALUES ('$D', 22, 10, '$D 10:08:00', 5, 1)");
$an = $f->anunciar($ids);
check('cliente expedido enquanto esperava na fila não é falado', count($an) === 1 && $an[0]['clientes'] === ['HOSPITAL REGIONAL'] && $an[0]['fala'][2] === 'Cliente: Hospital Regional.');
check('segunda reserva (outra tela) não recebe nada', $f->anunciar($ids) === []);
check('não volta na consulta seguinte', $f->avisos(1)['avisos'] === []);
check('nem depois de reabrir o aplicativo', (new Farol($db, $t("$D 10:20:00")))->avisos(1)['avisos'] === []);
check('ids inválidos', $f->anunciar(['x', -1, 0]) === [] && $f->anunciar([]) === []);
$p6 = (new Farol($db, $t("$D 18:00:00")))->avisos(1)['avisos'];
check('18:00: pendentes no fim do expediente, uma rota por aviso', count($p6) === 3 && !array_filter($p6, fn($a) => $a['tipo'] !== 'pendente_fim'), json_encode(array_column($p6, 'chave')));
$n = (new Farol($db, $t("$A 01:10:00")))->avisos(1)['avisos'];
check('madrugada: rota noturna de ontem atrasada é anunciada', count($n) === 1 && $n[0]['tipo'] === 'atrasado' && $n[0]['data'] === $D && $n[0]['clientes'] === ['CL. NOTURNA'], json_encode($n, JSON_UNESCAPED_UNICODE));
$tarde = (new Farol($db, $t("$A 10:50:00")))->avisos(1);
check('aberto 50 minutos depois: aparece no painel, mas não toca', $tarde['avisos'] === [] && $tarde['atrasados'] === 3, json_encode($tarde, JSON_UNESCAPED_UNICODE));
check('código comprido de dois em dois', Farol::pronunciaCodigo('1961022') === '19 61 0 22' && Farol::pronunciaCodigo('1962001') === '19 62 0 0 1' && Farol::pronunciaCodigo('1234') === '12 34' && Farol::pronunciaCodigo('05') === '05');
check('abreviações e siglas', Farol::pronuncia('HP. FEMINA') === 'hospital Femina' && Farol::pronuncia('CL CBA T1') === 'clínica C B A T1' && Farol::pronuncia('HMC') === 'H M C', Farol::pronuncia('CL CBA T1'));
$m = Farol::fala(['tipo' => 'proximo', 'rota_codigo' => '7', 'rota_nome' => '', 'clientes' => array_map(fn($i) => "CLIENTE $i", range(1, 12)), 'limite' => '10:30', 'minutos' => 1]);
check('rota com 12 clientes: 8 nomes e "mais 4 clientes"', str_ends_with($m[2], 'Cliente 8 e mais 4 clientes.') && $m[3] === 'Falta 1 minuto para o limite das 10 e 30.', json_encode($m, JSON_UNESCAPED_UNICODE));

echo "\nOutros dias e histórico\n";
$f = new Farol($db, $t("$D 10:10:00"));
check('amanhã é prévia, sem alertas', ($x = $f->painel($A, 1))['futuro'] === true && $x['kpis']['programados'] === 6 && $x['alertas'] === []);
check('antes da primeira importação: vazio', ($x = $f->painel('2026-02-24', 1))['linhas'] === [] && $x['antes_inicio'] === true);
check('planta inativa não entra', $f->painel($D, 2)['linhas'] === []);
$ag = $db->prepare('INSERT INTO farol_agenda (data, programacao_id, planta_id, id_cliente, contrato, cliente_nome, rota_codigo, rota_nome, limite_em, data_hora, peso_kg, id_operador, expedicao_id) VALUES (?,?,1,?,?,?,?,?,?,?,?,?,?)');
$ag->execute(['2026-03-03', 21, 1, 'K1', 'NOME ANTIGO', '05', '', '2026-03-03 10:00:00', '2026-03-03 09:00:00', 10, 1, 1]);
$ag->execute(['2026-03-03', 22, 2, 'K2', 'SÃO BENEDITO', '05', '', '2026-03-03 10:00:00', '2026-03-03 11:00:00', 20, 1, 2]);
$ag->execute(['2026-03-03', 23, 3, 'K3', 'HOSPITAL REGIONAL', '05', '', '2026-03-03 10:00:00', null, null, null, null]);
$h = $f->historico('2026-03-03', '2026-03-03', []);
check('dia passado usa a agenda congelada', $h['kpis']['programados'] === 3 && in_array('NOME ANTIGO', array_column($h['linhas'], 'cliente'), true));
check('pontualidade 1 de 3 = 33,3%', $h['kpis']['pontualidade'] === 33.3 && $h['por_dia'][0]['atrasados'] === 2, json_encode($h['kpis']));
check('filtros de situação e cliente', count($f->historico('2026-03-03', '2026-03-03', ['status' => 'com_atraso'])['linhas']) === 1 && count($f->historico('2026-03-01', $D, ['cliente' => 'c3', 'rota' => '05'])['linhas']) === 5);
check('operador: 2 expedições, 30 kg', $h['por_operador'][0]['expedidos'] === 2 && $h['por_operador'][0]['kg'] === 30.0);
check('histórico não passa de hoje', max(array_column($f->historico($D, '2026-12-31', [])['linhas'], 'data')) === $D);

echo "\nMigração sobre um banco da 1.0.3 com dados\n";
$arq = getenv('LE_DATA_DIR') . '/v1.db';
$v1 = Database::open($arq);
$m1 = Migrator::migrations()[1]; ($m1['up'])($v1); $v1->exec('PRAGMA user_version = 1');
$v1->exec("INSERT INTO planta (id, codigo, nome) VALUES (1,'CBA','Cuiabá')");
$v1->exec("INSERT INTO expedicao (programacao_id, planta_id, data_agenda, data_hora, peso_kg, id_operador, rota_codigo, cliente_nome, criado_em) VALUES (1,1,'$D','$D 10:00:00',12.5,1,'05','HMC','$D 10:00:00')");
$v1->exec("INSERT INTO sync_queue (tabela, record_uuid, operacao) SELECT 'exp_expedicao', uuid, 'INSERT' FROM expedicao");
$ap = Migrator::migrate($v1);
check('aplica só a 0002 e mantém lançamento e fila', $ap === [2] && (float) $v1->query('SELECT peso_kg FROM expedicao')->fetchColumn() === 12.5
    && $v1->query('SELECT status FROM sync_queue')->fetchColumn() === 'pending' && (int) $v1->query('SELECT minutos_alerta FROM planta')->fetchColumn() === 60);
check('backup automático antes de migrar', count(glob(getenv('LE_DATA_DIR') . '/backups/*pre-migration-v1*')) === 1);
done();
