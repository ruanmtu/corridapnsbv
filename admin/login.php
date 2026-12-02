<?php
require dirname(__DIR__) . '/app/bootstrap.php';

if (staff()) redirect('admin/index.php');

$erro = '';
$email = '';
if (is_post()) {
    csrf_check();
    $email = strtolower(post('email'));
    $senha = (string)($_POST['senha'] ?? '');
    if (login_bloqueado('admin')) {
        $erro = 'Muitas tentativas. Aguarde 5 minutos.';
    } else {
        $s = q('SELECT * FROM staff WHERE email = ? AND ativo = 1', [$email])->fetch();
        if ($s && password_verify($senha, $s['senha_hash'])) {
            login_ok('admin');
            session_regenerate_id(true);
            $_SESSION['staff_id'] = (int)$s['id'];
            q('UPDATE staff SET ultimo_login = ? WHERE id = ?', [agora(), $s['id']]);
            log_acao('login', $s['email']);
            redirect('admin/index.php');
        }
        login_falhou('admin');
        $erro = 'E-mail ou senha incorretos.';
    }
}

admin_header('Entrar');
?>
<div class="gl-box">
  <aside class="gl-lado">
    <span class="gl-flor a" aria-hidden="true"></span><span class="gl-flor b" aria-hidden="true"></span>
    <img class="gl-logo" src="<?= e(url('assets/img/logo-paroquia-branco.png')) ?>" alt="Paróquia Nossa Senhora da Boa Viagem">
    <div class="gl-kicker">Paróquia Nossa Senhora da Boa Viagem</div>
    <div class="gl-titulo">Gestão da <span class="script">Corrida</span></div>
    <div class="gl-evento"><?= e(setting('evento_nome')) ?><?= setting('evento_data') ? ' · ' . e(dia_mes_extenso(setting('evento_data'))) : '' ?></div>
    <div class="gl-pista" aria-hidden="true"><img src="<?= e(url('assets/img/corredor-dourado.png')) ?>" alt=""></div>
  </aside>

  <div class="gl-form">
    <div class="kicker">Área restrita da organização</div>
    <h1>Bem-vindo de volta</h1>
    <?= ornamento('left') ?>
    <p>Entre com o e-mail e a senha cadastrados pela administração.</p>

    <?php if ($erro): ?><div class="alert alert-erro"><?= e($erro) ?></div><?php endif; ?>

    <form method="post" class="auth-form">
      <?= csrf_field() ?>
      <div class="field">
        <label for="email">E-mail</label>
        <div class="inp">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username" placeholder="voce@email.com">
        </div>
      </div>
      <div class="field">
        <label for="senha">Senha</label>
        <div class="inp">
          <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
          <input type="password" id="senha" name="senha" required autocomplete="current-password" placeholder="Sua senha">
          <button type="button" class="inp-olho" data-toggle-pass="senha" aria-label="Mostrar senha"><svg width="24" height="24" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
        </div>
      </div>
      <button class="btn btn-block btn-lg" type="submit">Entrar na Gestão da Corrida <span class="seta">→</span></button>
    </form>

    <div class="gl-seguro"><?= icone('usuarios', 18) ?> Acesso protegido · após 5 tentativas erradas o login é bloqueado por 5 minutos.</div>
  </div>
</div>
<?php admin_footer(); ?>
