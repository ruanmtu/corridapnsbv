<?php
declare(strict_types=1);

/**
 * Comprovante de inscrição em PDF (uma página por atleta), com todos os dados informados.
 * Gerado na hora a partir do banco: baixado pelo atleta, pela Gestão e anexado ao e-mail de confirmação.
 */
require_once __DIR__ . '/pdf.php';

/** Código curto de autenticação (para conferir que o comprovante saiu do sistema). */
function comprovante_codigo(array $insc): string
{
    $h = strtoupper(hash_hmac('sha256', $insc['id'] . '|' . $insc['numero'] . '|' . $insc['cpf'], DB_PASS . DB_NAME));
    return substr($h, 0, 4) . '-' . substr($h, 4, 4) . '-' . substr($h, 8, 4);
}

/**
 * Gera o PDF do pedido (todos os atletas confirmados) ou de um atleta só.
 * Devolve os bytes do PDF ou null se não houver inscrição confirmada.
 */
function comprovante_inscricao_pdf(int $pedidoId, ?int $inscricaoId = null): ?string
{
    $pd = pedido_carregar($pedidoId);
    if (!$pd) return null;
    $atletas = array_values(array_filter($pd['atletas'], fn($a) => $a['status'] === 'confirmada' && $a['numero']
        && ($inscricaoId === null || (int)$a['id'] === $inscricaoId)));
    if (!$atletas) return null;

    $pdf = new SimplePDF('P');
    foreach ($atletas as $a) comprovante_pagina($pdf, $pd, $a);
    return $pdf->output();
}

