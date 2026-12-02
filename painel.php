<?php
require __DIR__ . '/app/bootstrap.php';
$p = require_participante();

$modalidades = q('SELECT * FROM modalidades WHERE ativo = 1 ORDER BY ordem, id')->fetchAll();
$pedidos = q('SELECT * FROM pedidos WHERE participante_id = ? ORDER BY id DESC', [$p['id']])->fetchAll();
$atletasPorPedido = [];
foreach (q('SELECT i.*, m.nome AS modalidade, m.distancia FROM inscricoes i JOIN modalidades m ON m.id = i.modalidade_id
            WHERE i.participante_id = ? ORDER BY i.id', [$p['id']])->fetchAll() as $a) {
    $atletasPorPedido[(int)$a['pedido_id']][] = $a;
}
$abertas = inscricoes_abertas();
$primeiroNome = explode(' ', $p['nome'])[0];
$itens = carrinho_itens();
$qtdCarrinho = array_sum(array_column($itens, 'qtd'));
$totalCarrinho = array_sum(array_column($itens, 'subtotal'));

public_header('Minhas inscrições');
?>
<section class="section" style="padding-bottom:22px">
  <div class="wrap">
    <?= flashes() ?>
    <div class="section-head">
      <div class="kicker">Área do participante</div>
      <h2>Olá, <?= e($primeiroNome) ?>!</h2>
      <?= ornamento('short') ?>
      <p>Escolha quantas inscrições quer em cada modalidade e adicione ao carrinho. Você pode inscrever a família toda e pagar tudo em um único Pix.</p>
    </div>

    <?php if (!$abertas): ?>
      <div class="alert alert-warn"><?= e(inscricoes_situacao()) ?>.</div>
    <?php endif; ?>

    <?php if (setting('regulamento_arquivo')): ?>
      <div class="reg-aviso">
        <?= icone('documento', 34) ?>
        <div><strong>Regulamento da corrida</strong><br><span class="small muted">Leia antes de se inscrever. Atualizado em <?= e(data_br(setting('regulamento_atualizado'))) ?>.</span></div>
        <a class="btn btn-sm" href="<?= e(url('regulamento.php')) ?>" target="_blank" rel="noopener">Abrir regulamento</a>
      </div>
    <?php endif; ?>
</div></section>
<?= infobar_corrida(true) ?>
<section class="section" style="padding-top:28px" id="modalidades"><div class="wrap">
    <div class="mods mt">
      <?php foreach ($modalidades as $k => $m):
          $esgotada = $m['vagas'] !== null && vagas_ocupadas((int)$m['id']) >= (int)$m['vagas'];
          $acao = modalidade_encerrada($m) ? ['texto' => 'Inscrições encerradas']
                : (!$abertas ? ['texto' => str_replace('Inscrições a', 'A', inscricoes_situacao())]
                : ($esgotada ? ['texto' => 'Vagas esgotadas'] : ['carrinho' => true]));
          echo card_modalidade($m, $k, $acao);
      endforeach; ?>
    </div>

    <div class="section-head" style="margin-top:52px"><div class="kicker">Acompanhe</div><h2>Meus pedidos</h2><?= ornamento('short') ?></div>
    <?php if (!$pedidos): ?>
      <div class="card center"><p class="muted" style="margin:0">Você ainda não fez nenhuma inscrição. Escolha as modalidades acima.</p></div>
    <?php endif; ?>
    <div class="pedidos-lista">
    <?php foreach ($pedidos as $pd): $ats = $atletasPorPedido[(int)$pd['id']] ?? []; ?>
      <div class="card pedido-card">
        <div class="pedido-topo">
          <div>
            <div class="kicker-mini">Pedido <?= e(pedido_codigo((int)$pd['id'])) ?> · <?= e(datahora_br($pd['criado_em'])) ?></div>
            <strong class="pedido-total"><?= money($pd['valor_final']) ?></strong>
            <span class="muted small"><?= count($ats) ?> atleta(s)<?= $pd['cupom_codigo'] ? ' · cupom ' . e($pd['cupom_codigo']) : '' ?></span>
          </div>
          <div class="pedido-acoes">
            <?= pedido_status_label($pd['status']) ?>
            <?php if ($pd['status'] === 'pendente'): ?>
              <a class="btn btn-gold btn-sm" href="<?= e(url('pagamento.php?pedido=' . $pd['id'])) ?>">Pagar e enviar comprovante</a>
            <?php elseif ($pd['status'] !== 'cancelado'): ?>
              <a class="btn btn-light btn-sm" href="<?= e(url('pagamento.php?pedido=' . $pd['id'])) ?>">Ver pedido</a>
            <?php endif; ?>
            <?php if ($pd['status'] === 'confirmado'): ?>
              <a class="btn btn-gold btn-sm" href="<?= e(url('comprovante.php?pedido=' . $pd['id'] . '&baixar=1')) ?>"><?= icone('pdf', 16) ?> Comprovante de inscrição</a>
            <?php endif; ?>
          </div>
        </div>
        <ul class="atletas-mini">
          <?php foreach ($ats as $a): ?>
            <li><span class="avatar"><?= e(iniciais($a['nome'])) ?></span>
              <div><strong><?= e($a['nome']) ?></strong><span><?= e($a['modalidade']) ?><?= $a['distancia'] ? ' · ' . e($a['distancia']) : '' ?> · Camiseta <?= e($a['tamanho_camisa']) ?></span></div>
              <b><?= $a['numero'] ? 'Nº ' . e(numero_fmt($a['numero'])) : '' ?></b></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($qtdCarrinho): ?>
<div class="carrinho-barra">
  <div class="wrap carrinho-barra-in">
    <div class="cb-info"><?= icone('carrinho', 26) ?>
      <div><strong><?= $qtdCarrinho ?> inscrição(ões) no carrinho</strong>
        <span><?= e(implode(' · ', array_map(fn($it) => $it['qtd'] . '× ' . $it['m']['nome'], $itens))) ?></span></div></div>
    <div class="cb-total"><small>Subtotal</small><b><?= money($totalCarrinho) ?></b></div>
    <a class="btn btn-gold" href="<?= e(url('carrinho.php')) ?>">Preencher atletas e finalizar <span class="seta">→</span></a>
  </div>
</div>
<?php endif; ?>
<?php public_footer(); ?>
