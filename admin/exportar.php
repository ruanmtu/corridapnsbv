<?php
/* Exporta as inscrições filtradas em CSV (abre no Excel / Google Planilhas). */
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$lista = inscricoes_filtradas(filtros_inscricoes());

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="inscricoes_' . date('Ymd_Hi') . '.csv"');
header('Cache-Control: private, no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM para acentos no Excel
fputcsv($out, ['Ordem', 'Nº inscrição', 'Nome', 'CPF', 'Nascimento', 'Idade 31/12', 'Modalidade', 'Camisa', 'Telefone', 'E-mail',
               'Informações adicionais', 'Valor original', 'Cupom', 'Desconto', 'Valor pago', 'Situação', 'Forma pgto', 'Inscrito em', 'Confirmado em'], ';');
$n = 0;
foreach ($lista as $i) {
    fputcsv($out, [
        ++$n, numero_fmt($i['numero']), $i['nome'], cpf_fmt($i['cpf']), data_br($i['data_nascimento']), $i['idade_ano'],
        $i['modalidade'], $i['tamanho_camisa'], fone_fmt($i['telefone']), $i['email'], extras_texto($i),
        number_format((float)$i['valor_original'], 2, ',', ''), $i['cupom_codigo'], number_format((float)$i['desconto'], 2, ',', ''),
        number_format((float)$i['valor_final'], 2, ',', ''), status_texto($i['status']), gateway_nome($i['metodo_pagamento']),
        datahora_br($i['criado_em']), datahora_br($i['confirmado_em']),
    ], ';');
}
fclose($out);