function comprovante_pagina(SimplePDF $pdf, array $pd, array $a): void
{
    $W = $pdf->width(); $H = $pdf->height(); $M = 36;
    $navy = [10, 42, 82]; $gold = [201, 166, 75]; $tinta = [36, 50, 74]; $cinza = [107, 122, 147];
    $pdf->addPage();

    /* Cabeçalho azul com o brasão */
    $pdf->setFillColor(...$navy); $pdf->rect(0, 0, $W, 148, 'F');
    $pdf->setFillColor(...$gold); $pdf->rect(0, 148, $W, 4, 'F');
    $pdf->image(__DIR__ . '/logo-pdf-azul.jpg', $M - 6, 22, 104, 104);
    $tx = $M + 112;
    $pdf->setTextColor(...$gold); $pdf->setFont(true, 9.5);
    $pdf->text($tx, 44, 'COMPROVANTE DE INSCRIÇÃO');
    $pdf->setTextColor(255, 255, 255); $pdf->setFont(true, 21);
    $pdf->text($tx, 70, $pdf->fit(setting('evento_nome') ?: '1ª Corrida da Paróquia', 270));
    $pdf->setFont(false, 13);
    $pdf->text($tx, 89, 'Nossa Senhora da Boa Viagem');
    $pdf->setTextColor(201, 213, 232); $pdf->setFont(false, 8.5);
    $periodo = setting('festa_periodo');
    $pdf->text($tx, 108, $pdf->fit('Festa de Nossa Senhora da Boa Viagem' . ($periodo ? ' · ' . $periodo : ''), 280));

    // Número do atleta
    $bx = $W - $M - 118; $by = 26;
    $pdf->setFillColor(255, 255, 255); $pdf->rect($bx, $by, 118, 96, 'F');
    $pdf->setFillColor(...$gold); $pdf->rect($bx, $by, 118, 5, 'F');
    $pdf->setTextColor(...$cinza); $pdf->setFont(true, 7.5);
    $pdf->cell($bx, $by + 12, 118, 14, 'Nº DE INSCRIÇÃO', 'C');
    $pdf->setTextColor(...$navy); $pdf->setFont(true, 36);
    $pdf->cell($bx, $by + 34, 118, 36, numero_fmt($a['numero']), 'C');
    $pdf->setTextColor(...$cinza); $pdf->setFont(false, 7.5);
    $pdf->cell($bx, $by + 76, 118, 12, $pdf->fit($a['modalidade'], 108), 'C');

    /* Faixa de confirmação */
    $y = 172;
    $pdf->setFillColor(232, 246, 238); $pdf->rect($M, $y, $W - 2 * $M, 30, 'F');
    $pdf->setFillColor(46, 139, 87); $pdf->rect($M, $y, 5, 30, 'F');
    $pdf->setTextColor(46, 139, 87); $pdf->setFont(true, 11);
    $pdf->text($M + 16, $y + 19.5, 'INSCRIÇÃO CONFIRMADA');
    $pdf->setTextColor(...$tinta); $pdf->setFont(false, 9);
    $conf = 'Confirmada em ' . datahora_br($a['confirmado_em'] ?: $pd['confirmado_em']) . ' · Pedido ' . pedido_codigo((int)$pd['id']);
    $pdf->text($W - $M - 12 - $pdf->textWidth($conf), $y + 19, $conf);

    /* Blocos de dados */
    $y = 222;
    $larg = $W - 2 * $M; $gap = 10; $meia = ($larg - $gap) / 2; $terco = ($larg - 2 * $gap) / 3;
    $campo = function (float $x, float $y, float $w, string $rot, string $val) use ($pdf, $tinta, $cinza): void {
        $pdf->setFillColor(244, 247, 251); $pdf->rect($x, $y, $w, 40, 'F');
        $pdf->setTextColor(...$cinza); $pdf->setFont(true, 6.8);
        $pdf->text($x + 9, $y + 13, mb_strtoupper($rot));
        $pdf->setTextColor(...$tinta); $pdf->setFont(true, 11);
        $pdf->text($x + 9, $y + 30, $pdf->fit($val !== '' ? $val : '—', $w - 18));
    };
    $titulo = function (float $y, string $t) use ($pdf, $M, $W, $navy, $gold): void {
        $pdf->setTextColor(...$navy); $pdf->setFont(true, 11.5);
        $pdf->text($M, $y, $t);
        $pdf->setDrawColor(...$gold); $pdf->setLineWidth(1.2);
        $pdf->line($M + $pdf->textWidth($t) + 10, $y - 4, $W - $M, $y - 4);
    };

    $titulo($y, 'Dados do atleta'); $y += 10;
    $campo($M, $y, $larg, 'Nome completo', $a['nome']); $y += 48;
    $campo($M, $y, $terco, 'CPF', cpf_fmt($a['cpf']));
    $campo($M + $terco + $gap, $y, $terco, 'Data de nascimento', data_br($a['data_nascimento']));
    $campo($M + 2 * ($terco + $gap), $y, $terco, 'Idade em 31/12/' . substr((string)setting('evento_data'), 0, 4), $a['idade_ano'] . ' anos'); $y += 48;
    $campo($M, $y, $terco, 'Modalidade', $a['modalidade']);
    $campo($M + $terco + $gap, $y, $terco, 'Distância', (string)$a['distancia']);
    $campo($M + 2 * ($terco + $gap), $y, $terco, 'Tamanho da camiseta', $a['tamanho_camisa']); $y += 48;
    $campo($M, $y, $meia, 'E-mail', $a['email'] ?: $pd['conta_email']);
    $campo($M + $meia + $gap, $y, $meia, 'Telefone / WhatsApp', fone_fmt($a['telefone'] ?: (string)$pd['conta_tel'])); $y += 48;
    $extras = array_values(array_filter(campos_extras($a['dados_extras']), fn($x) => is_array($x) && ($x['valor'] ?? '') !== ''));
    foreach (array_chunk($extras, 3) as $trio) {
        $n = count($trio); $w = ($larg - ($n - 1) * $gap) / $n;
        foreach ($trio as $k => $x) $campo($M + $k * ($w + $gap), $y, $w, (string)($x['label'] ?? ''), (string)$x['valor']);
        $y += 48;
    }

    $y += $extras ? 8 : 14;
    $titulo($y, 'Dados da corrida'); $y += 10;
    $campo($M, $y, $terco, 'Data', data_br(setting('evento_data')));
    $campo($M + $terco + $gap, $y, $terco, 'Horário da largada', setting('evento_hora') ?: '—');
    $campo($M + 2 * ($terco + $gap), $y, $terco, 'Inscrição feita em', datahora_br($a['criado_em'])); $y += 48;
    $campo($M, $y, $larg, 'Local de largada', setting('evento_local') . (setting('evento_largada_obs') ? ' — ' . setting('evento_largada_obs') : '')); $y += 48;

    $y += $extras ? 8 : 14;
    $titulo($y, 'Inscrição e pagamento'); $y += 10;
    $qx = $W - $M - 118; // coluna do QR Code à direita
    $lw = $qx - $M - $gap; $lm = ($lw - $gap) / 2;
    $campo($M, $y, $lm, 'Responsável pela conta', $pd['conta_nome']);
    $campo($M + $lm + $gap, $y, $lm, 'E-mail da conta', $pd['conta_email']);
    $yq = $y;
    $y += 48;
    $valor = money($a['valor_final']) . ((float)$a['desconto'] > 0 ? ' · cupom ' . ($a['cupom_codigo'] ?: '') : '');
    $campo($M, $y, $lm, 'Valor da inscrição', $valor);
    $met = (string)($a['metodo_pagamento'] ?? '');
    $forma = in_array($met, ['dinheiro', 'cortesia'], true) ? gateway_nome($met)
           : ((float)$a['valor_final'] > 0 ? 'Pix · chave ' . pix_chave_exibir() : 'Isenta (cupom 100%)');
    $campo($M + $lm + $gap, $y, $lm, 'Forma de pagamento', $forma); $y += 48;
    $campo($M, $y, $lm, 'Comprovante do Pix enviado em', $pd['comprovante_enviado_em'] ? datahora_br($pd['comprovante_enviado_em']) : '—');
    $campo($M + $lm + $gap, $y, $lm, 'Código de autenticação', comprovante_codigo($a)); $y += 48;

    // QR Code para a retirada do kit
    $qr = new QrCodeM('INSCRICAO ' . numero_fmt($a['numero']) . ' | ' . $a['nome'] . ' | ' . pedido_codigo((int)$pd['id']) . ' | ' . comprovante_codigo($a));
    $lado = 118; $mod = $lado / ($qr->tam + 4);
    $pdf->setFillColor(255, 255, 255); $pdf->setDrawColor(223, 230, 241); $pdf->setLineWidth(1);
    $pdf->rect($qx, $yq, $lado, $lado, 'B');
    $pdf->setFillColor(...$navy);
    for ($r = 0; $r < $qr->tam; $r++) {
        $c = 0;
        while ($c < $qr->tam) {
            if (!$qr->mod[$r][$c]) { $c++; continue; }
            $ini = $c;
            while ($c < $qr->tam && $qr->mod[$r][$c]) $c++;
            $pdf->rect($qx + ($ini + 2) * $mod, $yq + ($r + 2) * $mod, ($c - $ini) * $mod + 0.15, $mod + 0.15, 'F');
        }
    }
    $pdf->setTextColor(...$cinza); $pdf->setFont(false, 7);
    $pdf->cell($qx, $yq + $lado + 4, $lado, 10, 'Apresente na retirada do kit', 'C');

    /* Rodapé */
    $fy = $H - 70;
    $pdf->setFillColor(250, 246, 234); $pdf->rect($M, $fy, $W - 2 * $M, 34, 'F');
    $pdf->setTextColor(122, 92, 24); $pdf->setFont(true, 8.5);
    $pdf->cell($M, $fy + 4, $W - 2 * $M, 13, 'Apresente este comprovante (impresso ou no celular) e um documento com foto na retirada do kit.', 'C');
    $pdf->setFont(false, 8);
    $pdf->cell($M, $fy + 17, $W - 2 * $M, 13, 'Que Nossa Senhora da Boa Viagem nos acompanhe!', 'C');
    $pdf->setTextColor(...$cinza); $pdf->setFont(false, 7);
    $pdf->text($M, $H - 22, 'Paróquia Nossa Senhora da Boa Viagem · ' . (parse_url(BASE_URL, PHP_URL_HOST) ?: ''));
    $gerado = 'Emitido em ' . date('d/m/Y H:i');
    $pdf->text($W - $M - $pdf->textWidth($gerado), $H - 22, $gerado);
}

/** Nome do arquivo para download. */
function comprovante_nome_arquivo(array $pd, ?array $insc = null): string
{
    $base = $insc ? 'inscricao-' . numero_fmt($insc['numero']) . '-' . slug_simples($insc['nome']) : 'comprovante-inscricao-' . pedido_codigo((int)$pd['id']);
    return $base . '.pdf';
}

function slug_simples(string $s): string
{
    $s = strtolower(ascii($s));
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s) ?? '', '-') ?: 'atleta';
}
