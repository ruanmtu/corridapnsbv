<?php
require __DIR__ . '/app/bootstrap.php';
$p = require_participante();

// links antigos (?id=inscrição) levam ao pedido
if (get('id') !== '' && get('pedido') === '') {
    $pid = q('SELECT pedido_id FROM inscricoes WHERE id = ? AND participante_id = ?', [(int)get('id'), $p['id']])->fetchColumn();
    redirect($pid ? 'pagamento.php?pedido=' . $pid : 'painel.php');
}

$id = (int)get('pedido', post('pedido'));
$pd = pedido_carregar($id, (int)$p['id']);
if (!$pd) {
    flash('erro', 'Pedido não encontrado.');
    redirect('painel.php');
}
$voltar = 'pagamento.php?pedido=' . $pd['id'];

/* ---------------- Ações ---------------- */
if (is_post()) {
    csrf_check();
    $acao = post('acao');
    try {
        if ($acao === 'aplicar_cupom' && $pd['status'] === 'pendente') {
            [$c, $erro] = cupom_validar_pedido(post('cupom'), $pd);
            if ($erro) throw new RuntimeException($erro);
            pedido_aplicar_cupom($pd, $c);
            flash('ok', 'Cupom ' . $c['codigo'] . ' aplicado: ' . rtrim(rtrim(number_format((float)$c['percentual'], 2, ',', ''), '0'), ',') . '% de desconto.');
        } elseif ($acao === 'remover_cupom' && $pd['status'] === 'pendente') {
            pedido_aplicar_cupom($pd, null);
            flash('info', 'Cupom removido.');
        } elseif ($acao === 'confirmar_gratis' && $pd['status'] === 'pendente' && (float)$pd['valor_final'] <= 0) {
            confirmar_pedido((int)$pd['id'], 'Sistema (valor zerado)');
            flash('ok', 'Inscrições confirmadas!');
        } elseif ($acao === 'enviar_comprovante' && (float)$pd['valor_final'] > 0
                  && (in_array($pd['status'], ['pendente', 'em_analise'], true) || ($pd['status'] === 'confirmado' && $pd['conferencia'] === 'divergente'))) {
            $novo = $pd['status'] === 'confirmado';
            pedido_receber_comprovante($pd, $_FILES['comprovante'] ?? [], 'Comprovante anexado pelo atleta');
            flash('ok', $novo ? 'Novo comprovante enviado! A Gestão da Corrida vai conferir novamente.'
                              : 'Comprovante recebido! Suas inscrições estão confirmadas. A Gestão da Corrida ainda confere o pagamento.');
        }
    } catch (RuntimeException $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect($voltar);
}

$ativos = array_values(array_filter($pd['atletas'], fn($a) => $a['status'] !== 'cancelada'));
$etapa = $pd['status'] === 'confirmado' ? 3 : 2;
$titular = pix_destinatario();

public_header('Pagamento do pedido');
?>
<section class="section">
  <div class="wrap mid">
    <div class="steps no-print">
      <div class="step done">1. Carrinho e atletas</div>
      <div class="step <?= $etapa === 2 ? 'on' : 'done' ?>">2. Pagamento</div>
      <div class="step <?= $etapa === 3 ? 'on' : '' ?>">3. Confirmação</div>
    </div>
    <?= flashes() ?>

<?php if ($pd['status'] === 'confirmado'): ?>
    <div class="card ticket">
      <span class="flor tl" aria-hidden="true"></span><span class="flor br" aria-hidden="true"></span>
      <img class="ticket-logo" src="<?= e(url('assets/img/logo-paroquia.png')) ?>" alt="Paróquia Nossa Senhora da Boa Viagem">
      <p class="obrigado">Obrigado!</p>
      <div class="label">Inscrições confirmadas · pedido <?= e(pedido_codigo((int)$pd['id'])) ?></div>
      <?= ornamento('short') ?>
      <p class="bencao">Que Nossa Senhora da Boa Viagem abençoe e acompanhe cada um dos seus passos.</p>
      <div class="ticket-atletas">
        <?php foreach ($ativos as $a): ?>
          <div class="ta"><span class="ta-num">Nº <?= e(numero_fmt($a['numero'])) ?></span>
            <div><strong><?= e($a['nome']) ?></strong><span><?= e($a['modalidade']) ?><?= $a['distancia'] ? ' · ' . e($a['distancia']) : '' ?> · Camiseta <?= e($a['tamanho_camisa']) ?></span></div></div>
        <?php endforeach; ?>
      </div>
      <div class="ticket-info">
        <span>Evento</span><b><?= e(setting('evento_nome')) ?></b>
        <span>Data</span><b><?= e(data_br(setting('evento_data'))) ?> <?= e(setting('evento_hora')) ?></b>
        <span>Local</span><b><?= e(setting('evento_local')) ?></b>
        <span>Valor pago</span><b><?= money($pd['valor_final']) ?></b>
      </div>
      <p class="small muted">Confirmado em <?= e(datahora_br($pd['confirmado_em'])) ?>. Apresente os números na retirada dos kits.</p>
      <?php if ($pd['conferencia'] === 'divergente'): ?>
        <div class="alert alert-warn no-print" style="text-align:left;position:relative">
          <strong>A organização encontrou um problema no comprovante.</strong>
          <?php if ($pd['conferencia_obs']): ?><br><?= e($pd['conferencia_obs']) ?><?php endif; ?>
          <br>Envie o comprovante correto do Pix de <b><?= money($pd['valor_final']) ?></b> para <?= e($titular) ?>.
          <form method="post" enctype="multipart/form-data" class="mt">
            <?= csrf_field() ?><input type="hidden" name="acao" value="enviar_comprovante"><input type="hidden" name="pedido" value="<?= (int)$pd['id'] ?>">
            <input type="file" name="comprovante" accept="image/*,application/pdf" required>
            <button class="btn btn-sm mt" type="submit">Enviar comprovante correto</button>
          </form>
        </div>
      <?php endif; ?>
      <div class="no-print" style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;position:relative">
        <a class="btn btn-gold" href="<?= e(url('comprovante.php?pedido=' . $pd['id'] . '&baixar=1')) ?>"><?= icone('pdf', 18) ?> Baixar comprovante de inscrição</a>
        <a class="btn btn-light" target="_blank" href="<?= e(url('comprovante.php?pedido=' . $pd['id'])) ?>">Abrir / imprimir</a>
        <a class="btn" href="<?= e(url('painel.php')) ?>">Meus pedidos</a>
      </div>
    </div>

<?php elseif ($pd['status'] === 'cancelado'): ?>
    <div class="card">
      <h2>Pedido cancelado</h2>
      <p class="muted">Este pedido foi cancelado pela organização. Em caso de dúvida, entre em contato.</p>
      <a class="btn" href="<?= e(url('painel.php')) ?>">Voltar</a>
    </div>

<?php else: ?>
    <div class="card card-frame">
      <div class="toolbar" style="margin-bottom:4px"><h2 style="margin:0">Resumo do pedido</h2><span class="muted small">Pedido <?= e(pedido_codigo((int)$pd['id'])) ?></span></div>
      <?= ornamento('left') ?>
      <div class="table-wrap">
        <table class="tbl tbl-cartoes">
          <thead><tr><th>Atleta</th><th>Modalidade</th><th>Nasc. / idade</th><th>Camisa</th><th class="r">Valor</th></tr></thead>
          <tbody>
          <?php foreach ($ativos as $a): ?>
            <tr>
              <td><div class="pessoa"><span class="avatar"><?= e(iniciais($a['nome'])) ?></span><div><strong><?= e($a['nome']) ?></strong><br><span class="small muted"><?= e(cpf_fmt($a['cpf'])) ?></span></div></div></td>
              <td data-rot="Modalidade"><?= e($a['modalidade']) ?><?= $a['distancia'] ? '<br><span class="small muted">' . e($a['distancia']) . '</span>' : '' ?></td>
              <td data-rot="Nascimento"><?= e(data_br($a['data_nascimento'])) ?><br><span class="small muted"><?= (int)$a['idade_ano'] ?> anos em 31/12</span></td>
              <td data-rot="Camiseta"><?= e($a['tamanho_camisa']) ?></td>
              <td class="r" data-rot="Valor"><?php if ((float)$a['desconto'] > 0): ?><s class="small muted"><?= money($a['valor_original']) ?></s><br><?php endif; ?><strong><?= money($a['valor_final']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <table class="summary mt">
        <tr><td>Subtotal (<?= count($ativos) ?> inscrição<?= count($ativos) > 1 ? 'ões' : '' ?>)</td><td><?= money($pd['valor_original']) ?></td></tr>
        <?php if ((float)$pd['desconto'] > 0): ?>
          <tr><td>Desconto (cupom <?= e($pd['cupom_codigo']) ?>)</td><td style="color:var(--ok)">− <?= money($pd['desconto']) ?></td></tr>
        <?php endif; ?>
        <tr class="total"><td>Total a pagar</td><td><?= money($pd['valor_final']) ?></td></tr>
      </table>
    </div>

  <?php if ($pd['status'] === 'em_analise'): ?>
    <div class="card mt">
      <div class="waiting"><span class="dot"></span> Comprovante recebido — aguardando conferência da Gestão da Corrida</div>
      <p class="muted small">Enviado em <?= e(datahora_br($pd['comprovante_enviado_em'])) ?>. Quando o pagamento for conferido, as inscrições serão confirmadas e os números aparecerão em "Meus pedidos".</p>
      <details>
        <summary class="small">Enviar outro comprovante</summary>
        <form method="post" enctype="multipart/form-data" class="mt">
          <?= csrf_field() ?><input type="hidden" name="acao" value="enviar_comprovante"><input type="hidden" name="pedido" value="<?= (int)$pd['id'] ?>">
          <input type="file" name="comprovante" accept="image/*,application/pdf" required>
          <button class="btn btn-sm mt" type="submit">Enviar</button>
        </form>
      </details>
    </div>

  <?php else: /* pendente */ ?>
    <div class="card card-frame mt cupom-linha">
      <div>
        <h3 style="margin:0">Tem um cupom de desconto?</h3>
        <p class="muted small" style="margin:2px 0 0">Opcional. O desconto vale para os atletas das modalidades do cupom.</p>
      </div>
      <?php if ($pd['cupom_codigo']): ?>
        <form method="post" class="cupom-form">
          <?= csrf_field() ?><input type="hidden" name="acao" value="remover_cupom"><input type="hidden" name="pedido" value="<?= (int)$pd['id'] ?>">
          <span class="badge badge-ok">Cupom <?= e($pd['cupom_codigo']) ?> · − <?= money($pd['desconto']) ?></span>
          <button class="btn btn-light btn-sm" type="submit">Remover</button>
        </form>
      <?php else: ?>
        <form method="post" class="cupom-form">
          <?= csrf_field() ?><input type="hidden" name="acao" value="aplicar_cupom"><input type="hidden" name="pedido" value="<?= (int)$pd['id'] ?>">
          <input type="text" name="cupom" placeholder="CÓDIGO" style="text-transform:uppercase" required>
          <button class="btn btn-outline" type="submit">Aplicar</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ((float)$pd['valor_final'] <= 0): ?>
      <div class="card mt center">
        <h2>Pedido sem custo</h2>
        <p class="muted">O cupom cobriu todo o valor. É só confirmar.</p>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="acao" value="confirmar_gratis"><input type="hidden" name="pedido" value="<?= (int)$pd['id'] ?>">
          <button class="btn btn-ok" type="submit">Confirmar inscrições</button>
        </form>
      </div>

    <?php elseif (!pix_configurado()): ?>
      <div class="alert alert-warn mt">O pagamento via Pix ainda não foi configurado. Fale com a organização.</div>

    <?php else: $code = pix_para_pedido($pd); ?>
      <div class="card mt pix-card" id="pix">
        <div class="pix-head"><svg width="34" height="34" viewBox="0 0 48 48" aria-hidden="true"><g fill="#c6ae72"><path d="M24 4l9.5 9.5-4.3 4.3L24 12.6l-5.2 5.2-4.3-4.3z"/><path d="M24 44l-9.5-9.5 4.3-4.3 5.2 5.2 5.2-5.2 4.3 4.3z"/><path d="M4 24l7-7 7 7-7 7z"/><path d="M44 24l-7 7-7-7 7-7z"/></g><path fill="#0a4787" d="M24 18.5l5.5 5.5-5.5 5.5-5.5-5.5z"/></svg><h2>Pagamento via Pix</h2></div>
        <?= ornamento('left') ?>
        <p class="muted" style="margin-top:0">Um único Pix paga todas as inscrições do pedido. Siga os dois passos abaixo.</p>

        <div class="passo-pix">
          <div class="passo-num">1</div>
          <div class="passo-corpo">
            <h3>Faça o Pix de <?= money($pd['valor_final']) ?></h3>
            <div class="pix-box">
              <div class="qr"><?= qr_svg($code) ?><div class="qr-cap">QR Code com o valor exato</div></div>
              <div>
                <div class="pix-copia-principal">
                  <small>Pix Copia e Cola · já com o valor de <?= money($pd['valor_final']) ?></small>
                  <button class="btn btn-gold btn-block btn-lg" type="button" data-copy="pixcode"><?= icone('check', 18) ?> Copiar Pix com o valor</button>
                  <span>No app do banco: <b>Pix › Pix Copia e Cola</b> › cole › o valor e o recebedor já aparecem preenchidos.</span>
                  <div class="copia" id="pixcode"><?= e($code) ?></div>
                </div>
                <div class="pix-valor-detalhe">
                  <?php
                  $porMod = [];
                  foreach ($ativos as $a) {
                      $k = $a['modalidade'];
                      $porMod[$k] = ['n' => ($porMod[$k]['n'] ?? 0) + 1, 'v' => ($porMod[$k]['v'] ?? 0) + (float)$a['valor_original']];
                  }
                  foreach ($porMod as $nome => $x): ?>
                    <div><span><?= $x['n'] ?>× <?= e($nome) ?></span><b><?= money($x['v']) ?></b></div>
                  <?php endforeach; ?>
                  <?php if ((float)$pd['desconto'] > 0): ?><div class="desc"><span>Cupom <?= e($pd['cupom_codigo']) ?></span><b>− <?= money($pd['desconto']) ?></b></div><?php endif; ?>
                  <div class="tot"><span>Valor a pagar</span><b><?= money($pd['valor_final']) ?></b></div>
                </div>
                <details class="mt">
                  <summary class="small">Prefere digitar a chave Pix? (aí o valor de <?= money($pd['valor_final']) ?> precisa ser digitado)</summary>
                <div class="pix-chave mt">
                  <small>Chave Pix (<?= e(chave_tipo_nome(setting('pix_tipo'))) ?>)</small>
                  <div class="pix-chave-linha">
                    <strong id="pixchave"><?= e(pix_chave_exibir()) ?></strong>
                    <button class="btn btn-gold btn-sm" type="button" data-copy="pixchave" data-copy-valor="<?= e(setting('pix_tipo') === 'telefone' ? preg_replace('/^55(?=\d{10,11}$)/', '', digitos(setting('pix_chave'))) : setting('pix_chave')) ?>">Copiar chave</button>
                  </div>
                  <span>Destinatário: <strong><?= e($titular) ?></strong></span>
                </div>
                </details>
              </div>
            </div>
          </div>
        </div>

        <div class="passo-pix">
          <div class="passo-num">2</div>
          <div class="passo-corpo">
            <h3>Envie o comprovante <span class="obrig">obrigatório</span></h3>
            <p class="small muted">Tire um print ou salve o comprovante do app do banco (foto ou PDF, até 5 MB). As inscrições são confirmadas assim que o comprovante é enviado.</p>
            <form method="post" enctype="multipart/form-data" class="comp-form">
              <?= csrf_field() ?><input type="hidden" name="acao" value="enviar_comprovante"><input type="hidden" name="pedido" value="<?= (int)$pd['id'] ?>">
              <label class="drop">
                <input type="file" name="comprovante" accept="image/*,application/pdf" required data-drop>
                <span class="drop-ico"><?= icone('documento', 30) ?></span>
                <span class="drop-txt"><strong>Toque para escolher o comprovante</strong><br><small>JPG, PNG ou PDF</small></span>
              </label>
              <button class="btn btn-ok btn-block btn-lg" type="submit"><?= icone('check', 20) ?> Enviar comprovante e concluir</button>
            </form>
          </div>
        </div>

        <div class="alert alert-info" style="margin:6px 0 0">Ao enviar o comprovante, as inscrições são confirmadas na hora e os números aparecem. A organização confere o pagamento depois.</div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
  </div>
</section>
<?php public_footer(); ?>
