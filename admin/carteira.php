<?php
/* Recebimentos: pagamentos feitos direto na conta Pix da paróquia. */
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$conf = q("SELECT COUNT(*) AS n, COALESCE(SUM(valor_final), 0) AS v FROM pedidos WHERE status = 'confirmado'")->fetch();
$analise = q('SELECT COUNT(*) AS n, COALESCE(SUM(p.valor_final), 0) AS v FROM pedidos p WHERE ' . SQL_A_CONFERIR)->fetch();
$pend = q("SELECT COUNT(*) AS n, COALESCE(SUM(valor_final), 0) AS v FROM pedidos WHERE status IN ('pendente','em_analise')")->fetch();
$atletas = (int)q("SELECT COUNT(*) FROM inscricoes WHERE status = 'confirmada'")->fetchColumn();
$descontos = (float)q("SELECT COALESCE(SUM(desconto), 0) FROM pedidos WHERE status = 'confirmado'")->fetchColumn();

$porMod = q("SELECT md.nome, md.distancia, COUNT(i.id) AS n, COALESCE(SUM(i.valor_final), 0) AS v
             FROM modalidades md LEFT JOIN inscricoes i ON i.modalidade_id = md.id AND i.status = 'confirmada'
             GROUP BY md.id, md.nome, md.distancia, md.ordem ORDER BY md.ordem, md.id")->fetchAll();
$ultimos = q("SELECT p.id, p.valor_final, p.confirmado_em, p.cupom_codigo, c.nome,
                     (SELECT COUNT(*) FROM inscricoes x WHERE x.pedido_id = p.id AND x.status <> 'cancelada') AS qtd
              FROM pedidos p JOIN participantes c ON c.id = p.participante_id
              WHERE p.status = 'confirmado' ORDER BY p.confirmado_em DESC LIMIT 30")->fetchAll();

admin_header('Recebimentos');
?>
<div class="wallet">
  <div class="wallet-card">
    <span class="wallet-flor" aria-hidden="true"></span>
    <div class="wallet-top">
      <img src="<?= e(url('assets/img/logo-paroquia-branco.png')) ?>" alt="">
      <div>
        <small>Recebido na conta da paróquia</small>
        <div class="wallet-saldo"><?= money($conf['v']) ?></div>
      </div>
    </div>
    <div class="wallet-linhas">
      <div><span>Pedidos confirmados</span><b><?= (int)$conf['n'] ?></b></div>
      <div><span>Atletas confirmados</span><b><?= $atletas ?></b></div>
      <div><span>Descontos de cupons</span><b><?= money($descontos) ?></b></div>
      <div><span>Chave Pix</span><b><?= e(pix_chave_exibir()) ?></b></div>
    </div>
    <div class="wallet-rodape">O Pix cai direto na conta · a inscrição é confirmada quando o atleta anexa o comprovante, e a gestão confere na aba Conferência</div>
  </div>

  <div class="grid grid-2" style="gap:14px">
    <a class="kpi kpi-info" href="<?= e(url('admin/conferencia.php')) ?>">
      <span class="kpi-ico"><?= icone('olho', 24) ?></span>
      <div><small>Comprovantes a conferir</small><strong><?= money($analise['v']) ?></strong><span><?= (int)$analise['n'] ?> pedido(s) ainda não conferidos</span></div>
    </a>
    <a class="kpi kpi-warn" href="<?= e(url('admin/pedidos.php?status=pendente')) ?>">
      <span class="kpi-ico"><?= icone('relogio', 24) ?></span>
      <div><small>Aguardando pagamento</small><strong><?= money($pend['v']) ?></strong><span><?= (int)$pend['n'] ?> pedido(s) sem comprovante</span></div>
    </a>
    <a class="kpi kpi-gold" target="_blank" href="<?= e(url('admin/relatorio.php?status=confirmada')) ?>">
      <span class="kpi-ico"><?= icone('pdf', 24) ?></span>
      <div><small>Relatório</small><strong style="font-size:1.2rem">PDF das confirmadas</strong><span>lista de atletas para a organização</span></div>
    </a>
    <a class="kpi" href="<?= e(url('admin/exportar.php?status=confirmada')) ?>">
      <span class="kpi-ico"><?= icone('grafico', 24) ?></span>
      <div><small>Planilha</small><strong style="font-size:1.2rem">Baixar Excel/CSV</strong><span>inscrições confirmadas</span></div>
    </a>
  </div>
</div>

<div class="painel-grid">
  <div class="card" style="margin:0">
    <h2>Últimos pedidos confirmados</h2>
    <?php if (!$ultimos): ?>
      <div class="vazio"><?= icone('dinheiro', 30) ?>Nenhum pedido confirmado ainda.</div>
    <?php else: ?>
      <ul class="feed">
        <?php foreach ($ultimos as $u): ?>
          <li><span class="avatar"><?= e(iniciais($u['nome'])) ?></span>
            <div class="f-txt"><strong><a href="<?= e(url('admin/pedido.php?id=' . $u['id'])) ?>" style="color:inherit;text-decoration:none"><?= e($u['nome']) ?></a></strong>
              <span><?= e(pedido_codigo((int)$u['id'])) ?> · <?= (int)$u['qtd'] ?> atleta(s)<?= $u['cupom_codigo'] ? ' · cupom ' . e($u['cupom_codigo']) : '' ?></span></div>
            <div class="f-val"><?= money($u['valor_final']) ?><small><?= e(datahora_br($u['confirmado_em'])) ?></small></div></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card" style="margin:0">
    <h2>Por modalidade</h2>
    <div class="table-wrap">
      <table class="tbl">
        <thead><tr><th>Modalidade</th><th class="r">Atletas</th><th class="r">Recebido</th></tr></thead>
        <tbody>
        <?php foreach ($porMod as $r): ?>
          <tr><td><?= e($r['nome']) ?> <span class="muted small"><?= e($r['distancia']) ?></span></td><td class="r"><?= (int)$r['n'] ?></td><td class="r"><strong><?= money($r['v']) ?></strong></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php admin_footer(); ?>
