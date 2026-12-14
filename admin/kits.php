<?php
/*
 * Lista de retirada de kits: inscrições confirmadas e pagas, em ordem alfabética,
 * com campo para o atleta (ou responsável) assinar que recebeu o kit.
 * ?formato=pdf (padrão, A4 paisagem para imprimir) ou ?formato=xlsx (planilha Excel editável).
 * ?modalidade=ID filtra uma modalidade.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/pdf.php';
require_once dirname(__DIR__) . '/app/xlsx.php';
require_staff();

$formato = get('formato') === 'xlsx' ? 'xlsx' : 'pdf';
$modId = (int)get('modalidade');
$par = [];
$sql = "SELECT i.*, m.nome AS modalidade, m.distancia FROM inscricoes i
        JOIN modalidades m ON m.id = i.modalidade_id
        LEFT JOIN pedidos p ON p.id = i.pedido_id
        WHERE i.status = 'confirmada' AND (i.pedido_id IS NULL OR p.status = 'confirmado')";
if ($modId > 0) { $sql .= ' AND i.modalidade_id = ?'; $par[] = $modId; }
$lista = q($sql, $par)->fetchAll();

// ordem alfabética sem diferenciar acentos e maiúsculas
$chave = fn(string $s) => strtolower(ascii(trim($s)));
usort($lista, fn($a, $b) => strcmp($chave($a['nome']), $chave($b['nome'])) ?: ((int)$a['numero'] <=> (int)$b['numero']));

/** Nome do responsável (Corrida Kids) a partir dos campos extras. */
function responsavel_do_atleta(array $i): string
{
    $dados = json_decode((string)($i['dados_extras'] ?? ''), true) ?: [];
    foreach ($dados as $x) {
        $rot = strtolower(ascii((string)($x['label'] ?? '')));
        if (is_array($x) && ($x['valor'] ?? '') !== '' && str_contains($rot, 'respons') && !str_contains($rot, 'cpf') && !preg_match('/telefone|whats|celular|contato/', $rot)) {
            return (string)$x['valor'];
        }
    }
    return '';
}

$evento = setting('evento_nome');
$modNome = $modId ? (string)q('SELECT nome FROM modalidades WHERE id = ?', [$modId])->fetchColumn() : '';
$filtro = ($modNome !== '' ? 'Modalidade: ' . $modNome : 'Todas as modalidades') . '  ·  ' . count($lista) . ' inscrição(ões) confirmada(s) e paga(s)';
$dataCorrida = data_br(setting('evento_data'));
log_acao('lista_kits_' . $formato, $filtro);

/* ---------------- Planilha Excel (editável) ---------------- */
if ($formato === 'xlsx') {
    $linhas = [];
    foreach ($lista as $k => $i) {
        $linhas[] = [
            $k + 1, numero_fmt($i['numero']), $i['nome'], cpf_fmt($i['cpf']), data_br($i['data_nascimento']), (int)$i['idade_ano'],
            $i['modalidade'] . ($i['distancia'] ? ' ' . $i['distancia'] : ''), $i['tamanho_camisa'], responsavel_do_atleta($i),
            fone_fmt((string)$i['telefone']), (string)$i['email'], '', '', '',
        ];
    }
    $bytes = xlsx_gerar([
        'aba' => 'Retirada de kits',
        'titulo' => 'Lista de retirada de kits · ' . $evento,
        'subtitulo' => 'Paróquia Nossa Senhora da Boa Viagem  ·  Corrida em ' . $dataCorrida . '  ·  ' . $filtro . '  ·  Gerada em ' . date('d/m/Y H:i'),
        'colunas' => [
            ['Ord.', 6], ['Nº', 8], ['Nome do atleta', 38], ['CPF', 16], ['Nascimento', 12], ['Idade', 7],
            ['Modalidade', 20], ['Camiseta', 10], ['Responsável', 28], ['Telefone', 17], ['E-mail', 30],
            ['Data da retirada', 15], ['Quem retirou (se não for o atleta)', 28], ['Assinatura', 42],
        ],
        'linhas' => $linhas,
        'altura_linha' => 32,
    ]);
    $nome = 'retirada-de-kits' . ($modNome !== '' ? '-' . slug_simples($modNome) : '') . '-' . date('Ymd') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}

/* ---------------- PDF para imprimir (A4 paisagem) ---------------- */
$pdf = new SimplePDF('L');
$M = 20;
$W = $pdf->width() - 2 * $M;
$H = $pdf->height();
$F = 11;          // fonte das linhas
$rowH = 34;       // altura da linha (espaço para assinar)
$pagina = 0;
$cols = [
    ['Nº', 42, 'C'], ['Nome do atleta', 214, 'L'], ['CPF', 92, 'L'], ['Modalidade', 124, 'L'],
    ['Camisa', 54, 'C'], ['Responsável (Kids)', 122, 'L'], ['Assinatura (recebi o kit)', 0, 'L'],
];
$cols[6][1] = $W - array_sum(array_column($cols, 1));

