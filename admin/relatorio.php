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
$evento = setting('evento_nome');
$geradoEm = date('d/m/Y H:i');
$pagina = 0;
$F1 = 10.5;   // fonte da 1ª linha de cada atleta
$F2 = 9.5;    // fonte da 2ª linha (contato, e-mail, valores e informações adicionais)

// 1ª linha de cada atleta (a 1ª coluna é um quadrado para marcar à caneta na conferência)
$cols = [
    ['', 22, 'C'], ['Ord.', 28, 'C'], ['Nº', 40, 'C'], ['Nome do atleta', 226, 'L'], ['CPF', 92, 'L'], ['Nascimento', 72, 'C'],
    ['Idade*', 40, 'C'], ['Modalidade', 112, 'L'], ['Camisa', 50, 'C'], ['Situação', 0, 'L'],
];
$cols[9][1] = $W - array_sum(array_column($cols, 1));
$x2 = $M + 22 + 28; // a 2ª linha começa embaixo do "Nº"

$cabecalho = function (bool $tabela = true) use ($pdf, $M, $W, $H, $evento, $geradoEm, $filtroTxt, $cols, &$pagina): float {
    $pdf->addPage();
    $pagina++;
    // cabeçalho com o brasão da paróquia (identidade visual da festa)
    $pdf->image(dirname(__DIR__) . '/app/logo-pdf.jpg', $M, 10, 52, 52);
    $tx = $M + 62;
    $pdf->setTextColor(138, 109, 44);
    $pdf->setFont(true, 8.5);
    $pdf->text($tx, 22, 'PARÓQUIA NOSSA SENHORA DA BOA VIAGEM  ·  FESTA DE NOSSA SENHORA DA BOA VIAGEM');
    $pdf->setTextColor(10, 71, 135);
    $pdf->setFont(true, 18);
    $pdf->text($tx, 42, $evento);
    $pdf->setFont(false, 10.5);
    $pdf->setTextColor(75, 90, 112);
    $pdf->text($tx, 57, $pdf->fit('Relatório de inscrições  ·  ' . implode('  ·  ', $filtroTxt), $W - 230));
    $pdf->setFont(false, 9.5);
    $t = 'Gerado em ' . $geradoEm;
    $pdf->text($M + $W - $pdf->textWidth($t), 30, $t);
    $pdf->setFont(true, 9.5);
    $t = 'Página ' . $pagina;
    $pdf->text($M + $W - $pdf->textWidth($t), 45, $t);
    // filetes dourado e azul
    $pdf->setFillColor(198, 174, 114);
    $pdf->rect($M, 66, $W, 1.6, 'F');
    $pdf->setFillColor(10, 71, 135);
    $pdf->rect($M, 68.6, $W, 0.6, 'F');

    if (!$tabela) return 76;
    // cabeçalho da tabela
    $y = 76;
    $pdf->setFillColor(10, 71, 135);
    $pdf->rect($M, $y, $W, 22, 'F');
    $pdf->setTextColor(255, 255, 255);
    $pdf->setFont(true, 9.5);
    $x = $M;
    foreach ($cols as $k => [$rot, $w, $al]) {
        if ($k === 0) {
            $pdf->setDrawColor(255, 255, 255); $pdf->setLineWidth(0.9);
            $pdf->rect($x + 6, $y + 6, 10, 10, 'S');
        } else {
            $pdf->cell($x, $y + 1, $w, 20, $rot, $al);
        }
        $x += $w;
    }
    $pdf->setFont(false, 8.5);
    $pdf->setTextColor(95, 110, 132);
    $pdf->text($M + 50, $y + 33, 'Na 2ª linha de cada atleta: contato · e-mail · cupom · valor · informações adicionais');
    return $y + 40;
};

$rodape = function () use ($pdf, $M, $H, $W, $evento) {
    $pdf->setFont(false, 8.5);
    $pdf->setTextColor(110, 110, 110);
    $pdf->text($M, $H - 12, '* Idade completada até 31/12/' . ano_evento() . '.   ' . $evento . '   ·   Quadrado à esquerda: marque ao conferir');
};

$y = $cabecalho();
$totalValor = 0;
$porMod = [];
$porCamisa = [];
$ordem = 0;

