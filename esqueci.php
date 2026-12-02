<?php
require __DIR__ . '/app/bootstrap.php';

if (participante()) redirect('painel.php');

$enviado = false;
$email = '';
if (is_post()) {
    csrf_check();
    $email = strtolower(trim(post('email')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('erro', 'Digite um e-mail válido.');
        redirect('esqueci.php');
    }
    if (login_bloqueado('senha')) {
        flash('erro', 'Muitos pedidos seguidos. Aguarde 5 minutos e tente novamente.');
        redirect('esqueci.php');
    }
    login_falhou('senha'); // conta como tentativa para limitar abusos
    $conta = q('SELECT * FROM participantes WHERE email = ?', [$email])->fetch();
    // Um link a cada 2 minutos por conta; a resposta é sempre a mesma (não revela se o e-mail existe).
    if ($conta && (!$conta['reset_pedido_em'] || strtotime($conta['reset_pedido_em']) < time() - 120)) {
        $token = bin2hex(random_bytes(32));
        q('UPDATE participantes SET reset_hash = ?, reset_expira = ?, reset_pedido_em = ? WHERE id = ?',
          [hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), agora(), $conta['id']]);
        email_redefinir_senha($conta, url('redefinir.php?t=' . $token));
    }
    $_SESSION['esqueci_email'] = $email;
    redirect('esqueci.php?ok=1');
}
if (get('ok') === '1') {
    $enviado = true;
    $email = (string)($_SESSION['esqueci_email'] ?? '');
}

$zap = digitos(setting('contato_whatsapp'));
$zapLink = $zap ? 'https://wa.me/' . (strlen($zap) <= 11 ? '55' . $zap : $zap) : '';
public_header('Esqueci minha senha');
?>
<section class="auth2">
  <div class="wrap">
    <div class="auth-box">
      <?php auth_lateral('Acontece com todo mundo! Mandamos um link para o seu e-mail e você cria uma nova senha em instantes.'); ?>

      <div class="auth-main">
        <div class="auth-head">
          <div class="kicker">Área do participante</div>
          <h1><?= $enviado ? 'Confira seu e-mail' : 'Esqueci minha senha' ?></h1>
          <?= ornamento('left') ?>
        </div>

        <?= flashes() ?>

        <?php if (!email_ativo()): ?>
          <div class="alert alert-info">
            A troca de senha por e-mail ainda não está disponível.
            <?php if ($zapLink): ?><a href="<?= e($zapLink) ?>" target="_blank" rel="noopener">Fale com a organização pelo WhatsApp</a> para redefinir.
            <?php else: ?>Fale com a organização para redefinir.<?php endif; ?>
          </div>
        <?php elseif ($enviado): ?>
          <div class="email-enviado">
            <span class="email-enviado-ico"><svg width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span>
            <p>Se existir uma conta com <b><?= e($email) ?></b>, enviamos um link para criar uma nova senha. Ele vale por <b>1 hora</b>.</p>
            <p class="small muted">Não chegou em alguns minutos? Olhe a caixa de <b>spam</b> ou <b>promoções</b>. Você pode pedir outro link depois de 2 minutos.</p>
          </div>
          <a class="btn btn-block btn-lg" href="<?= e(url('login.php')) ?>">Voltar para entrar</a>
          <p class="small center mt"><a href="<?= e(url('esqueci.php')) ?>">Usar outro e-mail</a></p>
        <?php else: ?>
          <p class="muted">Digite o e-mail da sua conta. Vamos mandar um link para você criar uma nova senha.</p>
          <form method="post" class="auth-form">
            <?= csrf_field() ?>
            <div class="field">
              <label for="email">E-mail da conta</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="email" placeholder="voce@email.com">
              </div>
            </div>
            <button class="btn btn-block btn-lg" type="submit">Enviar link <span class="seta">→</span></button>
          </form>
          <div class="auth-alt">
            <span>Lembrou a senha?</span>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('login.php')) ?>">Entrar</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
