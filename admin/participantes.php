<?php
/* Usuários cadastrados no site (contas dos atletas): alterar senha e excluir. */
require dirname(__DIR__) . '/app/bootstrap.php';
require_staff();

$busca = get('busca', post('busca'));
if (is_post()) {
    csrf_check();
    $id = (int)post('id');
    $conta = $id ? q('SELECT * FROM participantes WHERE id = ?', [$id])->fetch() : null;
    if (!$conta) {
        flash('erro', 'Usuário não encontrado.');
    } elseif (post('acao') === 'senha') {
        $senha = (string)($_POST['senha'] ?? '');
        if (strlen($senha) < 6) {
            flash('erro', 'A nova senha deve ter pelo menos 6 caracteres.');
        } else {
            q('UPDATE participantes SET senha_hash = ?, reset_hash = NULL, reset_expira = NULL WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $id]);
            log_acao('redefinir_senha_participante', $conta['email']);
            flash('ok', 'Senha de ' . $conta['nome'] . ' alterada. Informe a nova senha ao usuário.');
        }
    } elseif (post('acao') === 'excluir') {
        if (strtolower(trim(post('confirmar'))) !== 'excluir') {
            flash('erro', 'Para excluir, digite EXCLUIR no campo de confirmação.');
        } else {
            // Remove os comprovantes guardados e tudo o que pertence à conta.
            foreach (q('SELECT comprovante_arquivo FROM pedidos WHERE participante_id = ? AND comprovante_arquivo IS NOT NULL', [$id])->fetchAll() as $r) {
                apagar_arquivo('uploads', $r['comprovante_arquivo']);
            }
            db()->beginTransaction();
            q('DELETE FROM inscricoes WHERE participante_id = ?', [$id]);
            q('DELETE FROM pedidos WHERE participante_id = ?', [$id]);
            q('DELETE FROM participantes WHERE id = ?', [$id]);
            db()->commit();
            log_acao('excluir_participante', $conta['nome'] . ' <' . $conta['email'] . '>');
            flash('ok', 'Usuário ' . $conta['nome'] . ' excluído, junto com os pedidos e inscrições dele.');
        }
    }
    redirect('admin/participantes.php' . ($busca !== '' ? '?busca=' . urlencode($busca) : ''));
}

$sql = "SELECT p.*,
          (SELECT COUNT(*) FROM inscricoes i WHERE i.participante_id = p.id AND i.status = 'confirmada') AS confirmadas,
          (SELECT COUNT(*) FROM inscricoes i WHERE i.participante_id = p.id AND i.status <> 'cancelada') AS inscricoes,
          (SELECT COUNT(*) FROM pedidos x WHERE x.participante_id = p.id) AS pedidos
        FROM participantes p";
$par = [];
if ($busca !== '') {
    $sql .= ' WHERE p.nome LIKE ? OR p.email LIKE ? OR p.telefone LIKE ?';
    $par = ['%' . $busca . '%', '%' . $busca . '%', '%' . (digitos($busca) ?: 'x') . '%'];
}
$sql .= ' ORDER BY p.id DESC LIMIT 300';
$lista = q($sql, $par)->fetchAll();
$total = (int)q('SELECT COUNT(*) FROM participantes')->fetchColumn();
$comInsc = (int)q("SELECT COUNT(DISTINCT participante_id) FROM inscricoes WHERE status = 'confirmada'")->fetchColumn();

admin_header('Usuários');
?>
<div class="kpis kpis-3">
  <div class="kpi"><span class="kpi-ico"><?= icone('contas', 24) ?></span><div><small>Usuários cadastrados</small><strong><?= $total ?></strong><span>contas criadas no site</span></div></div>
  <div class="kpi kpi-ok"><span class="kpi-ico"><?= icone('check', 24) ?></span><div><small>Com inscrição confirmada</small><strong><?= $comInsc ?></strong><span>usuários com atleta inscrito</span></div></div>
  <div class="kpi kpi-warn"><span class="kpi-ico"><?= icone('relogio', 24) ?></span><div><small>Sem inscrição confirmada</small><strong><?= $total - $comInsc ?></strong><span>criaram conta e não concluíram</span></div></div>
</div>

<form class="toolbar mt" method="get">
  <input type="search" name="busca" value="<?= e($busca) ?>" placeholder="Buscar por nome, e-mail ou telefone" style="max-width:380px">
  <button class="btn btn-light btn-sm" type="submit">Buscar</button>
  <?php if ($busca !== ''): ?><a class="small" href="<?= e(url('admin/participantes.php')) ?>">limpar</a><?php endif; ?>
  <span class="small muted" style="margin-left:auto">Contas que os atletas criam no site para se inscrever</span>
</form>

<?php if (!$lista): ?>
  <div class="card vazio"><?= icone('contas', 34) ?>Nenhum usuário encontrado.</div>
<?php endif; ?>

<div class="usu-lista">
<?php foreach ($lista as $l): $id = (int)$l['id']; ?>
  <article class="usu-item">
    <span class="avatar"><?= e(iniciais($l['nome'])) ?></span>
    <div class="usu-info">
      <strong><?= e($l['nome']) ?></strong>
      <span><?= e($l['email']) ?><?= $l['telefone'] ? ' · ' . e(fone_fmt($l['telefone'])) : '' ?></span>
      <span class="small muted">Conta criada em <?= e(datahora_br($l['criado_em'])) ?></span>
    </div>
    <div class="usu-nums">
      <a href="<?= e(url('admin/inscricoes.php?busca=' . urlencode($l['email']))) ?>"><b><?= (int)$l['inscricoes'] ?></b> inscrição(ões)</a>
      <?php if ((int)$l['confirmadas']): ?><span class="badge badge-ok"><?= (int)$l['confirmadas'] ?> confirmada(s)</span><?php else: ?><span class="badge">sem confirmação</span><?php endif; ?>
    </div>
    <div class="usu-acoes">
      <details class="usu-pop">
        <summary class="btn btn-light btn-sm"><?= icone('cadeado', 16) ?> Alterar senha</summary>
        <form method="post" class="usu-pop-corpo">
          <?= csrf_field() ?><input type="hidden" name="acao" value="senha"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="busca" value="<?= e($busca) ?>">
          <label class="small"><b>Nova senha para <?= e($l['nome']) ?></b></label>
          <input type="text" name="senha" minlength="6" required placeholder="Mínimo de 6 caracteres" autocomplete="off">
          <button class="btn btn-sm" type="submit">Salvar senha</button>
        </form>
      </details>
      <details class="usu-pop">
        <summary class="btn btn-light btn-sm usu-excluir"><?= icone('lixo', 16) ?> Excluir</summary>
        <form method="post" class="usu-pop-corpo">
          <?= csrf_field() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="busca" value="<?= e($busca) ?>">
          <p class="small" style="margin:0">Excluir a conta de <b><?= e($l['nome']) ?></b>?
            <?php if ((int)$l['pedidos']): ?><br><span style="color:var(--danger)">Também serão apagados <?= (int)$l['pedidos'] ?> pedido(s) e <?= (int)$l['inscricoes'] ?> inscrição(ões)<?= (int)$l['confirmadas'] ? ', incluindo ' . (int)$l['confirmadas'] . ' confirmada(s)' : '' ?>.</span><?php endif; ?>
            <br>Não dá para desfazer.</p>
          <input type="text" name="confirmar" required placeholder="Digite EXCLUIR" autocomplete="off">
          <button class="btn btn-sm btn-perigo" type="submit">Excluir usuário</button>
        </form>
      </details>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php admin_footer(); ?>
