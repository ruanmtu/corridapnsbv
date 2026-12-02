<?php
/* Conferência dos comprovantes: a inscrição já está confirmada; aqui a gestão marca o que já conferiu. */
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff();

$aba = get('aba', post('aba', 'a_conferir'));
$abas = ['a_conferir' => 'A conferir', 'divergente' => 'Com divergência', 'ok' => 'Conferidos', 'todos' => 'Todos'];
if (!isset($abas[$aba])) $aba = 'a_conferir';
$busca = get('busca');

if (is_post()) {
    csrf_check();
    $id = (int)post('id');
    $acao = post('acao');
    $pd = q("SELECT * FROM pedidos WHERE id = ? AND status = 'confirmado' AND comprovante_arquivo IS NOT NULL", [$id])->fetch();
    if ($pd && in_array($acao, ['conferido', 'divergente', 'desmarcar'], true)) {
        if ($acao === 'divergente' && trim(post('obs')) === '') {
            flash('erro', 'Escreva o que não confere no comprovante.');
        } else {
            conferencia_set($id, $acao === 'desmarcar' ? null : ($acao === 'conferido' ? 'ok' : 'divergente'), $s['nome'], post('obs'));
            log_acao('conferencia_' . $acao, pedido_codigo($id));
            flash('ok', pedido_codigo($id) . ' · ' . ['conferido' => 'marcado como conferido.', 'divergente' => 'divergência registrada — o atleta verá o aviso.', 'desmarcar' => 'conferência desmarcada.'][$acao]);
        }
    }
    redirect('admin/conferencia.php?aba=' . $aba . ($busca !== '' ? '&busca=' . urlencode($busca) : '') . '#parei');
}

$base = "p.status = 'confirmado' AND p.comprovante_arquivo IS NOT NULL";
$where = [$base]; $par = [];
if ($aba === 'a_conferir') $where[] = 'p.conferencia IS NULL';
elseif ($aba !== 'todos') { $where[] = 'p.conferencia = ?'; $par[] = $aba; }
if ($busca !== '') {
    $b = '%' . $busca . '%';
    $idBusca = (int)ltrim(preg_replace('/^p/i', '', $busca), '0');
    $where[] = '(c.nome LIKE ? OR p.id = ? OR EXISTS (SELECT 1 FROM inscricoes x WHERE x.pedido_id = p.id AND x.nome LIKE ?))';
    array_push($par, $b, $idBusca, $b);
}
// Sempre do comprovante mais antigo para o mais novo: a ordem não muda e dá para saber onde parou.
$lista = q('SELECT p.*, c.nome AS conta_nome, c.telefone AS conta_tel FROM pedidos p JOIN participantes c ON c.id = p.participante_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY p.comprovante_enviado_em ASC, p.id ASC LIMIT 500', $par)->fetchAll();

$atletas = [];
if ($lista) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id'], $lista));
    foreach (q("SELECT i.pedido_id, i.nome, i.numero, i.valor_final, m.nome AS modalidade FROM inscricoes i JOIN modalidades m ON m.id = i.modalidade_id
                WHERE i.pedido_id IN ($ids) AND i.status <> 'cancelada' ORDER BY i.id")->fetchAll() as $a) {
        $atletas[(int)$a['pedido_id']][] = $a;
    }
}

