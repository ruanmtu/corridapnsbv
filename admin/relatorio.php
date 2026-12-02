<?php
/* Relatório de inscrições em PDF (A4 paisagem). Usa os mesmos filtros da lista. */
require dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/pdf.php';
require_staff();

$f = filtros_inscricoes();
if (!isset($_GET['status'])) $f['status'] = 'confirmada';
$lista = inscricoes_filtradas($f);

$filtroTxt = [];
$filtroTxt[] = $f['status'] === '' || $f['status'] === 'todas' ? 'Todas as situações' : 'Situação: ' . status_texto($f['status']);
if ($f['modalidade']) {
    $filtroTxt[] = 'Modalidade: ' . q('SELECT nome FROM modalidades WHERE id = ?', [$f['modalidade']])->fetchColumn();
}
if ($f['busca'] !== '') $filtroTxt[] = 'Busca: "' . $f['busca'] . '"';

$pdf = new SimplePDF('L');
$M = 20;                       // margem
$W = $pdf->width() - 2 * $M;   // largura útil
$H = $pdf->height();
$rowH = 15;
$evento = setting('evento_nome');
$geradoEm = date('d/m/Y H:i');
$pagina = 0;

$cols = [
    ['Ord.', 24, 'C'], ['Nº', 32, 'C'], ['Nome', 116, 'L'], ['CPF', 62, 'L'], ['Nascimento', 48, 'C'],
    ['Idade*', 28, 'C'], ['Modalidade', 70, 'L'], ['Camisa', 34, 'C'], ['Contato', 64, 'L'], ['E-mail', 98, 'L'],
    ['Informações adicionais', 88, 'L'], ['Cupom', 44, 'L'], ['Valor', 46, 'R'], ['Situação', 47.89, 'L'],
];

$cabecalho = function () use ($pdf, $M, $W, $H, $evento, $geradoEm, $filtroTxt, $cols, &$pagina, $rowH): float {
    $pdf->addPage();
    $pagina++;
    // cabeçalho com o brasão da paróquia (identidade visual da festa)
    $pdf->image(dirname(__DIR__) . '/app/logo-pdf.jpg', $M, 10, 50, 50);
    $tx = $M + 60;
    $pdf->setTextColor(138, 109, 44);
    $pdf->setFont(true, 7.5);
    $pdf->text($tx, 22, 'PARÓQUIA NOSSA SENHORA DA BOA VIAGEM  ·  FESTA DE NOSSA SENHORA DA BOA VIAGEM');
    $pdf->setTextColor(10, 71, 135);
    $pdf->setFont(true, 16);
    $pdf->text($tx, 40, $evento);
    $pdf->setFont(false, 9);
    $pdf->setTextColor(95, 110, 132);
    $pdf->text($tx, 53, 'Relatório de inscrições  ·  ' . implode('  ·  ', $filtroTxt));
    $pdf->setFont(false, 8);
    $t = 'Gerado em ' . $geradoEm;
    $pdf->text($M + $W - $pdf->textWidth($t), 30, $t);
    $t = 'Página ' . $pagina;
    $pdf->text($M + $W - $pdf->textWidth($t), 43, $t);
    // filetes dourado e azul
    $pdf->setFillColor(198, 174, 114);
    $pdf->rect($M, 64, $W, 1.6, 'F');
    $pdf->setFillColor(10, 71, 135);
    $pdf->rect($M, 66.6, $W, 0.6, 'F');

    // cabeçalho da tabela
    $y = 74;
    $pdf->setFillColor(10, 71, 135);
    $pdf->rect($M, $y, $W, $rowH + 2, 'F');
    $pdf->setTextColor(255, 255, 255);
    $pdf->setFont(true, 7);
    $x = $M;
    foreach ($cols as [$rot, $w, $al]) {
        $pdf->cell($x, $y, $w, $rowH + 2, $rot, $al === 'R' ? 'R' : ($al === 'C' ? 'C' : 'L'));
        $x += $w;
    }
    return $y + $rowH + 2;
};

$rodape = function () use ($pdf, $M, $H, $W, $evento) {
    $pdf->setFont(false, 7);
    $pdf->setTextColor(120, 120, 120);
    $pdf->text($M, $H - 12, '* Idade completada até 31/12/' . ano_evento() . '.   ' . $evento);
};

