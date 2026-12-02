<?php
/* Atalho antigo: inscricao.php?m=ID adiciona 1 inscrição ao carrinho. */
require __DIR__ . '/app/bootstrap.php';
require_participante();

$m = q('SELECT * FROM modalidades WHERE id = ? AND ativo = 1', [(int)get('m')])->fetch();
if ($m && modalidade_encerrada($m)) {
    flash('erro', 'As inscrições de ' . $m['nome'] . ' estão encerradas.');
    redirect('painel.php#modalidades');
}
if ($m && inscricoes_abertas()) {
    $livres = $m['vagas'] === null ? CARRINHO_MAX : max(0, (int)$m['vagas'] - vagas_ocupadas((int)$m['id']));
    $nova = min($livres, (int)(carrinho()[(int)$m['id']] ?? 0) + 1);
    carrinho_set((int)$m['id'], $nova);
    redirect('carrinho.php');
}
flash('erro', $m ? inscricoes_situacao() . '.' : 'Modalidade não encontrada.');
redirect('painel.php');
