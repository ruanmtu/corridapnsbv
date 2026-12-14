<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$eu = require_staff();

$tot = q("SELECT
    COALESCE(SUM(status <> 'cancelada'), 0) AS ativas,
    COALESCE(SUM(status = 'confirmada'), 0) AS confirmadas,
    COALESCE(SUM(status = 'em_analise'), 0) AS analise,
    COALESCE(SUM(status = 'pendente'), 0) AS pendentes,
    COALESCE(SUM(CASE WHEN status = 'confirmada' THEN valor_final END), 0) AS arrecadado,
    COALESCE(SUM(CASE WHEN status IN ('pendente','em_analise') THEN valor_final END), 0) AS a_receber
  FROM inscricoes")->fetch();

$porMod = q("SELECT m.nome, m.distancia, m.vagas,
    COALESCE(SUM(i.status = 'confirmada'), 0) AS conf, COALESCE(SUM(i.status IN ('pendente','em_analise')), 0) AS pend,
    COALESCE(SUM(CASE WHEN i.status = 'confirmada' THEN i.valor_final END), 0) AS valor
  FROM modalidades m LEFT JOIN inscricoes i ON i.modalidade_id = m.id
  GROUP BY m.id, m.nome, m.distancia, m.vagas, m.ordem ORDER BY m.ordem, m.id")->fetchAll();

$camisas = q("SELECT tamanho_camisa AS t, COUNT(*) AS n FROM inscricoes WHERE status = 'confirmada'
  GROUP BY tamanho_camisa ORDER BY n DESC")->fetchAll();

$analise = q("SELECT p.id, c.nome, p.valor_final, p.comprovante_enviado_em,
    (SELECT COUNT(*) FROM inscricoes x WHERE x.pedido_id = p.id AND x.status <> 'cancelada') AS qtd
  FROM pedidos p JOIN participantes c ON c.id = p.participante_id
  WHERE " . SQL_A_CONFERIR . " ORDER BY p.comprovante_enviado_em ASC LIMIT 8")->fetchAll();
$pedAnalise = conferencia_pendentes();

$recentes = q("SELECT i.id, i.numero, i.nome, i.confirmado_em, i.valor_final, m.nome AS modalidade
  FROM inscricoes i JOIN modalidades m ON m.id = i.modalidade_id
  WHERE i.status = 'confirmada' ORDER BY i.confirmado_em DESC LIMIT 8")->fetchAll();

// novas inscrições por dia (últimos 14 dias)
$ini = date('Y-m-d', strtotime('-13 days'));
$diasRaw = q("SELECT DATE(criado_em) AS d, COUNT(*) AS n FROM inscricoes WHERE status <> 'cancelada' AND criado_em >= ? GROUP BY DATE(criado_em)", [$ini . ' 00:00:00'])->fetchAll();
$porDia = [];
for ($k = 13; $k >= 0; $k--) $porDia[date('Y-m-d', strtotime("-$k days"))] = 0;
foreach ($diasRaw as $r) if (isset($porDia[$r['d']])) $porDia[$r['d']] = (int)$r['n'];
$maxDia = max(1, max($porDia));


$h = (int)date('G');
$saudacao = $h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite');
$dataCorrida = setting('evento_data');
$faltam = $dataCorrida ? (int)floor((strtotime($dataCorrida) - strtotime(date('Y-m-d'))) / 86400) : null;
$maxCamisa = max(1, ...array_map(fn($c) => (int)$c['n'], $camisas ?: [['n' => 1]]));

admin_header('Visão geral');
?>


<section class="boas-vindas">
  <span class="bv-flor" aria-hidden="true"></span>
  <div class="bv-txt">
    <small><?= e(setting('evento_nome')) ?></small>
    <h2><?= $saudacao ?>, <?= e(explode(' ', $eu['nome'])[0]) ?>!</h2>
    <p><?= e(inscricoes_situacao()) ?> · <?= (int)$tot['ativas'] ?> inscrições ativas, <?= (int)$tot['confirmadas'] ?> confirmadas.</p>
  </div>
  <?php if ($faltam !== null && $faltam >= 0): ?>
    <div class="bv-contagem"><b><?= $faltam ?></b><span><?= $faltam === 1 ? 'dia para a corrida' : ($faltam === 0 ? 'É hoje!' : 'dias para a corrida') ?></span></div>
  <?php endif; ?>
  <div class="bv-acoes">
    <a class="btn btn-gold btn-sm" href="<?= e(url('admin/pedidos.php')) ?>"><?= icone('documento', 16) ?> Conferir comprovantes<?= $pedAnalise ? ' (' . $pedAnalise . ')' : '' ?></a>
    <a class="btn btn-light btn-sm" href="<?= e(url('admin/inscricoes.php')) ?>"><?= icone('inscricoes', 16) ?> Inscrições</a>
    <a class="btn btn-light btn-sm" target="_blank" href="<?= e(url('admin/relatorio.php?status=confirmada')) ?>"><?= icone('pdf', 16) ?> PDF das confirmadas</a>
    <a class="btn btn-light btn-sm" target="_blank" href="<?= e(url('admin/kits.php')) ?>"><?= icone('check', 16) ?> Lista de retirada de kits</a>
    <a class="btn btn-light btn-sm" href="<?= e(url('admin/carteira.php')) ?>"><?= icone('carteira', 16) ?> Recebimentos</a>
    <a class="btn btn-light btn-sm" href="<?= e(url('admin/corrida.php')) ?>"><?= icone('corrida', 16) ?> Dados da corrida</a>
  </div>
</section>

<div class="kpis">
  <a class="kpi kpi-ok" href="<?= e(url('admin/inscricoes.php?status=confirmada')) ?>">
    <span class="kpi-ico"><?= icone('check', 24) ?></span>
    <div><small>Confirmadas</small><strong><?= (int)$tot['confirmadas'] ?></strong><span>com número de inscrição</span></div>
  </a>
  <a class="kpi kpi-info" href="<?= e(url('admin/conferencia.php')) ?>">
    <span class="kpi-ico"><?= icone('olho', 24) ?></span>
    <div><small>Comprovantes</small><strong><?= $pedAnalise ?></strong><span>pedido(s) para conferir</span></div>
  </a>
  <a class="kpi kpi-warn" href="<?= e(url('admin/inscricoes.php?status=pendente')) ?>">
    <span class="kpi-ico"><?= icone('relogio', 24) ?></span>
    <div><small>Aguardando pagamento</small><strong><?= (int)$tot['pendentes'] ?></strong><span><?= money($tot['a_receber']) ?> a receber</span></div>
  </a>
  <a class="kpi kpi-gold" href="<?= e(url('admin/carteira.php')) ?>" title="Valor das inscrições confirmadas">
    <span class="kpi-ico"><?= icone('dinheiro', 24) ?></span>
    <div><small>Arrecadado</small><strong><?= money($tot['arrecadado']) ?></strong><span>inscrições confirmadas</span></div>
  </a>
</div>

<div class="painel-grid">
  <div class="card" style="margin:0">
    <h2>Novas inscrições por dia</h2>
    <p class="muted small" style="margin-top:-6px">Últimos 14 dias (sem as canceladas)</p>
    <div class="barras">
      <?php foreach ($porDia as $d => $n): ?>
        <div class="barra" title="<?= e(data_br($d)) ?>: <?= $n ?> inscrição(ões)">
          <?php if ($n): ?><b><?= $n ?></b><?php endif; ?>
          <i class="<?= $d === date('Y-m-d') ? 'hoje' : '' ?>" style="height:<?= max(2, round($n / $maxDia * 100)) ?>%"></i>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="barras-leg"><?php foreach ($porDia as $d => $n): ?><span><?= date('d/m', strtotime($d)) ?></span><?php endforeach; ?></div>
  </div>

  <div class="card" style="margin:0">
    <h2>Por modalidade</h2>
    <div class="legenda"><span><i></i>Confirmadas</span><span><i class="p2"></i>Aguardando</span></div>
    <?php foreach ($porMod as $m):
        $base = $m['vagas'] !== null ? max(1, (int)$m['vagas']) : max(1, (int)$m['conf'] + (int)$m['pend'], 1); ?>
      <div class="prog">
        <div class="prog-top"><strong><?= e($m['nome']) ?> <span><?= e($m['distancia']) ?></span></strong>
          <span><?= (int)$m['conf'] ?> conf. · <?= (int)$m['pend'] ?> aguard.<?= $m['vagas'] !== null ? ' · ' . (int)$m['vagas'] . ' vagas' : '' ?></span></div>
        <div class="prog-trilho">
          <i style="width:<?= min(100, round($m['conf'] / $base * 100)) ?>%"></i>
          <i class="p2" style="width:<?= min(100, round($m['pend'] / $base * 100)) ?>%"></i>
        </div>
        <div class="small muted" style="margin-top:4px"><?= money($m['valor']) ?> confirmados</div>
      </div>
    <?php endforeach; ?>
    <?php if (!$porMod): ?><div class="vazio">Nenhuma modalidade cadastrada.</div><?php endif; ?>
  </div>
</div>

<div class="painel-grid-3">
  <div class="card" style="margin:0">
    <div class="toolbar" style="margin-bottom:6px"><h2 style="margin:0">Para conferir</h2>
      <?php if ($analise): ?><a class="btn btn-sm" href="<?= e(url('admin/conferencia.php')) ?>">Ver todos</a><?php endif; ?></div>
    <?php if (!$analise): ?>
      <div class="vazio"><?= icone('check', 30) ?>Todos os comprovantes já foram conferidos.</div>
    <?php else: ?>
      <ul class="feed">
        <?php foreach ($analise as $a): ?>
          <li><span class="avatar"><?= e(iniciais($a['nome'])) ?></span>
            <div class="f-txt"><strong><?= e($a['nome']) ?></strong><span><?= e(pedido_codigo((int)$a['id'])) ?> · <?= (int)$a['qtd'] ?> atleta(s) · <?= money($a['valor_final']) ?></span></div>
            <a class="btn btn-sm" href="<?= e(url('admin/conferencia.php#parei')) ?>">Conferir</a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card" style="margin:0">
    <h2>Camisetas</h2>
    <p class="muted small" style="margin-top:-6px">Inscrições confirmadas, por tamanho</p>
    <?php if (!$camisas): ?>
      <div class="vazio"><?= icone('camiseta', 30) ?>Nenhuma inscrição confirmada ainda.</div>
    <?php else: foreach ($camisas as $c): ?>
      <div class="prog" style="margin-bottom:10px">
        <div class="prog-top"><strong>Tamanho <?= e($c['t']) ?></strong><span><?= (int)$c['n'] ?></span></div>
        <div class="prog-trilho"><i class="p2" style="width:<?= round($c['n'] / $maxCamisa * 100) ?>%"></i></div>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="card" style="margin:0">
    <div class="toolbar" style="margin-bottom:6px"><h2 style="margin:0">Últimas confirmações</h2></div>
    <?php if (!$recentes): ?>
      <div class="vazio"><?= icone('inscricoes', 30) ?>Nenhuma ainda.</div>
    <?php else: ?>
      <ul class="feed">
        <?php foreach ($recentes as $r): ?>
          <li><span class="avatar"><?= e(iniciais($r['nome'])) ?></span>
            <div class="f-txt"><strong><a href="<?= e(url('admin/inscricao.php?id=' . $r['id'])) ?>" style="color:inherit;text-decoration:none"><?= e($r['nome']) ?></a></strong>
              <span>Nº <?= e(numero_fmt($r['numero'])) ?> · <?= e($r['modalidade']) ?></span></div>
            <div class="f-val"><?= money($r['valor_final']) ?><small><?= e(datahora_br($r['confirmado_em'])) ?></small></div></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
<?php admin_footer(); ?>
