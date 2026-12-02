<?php
require __DIR__ . '/app/bootstrap.php';

$modalidades = q('SELECT * FROM modalidades WHERE ativo = 1 ORDER BY ordem, id')->fetchAll();
$p = participante();
$abertas = inscricoes_abertas();
$dataEvento = setting('evento_data');

public_header();
?>
<section class="hero">
  <div class="wrap hero-in">
    <div>
      <div class="hero-date"><?= e(setting('festa_periodo') ?: (string)ano_evento()) ?></div>
      <?= ornamento('left') ?>
      <p class="hero-kicker">Corrida da Festa de</p>
      <h1 class="hero-title">Nossa Senhora da <span class="script">Boa Viagem</span></h1>
      <p class="hero-sub"><?= e(setting('evento_nome')) ?></p>
      <p class="lead"><?= e(setting('evento_subtitulo')) ?></p>

      <div class="hero-cta">
        <?php if (!$abertas): ?>
          <span class="btn btn-light"><?= e(inscricoes_situacao()) ?></span>
        <?php elseif ($p): ?>
          <a class="btn" href="<?= e(url('painel.php')) ?>">Fazer minha inscrição</a>
        <?php else: ?>
          <a class="btn" href="<?= e(url('cadastro.php')) ?>">Criar conta e me inscrever</a>
          <a class="btn btn-ghost" href="<?= e(url('login.php')) ?>">Já tenho conta</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="hero-art">
      <img src="<?= e(url('assets/img/nossa-senhora.jpg')) ?>" alt="Imagem de Nossa Senhora da Boa Viagem diante da Igreja Matriz">
    </div>
  </div>
</section>

<?= infobar_corrida() ?>

<section class="section" id="modalidades">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">Inscrições</div>
      <h2>Escolha sua modalidade</h2>
      <?= ornamento('short') ?>
      <p><?= e(setting('evento_descricao')) ?></p>
    </div>
    <div class="mods">
      <?php foreach ($modalidades as $k => $m):
          $acao = modalidade_encerrada($m) ? ['texto' => 'Inscrições encerradas']
                : (!$abertas ? ['texto' => str_replace('Inscrições a', 'A', inscricoes_situacao())] : ['href' => url($p ? 'inscricao.php?m=' . $m['id'] : 'cadastro.php')]);
          echo card_modalidade($m, $k, $acao);
      endforeach; ?>
      <?php if (!$modalidades): ?>
        <div class="card"><p class="muted">As modalidades serão divulgadas em breve.</p></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="wrap">
    <div class="card card-frame festa">
      <img src="<?= e(url('assets/img/cartaz-corrida.jpg')) ?>" alt="Cartaz da 1ª Corrida da Paróquia Nossa Senhora da Boa Viagem">
      <div>
        <div class="section-head" style="text-align:left;margin-bottom:8px">
          <div class="kicker">Paróquia Nossa Senhora da Boa Viagem</div>
          <h2>Corra e caminhe com a nossa Padroeira</h2>
        </div>
        <?= ornamento('left') ?>
        <p class="muted">A corrida faz parte da programação da festa. Venha com sua família e sua comunidade — a renda é revertida para a Festa de Nossa Senhora da Boa Viagem.</p>
        <div class="passos">
          <div class="passo"><b>1</b><div><strong>Crie sua conta</strong><p>Uma conta pode inscrever a família toda.</p></div></div>
          <div class="passo"><b>2</b><div><strong>Escolha a modalidade</strong><p>Preencha os dados e o tamanho da camiseta.</p></div></div>
          <div class="passo"><b>3</b><div><strong>Pague via Pix</strong><p>Use seu cupom de desconto, se tiver.</p></div></div>
          <div class="passo"><b>4</b><div><strong>Inscrição confirmada</strong><p>Seu número aparece na área do participante.</p></div></div>
        </div>
      </div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
