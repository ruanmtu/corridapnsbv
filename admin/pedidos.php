<?php
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$status = get('status', 'todos');
$busca = get('busca');
$validos = ['pendente', 'confirmado', 'cancelado', 'todos'];
if (!in_array($status, $validos, true)) $status = 'todos';

$where = ['1=1']; $par = [];
if ($status !== 'todos') { $where[] = 'p.status = ?'; $par[] = $status; }
if ($busca !== '') {
    $b = '%' . $busca . '%';
    $dig = digitos($busca);
    $idBusca = (int)ltrim(preg_replace('/^p/i', '', $busca), '0');
    $where[] = '(c.nome LIKE ? OR c.email LIKE ? OR p.id = ? OR EXISTS (SELECT 1 FROM inscricoes x WHERE x.pedido_id = p.id AND (x.nome LIKE ?'
             . ($dig !== '' ? ' OR x.cpf LIKE ?' : '') . ')))';
    array_push($par, $b, $b, $idBusca, $b);
    if ($dig !== '') $par[] = '%' . $dig . '%';
}
$ordem = 'p.id DESC';
$lista = q('SELECT p.*, c.nome AS conta_nome, c.email AS conta_email, c.telefone AS conta_tel FROM pedidos p
            JOIN participantes c ON c.id = p.participante_id WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $ordem . ' LIMIT 500', $par)->fetchAll();

$atletas = [];
if ($lista) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id'], $lista));
    foreach (q("SELECT i.pedido_id, i.nome, m.nome AS modalidade FROM inscricoes i JOIN modalidades m ON m.id = i.modalidade_id
                WHERE i.pedido_id IN ($ids) AND i.status <> 'cancelada' ORDER BY i.id")->fetchAll() as $a) {
        $atletas[(int)$a['pedido_id']][] = $a;
    }
}
$cont = ['todos' => 0];
foreach (q('SELECT status, COUNT(*) AS n FROM pedidos GROUP BY status')->fetchAll() as $r) { $cont[$r['status']] = (int)$r['n']; $cont['todos'] += (int)$r['n']; }
$somaLista = array_sum(array_map(fn($x) => (float)$x['valor_final'], $lista));

admin_header('Pedidos e comprovantes');
?>
<div class="abas">
  <?php foreach (['todos' => 'Todos', 'confirmado' => 'Confirmados', 'pendente' => 'Sem comprovante', 'cancelado' => 'Cancelados'] as $st => $rot): ?>
    <a class="aba <?= $status === $st ? 'on' : '' ?>" href="<?= e(url('admin/pedidos.php?status=' . $st . ($busca !== '' ? '&busca=' . urlencode($busca) : ''))) ?>"><?= e($rot) ?> <b><?= $cont[$st] ?? 0 ?></b></a>
  <?php endforeach; ?>
</div>

<form class="card filters" method="get">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="field" style="flex:1;min-width:240px"><label>Buscar pedido</label>
    <input type="search" name="busca" value="<?= e($busca) ?>" placeholder="Nº do pedido (P00012), conta, atleta ou CPF"></div>
  <button class="btn" type="submit">Buscar</button>
</form>

<div class="toolbar">
  <div class="muted"><strong><?= count($lista) ?></strong> pedido(s) · <?= money($somaLista) ?></div>
  <a class="btn btn-light btn-sm" href="<?= e(url('admin/conferencia.php')) ?>"><?= icone('olho', 16) ?> Ir para a conferência</a>
</div>

<?php if (!$lista): ?>
  <div class="card vazio"><?= icone('check', 34) ?>Nenhum pedido encontrado.</div>
<?php else: ?>
<div class="table-wrap">
  <table class="tbl">
    <thead><tr><th>Pedido</th><th>Conta</th><th>Atletas</th><th class="r">Total</th><th>Comprovante</th><th>Situação</th><th>Conferência</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($lista as $pd): $ats = $atletas[(int)$pd['id']] ?? []; ?>
      <tr>
        <td><strong><?= e(pedido_codigo((int)$pd['id'])) ?></strong><br><span class="small muted"><?= e(datahora_br($pd['criado_em'])) ?></span></td>
        <td><div class="pessoa"><span class="avatar"><?= e(iniciais($pd['conta_nome'])) ?></span><div><strong><?= e($pd['conta_nome']) ?></strong><br><span class="small muted"><?= e(fone_fmt($pd['conta_tel'])) ?></span></div></div></td>
        <td><strong><?= count($ats) ?></strong> <span class="small muted"><?= e(implode(', ', array_map(fn($a) => explode(' ', $a['nome'])[0] . ' (' . $a['modalidade'] . ')', array_slice($ats, 0, 3)))) ?><?= count($ats) > 3 ? '…' : '' ?></span></td>
        <td class="r"><strong><?= money($pd['valor_final']) ?></strong><?= $pd['cupom_codigo'] ? '<br><span class="small muted">' . e($pd['cupom_codigo']) . '</span>' : '' ?></td>
        <td><?= $pd['comprovante_arquivo'] ? '<span class="badge badge-ok">✓ ' . e(datahora_br($pd['comprovante_enviado_em'])) . '</span>' : '<span class="badge badge-warn">Sem comprovante</span>' ?></td>
        <td><?= pedido_status_label($pd['status']) ?></td>
        <td><?= $pd['status'] === 'confirmado' && $pd['comprovante_arquivo'] ? conferencia_selo($pd) : '<span class="muted small">—</span>' ?></td>
        <td><a class="btn btn-sm btn-light" href="<?= e(url('admin/pedido.php?id=' . $pd['id'])) ?>">Abrir</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php admin_footer(); ?>
