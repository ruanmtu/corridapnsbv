<?php
require __DIR__ . '/app/bootstrap.php';

if (participante()) redirect('painel.php');

$erro = '';
$email = '';
$next = get('next', post('next'));
// só aceita redirecionamento interno
if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//')) $next = '';

if (is_post()) {
    csrf_check();
    $email = strtolower(post('email'));
    $senha = (string)($_POST['senha'] ?? '');
    if (login_bloqueado('site')) {
        $erro = 'Muitas tentativas. Aguarde 5 minutos e tente novamente.';
    } else {
        $u = q('SELECT * FROM participantes WHERE email = ?', [$email])->fetch();
        if ($u && password_verify($senha, $u['senha_hash'])) {
            login_ok('site');
            login_participante((int)$u['id']);
            if ($next) {
                header('Location: ' . $next);
                exit;
            }
            redirect('painel.php');
        }
        login_falhou('site');
        $erro = 'E-mail ou senha incorretos.';
    }
}

$zap = digitos(setting('contato_whatsapp'));
public_header('Entrar');
?>
<section class="auth2">
  <div class="wrap">
    <div class="auth-box">
      <?php auth_lateral('Bem-vindo de volta! Entre para acompanhar suas inscrições e concluir o pagamento.'); ?>

      <div class="auth-main">
        <div class="auth-head">
          <div class="kicker">Área do participante</div>
          <h1>Entrar na minha conta</h1>
          <?= ornamento('left') ?>
          <p class="muted">Use o e-mail e a senha que você cadastrou.</p>
        </div>

        <?= flashes() ?>
        <?php if ($erro): ?><div class="alert alert-erro"><?= e($erro) ?></div><?php endif; ?>

        <form method="post" class="auth-form">
          <?= csrf_field() ?>
          <input type="hidden" name="next" value="<?= e($next) ?>">
          <div class="field">
            <label for="email">E-mail</label>
            <div class="inp">
              <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
              <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" placeholder="voce@email.com">
            </div>
          </div>
          <div class="field">
            <label for="senha">Senha</label>
            <div class="inp">
              <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
              <input type="password" id="senha" name="senha" required autocomplete="current-password" placeholder="Sua senha">
              <button type="button" class="inp-olho" data-toggle-pass="senha" aria-label="Mostrar senha"><svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
            </div>
            <div class="help help-esqueci"><a href="<?= e(url('esqueci.php')) ?>">Esqueci minha senha</a></div>
          </div>
          <button class="btn btn-block btn-lg" type="submit">Entrar <span class="seta">→</span></button>
        </form>

        <div class="auth-alt">
          <span>Ainda não tem conta?</span>
          <a class="btn btn-gold btn-sm" href="<?= e(url('cadastro.php')) ?>">Criar conta grátis</a>
        </div>
      </div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
