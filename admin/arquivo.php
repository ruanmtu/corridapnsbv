<?php
/* Exibe comprovantes (inscrição ou saque) somente para a equipe logada. */
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

if (get('saque') !== '') {
    $arq = q('SELECT comprovante_arquivo FROM saques WHERE id = ?', [(int)get('saque')])->fetchColumn();
} elseif (get('pedido') !== '') {
    $arq = q('SELECT comprovante_arquivo FROM pedidos WHERE id = ?', [(int)get('pedido')])->fetchColumn();
} else {
    $arq = q('SELECT comprovante_arquivo FROM inscricoes WHERE id = ?', [(int)get('id')])->fetchColumn();
}
$caminho = $arq ? dirname(__DIR__) . '/uploads/' . basename($arq) : '';
if (!$caminho || !is_file($caminho)) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

$tipos = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
$ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
header('Content-Type: ' . ($tipos[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: inline; filename="' . basename($caminho) . '"');
header('Cache-Control: private, max-age=600');
readfile($caminho);
