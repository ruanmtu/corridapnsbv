<?php
/* Abre o regulamento da corrida (PDF enviado pela gestão). */
require __DIR__ . '/app/bootstrap.php';

$arq = setting('regulamento_arquivo');
$caminho = $arq ? __DIR__ . '/midia/' . basename($arq) : '';
if (!$caminho || !is_file($caminho)) {
    http_response_code(404);
    public_header('Regulamento');
    echo '<section class="section"><div class="wrap narrow"><div class="card center"><h2>Regulamento</h2><p class="muted">O regulamento ainda não foi publicado pela organização.</p><a class="btn" href="' . e(url('index.php')) . '">Voltar</a></div></div></section>';
    public_footer();
    exit;
}
$nome = 'Regulamento - ' . preg_replace('/[^\pL\pN ]+/u', '', setting('evento_nome')) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($caminho));
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($nome));
header('Cache-Control: public, max-age=300');
readfile($caminho);
