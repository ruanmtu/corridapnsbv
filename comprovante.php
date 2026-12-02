<?php
/* Download do comprovante de inscrição em PDF. Atleta: só dos próprios pedidos. Gestão: de qualquer pedido. */
require __DIR__ . '/app/bootstrap.php';

$pedidoId = (int)get('pedido');
$inscId = get('inscricao') !== '' ? (int)get('inscricao') : null;
$staff = staff();
$conta = participante();
if (!$staff && !$conta) redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));

$pd = pedido_carregar($pedidoId, $staff ? null : (int)$conta['id']);
$pdf = $pd ? comprovante_inscricao_pdf($pedidoId, $inscId) : null;
if (!$pdf) {
    flash('erro', 'O comprovante de inscrição fica disponível quando a inscrição está confirmada.');
    redirect($staff ? 'admin/pedidos.php' : 'painel.php');
}
$insc = null;
if ($inscId) foreach ($pd['atletas'] as $a) if ((int)$a['id'] === $inscId) $insc = $a;
$nome = comprovante_nome_arquivo($pd, $insc);
header('Content-Type: application/pdf');
header('Content-Disposition: ' . (get('baixar') === '1' ? 'attachment' : 'inline') . '; filename="' . $nome . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
