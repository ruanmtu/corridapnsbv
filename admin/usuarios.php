<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$eu = require_staff(true);

if (is_post()) {
    csrf_check();
    $acao = post('acao');
    $id = (int)post('id');

    if ($acao === 'salvar') {
        $nome = post('nome');
        $email = strtolower(post('email'));
        $papel = post('papel') === 'admin' ? 'admin' : 'gestao';
        $ativo = post('ativo') === '0' ? 0 : 1;
        $senha = (string)($_POST['senha'] ?? '');
        $volta = 'admin/usuarios.php' . ($id ? '?editar=' . $id : '');

        if (mb_strlen($nome) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('erro', 'Informe nome e e-mail válidos.');
            redirect($volta);
        }
        if (q('SELECT id FROM staff WHERE email = ? AND id <> ?', [$email, $id])->fetch()) {
            flash('erro', 'Já existe um usuário com este e-mail.');
            redirect($volta);
        }
        if ((!$id || $senha !== '') && strlen($senha) < 8) {
            flash('erro', 'A senha deve ter pelo menos 8 caracteres.');
            redirect($volta);
        }
        if ($id === (int)$eu['id'] && ($papel !== 'admin' || !$ativo)) {
            flash('erro', 'Você não pode remover seu próprio acesso de administrador.');
            redirect($volta);
        }

        if ($id) {
            q('UPDATE staff SET nome = ?, email = ?, papel = ?, ativo = ? WHERE id = ?', [$nome, $email, $papel, $ativo, $id]);
            if ($senha !== '') q('UPDATE staff SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $id]);
        } else {
            q('INSERT INTO staff (nome, email, senha_hash, papel, ativo, criado_em) VALUES (?, ?, ?, ?, ?, ?)',
              [$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $papel, $ativo, agora()]);
        }
        log_acao('salvar_usuario', $email . ' (' . $papel . ')');
        flash('ok', 'Usuário salvo.');
        redirect('admin/usuarios.php');
    }

    if ($acao === 'excluir' && $id && $id !== (int)$eu['id']) {
        q('DELETE FROM staff WHERE id = ?', [$id]);
        log_acao('excluir_usuario', '#' . $id);
        flash('ok', 'Usuário excluído.');
        redirect('admin/usuarios.php');
    }
}

$u = ['id' => 0, 'nome' => '', 'email' => '', 'papel' => 'gestao', 'ativo' => 1];
if (get('editar')) $u = q('SELECT * FROM staff WHERE id = ?', [(int)get('editar')])->fetch() ?: $u;
$lista = q('SELECT * FROM staff ORDER BY papel, nome')->fetchAll();

admin_header('Usuários do painel');
?>
<div class="grid grid-2">
  <form class="card" method="post" style="margin:0">
    <?= csrf_field() ?>
    <input type="hidden" name="acao" value="salvar">
    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
    <h2><?= $u['id'] ? 'Editar usuário' : 'Novo usuário' ?></h2>
    <div class="field"><label>Nome</label><input type="text" name="nome" value="<?= e($u['nome']) ?>" required></div>
    <div class="field"><label>E-mail (login)</label><input type="email" name="email" value="<?= e($u['email']) ?>" required></div>
    <div class="field"><label><?= $u['id'] ? 'Nova senha (deixe vazio para manter)' : 'Senha (mín. 8 caracteres)' ?></label>
      <input type="password" name="senha" minlength="8" <?= $u['id'] ? '' : 'required' ?> autocomplete="new-password"></div>
    <div class="form-row">
      <div class="field"><label>Perfil</label>
        <select name="papel">
          <option value="gestao" <?= $u['papel'] === 'gestao' ? 'selected' : '' ?>>Gestão da corrida</option>
          <option value="admin" <?= $u['papel'] === 'admin' ? 'selected' : '' ?>>Administrador</option>
        </select></div>
      <div class="field"><label>Situação</label>
        <select name="ativo"><option value="1" <?= $u['ativo'] ? 'selected' : '' ?>>Ativo</option><option value="0" <?= !$u['ativo'] ? 'selected' : '' ?>>Bloqueado</option></select></div>
    </div>
    <button class="btn" type="submit">Salvar</button>
    <?php if ($u['id']): ?><a class="btn btn-light" href="<?= e(url('admin/usuarios.php')) ?>">Cancelar</a><?php endif; ?>
  </form>

  <div class="card" style="margin:0">
    <h2>Perfis de acesso</h2>
    <p><strong>Gestão da corrida</strong> (organização da paróquia) — confere os pedidos e comprovantes, confirma as inscrições, gera os relatórios PDF/planilha e edita os dados da corrida (data, largada, inscrições, chave Pix, regulamento), as modalidades e os cupons.</p>
    <p><strong>Administrador</strong> — tudo da gestão, mais o controle dos usuários do painel (cria, edita, bloqueia e exclui quem acessa a Gestão da Corrida) e o <strong>e-mail de envio</strong> das confirmações.</p>
  </div>
</div>

<div class="table-wrap mt">
  <table class="tbl">
    <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Situação</th><th>Último acesso</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($lista as $l): ?>
      <tr>
        <td><?= e($l['nome']) ?><?= (int)$l['id'] === (int)$eu['id'] ? ' <span class="muted small">(você)</span>' : '' ?></td>
        <td><?= e($l['email']) ?></td>
        <td><?= $l['papel'] === 'admin' ? '<span class="badge badge-info">Administrador</span>' : '<span class="badge badge-warn">Gestão da corrida</span>' ?></td>
        <td><?= $l['ativo'] ? 'Ativo' : 'Bloqueado' ?></td>
        <td><?= e(datahora_br($l['ultimo_login'])) ?: '—' ?></td>
        <td class="actions">
          <a class="btn btn-light btn-sm" href="<?= e(url('admin/usuarios.php?editar=' . $l['id'])) ?>">Editar</a>
          <?php if ((int)$l['id'] !== (int)$eu['id']): ?>
          <form method="post" data-confirm-submit="Excluir o usuário <?= e($l['nome']) ?>?"><?= csrf_field() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-light btn-sm" type="submit">Excluir</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
