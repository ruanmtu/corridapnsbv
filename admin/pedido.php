<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff();

$id = (int)get('id', post('id'));
$pd = pedido_carregar($id);
if (!$pd) {
    flash('erro', 'Pedido não encontrado.');
    redirect('admin/pedidos.php');
}
$voltar = 'admin/pedido.php?id=' . $id;

if (is_post()) {
    csrf_check();
    $acao = post('acao');
    try {
        if ($acao === 'confirmar' && $pd['status'] !== 'confirmado' && $pd['status'] !== 'cancelado') {
            if (!$pd['comprovante_arquivo'] && (float)$pd['valor_final'] > 0) {
                throw new RuntimeException('Para confirmar, o pedido precisa ter o comprovante do Pix.');
            }
            confirmar_pedido($id, $s['nome']);
            log_acao('confirmar_pedido', pedido_codigo($id));
            flash('ok', 'Pagamento conferido! As inscrições do pedido foram confirmadas e numeradas.');
        } elseif ($acao === 'anexar_comprovante' && $pd['status'] !== 'cancelado') {
            pedido_receber_comprovante($pd, $_FILES['comprovante'] ?? [], $s['nome']);
            log_acao('anexar_comprovante_pedido', pedido_codigo($id));
            flash('ok', 'Comprovante anexado e inscrições confirmadas. O pedido está na lista de conferência.');
        } elseif (in_array($acao, ['conferido', 'divergente', 'desmarcar'], true) && $pd['status'] === 'confirmado') {
            conferencia_set($id, $acao === 'desmarcar' ? null : ($acao === 'conferido' ? 'ok' : 'divergente'), $s['nome'], post('obs'));
            log_acao('conferencia_' . $acao, pedido_codigo($id));
            flash('ok', ['conferido' => 'Pedido marcado como conferido.', 'divergente' => 'Divergência registrada. O atleta verá o aviso e poderá enviar outro comprovante.', 'desmarcar' => 'Conferência desmarcada.'][$acao]);
        } elseif ($acao === 'reabrir' && $pd['status'] !== 'pendente') {
            pedido_status_set($id, 'pendente');
            conferencia_set($id, null, '');
            log_acao('reabrir_pedido', pedido_codigo($id));
            flash('info', 'Pedido voltou para "aguardando pagamento". O atleta pode enviar um novo comprovante.');
        } elseif ($acao === 'cancelar' && $pd['status'] !== 'cancelado') {
            pedido_status_set($id, 'cancelado');
            log_acao('cancelar_pedido', pedido_codigo($id));
            flash('info', 'Pedido cancelado. As vagas foram liberadas.');
        } elseif ($acao === 'reenviar_email') {
            [$ok, $msg] = email_reenviar_confirmacao($id);
            flash($ok ? 'ok' : 'erro', $msg);
        } elseif ($acao === 'observacao') {
            q('UPDATE pedidos SET observacao_admin = ? WHERE id = ?', [post('observacao_admin'), $id]);
            flash('ok', 'Observação salva.');
        }
    } catch (RuntimeException $ex) {
        flash('erro', $ex->getMessage());
    }
    redirect($voltar);
}

$ext = $pd['comprovante_arquivo'] ? strtolower(pathinfo($pd['comprovante_arquivo'], PATHINFO_EXTENSION)) : '';
$ativos = array_values(array_filter($pd['atletas'], fn($a) => $a['status'] !== 'cancelada'));

admin_header('Pedido ' . pedido_codigo($id), 'Conta: ' . $pd['conta_nome'] . ' · criado em ' . datahora_br($pd['criado_em']));
?>
<p><a href="<?= e(url($pd['comprovante_arquivo'] && $pd['status'] === 'confirmado' ? 'admin/conferencia.php#p' . $id : 'admin/pedidos.php')) ?>">← Voltar <?= $pd['comprovante_arquivo'] && $pd['status'] === 'confirmado' ? 'para a conferência' : 'para os pedidos' ?></a></p>

