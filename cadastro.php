<?php
require __DIR__ . '/app/bootstrap.php';

if (participante()) redirect('painel.php');

$erros = [];
$d = ['nome' => '', 'email' => '', 'telefone' => ''];

if (is_post()) {
    csrf_check();
    $d['nome']     = post('nome');
    $d['email']    = strtolower(post('email'));
    $d['telefone'] = post('telefone');
    $senha  = (string)($_POST['senha'] ?? '');
    $senha2 = (string)($_POST['senha2'] ?? '');

    if (mb_strlen($d['nome']) < 3) $erros[] = 'Informe seu nome completo.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'Informe um e-mail válido.';
    if (strlen(digitos($d['telefone'])) < 10) $erros[] = 'Informe um telefone/WhatsApp com DDD.';
    if (strlen($senha) < 6) $erros[] = 'A senha deve ter pelo menos 6 caracteres.';
    if ($senha !== $senha2) $erros[] = 'As senhas não conferem.';

    if (!$erros && q('SELECT id FROM participantes WHERE email = ?', [$d['email']])->fetch()) {
        $erros[] = 'Já existe uma conta com este e-mail. Faça login.';
    }

    if (!$erros) {
        q('INSERT INTO participantes (nome, email, telefone, senha_hash, criado_em) VALUES (?, ?, ?, ?, ?)', [
            $d['nome'], $d['email'], digitos($d['telefone']), password_hash($senha, PASSWORD_DEFAULT), agora(),
        ]);
        login_participante((int)db()->lastInsertId());
        flash('ok', 'Conta criada! Agora escolha a modalidade para fazer a inscrição.');
        redirect('painel.php');
    }
}

public_header('Criar conta');
?>
<section class="auth2">
  <div class="wrap">
    <div class="auth-box">
      <?php auth_lateral('Crie sua conta em menos de um minuto e garanta seu lugar na corrida da nossa Padroeira.'); ?>

      <div class="auth-main">
        <div class="auth-head">
          <div class="kicker">Passo 1 de 3 · Cadastro</div>
          <h1>Criar minha conta</h1>
          <?= ornamento('left') ?>
          <p class="muted">Depois de criar a conta, você escolhe a modalidade e preenche os dados do participante.</p>
        </div>

        <?php foreach ($erros as $er): ?><div class="alert alert-erro"><?= e($er) ?></div><?php endforeach; ?>

        <form method="post" novalidate class="auth-form">
          <?= csrf_field() ?>
          <div class="field">
            <label for="nome">Nome completo</label>
            <div class="inp">
              <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.5-6 8-6s7 2 8 6"/></svg>
              <input type="text" id="nome" name="nome" value="<?= e($d['nome']) ?>" required autocomplete="name" placeholder="Seu nome e sobrenome">
            </div>
          </div>
          <div class="form-row">
            <div class="field">
              <label for="email">E-mail</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" id="email" name="email" value="<?= e($d['email']) ?>" required autocomplete="email" placeholder="voce@email.com">
              </div>
            </div>
            <div class="field">
              <label for="telefone">WhatsApp</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>
                <input type="tel" id="telefone" name="telefone" data-mask="fone" value="<?= e($d['telefone']) ?>" required placeholder="(00) 00000-0000">
              </div>
            </div>
          </div>
          <div class="form-row">
            <div class="field">
              <label for="senha">Senha</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                <input type="password" id="senha" name="senha" required minlength="6" autocomplete="new-password" placeholder="Mínimo 6 caracteres">
                <button type="button" class="inp-olho" data-toggle-pass="senha" aria-label="Mostrar senha"><svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
              </div>
            </div>
            <div class="field">
              <label for="senha2">Repita a senha</label>
              <div class="inp">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
                <input type="password" id="senha2" name="senha2" required minlength="6" autocomplete="new-password" placeholder="Digite novamente">
              </div>
            </div>
          </div>
          <button class="btn btn-block btn-lg" type="submit">Criar conta e continuar <span class="seta">→</span></button>
        </form>

        <div class="auth-alt">
          <span>Já tem conta?</span>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('login.php')) ?>">Entrar</a>
        </div>
      </div>
    </div>
  </div>
</section>
<?php public_footer(); ?>
