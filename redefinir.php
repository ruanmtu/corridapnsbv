<?php
require __DIR__ . '/app/bootstrap.php';

$token = (string)get('t', post('t'));
$conta = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $conta = q('SELECT * FROM participantes WHERE reset_hash = ? AND reset_expira > ?', [hash('sha256', $token), agora()])->fetch() ?: null;
}

$erro = '';
if ($conta && is_post()) {
    csrf_check();
    $senha = (string)($_POST['senha'] ?? '');
    $senha2 = (string)($_POST['senha2'] ?? '');
    if (strlen($senha) < 6) {
        $erro = 'A nova senha precisa ter pelo menos 6 caracteres.';
    } elseif ($senha !== $senha2) {
        $erro = 'As duas senhas não são iguais.';
    } else {
        q('UPDATE participantes SET senha_hash = ?, reset_hash = NULL, reset_expira = NULL WHERE id = ?',
          [password_hash($senha, PASSWORD_DEFAULT), $conta['id']]);
        login_ok('senha');
        login_participante((int)$conta['id']);
        flash('ok', 'Senha alterada! Você já está na sua conta.');
        redirect('painel.php');
    }
}

public_header('Criar nova senha');
?>
<section class="auth2">
  <div class="wrap">
    <div class="auth-box">
      <?php auth_lateral('Escolha uma senha fácil de lembrar e difícil de adivinhar.'); ?>

      <div class="auth-main">
        <div class="auth-head">
          <div class="kicker">Área do participante</div>
          <h1><?= $conta ? 'Criar nova senha' : 'Link expirado' ?></h1>
          <?= ornamento('left') ?>
        </div>

        <?php if (!$conta): ?>
          <div class="alert alert-warn">Este link não vale mais: ele expira em 1 hora e só pode ser usado uma vez.</div>
          <a class="btn btn-block btn-lg" href="<?= e(url('esqueci.php')) ?>">Pedir um novo link</a>
        <?php else: ?>
          <p class="muted">Conta: <b><?= e($conta['email']) ?></b></p>
          <?php if ($erro): ?><div class="alert alert-erro"><?= e($erro) ?></div><?php endif; ?>
          <form method="post" class="auth-form">
            <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($token) ?>">
            <div class="field">
              <label for="senha">Nova senha</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                <input type="password" id="senha" name="senha" required minlength="6" autocomplete="new-password" placeholder="Mínimo de 6 caracteres">
                <button type="button" class="inp-olho" data-toggle-pass="senha" aria-label="Mostrar senha"><svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
              </div>
            </div>
            <div class="field">
              <label for="senha2">Repita a nova senha</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                <input type="password" id="senha2" name="senha2" required minlength="6" autocomplete="new-password" placeholder="Digite de novo">
              </div>
            </div>
            <button class="btn btn-block btn-lg" type="submit">Salvar nova senha <span class="seta">→</span></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