$tot = q("SELECT COUNT(*) AS total, COALESCE(SUM(conferencia = 'ok'), 0) AS ok, COALESCE(SUM(conferencia = 'divergente'), 0) AS divg,
                 COALESCE(SUM(conferencia IS NULL), 0) AS pend FROM pedidos p WHERE $base")->fetch();
$total = (int)$tot['total']; $feitos = (int)$tot['ok'] + (int)$tot['divg'];
$pct = $total ? (int)round($feitos * 100 / $total) : 100;
$cont = ['a_conferir' => (int)$tot['pend'], 'divergente' => (int)$tot['divg'], 'ok' => (int)$tot['ok'], 'todos' => $total];

// Onde parou: o primeiro pedido (na ordem de envio) que ainda não foi conferido.
$pareiId = (int)q("SELECT p.id FROM pedidos p WHERE $base AND p.conferencia IS NULL ORDER BY p.comprovante_enviado_em ASC, p.id ASC LIMIT 1")->fetchColumn();
$acaoUrl = url('admin/conferencia.php?aba=' . $aba . ($busca !== '' ? '&busca=' . urlencode($busca) : ''));
$titular = pix_destinatario();

admin_header('Conferência dos comprovantes');
?>
<div class="conf-topo card">
  <div class="conf-prog">
    <div class="conf-prog-num"><strong><?= $feitos ?></strong> de <?= $total ?> comprovantes conferidos</div>
    <div class="conf-barra"><span style="width:<?= $pct ?>%"></span></div>
    <div class="small muted"><?= (int)$tot['ok'] ?> ok · <?= (int)$tot['divg'] ?> com divergência · <?= (int)$tot['pend'] ?> a conferir</div>
  </div>
  <div class="conf-regra small">
    <?= icone('olho', 20) ?>
    <span>As inscrições já estão <b>confirmadas</b> quando o atleta anexa o comprovante. Aqui você só confere se o Pix bate com o <b>valor</b> e foi para <b><?= e($titular) ?></b> (chave <?= e(pix_chave_exibir()) ?>), e marca para saber onde parou.</span>
  </div>
  <?php if ($pareiId): ?>
    <a class="btn btn-gold" href="<?= e(url('admin/conferencia.php?aba=' . ($aba === 'todos' ? 'todos' : 'a_conferir') . '#parei')) ?>"><?= icone('olho', 18) ?> Ir para onde parei (<?= e(pedido_codigo($pareiId)) ?>)</a>
  <?php else: ?>
    <span class="badge badge-ok" style="align-self:center"><?= icone('check', 14) ?> Tudo conferido</span>
  <?php endif; ?>
</div>

<div class="abas">
  <?php foreach ($abas as $k => $rot): ?>
    <a class="aba<?= $aba === $k ? ' on' : '' ?>" href="<?= e(url('admin/conferencia.php?aba=' . $k)) ?>"><?= e($rot) ?> <b><?= $cont[$k] ?></b></a>
  <?php endforeach; ?>
</div>

<form class="toolbar" method="get">
  <input type="hidden" name="aba" value="<?= e($aba) ?>">
  <input type="search" name="busca" value="<?= e($busca) ?>" placeholder="Buscar por nome, atleta ou nº do pedido (P00012)" style="max-width:380px">
  <button class="btn btn-light btn-sm" type="submit">Buscar</button>
  <?php if ($busca !== ''): ?><a class="small" href="<?= e(url('admin/conferencia.php?aba=' . $aba)) ?>">limpar</a><?php endif; ?>
  <span class="small muted" style="margin-left:auto">Ordem de envio do comprovante (mais antigo primeiro)</span>
</form>

<?php if (!$lista): ?>
  <div class="card vazio"><?= icone('check', 34) ?><?= $aba === 'a_conferir' && $busca === '' ? 'Nenhum comprovante esperando conferência.' : 'Nada encontrado nesta aba.' ?></div>
<?php endif; ?>

<div class="conf-lista">
<?php foreach ($lista as $pd):
    $id = (int)$pd['id'];
    $src = url('admin/arquivo.php?pedido=' . $id);
    $pdf = strtolower(pathinfo($pd['comprovante_arquivo'], PATHINFO_EXTENSION)) === 'pdf';
    $parei = $id === $pareiId; ?>
  <article class="conf-item conf-<?= e($pd['conferencia'] ?: 'pendente') ?><?= $parei ? ' conf-parei' : '' ?>" id="<?= $parei ? 'parei' : 'p' . $id ?>">
    <?php if ($parei): ?><div class="conf-parei-tag"><?= '➜' ?> Você parou aqui</div><?php endif; ?>
    <button type="button" class="conf-thumb" data-comp="<?= e($src) ?>" data-tipo="<?= $pdf ? 'pdf' : 'img' ?>" title="Ver comprovante">
      <?php if ($pdf): ?><span class="conf-pdf"><?= icone('pdf', 30) ?><small>PDF</small></span>
      <?php else: ?><img src="<?= e($src) ?>" alt="Comprovante <?= e(pedido_codigo($id)) ?>" loading="lazy"><?php endif; ?>
      <span class="conf-zoom">Ampliar</span>
    </button>

    <div class="conf-info">
      <div class="conf-cab">
        <a class="conf-cod" href="<?= e(url('admin/pedido.php?id=' . $id)) ?>"><?= e(pedido_codigo($id)) ?></a>
        <?= conferencia_selo($pd) ?>
      </div>
      <strong class="conf-nome"><?= e($pd['conta_nome']) ?></strong>
      <ul class="conf-atletas">
        <?php foreach ($atletas[$id] ?? [] as $a): ?>
          <li>Nº <?= e(numero_fmt($a['numero'])) ?> · <?= e($a['nome']) ?> <span class="muted">(<?= e($a['modalidade']) ?>)</span></li>
        <?php endforeach; ?>
      </ul>
      <span class="small muted">Pedido em <?= e(datahora_br($pd['criado_em'])) ?> · comprovante em <?= e(datahora_br($pd['comprovante_enviado_em'])) ?></span>
    </div>

    <div class="conf-esperado">
      <small>Deve constar no comprovante</small>
      <div class="conf-valor"><?= money($pd['valor_final']) ?></div>
      <?php if ($pd['cupom_codigo']): ?><span class="small muted">com cupom <?= e($pd['cupom_codigo']) ?> (− <?= money($pd['desconto']) ?>)</span><?php endif; ?>
      <span class="small">para <b><?= e($titular) ?></b></span>
      <span class="small muted">chave <?= e(pix_chave_exibir()) ?></span>
    </div>

    <div class="conf-acao">
      <?php if ($pd['conferencia']): ?>
        <?= conferencia_selo($pd) ?>
        <span class="small muted"><?= e($pd['conferido_por']) ?><br><?= e(datahora_br($pd['conferido_em'])) ?></span>
        <?php if ($pd['conferencia_obs']): ?><span class="small conf-obs"><?= e($pd['conferencia_obs']) ?></span><?php endif; ?>
        <form method="post" action="<?= e($acaoUrl) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="acao" value="desmarcar">
          <button class="btn btn-light btn-sm" type="submit">Desmarcar</button></form>
      <?php else: ?>
        <form method="post" action="<?= e($acaoUrl) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="acao" value="conferido">
          <button class="btn btn-ok conf-btn" type="submit"><span class="conf-caixa"><?= icone('check', 18) ?></span> Conferido</button></form>
        <details class="conf-div">
          <summary class="small">Não confere</summary>
          <form method="post" action="<?= e($acaoUrl) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="acao" value="divergente">
            <input type="text" name="obs" maxlength="255" placeholder="O que está errado?" required>
            <button class="btn btn-light btn-sm mt" type="submit" style="color:var(--danger)">Registrar</button></form>
        </details>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>

<dialog class="comp-modal" id="compModal">
  <div class="comp-modal-cab"><strong>Comprovante</strong>
    <a class="btn btn-light btn-sm" id="compAbrir" target="_blank" rel="noopener">Abrir em nova aba</a>
    <button class="btn btn-light btn-sm" type="button" data-fechar>Fechar</button></div>
  <div class="comp-modal-corpo" id="compCorpo"></div>
</dialog>
<script>
(function () {
  var m = document.getElementById('compModal'), corpo = document.getElementById('compCorpo'), abrir = document.getElementById('compAbrir');
  document.querySelectorAll('[data-comp]').forEach(function (b) {
    b.addEventListener('click', function () {
      var src = b.getAttribute('data-comp');
      corpo.innerHTML = b.getAttribute('data-tipo') === 'pdf' ? '<iframe src="' + src + '" title="Comprovante"></iframe>' : '<img src="' + src + '" alt="Comprovante">';
      abrir.href = src;
      if (m.showModal) m.showModal(); else window.open(src, '_blank');
    });
  });
  m.querySelector('[data-fechar]').addEventListener('click', function () { m.close(); });
  m.addEventListener('click', function (e) { if (e.target === m) m.close(); });
})();
</script>
<?php admin_footer(); ?>