foreach ($lista as $i) {
    $valores = [
        '',
        (string)($ordem + 1),
        numero_fmt($i['numero']),
        $i['nome'],
        cpf_fmt($i['cpf']),
        data_br($i['data_nascimento']),
        (string)$i['idade_ano'],
        $i['modalidade'] . ($i['distancia'] ? ' ' . $i['distancia'] : ''),
        $i['tamanho_camisa'],
        status_texto($i['status']),
    ];
    // 2ª linha: rótulo + valor, separados por "·"
    $partes = [];
    if ($i['telefone']) $partes[] = 'Contato: ' . fone_fmt($i['telefone']);
    if ($i['email']) $partes[] = 'E-mail: ' . $i['email'];
    if ($i['cupom_codigo']) $partes[] = 'Cupom: ' . $i['cupom_codigo'];
    $partes[] = 'Valor: ' . money($i['valor_final']);
    $ext = extras_texto($i);
    if ($ext !== '') $partes[] = $ext;
    $pdf->setFont(false, $F2);
    $linha2 = $pdf->lines(implode('   ·   ', $partes), $M + $W - $x2 - 6, 3);

    // 1ª linha: quebra nome e modalidade em até 2 linhas
    $linhas = [];
    $maxL = 1;
    foreach ($cols as $k => [$rot, $w, $al]) {
        $pdf->setFont($k === 2 || $k === 3, $F1);
        $linhas[$k] = $pdf->lines($valores[$k], $w - 6, 2);
        $maxL = max($maxL, count($linhas[$k]));
    }
    $h1 = 8 + $maxL * 13;
    $h = $h1 + count($linha2) * 12 + 6;

    if ($y + $h > $H - 28) {
        $rodape();
        $y = $cabecalho();
    }
    $ordem++;
    if ($ordem % 2 === 0) {
        $pdf->setFillColor(238, 243, 249);
        $pdf->rect($M, $y, $W, $h, 'F');
    }
    $pdf->setDrawColor(200, 214, 234);
    $pdf->setLineWidth(0.6);
    $pdf->line($M, $y + $h, $M + $W, $y + $h);

    $x = $M;
    foreach ($cols as $k => [$rot, $w, $al]) {
        if ($k === 0) {
            $pdf->setDrawColor(10, 71, 135); $pdf->setLineWidth(0.9);
            $pdf->rect($x + 5, $y + 6, 12, 12, 'S');
        } else {
            $pdf->setFont($k === 2 || $k === 3, $F1);
            $pdf->setTextColor(15, 28, 50);
            $pdf->multiCell($x, $y, $w, $h1, $linhas[$k], $al, 3, 13);
        }
        $x += $w;
    }
    $pdf->setFont(false, $F2);
    $pdf->setTextColor(55, 70, 95);
    $ly = $y + $h1 + 9;
    foreach ($linha2 as $l) {
        $pdf->text($x2 + 3, $ly, $l);
        $ly += 12;
    }
    $y += $h;

    $totalValor += (float)$i['valor_final'];
    $mk = $i['modalidade'];
    $porMod[$mk] = [($porMod[$mk][0] ?? 0) + 1, ($porMod[$mk][1] ?? 0) + (float)$i['valor_final']];
    $porCamisa[$i['tamanho_camisa']] = ($porCamisa[$i['tamanho_camisa']] ?? 0) + 1;
}

if (!$lista) {
    $pdf->setFont(false, 12);
    $pdf->setTextColor(100, 100, 100);
    $pdf->text($M, $y + 24, 'Nenhuma inscrição encontrada com os filtros selecionados.');
    $y += 30;
}

/* ---------- Resumo ---------- */
$linhasResumo = 3 + max(count($porMod), (int)ceil(count($porCamisa) / 3));
if ($y + 40 + $linhasResumo * 16 > $H - 28) {
    $rodape();
    $y = $cabecalho(false);
}
$y += 18;
$pdf->setFillColor(198, 174, 114);
$pdf->rect($M, $y, $W, 1.5, 'F');
$y += 20;
$pdf->setTextColor(10, 71, 135);
$pdf->setFont(true, 13);
$pdf->text($M, $y, 'Total: ' . count($lista) . ' inscrição(ões)   ·   Valor: ' . money($totalValor));
$y += 24;

$pdf->setFont(true, 11);
$pdf->text($M, $y, 'Por modalidade');
$pdf->text($M + 360, $y, 'Camisetas por tamanho');
$pdf->setFont(false, 11);
$pdf->setTextColor(20, 34, 58);
$yy = $y + 17;
foreach ($porMod as $nome => [$n, $v]) {
    $pdf->text($M, $yy, $nome . ': ' . $n . ' inscrição(ões) — ' . money($v));
    $yy += 16;
}
ksort($porCamisa, SORT_NATURAL);
$c = 0;
foreach ($porCamisa as $t => $n) {
    $col = $c % 3;
    $lin = intdiv($c, 3);
    $pdf->text($M + 360 + $col * 130, $y + 17 + $lin * 16, 'Tam. ' . $t . ': ' . $n);
    $c++;
}
$rodape();

$nomeArq = 'inscricoes_' . ($f['status'] ?: 'todas') . '_' . date('Ymd_Hi') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nomeArq . '"');
header('Cache-Control: private, no-store');
echo $pdf->output();