<div class="pedido-grid">
  <div>
    <div class="card" style="margin:0">
      <div class="toolbar" style="margin-bottom:6px"><h2 style="margin:0">Atletas do pedido</h2><?= pedido_status_label($pd['status']) ?>
        <?php if ($pd['status'] === 'confirmado'): ?>
          <span class="pedido-acoes">
            <a class="btn btn-gold btn-sm" target="_blank" href="<?= e(url('comprovante.php?pedido=' . $id)) ?>"><?= icone('pdf', 16) ?> Comprovante de inscrição (PDF)</a>
            <form method="post" data-confirm-submit="Reenviar o e-mail de confirmação para <?= e($pd['conta_email']) ?>?"><?= csrf_field() ?><input type="hidden" name="acao" value="reenviar_email">
              <button class="btn btn-ok btn-sm" type="submit"><?= icone('email', 16) ?> Reenviar e-mail</button></form>
          </span>
        <?php endif; ?></div>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Nº</th><th>Atleta</th><th>Modalidade</th><th>Nasc. / idade</th><th>Camisa</th><th class="r">Valor</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($pd['atletas'] as $a): ?>
            <tr style="<?= $a['status'] === 'cancelada' ? 'opacity:.5' : '' ?>">
              <td><strong><?= e(numero_fmt($a['numero'])) ?></strong></td>
              <td><strong><?= e($a['nome']) ?></strong><br><span class="small muted"><?= e(cpf_fmt($a['cpf'])) ?></span>
                <?php $ex = extras_texto($a, ' · '); if ($ex): ?><br><span class="small muted"><?= e($ex) ?></span><?php endif; ?></td>
              <td><?= e($a['modalidade']) ?><br><span class="small muted"><?= e($a['distancia']) ?></span></td>
              <td><?= e(data_br($a['data_nascimento'])) ?><br><span class="small muted"><?= (int)$a['idade_ano'] ?> anos</span></td>
              <td><?= e($a['tamanho_camisa']) ?></td>
              <td class="r"><?= money($a['valor_final']) ?></td>
              <td><a class="btn btn-light btn-sm" href="<?= e(url('admin/inscricao.php?id=' . $a['id'])) ?>">Editar</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <table class="summary mt">
        <tr><td>Subtotal (<?= count($ativos) ?> atleta<?= count($ativos) > 1 ? 's' : '' ?>)</td><td><?= money($pd['valor_original']) ?></td></tr>
        <?php if ((float)$pd['desconto'] > 0): ?><tr><td>Cupom <?= e($pd['cupom_codigo']) ?></td><td style="color:var(--ok)">− <?= money($pd['desconto']) ?></td></tr><?php endif; ?>
        <tr class="total"><td>Valor que deve ter sido pago</td><td><?= money($pd['valor_final']) ?></td></tr>
      </table>
    </div>

    <div class="card mt">
      <h2>Conta que fez o pedido</h2>
      <dl class="kv">
        <dt>Nome</dt><dd><?= e($pd['conta_nome']) ?></dd>
        <dt>E-mail</dt><dd><?= e($pd['conta_email']) ?></dd>
        <dt>Telefone</dt><dd><?= e(fone_fmt($pd['conta_tel'])) ?>
          <?php $z = digitos((string)$pd['conta_tel']); if ($z): ?> · <a href="https://wa.me/55<?= e($z) ?>" target="_blank" rel="noopener">Chamar no WhatsApp</a><?php endif; ?></dd>
        <?php if ($pd['confirmado_em']): ?><dt>Confirmado</dt><dd><?= e(datahora_br($pd['confirmado_em'])) ?> por <?= e($pd['confirmado_por']) ?></dd><?php endif; ?>
      </dl>
    </div>

    <div class="card">
      <h2>Observação interna</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="acao" value="observacao">
        <textarea name="observacao_admin" placeholder="Ex.: valor conferido no extrato de 14/11"><?= e($pd['observacao_admin']) ?></textarea>
        <button class="btn btn-light btn-sm mt" type="submit">Salvar observação</button>
      </form>
    </div>
  </div>

  <div>
    <div class="card conferencia" style="margin:0">
      <h2>Comprovante e conferência</h2>
      <?php if (!$pd['comprovante_arquivo']): ?>
        <div class="alert alert-warn"><?= (float)$pd['valor_final'] > 0 ? 'O atleta ainda não enviou o comprovante. A confirmação só é liberada com ele.' : 'Pedido sem custo (cupom de 100%).' ?></div>
      <?php else: $src = url('admin/arquivo.php?pedido=' . $id); ?>
        <?php if ($ext === 'pdf'): ?>
          <iframe class="comp-pdf" src="<?= e($src) ?>" title="Comprovante"></iframe>
          <p><a class="btn btn-outline btn-sm" href="<?= e($src) ?>" target="_blank">Abrir PDF em nova aba</a></p>
        <?php else: ?>
          <a href="<?= e($src) ?>" target="_blank"><img class="comp-preview" src="<?= e($src) ?>" alt="Comprovante"></a>
        <?php endif; ?>
        <p class="small muted">Enviado em <?= e(datahora_br($pd['comprovante_enviado_em'])) ?>.</p>
      <?php endif; ?>

      <?php if ($pd['status'] === 'confirmado' && $pd['comprovante_arquivo']): ?>
        <?= conferencia_bloco($pd, $voltar) ?>
      <?php endif; ?>
      <?php if ($pd['status'] !== 'confirmado' && $pd['status'] !== 'cancelado'): ?>
        <?php if ((float)$pd['valor_final'] <= 0): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="acao" value="confirmar">
            <button class="btn btn-ok btn-block" type="submit"><?= icone('check', 20) ?> Confirmar inscrições</button></form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($pd['status'] !== 'cancelado'): ?>
        <details class="mt">
          <summary class="small"><?= $pd['comprovante_arquivo'] ? 'Substituir comprovante' : 'Recebeu o comprovante por outro meio (ex.: WhatsApp)? Anexe aqui — as inscrições são confirmadas' ?></summary>
          <form method="post" enctype="multipart/form-data" class="mt">
            <?= csrf_field() ?><input type="hidden" name="acao" value="anexar_comprovante">
            <input type="file" name="comprovante" accept="image/*,application/pdf" required>
            <button class="btn btn-sm mt" type="submit">Anexar comprovante</button>
          </form>
        </details>
      <?php endif; ?>

      <div class="actions mt">
        <?php if ($pd['status'] === 'em_analise' || $pd['status'] === 'confirmado' || $pd['status'] === 'cancelado'): ?>
          <form method="post" data-confirm-submit="Voltar o pedido para 'aguardando pagamento'?<?= $pd['status'] === 'confirmado' ? ' Os números de inscrição serão liberados.' : '' ?>">
            <?= csrf_field() ?><input type="hidden" name="acao" value="reabrir">
            <button class="btn btn-light btn-sm" type="submit">Voltar para pendente</button>
          </form>
        <?php endif; ?>
        <?php if ($pd['status'] !== 'cancelado'): ?>
          <form method="post" data-confirm-submit="Cancelar este pedido e todas as inscrições dele?">
            <?= csrf_field() ?><input type="hidden" name="acao" value="cancelar">
            <button class="btn btn-light btn-sm" type="submit" style="color:var(--danger)">Cancelar pedido</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php admin_footer(); ?>
