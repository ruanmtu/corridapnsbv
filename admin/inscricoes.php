<?php
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$f = filtros_inscricoes();
$lista = inscricoes_filtradas($f);
$modalidades = q('SELECT id, nome FROM modalidades ORDER BY ordem, id')->fetchAll();
$qs = http_build_query(['status' => $f['status'] ?: 'todas'] + array_filter($f, fn($v) => $v !== '' && $v !== 0));
$soma = array_sum(array_map(fn($i) => $i['status'] === 'confirmada' ? (float)$i['valor_final'] : 0, $lista));

$contagem = ['' => 0];
foreach (q('SELECT status, COUNT(*) AS n FROM inscricoes GROUP BY status')->fetchAll() as $r) {
    $contagem[$r['status']] = (int)$r['n'];
    $contagem[''] += (int)$r['n'];
}
$abaUrl = function (string $st) use ($f) {
    $qq = array_filter(['status' => $st, 'modalidade' => $f['modalidade'] ?: '', 'busca' => $f['busca'], 'ordem' => $f['ordem']], fn($v) => $v !== '' && $v !== null);
    return url('admin/inscricoes.php' . ($qq ? '?' . http_build_query($qq) : ''));
};

admin_header('Inscrições');
?>
<div class="abas">
  <?php foreach (['' => 'Todas', 'confirmada' => 'Confirmadas', 'em_analise' => 'Para conferir', 'pendente' => 'Aguardando pagamento', 'cancelada' => 'Canceladas'] as $st => $rot): ?>
    <a class="aba <?= ($f['status'] === $st || ($st === '' && $f['status'] === 'todas')) ? 'on' : '' ?>" href="<?= e($abaUrl($st)) ?>"><?= e($rot) ?> <b><?= $contagem[$st] ?? 0 ?></b></a>
  <?php endforeach; ?>
</div>
<form class="card filters" method="get">
  <div class="field" style="flex:2;min-width:220px"><label>Buscar</label>
    <input type="search" name="busca" value="<?= e($f['busca']) ?>" placeholder="Nome, CPF, e-mail, telefone ou nº"></div>
  <div class="field"><label>Situação</label>
    <select name="status">
      <option value="">Todas</option>
      <?php foreach (['confirmada', 'em_analise', 'pendente', 'cancelada'] as $s): ?>
        <option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(status_texto($s)) ?></option>
      <?php endforeach; ?>
    </select></div>
  <div class="field"><label>Modalidade</label>
    <select name="modalidade"><option value="0">Todas</option>
      <?php foreach ($modalidades as $m): ?>
        <option value="<?= (int)$m['id'] ?>" <?= $f['modalidade'] === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['nome']) ?></option>
      <?php endforeach; ?>
    </select></div>
  <div class="field"><label>Ordenar por</label>
    <select name="ordem">
      <?php foreach (['numero' => 'Nº de inscrição', 'nome' => 'Nome', 'modalidade' => 'Modalidade', 'recentes' => 'Mais recentes'] as $k => $v): ?>
        <option value="<?= $k ?>" <?= $f['ordem'] === $k ? 'selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn" type="submit">Filtrar</button>
</form>

<div class="toolbar">
  <div class="muted"><strong><?= count($lista) ?></strong> inscrição(ões) · confirmadas nesta lista: <strong><?= money($soma) ?></strong></div>
  <div class="actions">
    <a class="btn btn-gold btn-sm" target="_blank" href="<?= e(url('admin/relatorio.php?' . $qs)) ?>">Gerar PDF (paisagem)</a>
    <a class="btn btn-light btn-sm" href="<?= e(url('admin/exportar.php?' . $qs)) ?>">Baixar planilha (Excel/CSV)</a>
  </div>
</div>
<?php $qk = !empty($f['modalidade']) ? '&modalidade=' . (int)$f['modalidade'] : ''; ?>
<div class="kits-barra">
  <span class="kits-rot"><?= icone('check', 18) ?> <b>Retirada de kits</b> <span class="muted small">confirmadas e pagas · ordem alfabética · com assinatura<?= !empty($f['modalidade']) ? ' · só a modalidade filtrada' : '' ?></span></span>
  <a class="btn btn-sm" target="_blank" href="<?= e(url('admin/kits.php?formato=pdf' . $qk)) ?>"><?= icone('pdf', 16) ?> Lista para imprimir (PDF)</a>
  <a class="btn btn-ok btn-sm" href="<?= e(url('admin/kits.php?formato=xlsx' . $qk)) ?>"><?= icone('grafico', 16) ?> Planilha Excel (editável)</a>
</div>

<div class="table-wrap">
  <table class="tbl">
    <thead><tr>
      <th>Nº</th><th>Nome</th><th>CPF</th><th>Nasc. / idade</th><th>Modalidade</th><th>Camisa</th>
      <th>Contato</th><th class="r">Valor</th><th>Situação</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($lista as $i): ?>
      <tr>
        <td><strong><?= e(numero_fmt($i['numero'])) ?></strong><br><span class="muted small"><?= $i['pedido_id'] ? e(pedido_codigo((int)$i['pedido_id'])) : '#' . (int)$i['id'] ?></span></td>
        <td><div class="pessoa"><span class="avatar"><?= e(iniciais($i['nome'])) ?></span><strong><?= e($i['nome']) ?></strong></div></td>
        <td><?= e(cpf_fmt($i['cpf'])) ?></td>
        <td><?= e(data_br($i['data_nascimento'])) ?><br><span class="muted small"><?= (int)$i['idade_ano'] ?> anos</span></td>
        <td><?= e($i['modalidade']) ?></td>
        <td><?= e($i['tamanho_camisa']) ?></td>
        <td><?= e(fone_fmt($i['telefone'])) ?><br><span class="muted small"><?= e($i['email']) ?></span></td>
        <td class="r"><?= money($i['valor_final']) ?><?= $i['cupom_codigo'] ? '<br><span class="muted small">' . e($i['cupom_codigo']) . '</span>' : '' ?></td>
        <td><?= status_label($i['status']) ?></td>
        <td class="actions"><?php if ($i['status'] === 'em_analise' && $i['pedido_id']): ?><a class="btn btn-sm" href="<?= e(url('admin/pedido.php?id=' . $i['pedido_id'])) ?>">Conferir pedido</a><?php else: ?><a class="btn btn-sm btn-light" href="<?= e(url('admin/inscricao.php?id=' . $i['id'])) ?>">Abrir</a><?php endif; ?>
          <?php if ($i['status'] === 'confirmada' && $i['pedido_id']): ?>
            <form method="post" action="<?= e(url('admin/inscricao.php?id=' . $i['id'])) ?>" data-confirm-submit="Reenviar o e-mail de confirmação de <?= e($i['nome']) ?>?">
              <?= csrf_field() ?><input type="hidden" name="acao" value="reenviar_email"><input type="hidden" name="voltar" value="admin/inscricoes.php<?= $qs ? '?' . e($qs) : '' ?>">
              <button class="btn btn-sm btn-light" type="submit" title="Reenviar e-mail de confirmação"><?= icone('email', 16) ?> E-mail</button>
            </form>
          <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$lista): ?><tr><td colspan="10" class="muted center">Nenhuma inscrição encontrada.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
