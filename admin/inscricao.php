<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff();

$id = (int)get('id', post('id'));
$carregar = fn() => q('SELECT i.*, m.nome AS modalidade, m.distancia, m.tamanhos, p.nome AS conta_nome, p.email AS conta_email, p.telefone AS conta_tel
                       FROM inscricoes i JOIN modalidades m ON m.id = i.modalidade_id
                       JOIN participantes p ON p.id = i.participante_id WHERE i.id = ?', [$id])->fetch();
$i = $carregar();
if (!$i) {
    flash('erro', 'Inscrição não encontrada.');
    redirect('admin/inscricoes.php');
}
$voltar = 'admin/inscricao.php?id=' . $id;

if (is_post()) {
    csrf_check();
    $acao = post('acao');

    if ($i['pedido_id'] && in_array($acao, ['confirmar', 'anexar_comprovante', 'reabrir'], true)) {
        flash('info', 'O pagamento deste atleta é conferido no pedido.');
        redirect('admin/pedido.php?id=' . $i['pedido_id']);
    }
    if ($acao === 'confirmar' && $i['status'] !== 'confirmada') {
        // o comprovante é obrigatório para confirmar inscrições pagas
        if (!$i['comprovante_arquivo'] && (float)$i['valor_final'] > 0) {
            flash('erro', 'Para confirmar, a inscrição precisa ter o comprovante do Pix. Peça ao atleta para enviar pelo site ou anexe aqui embaixo.');
        } else {
            confirmar_inscricao($id, $s['nome'], (float)$i['valor_final'] > 0 ? 'pix_manual' : 'cupom');
            log_acao('confirmar_inscricao', '#' . $id . ' ' . $i['nome']);
            flash('ok', 'Pagamento conferido e inscrição confirmada.');
        }
    } elseif ($acao === 'anexar_comprovante' && $i['status'] !== 'confirmada') {
        try {
            $arq = upload_comprovante($_FILES['comprovante'] ?? [], $id);
            if ($i['comprovante_arquivo']) apagar_arquivo('uploads', $i['comprovante_arquivo']);
            q("UPDATE inscricoes SET comprovante_arquivo = ?, comprovante_enviado_em = ?, metodo_pagamento = 'pix_manual',
                 status = CASE WHEN status = 'pendente' THEN 'em_analise' ELSE status END WHERE id = ?", [$arq, agora(), $id]);
            log_acao('anexar_comprovante', '#' . $id);
            flash('ok', 'Comprovante anexado. Agora é só conferir e confirmar o pagamento.');
        } catch (RuntimeException $ex) {
            flash('erro', $ex->getMessage());
        }
    } elseif ($acao === 'cancelar' && $i['status'] !== 'cancelada') {
        q("UPDATE inscricoes SET status = 'cancelada' WHERE id = ?", [$id]);
        if ($i['pedido_id']) {
            $pd = pedido_carregar((int)$i['pedido_id']);
            $cup = $pd['cupom_id'] ? q('SELECT * FROM cupons WHERE id = ?', [$pd['cupom_id']])->fetch() : null;
            pedido_aplicar_cupom($pd, $cup ?: null);
            if (!array_filter($pd['atletas'], fn($a) => $a['status'] !== 'cancelada')) pedido_status_set((int)$pd['id'], 'cancelado');
        }
        log_acao('cancelar_inscricao', '#' . $id . ' ' . $i['nome']);
        flash('info', 'Inscrição cancelada.');
    } elseif ($acao === 'reabrir' && in_array($i['status'], ['cancelada', 'em_analise', 'confirmada'], true)) {
        q("UPDATE inscricoes SET status = 'pendente', numero = NULL, confirmado_em = NULL, confirmado_por = NULL WHERE id = ?", [$id]);
        log_acao('reabrir_inscricao', '#' . $id . ' ' . $i['nome']);
        flash('info', 'Inscrição voltou para "aguardando pagamento".');
    } elseif ($acao === 'reenviar_email' && $i['pedido_id']) {
        [$ok, $msg] = email_reenviar_confirmacao((int)$i['pedido_id']);
        flash($ok ? 'ok' : 'erro', $msg);
        $volta = (string)post('voltar');
        if (str_starts_with($volta, 'admin/inscricoes.php')) redirect($volta);
    } elseif ($acao === 'observacao') {
        q('UPDATE inscricoes SET observacao_admin = ? WHERE id = ?', [post('observacao_admin'), $id]);
        flash('ok', 'Observação salva.');
    } elseif ($acao === 'editar') {
        $cpf = digitos(post('cpf'));
        $nasc = post('data_nascimento');
        $nome = preg_replace('/\s+/', ' ', trim(post('nome')));
        if (!cpf_valido($cpf) || !DateTime::createFromFormat('Y-m-d', $nasc) || mb_strlen($nome) < 3) {
            flash('erro', 'Confira nome, CPF e data de nascimento.');
        } else {
            // campos extras da modalidade (ex.: nome e CPF do responsável na Corrida Kids)
            $extras = json_decode((string)$i['dados_extras'], true) ?: [];
            $novos = $_POST['extra'] ?? [];
            foreach ($extras as $k => &$x) {
                if (is_array($x) && isset($novos[$k])) $x['valor'] = mb_substr(trim((string)$novos[$k]), 0, 255);
            }
            unset($x);
            $antes = $i['nome'];
            q('UPDATE inscricoes SET nome = ?, cpf = ?, data_nascimento = ?, idade_ano = ?, tamanho_camisa = ?, telefone = ?, email = ?, dados_extras = ? WHERE id = ?', [
                $nome, $cpf, $nasc, idade_ate_31dez($nasc), post('tamanho_camisa'), digitos(post('telefone')), strtolower(trim(post('email'))),
                json_encode($extras, JSON_UNESCAPED_UNICODE), $id,
            ]);
            log_acao('editar_inscricao', '#' . $id . ($antes !== $nome ? ' ' . $antes . ' → ' . $nome : ''));
            $msg = 'Ficha atualizada. O painel do cliente e o comprovante de inscrição já mostram os dados novos.';
            if ($i['status'] === 'confirmada' && $i['pedido_id'] && post('reenviar') === '1') {
                if (!email_ativo()) {
                    $msg .= ' O e-mail não foi enviado porque o envio automático está desligado (Administração › E-mail de envio).';
                } elseif (email_inscricao_atualizada((int)$i['pedido_id'], $id)) {
                    $msg .= ' O novo comprovante foi enviado para ' . $i['conta_email'] . '.';
                } else {
                    $msg .= ' Atenção: o envio do e-mail para ' . $i['conta_email'] . ' falhou (veja os últimos envios em E-mail de envio).';
                }
            }
            flash('ok', $msg);
        }
    } elseif ($acao === 'excluir' && is_admin() && $i['status'] === 'cancelada') {
        if ($i['comprovante_arquivo']) @unlink(dirname(__DIR__) . '/uploads/' . basename($i['comprovante_arquivo']));
        q('DELETE FROM inscricoes WHERE id = ?', [$id]);
        log_acao('excluir_inscricao', '#' . $id . ' ' . $i['nome']);
        flash('info', 'Inscrição excluída.');
        redirect('admin/inscricoes.php');
    }
    redirect($voltar);
}

$extras = json_decode((string)$i['dados_extras'], true) ?: [];
$ext = $i['comprovante_arquivo'] ? strtolower(pathinfo($i['comprovante_arquivo'], PATHINFO_EXTENSION)) : '';

admin_header('Inscrição #' . $id);
?>
<p><a href="<?= e(url('admin/inscricoes.php')) ?>">← Voltar para a lista</a></p>

<div class="grid grid-2">
  <div class="card" style="margin:0">
    <div class="toolbar">
      <h2 style="margin:0"><?= e($i['nome']) ?></h2>
      <?= status_label($i['status']) ?>
      <a class="btn btn-light btn-sm" style="margin-left:auto" href="#editar"><?= icone('documento', 16) ?> Editar ficha</a>
    </div>
    <dl class="kv">
      <dt>Nº da inscrição</dt><dd><strong style="font-size:1.3rem"><?= e(numero_fmt($i['numero'])) ?></strong></dd>
      <dt>Modalidade</dt><dd><?= e($i['modalidade']) ?> <?= e($i['distancia']) ?></dd>
      <dt>CPF</dt><dd><?= e(cpf_fmt($i['cpf'])) ?></dd>
      <dt>Nascimento</dt><dd><?= e(data_br($i['data_nascimento'])) ?></dd>
      <dt>Idade até 31/12</dt><dd><?= (int)$i['idade_ano'] ?> anos</dd>
      <dt>Camiseta</dt><dd><?= e($i['tamanho_camisa']) ?></dd>
      <dt>Telefone</dt><dd><?= e(fone_fmt($i['telefone'])) ?>
        <?php $z = digitos($i['telefone']); if ($z): ?> · <a href="https://wa.me/55<?= e($z) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></dd>
      <dt>E-mail</dt><dd><?= e($i['email']) ?></dd>
      <?php foreach ($extras as $x): ?>
        <dt><?= e($x['label'] ?? '') ?></dt><dd><?= e($x['valor'] ?? '') ?: '<span class="muted">—</span>' ?></dd>
      <?php endforeach; ?>
      <dt>Conta que inscreveu</dt><dd><?= e($i['conta_nome']) ?> · <?= e($i['conta_email']) ?> · <?= e(fone_fmt($i['conta_tel'])) ?></dd>
      <dt>Inscrito em</dt><dd><?= e(datahora_br($i['criado_em'])) ?></dd>
    </dl>
  </div>

  <div>
    <div class="card" style="margin:0">
      <h2>Pagamento</h2>
      <dl class="kv">
        <dt>Valor da modalidade</dt><dd><?= money($i['valor_original']) ?></dd>
        <dt>Cupom</dt><dd><?= $i['cupom_codigo'] ? e($i['cupom_codigo']) . ' (− ' . money($i['desconto']) . ')' : '—' ?></dd>
        <dt>Valor a pagar</dt><dd><strong><?= money($i['valor_final']) ?></strong></dd>
        <dt>Forma</dt><dd><?= e(gateway_nome($i['metodo_pagamento'])) ?></dd>
        <dt>Comprovante enviado</dt><dd><?= $i['comprovante_enviado_em'] ? e(datahora_br($i['comprovante_enviado_em'])) : '—' ?></dd>
        <?php if ($i['confirmado_em']): ?>
          <dt>Confirmada em</dt><dd><?= e(datahora_br($i['confirmado_em'])) ?> por <?= e($i['confirmado_por']) ?></dd>
        <?php endif; ?>
      </dl>

      <?php if ($i['pedido_id']): ?>
        <div class="alert alert-info mt" style="margin-bottom:10px">Este atleta faz parte do pedido <strong><?= e(pedido_codigo((int)$i['pedido_id'])) ?></strong>. O pagamento e o comprovante são conferidos no pedido.</div>
      <?php endif; ?>
      <div class="actions mt">
        <?php if ($i['pedido_id']): ?>
          <a class="btn" href="<?= e(url('admin/pedido.php?id=' . $i['pedido_id'])) ?>"><?= icone('documento', 18) ?> Abrir pedido e comprovante</a>
          <?php if ($i['status'] === 'confirmada' && $i['numero']): ?>
            <a class="btn btn-gold" target="_blank" href="<?= e(url('comprovante.php?pedido=' . $i['pedido_id'] . '&inscricao=' . $i['id'])) ?>"><?= icone('pdf', 18) ?> Comprovante de inscrição</a>
            <form method="post" data-confirm-submit="Reenviar o e-mail de confirmação para <?= e($i['conta_email']) ?>?">
              <?= csrf_field() ?><input type="hidden" name="acao" value="reenviar_email">
              <button class="btn btn-ok" type="submit"><?= icone('email', 18) ?> Reenviar e-mail de confirmação</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($i['status'] !== 'cancelada'): ?>
          <form method="post" data-confirm-submit="Cancelar só este atleta? O valor do pedido será recalculado.">
            <?= csrf_field() ?><input type="hidden" name="acao" value="cancelar">
            <button class="btn btn-light" type="submit" style="color:var(--danger)">Cancelar este atleta</button>
          </form>
        <?php elseif (is_admin()): ?>
          <form method="post" data-confirm-submit="Excluir definitivamente esta inscrição? Não é possível desfazer.">
            <?= csrf_field() ?><input type="hidden" name="acao" value="excluir">
            <button class="btn btn-danger" type="submit">Excluir definitivamente</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>Observação interna</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="acao" value="observacao">
        <textarea name="observacao_admin" placeholder="Ex.: pago em dinheiro na secretaria"><?= e($i['observacao_admin']) ?></textarea>
        <button class="btn btn-light btn-sm mt" type="submit">Salvar observação</button>
      </form>
    </div>
  </div>
</div>

<div class="card mt ficha-editar" id="editar">
  <div class="secao-cab"><span class="kpi-ico"><?= icone('documento', 22) ?></span>
    <div><h2>Editar ficha de inscrição</h2><p>Corrija os dados do atleta. O número de inscrição continua o mesmo<?= $i['status'] === 'confirmada' ? '; o comprovante e o painel do cliente são atualizados na hora' : '' ?>.</p></div></div>
  <form method="post" class="mt">
    <?= csrf_field() ?><input type="hidden" name="acao" value="editar">
    <div class="form-row">
      <div class="field"><label>Nome do atleta</label><input type="text" name="nome" value="<?= e($i['nome']) ?>" required minlength="3"></div>
      <div class="field"><label>CPF do atleta</label><input type="text" name="cpf" data-mask="cpf" value="<?= e(cpf_fmt($i['cpf'])) ?>" required></div>
      <div class="field"><label>Data de nascimento</label><input type="date" name="data_nascimento" value="<?= e($i['data_nascimento']) ?>" required></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Camiseta</label>
        <select name="tamanho_camisa">
          <?php foreach (array_unique(array_merge(tamanhos_lista($i['tamanhos']), [$i['tamanho_camisa']])) as $t): ?>
            <option <?= $t === $i['tamanho_camisa'] ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label>Telefone</label><input type="tel" name="telefone" data-mask="fone" value="<?= e($i['telefone']) ?>"></div>
      <div class="field"><label>E-mail</label><input type="email" name="email" value="<?= e($i['email']) ?>"></div>
    </div>
    <?php if ($extras): ?>
      <div class="form-row">
        <?php foreach ($extras as $k => $x): if (!is_array($x)) continue; ?>
          <div class="field"><label><?= e($x['label'] ?? 'Campo') ?></label><input type="text" name="extra[<?= (int)$k ?>]" value="<?= e($x['valor'] ?? '') ?>"<?= stripos((string)($x['label'] ?? ''), 'cpf') !== false ? ' data-mask="cpf"' : (stripos((string)($x['label'] ?? ''), 'telefone') !== false ? ' data-mask="fone"' : '') ?>></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($i['status'] === 'confirmada' && $i['pedido_id']): ?>
      <label class="switch-linha mt"><input type="checkbox" name="reenviar" value="1" checked>
        <span>Enviar o comprovante de inscrição atualizado para <?= e($i['conta_email']) ?></span></label>
      <?php if (!email_ativo()): ?><div class="help">O envio automático de e-mail está desligado; a ficha será salva sem enviar.</div><?php endif; ?>
    <?php endif; ?>
    <button class="btn mt" type="submit"><?= icone('check', 18) ?> Salvar ficha<?= $i['status'] === 'confirmada' ? ' e atualizar comprovante' : '' ?></button>
  </form>
</div>
<?php admin_footer(); ?>