$y = $cabecalho();
$totalValor = 0;
$porMod = [];
$porCamisa = [];
$ordem = 0;

foreach ($lista as $i) {
    $valores = [
        (string)($ordem + 1),
        numero_fmt($i['numero']),
        $i['nome'],
        cpf_fmt($i['cpf']),
        data_br($i['data_nascimento']),
        (string)$i['idade_ano'],
        $i['modalidade'] . ($i['distancia'] ? ' ' . $i['distancia'] : ''),
        $i['tamanho_camisa'],
        fone_fmt($i['telefone']),
        $i['email'],
        extras_texto($i),
        (string)$i['cupom_codigo'],
        money($i['valor_final']),
        status_texto($i['status']),
    ];
    // quebra textos longos em até 2 linhas (3 nas informações adicionais)
    $linhas = [];
    $maxL = 1;
    foreach ($cols as $k => [$rot, $w, $al]) {
        $pdf->setFont($k === 1 || $k === 2, 7);
        $linhas[$k] = $pdf->lines($valores[$k], $w - 5, $k === 10 ? 3 : 2);
        $maxL = max($maxL, count($linhas[$k]));
    }
    $h = $maxL === 1 ? $rowH : 6 + $maxL * 8.5;

    if ($y + $h > $H - 26) {
        $rodape();
        $y = $cabecalho();
    }
    $ordem++;
    if ($ordem % 2 === 0) {
        $pdf->setFillColor(238, 243, 249);
        $pdf->rect($M, $y, $W, $h, 'F');
    }
    $pdf->setDrawColor(219, 229, 242);
    $pdf->setLineWidth(0.4);
    $pdf->line($M, $y + $h, $M + $W, $y + $h);

    $x = $M;
    foreach ($cols as $k => [$rot, $w, $al]) {
        $pdf->setFont($k === 1 || $k === 2, 7);
        $pdf->setTextColor(20, 34, 58);
        $pdf->multiCell($x, $y, $w, $h, $linhas[$k], $al);
        $x += $w;
    }
    $y += $h;

    $totalValor += (float)$i['valor_final'];
    $mk = $i['modalidade'];
    $porMod[$mk] = [($porMod[$mk][0] ?? 0) + 1, ($porMod[$mk][1] ?? 0) + (float)$i['valor_final']];
    $porCamisa[$i['tamanho_camisa']] = ($porCamisa[$i['tamanho_camisa']] ?? 0) + 1;
}

if (!$lista) {
    $pdf->setFont(false, 10);
    $pdf->setTextColor(100, 100, 100);
    $pdf->text($M, $y + 24, 'Nenhuma inscrição encontrada com os filtros selecionados.');
    $y += 30;
}

/* ---------- Resumo ---------- */
$linhasResumo = 3 + max(count($porMod), (int)ceil(count($porCamisa) / 2));
if ($y + 30 + $linhasResumo * 13 > $H - 26) {
    $rodape();
    $y = $cabecalho();
}
$y += 18;
$pdf->setFillColor(198, 174, 114);
$pdf->rect($M, $y, $W, 1.5, 'F');
$y += 16;
$pdf->setTextColor(10, 71, 135);
$pdf->setFont(true, 10);
$pdf->text($M, $y, 'Total: ' . count($lista) . ' inscrição(ões)   ·   Valor: ' . money($totalValor));
$y += 18;

$pdf->setFont(true, 8.5);
$pdf->text($M, $y, 'Por modalidade');
$pdf->text($M + 300, $y, 'Camisetas por tamanho');
$pdf->setFont(false, 8.5);
$pdf->setTextColor(20, 34, 58);
$yy = $y + 13;
foreach ($porMod as $nome => [$n, $v]) {
    $pdf->text($M, $yy, $nome . ': ' . $n . ' inscrição(ões) — ' . money($v));
    $yy += 12;
}
ksort($porCamisa, SORT_NATURAL);
$c = 0;
foreach ($porCamisa as $t => $n) {
    $col = $c % 2;
    $lin = intdiv($c, 2);
    $pdf->text($M + 300 + $col * 120, $y + 13 + $lin * 12, 'Tam. ' . $t . ': ' . $n);
    $c++;
}
$rodape();

$nomeArq = 'inscricoes_' . ($f['status'] ?: 'todas') . '_' . date('Ymd_Hi') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nomeArq . '"');
header('Cache-Control: private, no-store');
echo $pdf->output();