$cabecalho = function () use ($pdf, $M, $W, $evento, $filtro, $dataCorrida, $cols, &$pagina): float {
    $pdf->addPage();
    $pagina++;
    $pdf->image(dirname(__DIR__) . '/app/logo-pdf.jpg', $M, 10, 52, 52);
    $tx = $M + 62;
    $pdf->setTextColor(138, 109, 44);
    $pdf->setFont(true, 8.5);
    $pdf->text($tx, 22, 'PARÓQUIA NOSSA SENHORA DA BOA VIAGEM  ·  ' . mb_strtoupper($evento));
    $pdf->setTextColor(10, 71, 135);
    $pdf->setFont(true, 19);
    $pdf->text($tx, 43, 'Lista de retirada de kits');
    $pdf->setFont(false, 10.5);
    $pdf->setTextColor(75, 90, 112);
    $pdf->text($tx, 58, $pdf->fit('Corrida em ' . $dataCorrida . '  ·  ' . $filtro . '  ·  ordem alfabética', $W - 200));
    $pdf->setFont(true, 10);
    $t = 'Página ' . $pagina;
    $pdf->text($M + $W - $pdf->textWidth($t), 30, $t);
    $pdf->setFont(false, 9);
    $t = 'Gerada em ' . date('d/m/Y H:i');
    $pdf->text($M + $W - $pdf->textWidth($t), 45, $t);
    $pdf->setFillColor(198, 174, 114);
    $pdf->rect($M, 67, $W, 1.6, 'F');
    $pdf->setFillColor(10, 71, 135);
    $pdf->rect($M, 69.6, $W, 0.6, 'F');
    $y = 76;
    $pdf->rect($M, $y, $W, 22, 'F');
    $pdf->setTextColor(255, 255, 255);
    $pdf->setFont(true, 10);
    $x = $M;
    foreach ($cols as [$rot, $w, $al]) {
        $pdf->cell($x, $y + 1, $w, 20, $rot, $al, 5);
        $x += $w;
    }
    return $y + 22;
};
$rodape = function () use ($pdf, $M, $W, $H) {
    $pdf->setFont(false, 8.5);
    $pdf->setTextColor(110, 110, 110);
    $pdf->text($M, $H - 12, 'Ao assinar, declaro que recebi o kit da corrida. Se outra pessoa retirar, ela assina e escreve o próprio nome ao lado.');
};

$y = $cabecalho();
$letraAtual = '';
foreach ($lista as $i) {
    $letra = strtoupper(substr($chave($i['nome']), 0, 1)) ?: '#';
    $precisa = $rowH + ($letra !== $letraAtual ? 18 : 0);
    if ($y + $precisa > $H - 26) {
        $rodape();
        $y = $cabecalho();
        $letraAtual = ''; // repete a letra no topo da nova página
        $precisa = $rowH + 18;
    }
    if ($letra !== $letraAtual) {
        $pdf->setFillColor(250, 245, 230);
        $pdf->rect($M, $y, $W, 18, 'F');
        $pdf->setTextColor(138, 109, 44);
        $pdf->setFont(true, 11);
        $pdf->text($M + 8, $y + 13, $letra);
        $y += 18;
        $letraAtual = $letra;
    }
    $resp = responsavel_do_atleta($i);
    $valores = [numero_fmt($i['numero']), $i['nome'], cpf_fmt($i['cpf']), $i['modalidade'] . ($i['distancia'] ? ' ' . $i['distancia'] : ''), $i['tamanho_camisa'], $resp, ''];
    $x = $M;
    foreach ($cols as $k => [$rot, $w, $al]) {
        $pdf->setFont($k <= 1, $k === 5 ? 10 : $F);
        $pdf->setTextColor(15, 28, 50);
        $linhas = $pdf->lines($valores[$k], $w - 10, 2);
        $pdf->multiCell($x, $y, $w, $rowH, $linhas, $al, 5, 13);
        $x += $w;
    }
    // linha de assinatura
    $xs = $M + $W - $cols[6][1];
    $pdf->setDrawColor(120, 135, 160);
    $pdf->setLineWidth(0.7);
    $pdf->line($xs + 8, $y + $rowH - 9, $M + $W - 8, $y + $rowH - 9);
    // divisória da linha
    $pdf->setDrawColor(200, 214, 234);
    $pdf->setLineWidth(0.6);
    $pdf->line($M, $y + $rowH, $M + $W, $y + $rowH);
    $y += $rowH;
}
if (!$lista) {
    $pdf->setFont(false, 12);
    $pdf->setTextColor(100, 100, 100);
    $pdf->text($M, $y + 26, 'Nenhuma inscrição confirmada e paga encontrada.');
}
$rodape();

$nome = 'retirada-de-kits' . ($modNome !== '' ? '-' . slug_simples($modNome) : '') . '-' . date('Ymd') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $nome . '"');
header('Cache-Control: private, no-store');
echo $pdf->output();
