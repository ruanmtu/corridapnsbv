<?php
require dirname(__DIR__) . '/app/bootstrap.php';
$s = require_staff();

if (is_post()) {
    csrf_check();
    $atual = (string)($_POST['atual'] ?? '');
    $nova = (string)($_POST['nova'] ?? '');
    if (!password_verify($atual, $s['senha_hash'])) {
        flash('erro', 'Senha atual incorreta.');
    } elseif (strlen($nova) < 8 || $nova !== ($_POST['nova2'] ?? '')) {
        flash('erro', 'A nova senha deve ter 8+ caracteres e ser repetida igual.');
    } else {
        q('UPDATE staff SET senha_hash = ? WHERE id = ?', [password_hash($nova, PASSWORD_DEFAULT), $s['id']]);
        flash('ok', 'Senha alterada.');
    }
    redirect('admin/perfil.php');
}

admin_header('Minha senha');
?>
<form class="card" method="post" style="max-width:460px">
  <?= csrf_field() ?>
  <div class="field"><label>Senha atual</label><input type="password" name="atual" required></div>
  <div class="field"><label>Nova senha</label><input type="password" name="nova" minlength="8" required autocomplete="new-password"></div>
  <div class="field"><label>Repita a nova senha</label><input type="password" name="nova2" minlength="8" required autocomplete="new-password"></div>
  <button class="btn" type="submit">Alterar senha</button>
</form>
<?php admin_footer(); ?>
